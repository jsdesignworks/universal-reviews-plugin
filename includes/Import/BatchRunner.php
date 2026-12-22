<?php
/**
 * Import batch runner with dry-run, commit, retry, and rollback.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Import;

use JSDW\ReviewHub\Clock;
use JSDW\ReviewHub\Persistence\Repository;
use JSDW\ReviewHub\Schema;
use JSDW\ReviewHub\Summaries\Builder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Batch runner.
 */
class BatchRunner {

	/**
	 * Create a batch.
	 *
	 * @param string $type    Type.
	 * @param array  $payload Payload.
	 * @param bool   $dry     Dry run.
	 * @return int
	 */
	public static function create( $type, array $payload, $dry = true ) {
		global $wpdb;
		$wpdb->insert(
			Schema::table( 'batches' ),
			array(
				'batch_type' => sanitize_key( $type ),
				'status'     => 'pending',
				'dry_run'    => $dry ? 1 : 0,
				'totals'     => wp_json_encode( $payload ),
				'created_by' => get_current_user_id(),
				'created_at' => Clock::utc_now(),
				'updated_at' => Clock::utc_now(),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Run a batch.
	 *
	 * @param int $batch_id Batch ID.
	 */
	public static function run( $batch_id ) {
		global $wpdb;
		$table = Schema::table( 'batches' );
		$batch = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $batch_id ), ARRAY_A );
		if ( ! $batch ) {
			return;
		}
		$wpdb->update( $table, array( 'status' => 'running', 'updated_at' => Clock::utc_now() ), array( 'id' => $batch_id ) );
		$payload = json_decode( (string) $batch['totals'], true );
		$records = isset( $payload['records'] ) ? $payload['records'] : array();
		$imported = 0;
		$failed   = array();
		$created  = array();

		foreach ( $records as $i => $record ) {
			$estate = ! empty( $record['estate_key'] ) ? Repository::estate_by_any( $record['estate_key'] ) : null;
			if ( ! $estate ) {
				$failed[] = array( 'index' => $i, 'reason' => 'unresolved estate' );
				continue;
			}
			$record['estate_id'] = (int) $estate['id'];
			$record['provider']  = $record['provider'] ?? $batch['batch_type'];
			$record['account_key'] = $record['account_key'] ?? 'archive';
			$record['listing_id'] = $record['listing_id'] ?? $record['estate_key'];
			$record['moderation'] = 'pending';
			$record['publication_eligible'] = 0;
			if ( empty( $batch['dry_run'] ) ) {
				$result    = Ingest::ingest( $record );
				$created[] = array(
					'review_id'     => (int) $result['review_id'],
					'occurrence_id' => (int) $result['occurrence_id'],
					'status'        => $result['status'],
				);
			}
			++$imported;
		}

		$wpdb->update(
			$table,
			array(
				'status'     => empty( $batch['dry_run'] ) ? 'imported' : 'previewed',
				'totals'     => wp_json_encode(
					array_merge(
						(array) $payload,
						array(
							'imported' => $imported,
							'failed'   => $failed,
							'dry_run'  => (int) $batch['dry_run'],
							'created'  => $created,
						)
					)
				),
				'failed_csv' => self::failed_csv( $failed ),
				'updated_at' => Clock::utc_now(),
			),
			array( 'id' => $batch_id )
		);

		if ( empty( $batch['dry_run'] ) ) {
			Builder::rebuild_all();
		}
	}

	/**
	 * Rollback an imported batch by suppressing reviews created in that window is unsafe.
	 * Instead mark the batch rolled back and leave admin edits intact. Occurrences stay.
	 *
	 * @param int $batch_id Batch ID.
	 */
	public static function rollback( $batch_id ) {
		global $wpdb;
		$batch = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'batches' ) . ' WHERE id = %d', (int) $batch_id ), ARRAY_A );
		if ( ! $batch ) {
			return;
		}
		if ( 'csv' === $batch['batch_type'] ) {
			\JSDW\ReviewHub\Import\CsvImport::rollback( (int) $batch_id );
			return;
		}
		$payload = json_decode( (string) $batch['totals'], true );
		$created = isset( $payload['created'] ) ? (array) $payload['created'] : array();
		foreach ( $created as $row ) {
			if ( empty( $row['review_id'] ) || ( isset( $row['status'] ) && 'updated' === $row['status'] ) ) {
				continue;
			}
			$review = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'reviews' ) . ' WHERE id = %d', (int) $row['review_id'] ), ARRAY_A );
			if ( ! $review ) {
				continue;
			}
			if ( in_array( $review['moderation'], array( 'approved', 'rejected', 'opt_out' ), true ) && (int) $review['published'] ) {
				continue;
			}
			Ingest::suppress_review( (int) $row['review_id'] );
			if ( ! empty( $row['occurrence_id'] ) ) {
				$wpdb->update(
					Schema::table( 'occurrences' ),
					array(
						'tombstone'  => 1,
						'updated_at' => Clock::utc_now(),
					),
					array( 'id' => (int) $row['occurrence_id'] )
				);
			}
		}
		$wpdb->update(
			Schema::table( 'batches' ),
			array(
				'status'     => 'rolled_back',
				'updated_at' => Clock::utc_now(),
			),
			array( 'id' => (int) $batch_id )
		);
		Builder::rebuild_all();
	}

	/**
	 * Failed row CSV.
	 *
	 * @param array $failed Failed rows.
	 * @return string
	 */
	private static function failed_csv( array $failed ) {
		$out = "index,reason\n";
		foreach ( $failed as $row ) {
			$out .= (int) $row['index'] . ',' . str_replace( ',', ' ', $row['reason'] ) . "\n";
		}
		return $out;
	}
}
