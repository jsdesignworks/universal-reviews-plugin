<?php
/**
 * Duplicate detection and merge lifecycle.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Dedupe;

use JSDW\ReviewHub\Audit;
use JSDW\ReviewHub\Clock;
use JSDW\ReviewHub\Schema;
use JSDW\ReviewHub\Text;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dedupe engine. No quadratic full-table comparison.
 */
class Engine {

	/**
	 * Scan recent occurrences in an estate for candidates.
	 *
	 * @param int $estate_id Estate ID, 0 for all.
	 * @return int Candidates created.
	 */
	public static function scan( $estate_id = 0 ) {
		global $wpdb;
		$occ     = Schema::table( 'occurrences' );
		$created = 0;

		if ( $estate_id ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM {$occ} WHERE estate_id = %d AND tombstone = 0 ORDER BY id DESC LIMIT 500", $estate_id ),
				ARRAY_A
			);
		} else {
			$rows = $wpdb->get_results( "SELECT * FROM {$occ} WHERE tombstone = 0 ORDER BY id DESC LIMIT 500", ARRAY_A );
		}

		$by_origin = array();
		$by_fp     = array();
		foreach ( (array) $rows as $row ) {
			if ( $row['origin_review_id'] ) {
				$key = $row['origin_source'] . '|' . $row['origin_review_id'] . '|' . $row['listing_id'];
				$by_origin[ $key ][] = $row;
			}
			if ( $row['fingerprint'] ) {
				$by_fp[ $row['estate_id'] . '|' . $row['fingerprint'] ][] = $row;
			}
		}

		foreach ( $by_origin as $group ) {
			$created += self::consider_group( $group, 'identical original review ID' );
		}
		foreach ( $by_fp as $group ) {
			$created += self::consider_group( $group, 'exact fingerprint' );
		}

		return $created;
	}

	/**
	 * Consider a blocked group.
	 *
	 * @param array  $group  Occurrences.
	 * @param string $reason Reason.
	 * @return int
	 */
	private static function consider_group( array $group, $reason ) {
		if ( count( $group ) < 2 ) {
			return 0;
		}
		$created = 0;
		$count   = count( $group );
		for ( $i = 0; $i < $count; $i++ ) {
			for ( $j = $i + 1; $j < $count; $j++ ) {
				$created += self::maybe_candidate( $group[ $i ], $group[ $j ], $reason ) ? 1 : 0;
			}
		}
		return $created;
	}

	/**
	 * Create a candidate or auto-merge on strong evidence.
	 *
	 * @param array  $left   Left occurrence.
	 * @param array  $right  Right occurrence.
	 * @param string $reason Reason.
	 * @return bool
	 */
	public static function maybe_candidate( array $left, array $right, $reason ) {
		if ( (int) $left['id'] === (int) $right['id'] ) {
			return false;
		}
		if ( self::is_confirmed_distinct( (int) $left['id'], (int) $right['id'] ) ) {
			return false;
		}

		$same_unit = (int) $left['unit_id'] === (int) $right['unit_id'];
		$strong    = false;

		if ( $left['origin_review_id'] && $left['origin_review_id'] === $right['origin_review_id'] && $left['origin_source'] === $right['origin_source'] ) {
			$strong = $same_unit;
		} elseif ( $left['fingerprint'] && $left['fingerprint'] === $right['fingerprint'] ) {
			$strong = $same_unit && strlen( Text::normalize_compare( self::body_for( $left ) ) ) >= 40;
		}

		if ( (int) $left['estate_id'] !== (int) $right['estate_id'] ) {
			$strong = false;
			$reason = 'cross estate candidate';
		}
		if ( ! $same_unit ) {
			$strong = false;
			$reason = 'cross unit candidate requires review';
		}

		if ( $strong ) {
			self::merge( (int) $left['id'], (int) $right['id'], 'auto:' . $reason );
			return true;
		}

		return self::insert_candidate( $left, $right, $reason, $strong ? 100 : 60 );
	}

	/**
	 * Merge right occurrence into left canonical review.
	 *
	 * @param int    $left_id  Left occurrence.
	 * @param int    $right_id Right occurrence.
	 * @param string $reason   Reason.
	 */
	public static function merge( $left_id, $right_id, $reason = '' ) {
		global $wpdb;
		$occ   = Schema::table( 'occurrences' );
		$left  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$occ} WHERE id = %d", $left_id ), ARRAY_A );
		$right = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$occ} WHERE id = %d", $right_id ), ARRAY_A );
		if ( ! $left || ! $right ) {
			return;
		}

		$winner_review = (int) $left['review_id'] ? (int) $left['review_id'] : (int) $right['review_id'];
		$loser_review  = (int) $right['review_id'];

		$wpdb->update(
			$occ,
			array(
				'review_id'            => $winner_review,
				'hold_from_aggregates' => 0,
				'updated_at'           => Clock::utc_now(),
			),
			array( 'id' => $right_id )
		);

		if ( $loser_review && $loser_review !== $winner_review ) {
			$reviews = Schema::table( 'reviews' );
			$wpdb->update(
				$reviews,
				array(
					'published'  => 0,
					'eligible'   => 0,
					'moderation' => 'merged',
					'updated_at' => Clock::utc_now(),
				),
				array( 'id' => $loser_review )
			);
		}

		$wpdb->insert(
			Schema::table( 'decisions' ),
			array(
				'decision_type' => 'merge',
				'left_id'       => $left_id,
				'right_id'      => $right_id,
				'review_id'     => $winner_review,
				'actor_id'      => get_current_user_id(),
				'notes'         => wp_json_encode(
					array(
						'reason'         => $reason,
						'left_review_id' => (int) $left['review_id'],
						'right_review_id'=> (int) $right['review_id'],
					)
				),
				'created_at'    => Clock::utc_now(),
			)
		);

		$wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . Schema::table( 'duplicates' ) . " SET status = 'merged', updated_at = %s WHERE (left_occurrence_id = %d AND right_occurrence_id = %d) OR (left_occurrence_id = %d AND right_occurrence_id = %d)",
				Clock::utc_now(),
				$left_id,
				$right_id,
				$right_id,
				$left_id
			)
		);

		Audit::log( 'merge', 'occurrence', $right_id, array( 'left' => $left_id, 'reason' => $reason ) );
	}

	/**
	 * Keep two occurrences distinct.
	 *
	 * @param int $left_id  Left.
	 * @param int $right_id Right.
	 */
	public static function keep_separate( $left_id, $right_id ) {
		global $wpdb;
		$wpdb->insert(
			Schema::table( 'decisions' ),
			array(
				'decision_type' => 'distinct',
				'left_id'       => (int) $left_id,
				'right_id'      => (int) $right_id,
				'actor_id'      => get_current_user_id(),
				'created_at'    => Clock::utc_now(),
			)
		);
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . Schema::table( 'duplicates' ) . " SET status = 'distinct', updated_at = %s WHERE (left_occurrence_id = %d AND right_occurrence_id = %d) OR (left_occurrence_id = %d AND right_occurrence_id = %d)",
				Clock::utc_now(),
				$left_id,
				$right_id,
				$right_id,
				$left_id
			)
		);
		$wpdb->update( Schema::table( 'occurrences' ), array( 'hold_from_aggregates' => 0 ), array( 'id' => (int) $right_id ) );
		Audit::log( 'distinct', 'occurrence', $right_id, array( 'left' => $left_id ) );
	}

	/**
	 * Undo the latest merge for a pair.
	 *
	 * @param int $decision_id Decision ID.
	 */
	public static function unmerge( $decision_id ) {
		global $wpdb;
		$dec = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'decisions' ) . ' WHERE id = %d', $decision_id ), ARRAY_A );
		if ( ! $dec || 'merge' !== $dec['decision_type'] ) {
			return;
		}
		$meta = json_decode( (string) $dec['notes'], true );
		$right_id = (int) $dec['right_id'];
		$occ      = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'occurrences' ) . ' WHERE id = %d', $right_id ), ARRAY_A );
		if ( $occ && is_array( $meta ) && ! empty( $meta['right_review_id'] ) ) {
			$wpdb->update(
				Schema::table( 'occurrences' ),
				array(
					'review_id'  => (int) $meta['right_review_id'],
					'updated_at' => Clock::utc_now(),
				),
				array( 'id' => $right_id )
			);
			$restored = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'reviews' ) . ' WHERE id = %d', (int) $meta['right_review_id'] ), ARRAY_A );
			if ( $restored && 'merged' === $restored['moderation'] ) {
				$wpdb->update(
					Schema::table( 'reviews' ),
					array(
						'moderation' => 'approved',
						'published'  => 1,
						'eligible'   => 1,
						'updated_at' => Clock::utc_now(),
					),
					array( 'id' => (int) $meta['right_review_id'] )
				);
			}
		}
		$wpdb->update( Schema::table( 'decisions' ), array( 'reversed' => 1 ), array( 'id' => (int) $decision_id ) );
		Audit::log( 'unmerge', 'decision', $decision_id, array() );
	}

	/**
	 * Whether a pair was confirmed distinct.
	 *
	 * @param int $left  Left.
	 * @param int $right Right.
	 * @return bool
	 */
	private static function is_confirmed_distinct( $left, $right ) {
		global $wpdb;
		$table = Schema::table( 'decisions' );
		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE decision_type = 'distinct' AND reversed = 0 AND ((left_id = %d AND right_id = %d) OR (left_id = %d AND right_id = %d))",
				$left,
				$right,
				$right,
				$left
			)
		);
		return (bool) $found;
	}

	/**
	 * Insert candidate row.
	 *
	 * @param array  $left   Left.
	 * @param array  $right  Right.
	 * @param string $reason Reason.
	 * @param float  $score  Score.
	 * @return bool
	 */
	private static function insert_candidate( array $left, array $right, $reason, $score ) {
		global $wpdb;
		$table = Schema::table( 'duplicates' );
		$a     = min( (int) $left['id'], (int) $right['id'] );
		$b     = max( (int) $left['id'], (int) $right['id'] );
		$exist = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE left_occurrence_id = %d AND right_occurrence_id = %d", $a, $b ) );
		if ( $exist ) {
			return false;
		}
		$wpdb->insert(
			$table,
			array(
				'estate_id'           => (int) $left['estate_id'],
				'left_occurrence_id'  => $a,
				'right_occurrence_id' => $b,
				'score'               => $score,
				'reason'              => $reason,
				'status'              => 'candidate',
				'created_at'          => Clock::utc_now(),
				'updated_at'          => Clock::utc_now(),
			)
		);
		$wpdb->update( Schema::table( 'occurrences' ), array( 'hold_from_aggregates' => 1 ), array( 'id' => (int) $right['id'] ) );
		return true;
	}

	/**
	 * Body text for an occurrence via its review.
	 *
	 * @param array $occ Occurrence.
	 * @return string
	 */
	private static function body_for( array $occ ) {
		global $wpdb;
		if ( empty( $occ['review_id'] ) ) {
			return '';
		}
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT body FROM ' . Schema::table( 'reviews' ) . ' WHERE id = %d', (int) $occ['review_id'] ) );
	}
}
