<?php
/**
 * Idempotent occurrence upsert and canonical review creation.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Import;

use JSDW\ReviewHub\Clock;
use JSDW\ReviewHub\Dedupe\Engine;
use JSDW\ReviewHub\IDs;
use JSDW\ReviewHub\Schema;
use JSDW\ReviewHub\Score;
use JSDW\ReviewHub\Text;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ingest pipeline.
 */
class Ingest {

	/**
	 * Ingest a normalized review record.
	 *
	 * @param array $record Normalized record.
	 * @return array{status:string,review_id:int,occurrence_id:int}
	 */
	public static function ingest( array $record ) {
		global $wpdb;

		$provider    = sanitize_key( $record['provider'] ?? '' );
		$account     = IDs::str( $record['account_key'] ?? '' );
		$listing_id  = IDs::str( $record['listing_id'] ?? '' );
		$external_id = IDs::str( $record['external_review_id'] ?? '' );
		$estate_id   = (int) ( $record['estate_id'] ?? 0 );
		$unit_id     = (int) ( $record['unit_id'] ?? 0 );

		if ( '' === $external_id ) {
			$external_id = 'imp_' . substr(
				Text::fingerprint(
					array(
						'estate'    => (string) $estate_id,
						'unit'      => (string) $unit_id,
						'source'    => $record['origin_source'] ?? $provider,
						'author'    => $record['display_name'] ?? '',
						'scale'     => (string) ( $record['rating_scale'] ?? 5 ),
						'date'      => (string) ( $record['review_date'] ?? '' ),
						'precision' => (string) ( $record['date_precision'] ?? 'unknown' ),
						'text'      => (string) ( $record['body'] ?? '' ),
					)
				),
				0,
				32
			);
		}

		$occ_table = Schema::table( 'occurrences' );
		$existing  = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$occ_table} WHERE provider = %s AND account_key = %s AND listing_id = %s AND external_review_id = %s",
				$provider,
				$account,
				$listing_id,
				$external_id
			),
			ARRAY_A
		);

		if ( $existing && ! empty( $existing['source_updated_at'] ) && ! empty( $record['source_updated_at'] ) ) {
			if ( $record['source_updated_at'] < $existing['source_updated_at'] ) {
				return array(
					'status'        => 'stale',
					'review_id'     => (int) $existing['review_id'],
					'occurrence_id' => (int) $existing['id'],
				);
			}
		}

		$fingerprint = Text::fingerprint(
			array(
				'estate'    => (string) $estate_id,
				'unit'      => (string) $unit_id,
				'source'    => $record['origin_source'] ?? '',
				'author'    => $record['display_name'] ?? '',
				'scale'     => (string) ( $record['rating_scale'] ?? 5 ),
				'date'      => (string) ( $record['review_date'] ?? '' ),
				'precision' => (string) ( $record['date_precision'] ?? 'unknown' ),
				'text'      => (string) ( $record['body'] ?? '' ),
			)
		);

		$review_id = $existing ? (int) $existing['review_id'] : 0;
		if ( ! $review_id ) {
			$review_id = self::insert_review( $record, $fingerprint );
		} else {
			self::update_review( $review_id, $record, $fingerprint );
		}

		$occ_row = array(
			'review_id'            => $review_id,
			'source_id'            => (int) ( $record['source_id'] ?? 0 ),
			'estate_id'            => $estate_id,
			'unit_id'              => $unit_id,
			'provider'             => $provider,
			'account_key'          => $account,
			'listing_id'           => $listing_id,
			'external_review_id'   => $external_id,
			'origin_review_id'     => IDs::str( $record['origin_review_id'] ?? '' ),
			'transport_id'         => IDs::str( $record['transport_id'] ?? $external_id ),
			'origin_source'        => sanitize_key( $record['origin_source'] ?? 'unknown' ),
			'source_url'           => esc_url_raw( $record['source_url'] ?? '' ),
			'fingerprint'          => $fingerprint,
			'version'              => IDs::str( $record['version'] ?? '' ),
			'source_updated_at'    => $record['source_updated_at'] ?? null,
			'last_seen_run'        => (int) ( $record['run_id'] ?? 0 ),
			'visibility'           => sanitize_key( $record['visibility'] ?? 'unknown' ),
			'publication_eligible' => ! empty( $record['publication_eligible'] ) ? 1 : 0,
			'tombstone'            => ! empty( $record['tombstone'] ) ? 1 : 0,
			'updated_at'           => Clock::utc_now(),
		);

		if ( $existing ) {
			$wpdb->update( $occ_table, $occ_row, array( 'id' => (int) $existing['id'] ) );
			$occ_id = (int) $existing['id'];
			$status = 'updated';
		} else {
			$occ_row['created_at'] = Clock::utc_now();
			$wpdb->insert( $occ_table, $occ_row );
			$occ_id = (int) $wpdb->insert_id;
			$status = 'inserted';
		}

		if ( ! empty( $record['tombstone'] ) || 'hidden' === ( $record['visibility'] ?? '' ) ) {
			self::suppress_review( $review_id );
		}

		Engine::scan( $estate_id );

		return array(
			'status'        => $status,
			'review_id'     => $review_id,
			'occurrence_id' => $occ_id,
		);
	}

	/**
	 * Insert a pending CSV occurrence without updating an existing review.
	 *
	 * @param array $record Record.
	 * @return array{status:string,review_id:int,occurrence_id:int,reason:string}
	 */
	public static function insert_pending( array $record, array $journal = array() ) {
		global $wpdb;

		$provider    = sanitize_key( $record['provider'] ?? '' );
		$account     = IDs::str( $record['account_key'] ?? '' );
		$listing_id  = IDs::str( $record['listing_id'] ?? '' );
		$external_id = IDs::str( $record['external_review_id'] ?? '' );
		if ( '' === $provider || '' === $external_id ) {
			return array( 'status' => 'failed', 'review_id' => 0, 'occurrence_id' => 0, 'reason' => 'missing identity' );
		}

		$occ_table = Schema::table( 'occurrences' );
		$existing  = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$occ_table} WHERE provider = %s AND account_key = %s AND listing_id = %s AND external_review_id = %s",
				$provider,
				$account,
				$listing_id,
				$external_id
			),
			ARRAY_A
		);
		if ( $existing ) {
			$review = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'reviews' ) . ' WHERE id = %d', (int) $existing['review_id'] ), ARRAY_A );
			$same   = $review && Text::normalize_compare( $review['body'] ) === Text::normalize_compare( $record['body'] ?? '' ) && (int) $review['estate_id'] === (int) ( $record['estate_id'] ?? 0 );
			return array(
				'status'        => $same ? 'unchanged' : 'conflict',
				'review_id'     => (int) $existing['review_id'],
				'occurrence_id' => (int) $existing['id'],
				'reason'        => $same ? 'identical occurrence already stored' : 'same identity with different content or destination',
			);
		}

		$record['moderation']            = 'pending';
		$record['publication_eligible']  = 0;
		$fingerprint                     = Text::fingerprint(
			array(
				'estate'    => (string) (int) ( $record['estate_id'] ?? 0 ),
				'unit'      => (string) (int) ( $record['unit_id'] ?? 0 ),
				'source'    => $record['origin_source'] ?? '',
				'author'    => $record['display_name'] ?? '',
				'scale'     => (string) ( $record['rating_scale'] ?? 5 ),
				'date'      => (string) ( $record['review_date'] ?? '' ),
				'precision' => (string) ( $record['date_precision'] ?? 'unknown' ),
				'text'      => (string) ( $record['body'] ?? '' ),
			)
		);

		$wpdb->query( 'START TRANSACTION' );
		$review_id = self::insert_review( $record, $fingerprint );
		if ( $review_id < 1 ) {
			$wpdb->query( 'ROLLBACK' );
			return array( 'status' => 'failed', 'review_id' => 0, 'occurrence_id' => 0, 'reason' => 'review insert failed' );
		}
		$inserted = $wpdb->insert(
			$occ_table,
			array(
				'review_id'            => $review_id,
				'source_id'            => 0,
				'estate_id'            => (int) ( $record['estate_id'] ?? 0 ),
				'unit_id'              => (int) ( $record['unit_id'] ?? 0 ),
				'provider'             => $provider,
				'account_key'          => $account,
				'listing_id'           => $listing_id,
				'external_review_id'   => $external_id,
				'origin_review_id'     => '',
				'transport_id'         => $external_id,
				'origin_source'        => sanitize_key( $record['origin_source'] ?? 'unknown' ),
				'source_url'           => '',
				'fingerprint'          => $fingerprint,
				'version'              => '',
				'source_updated_at'    => null,
				'last_seen_run'        => 0,
				'visibility'           => 'public',
				'publication_eligible' => 0,
				'tombstone'            => 0,
				'created_at'           => Clock::utc_now(),
				'updated_at'           => Clock::utc_now(),
			)
		);
		if ( false === $inserted ) {
			$wpdb->query( 'ROLLBACK' );
			$again = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$occ_table} WHERE provider = %s AND account_key = %s AND listing_id = %s AND external_review_id = %s",
					$provider,
					$account,
					$listing_id,
					$external_id
				),
				ARRAY_A
			);
			if ( $again ) {
				return array(
					'status'        => 'unchanged',
					'review_id'     => (int) $again['review_id'],
					'occurrence_id' => (int) $again['id'],
					'reason'        => 'identity claimed by another write',
				);
			}
			return array( 'status' => 'failed', 'review_id' => 0, 'occurrence_id' => 0, 'reason' => 'occurrence insert failed' );
		}
		$occurrence_id = (int) $wpdb->insert_id;
		if ( $journal ) {
			$review = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT moderation, published, eligible, updated_at FROM ' . Schema::table( 'reviews' ) . ' WHERE id = %d',
					$review_id
				),
				ARRAY_A
			);
			$logged = $wpdb->insert(
				Schema::table( 'csv_journal' ),
				array(
					'batch_id'       => (int) ( $journal['batch_id'] ?? 0 ),
					'row_id'         => (int) ( $journal['row_id'] ?? 0 ),
					'action'         => 'created',
					'review_id'      => $review_id,
					'occurrence_id'  => $occurrence_id,
					'ownership'      => 'batch',
					'after_checksum' => hash( 'sha256', wp_json_encode( $review ) ),
					'actor_id'       => (int) ( $journal['actor_id'] ?? 0 ),
					'created_at'     => Clock::utc_now(),
				)
			);
			if ( false === $logged ) {
				$wpdb->query( 'ROLLBACK' );
				return array( 'status' => 'failed', 'review_id' => 0, 'occurrence_id' => 0, 'reason' => 'journal insert failed' );
			}
		}
		$wpdb->query( 'COMMIT' );
		return array(
			'status'        => 'created',
			'review_id'     => $review_id,
			'occurrence_id' => $occurrence_id,
			'reason'        => '',
		);
	}

	/**
	 * Insert canonical review.
	 *
	 * @param array  $record      Record.
	 * @param string $fingerprint Fingerprint.
	 * @return int
	 */
	private static function insert_review( array $record, $fingerprint ) {
		global $wpdb;
		$rating = isset( $record['rating'] ) && '' !== $record['rating'] ? (float) $record['rating'] : null;
		$scale  = isset( $record['rating_scale'] ) ? (float) $record['rating_scale'] : 5.0;
		$norm   = Score::to_five( $rating, $scale );
		$mod    = sanitize_key( $record['moderation'] ?? 'pending' );
		$pub    = ( 'approved' === $mod && ! empty( $record['publication_eligible'] ) ) ? 1 : 0;

		$wpdb->insert(
			Schema::table( 'reviews' ),
			array(
				'estate_id'         => (int) ( $record['estate_id'] ?? 0 ),
				'unit_id'           => (int) ( $record['unit_id'] ?? 0 ),
				'review_date'       => $record['review_date'] ?? null,
				'date_precision'    => sanitize_key( $record['date_precision'] ?? 'unknown' ),
				'rating'            => $rating,
				'rating_scale'      => $scale,
				'stars_normalized'  => $norm,
				'display_name'      => sanitize_text_field( $record['display_name'] ?? '' ),
				'title'             => Text::plain( $record['title'] ?? '' ),
				'body'              => Text::plain( $record['body'] ?? '' ),
				'locale'            => sanitize_text_field( $record['locale'] ?? '' ),
				'reply_body'        => '',
				'moderation'        => $mod,
				'published'         => $pub,
				'experience_type'   => sanitize_key( $record['experience_type'] ?? 'overnight' ),
				'occasion'          => sanitize_text_field( $record['occasion'] ?? '' ),
				'tags'              => sanitize_text_field( $record['tags'] ?? '' ),
				'origin_source'     => sanitize_key( $record['origin_source'] ?? 'unknown' ),
				'fingerprint'       => $fingerprint,
				'eligible'          => $pub,
				'expires_at'        => $record['expires_at'] ?? null,
				'created_at'        => Clock::utc_now(),
				'updated_at'        => Clock::utc_now(),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Update canonical review from a source edit. Preserve moderation.
	 *
	 * @param int    $review_id   Review ID.
	 * @param array  $record      Record.
	 * @param string $fingerprint Fingerprint.
	 */
	private static function update_review( $review_id, array $record, $fingerprint ) {
		global $wpdb;
		$table = Schema::table( 'reviews' );
		$cur   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $review_id ), ARRAY_A );
		if ( ! $cur ) {
			return;
		}
		if ( in_array( $cur['moderation'], array( 'rejected', 'opt_out' ), true ) ) {
			return;
		}
		$rating = isset( $record['rating'] ) && '' !== $record['rating'] ? (float) $record['rating'] : null;
		$scale  = isset( $record['rating_scale'] ) ? (float) $record['rating_scale'] : 5.0;
		$wpdb->update(
			$table,
			array(
				'review_date'      => $record['review_date'] ?? $cur['review_date'],
				'date_precision'   => sanitize_key( $record['date_precision'] ?? $cur['date_precision'] ),
				'rating'           => $rating,
				'rating_scale'     => $scale,
				'stars_normalized' => Score::to_five( $rating, $scale ),
				'display_name'     => sanitize_text_field( $record['display_name'] ?? $cur['display_name'] ),
				'title'            => Text::plain( $record['title'] ?? $cur['title'] ),
				'body'             => Text::plain( $record['body'] ?? $cur['body'] ),
				'origin_source'    => sanitize_key( $record['origin_source'] ?? $cur['origin_source'] ),
				'fingerprint'      => $fingerprint,
				'updated_at'       => Clock::utc_now(),
			),
			array( 'id' => $review_id )
		);
	}

	/**
	 * Immediately suppress a review.
	 *
	 * @param int $review_id Review ID.
	 */
	public static function suppress_review( $review_id ) {
		global $wpdb;
		$wpdb->update(
			Schema::table( 'reviews' ),
			array(
				'published'  => 0,
				'eligible'   => 0,
				'updated_at' => Clock::utc_now(),
			),
			array( 'id' => (int) $review_id )
		);
	}
}
