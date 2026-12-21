<?php
/**
 * Materialized summaries and rail snapshots.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Summaries;

use JSDW\ReviewHub\Clock;
use JSDW\ReviewHub\Persistence\Repository;
use JSDW\ReviewHub\Schema;
use JSDW\ReviewHub\Score;
use JSDW\ReviewHub\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds cached counts and rails.
 */
class Builder {

	/**
	 * Rebuild all summaries and rails.
	 */
	public static function rebuild_all() {
		$estates = Repository::estates( true );
		foreach ( $estates as $estate ) {
			self::rebuild_estate( (int) $estate['id'] );
			$units = Repository::units_for_estate( (int) $estate['id'] );
			foreach ( $units as $unit ) {
				self::rebuild_unit( (int) $estate['id'], (int) $unit['id'] );
			}
		}
		self::rebuild_portfolio();
		self::bump_generation();
	}

	/**
	 * Rebuild one estate and dependent portfolio/homepage caches.
	 *
	 * @param int $estate_id Estate ID.
	 */
	public static function rebuild_estate( $estate_id ) {
		self::write_summary( 'estate', (int) $estate_id, self::compute_scope( (int) $estate_id, 0 ) );
		self::write_rail( 'estate', (int) $estate_id, 'property', self::property_rail( (int) $estate_id, 0 ) );
		self::rebuild_portfolio();
	}

	/**
	 * Rebuild a unit scope.
	 *
	 * @param int $estate_id Estate ID.
	 * @param int $unit_id   Unit ID.
	 */
	public static function rebuild_unit( $estate_id, $unit_id ) {
		self::write_summary( 'unit', (int) $unit_id, self::compute_scope( (int) $estate_id, (int) $unit_id ) );
		self::write_rail( 'unit', (int) $unit_id, 'property', self::property_rail( (int) $estate_id, (int) $unit_id ) );
	}

	/**
	 * Rebuild portfolio summary, homepage rail, and directory counts.
	 */
	public static function rebuild_portfolio() {
		self::write_summary( 'portfolio', 0, self::compute_portfolio() );
		self::write_rail( 'portfolio', 0, 'carousel', self::homepage_rail() );
		self::write_directory_counts();
	}

	/**
	 * Compute aggregate numbers for a scope.
	 *
	 * @param int $estate_id Estate ID.
	 * @param int $unit_id   Unit ID, 0 for estate.
	 * @return array
	 */
	public static function compute_scope( $estate_id, $unit_id = 0 ) {
		global $wpdb;
		$table = Schema::table( 'reviews' );
		$now   = Clock::utc_now();

		if ( $unit_id ) {
			$sql = $wpdb->prepare(
				"SELECT stars_normalized, rating, rating_scale FROM {$table}
				WHERE estate_id = %d AND unit_id = %d AND published = 1 AND eligible = 1 AND moderation = 'approved'
				AND experience_type = 'overnight' AND (expires_at IS NULL OR expires_at > %s)",
				$estate_id,
				$unit_id,
				$now
			);
		} else {
			$sql = $wpdb->prepare(
				"SELECT stars_normalized, rating, rating_scale FROM {$table}
				WHERE estate_id = %d AND published = 1 AND eligible = 1 AND moderation = 'approved'
				AND experience_type = 'overnight' AND (expires_at IS NULL OR expires_at > %s)",
				$estate_id,
				$now
			);
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $sql, ARRAY_A ) ?: array();
		return self::tally( $rows );
	}

	/**
	 * Portfolio tally of unique public reviews.
	 *
	 * @return array
	 */
	public static function compute_portfolio() {
		global $wpdb;
		$table = Schema::table( 'reviews' );
		$now   = Clock::utc_now();
		$sql   = $wpdb->prepare(
			"SELECT stars_normalized, rating, rating_scale FROM {$table}
			WHERE published = 1 AND eligible = 1 AND moderation = 'approved'
			AND experience_type = 'overnight' AND (expires_at IS NULL OR expires_at > %s)",
			$now
		);
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $sql, ARRAY_A ) ?: array();
		return self::tally( $rows );
	}

	/**
	 * Tally rows.
	 *
	 * @param array $rows Rows.
	 * @return array
	 */
	private static function tally( array $rows ) {
		$sum     = 0.0;
		$scored  = 0;
		$five    = 0;
		$dist    = array( '1' => 0, '2' => 0, '3' => 0, '4' => 0, '5' => 0 );
		foreach ( $rows as $row ) {
			$norm = null !== $row['stars_normalized'] ? (float) $row['stars_normalized'] : Score::to_five( $row['rating'], $row['rating_scale'] );
			if ( null === $norm ) {
				continue;
			}
			$sum += $norm;
			++$scored;
			$bucket = (string) max( 1, min( 5, (int) round( $norm ) ) );
			++$dist[ $bucket ];
			if ( Score::is_maximum( $row['rating'], $row['rating_scale'] ) || $norm >= 4.999 ) {
				++$five;
			}
		}
		return array(
			'eligible_count'  => count( $rows ),
			'scored_count'    => $scored,
			'score_sum'       => $sum,
			'average'         => Score::average( $sum, $scored ),
			'five_star_count' => $five,
			'distribution'    => $dist,
			'button_count'    => count( $rows ),
		);
	}

	/**
	 * Property highlight rail.
	 *
	 * @param int $estate_id Estate ID.
	 * @param int $unit_id   Unit ID.
	 * @return array
	 */
	public static function property_rail( $estate_id, $unit_id = 0 ) {
		$limit = (int) Settings::get( 'property_limit', 10 );
		$args  = array(
			'estate_id'      => $estate_id,
			'limit'          => $limit,
			'sort'           => 'newest',
			'five_star_only' => true,
		);
		if ( $unit_id ) {
			$args['unit_id'] = $unit_id;
		}
		$result  = Repository::query_public( $args );
		$heading = 'five_star';
		$items   = $result['items'];

		if ( ! $items ) {
			$mixed_args = $args;
			unset( $mixed_args['five_star_only'] );
			$mixed = Repository::query_public( $mixed_args );
			if ( $mixed['items'] ) {
				$heading = 'recent';
				$items   = $mixed['items'];
			} else {
				$heading = 'empty';
			}
		}

		$estates = self::estate_map();
		$cards   = array();
		foreach ( $items as $row ) {
			$cards[] = Repository::public_card( $row, false, $estates );
		}

		$summary = $unit_id ? self::compute_scope( $estate_id, $unit_id ) : self::compute_scope( $estate_id, 0 );

		return array(
			'heading' => $heading,
			'cards'   => $cards,
			'summary' => $summary,
		);
	}

	/**
	 * Homepage featured rail: latest five-star per estate, then fill by recency.
	 *
	 * @return array
	 */
	public static function homepage_rail() {
		global $wpdb;
		$table   = Schema::table( 'reviews' );
		$now     = Clock::utc_now();
		$limit   = (int) Settings::get( 'homepage_limit', 10 );
		$estates = Repository::estates();
		$opt_out = array_map( 'intval', (array) Settings::get( 'opt_out_estates', array() ) );
		$pins    = array_map( 'intval', (array) Settings::get( 'editorial_pins', array() ) );

		$eligible_estates = array();
		foreach ( $estates as $estate ) {
			if ( (int) $estate['opt_out'] || in_array( (int) $estate['id'], $opt_out, true ) ) {
				continue;
			}
			if ( 'confirmed' !== $estate['mapping_status'] && 'active' !== $estate['mapping_status'] ) {
				// Unresolved mappings stay out of homepage highlights.
				if ( 'preview' === $estate['mapping_status'] ) {
					continue;
				}
			}
			$eligible_estates[ (int) $estate['id'] ] = $estate;
		}

		$picked = array();
		$seen   = array();

		foreach ( $pins as $pin_id ) {
			$row = Repository::public_review( $pin_id );
			if ( $row && isset( $eligible_estates[ (int) $row['estate_id'] ] ) ) {
				$picked[]           = $row;
				$seen[ $row['id'] ] = true;
			}
		}

		$firsts = array();
		foreach ( $eligible_estates as $estate_id => $estate ) {
			$sql = $wpdb->prepare(
				"SELECT * FROM {$table}
				WHERE estate_id = %d AND published = 1 AND eligible = 1 AND moderation = 'approved'
				AND experience_type = 'overnight' AND stars_normalized >= 4.999
				AND review_date IS NOT NULL AND (expires_at IS NULL OR expires_at > %s)
				ORDER BY review_date DESC, id DESC LIMIT 1",
				$estate_id,
				$now
			);
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$row = $wpdb->get_row( $sql, ARRAY_A );
			if ( $row ) {
				$firsts[] = $row;
			}
		}

		usort(
			$firsts,
			static function ( $a, $b ) {
				$cmp = strcmp( (string) $b['review_date'], (string) $a['review_date'] );
				return 0 !== $cmp ? $cmp : ( (int) $b['id'] - (int) $a['id'] );
			}
		);

		foreach ( $firsts as $row ) {
			if ( isset( $seen[ $row['id'] ] ) ) {
				continue;
			}
			$picked[]           = $row;
			$seen[ $row['id'] ] = true;
			if ( count( $picked ) >= $limit ) {
				break;
			}
		}

		if ( count( $picked ) < $limit && $eligible_estates ) {
			$ids = implode( ',', array_map( 'intval', array_keys( $eligible_estates ) ) );
			$sql = $wpdb->prepare(
				"SELECT * FROM {$table}
				WHERE estate_id IN ({$ids}) AND published = 1 AND eligible = 1 AND moderation = 'approved'
				AND experience_type = 'overnight' AND stars_normalized >= 4.999
				AND review_date IS NOT NULL AND (expires_at IS NULL OR expires_at > %s)
				ORDER BY review_date DESC, id DESC LIMIT 50",
				$now
			);
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$more = $wpdb->get_results( $sql, ARRAY_A ) ?: array();
			foreach ( $more as $row ) {
				if ( isset( $seen[ $row['id'] ] ) ) {
					continue;
				}
				$picked[]           = $row;
				$seen[ $row['id'] ] = true;
				if ( count( $picked ) >= $limit ) {
					break;
				}
			}
		}

		$map   = self::estate_map();
		$cards = array();
		foreach ( array_slice( $picked, 0, $limit ) as $row ) {
			$cards[] = Repository::public_card( $row, false, $map );
		}

		return array(
			'heading' => $cards ? 'five_star' : 'empty',
			'cards'   => $cards,
			'summary' => self::compute_portfolio(),
		);
	}

	/**
	 * Directory button counts stored as summary rows per estate plus portfolio.
	 */
	public static function write_directory_counts() {
		$portfolio = self::compute_portfolio();
		self::write_summary( 'directory', 0, $portfolio );
		foreach ( Repository::estates() as $estate ) {
			$tally = self::compute_scope( (int) $estate['id'], 0 );
			self::write_summary( 'directory_estate', (int) $estate['id'], $tally );
		}
	}

	/**
	 * Estate map by ID.
	 *
	 * @return array
	 */
	public static function estate_map() {
		$map = array();
		foreach ( Repository::estates( true ) as $estate ) {
			$map[ (int) $estate['id'] ] = $estate;
		}
		return $map;
	}

	/**
	 * Persist a summary generation.
	 *
	 * @param string $scope_type Scope type.
	 * @param int    $scope_id   Scope ID.
	 * @param array  $tally      Tally.
	 */
	private static function write_summary( $scope_type, $scope_id, array $tally ) {
		global $wpdb;
		$table      = Schema::table( 'summaries' );
		$generation = (int) get_option( 'jsdwrh_generation', 1 );
		$now        = Clock::utc_now();
		$existing   = $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM {$table} WHERE scope_type = %s AND scope_id = %d", $scope_type, $scope_id )
		);
		$row = array(
			'scope_type'      => $scope_type,
			'scope_id'        => $scope_id,
			'generation'      => $generation,
			'eligible_count'  => (int) $tally['eligible_count'],
			'scored_count'    => (int) $tally['scored_count'],
			'score_sum'       => (float) $tally['score_sum'],
			'average'         => $tally['average'],
			'five_star_count' => (int) $tally['five_star_count'],
			'distribution'    => wp_json_encode( $tally['distribution'] ),
			'button_count'    => (int) $tally['button_count'],
			'updated_at'      => $now,
		);
		if ( $existing ) {
			$wpdb->update( $table, $row, array( 'id' => (int) $existing ) );
		} else {
			$wpdb->insert( $table, $row );
		}
		wp_cache_delete( 'summary_' . $scope_type . '_' . $scope_id, 'jsdwrh' );
	}

	/**
	 * Persist a rail payload.
	 *
	 * @param string $scope_type Scope type.
	 * @param int    $scope_id   Scope ID.
	 * @param string $layout     Layout.
	 * @param array  $payload    Payload.
	 */
	private static function write_rail( $scope_type, $scope_id, $layout, array $payload ) {
		global $wpdb;
		$table      = Schema::table( 'rails' );
		$generation = (int) get_option( 'jsdwrh_generation', 1 );
		$existing   = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE scope_type = %s AND scope_id = %d AND layout = %s",
				$scope_type,
				$scope_id,
				$layout
			)
		);
		$row = array(
			'scope_type' => $scope_type,
			'scope_id'   => $scope_id,
			'layout'     => $layout,
			'generation' => $generation,
			'payload'    => wp_json_encode( $payload ),
			'updated_at' => Clock::utc_now(),
		);
		if ( $existing ) {
			$wpdb->update( $table, $row, array( 'id' => (int) $existing ) );
		} else {
			$wpdb->insert( $table, $row );
		}
		wp_cache_delete( 'rail_' . $scope_type . '_' . $scope_id . '_' . $layout, 'jsdwrh' );
	}

	/**
	 * Increment cache generation.
	 */
	public static function bump_generation() {
		$generation = (int) get_option( 'jsdwrh_generation', 1 );
		update_option( 'jsdwrh_generation', $generation + 1, false );
	}
}
