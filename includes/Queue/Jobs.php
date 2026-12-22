<?php
/**
 * Background jobs. Failed providers do not empty valid reviews.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Queue;

use JSDW\ReviewHub\Clock;
use JSDW\ReviewHub\Dedupe\Engine;
use JSDW\ReviewHub\Import\Ingest;
use JSDW\ReviewHub\Persistence\Repository;
use JSDW\ReviewHub\Providers\GoogleBusiness;
use JSDW\ReviewHub\Providers\Guesty;
use JSDW\ReviewHub\Providers\OwnerRez;
use JSDW\ReviewHub\Schema;
use JSDW\ReviewHub\Settings;
use JSDW\ReviewHub\Summaries\Builder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Job handlers.
 */
class Jobs {

	/**
	 * OwnerRez sync. Requires confirmed mappings and credentials.
	 *
	 * @param array $args Args.
	 */
	public static function sync_ownerrez( $args = array() ) {
		if ( Settings::get( 'clone_block_sync' ) ) {
			return;
		}
		$token = Lease::acquire( 'ownerrez_sync', 300 );
		if ( ! $token ) {
			return;
		}

		$run_id = self::start_run( 'ownerrez', 'incremental' );
		try {
			$provider = new OwnerRez();
			$status   = $provider->status();
			if ( in_array( $status['state'], array( 'needs_credentials', 'needs_mapping' ), true ) ) {
				self::finish_run( $run_id, 'blocked', $status['message'] );
				return;
			}
			$test = $provider->test_connection();
			if ( empty( $test['ok'] ) ) {
				self::finish_run( $run_id, 'failed', $test['message'] );
				return;
			}

			$confirmed = array();
			foreach ( Repository::estates( true ) as $estate ) {
				if ( in_array( $estate['mapping_status'], array( 'confirmed', 'active' ), true ) && $estate['ownerrez_property_id'] ) {
					$confirmed[] = $estate['ownerrez_property_id'];
				}
			}
			if ( ! $confirmed ) {
				self::finish_run( $run_id, 'blocked', 'No confirmed OwnerRez property mappings.' );
				return;
			}

			$page = $provider->fetch_all( array( 'property_ids' => $confirmed ) );
			if ( empty( $page['ok'] ) ) {
				self::finish_run( $run_id, 'failed', $page['message'] );
				return;
			}

			$processed = 0;
			foreach ( $page['items'] as $item ) {
				$estate = self::estate_for_ownerrez( $item['listing_id'] );
				if ( ! $estate ) {
					continue;
				}
				$item['estate_id'] = (int) $estate['id'];
				$item['run_id']    = $run_id;
				Ingest::ingest( $item );
				++$processed;
			}
			self::finish_run( $run_id, 'successful', '', $processed );
			Scheduler::enqueue( 'jsdwrh_dedupe' );
		} finally {
			Lease::release( 'ownerrez_sync', $token );
		}
	}

	/**
	 * Guesty sync. Requires confirmed mappings and credentials.
	 *
	 * @param array $args Args.
	 */
	public static function sync_guesty( $args = array() ) {
		if ( Settings::get( 'clone_block_sync' ) ) {
			return;
		}
		$token = Lease::acquire( 'guesty_sync', 300 );
		if ( ! $token ) {
			return;
		}

		$run_id = self::start_run( 'guesty', 'incremental' );
		try {
			$provider = new Guesty();
			$status   = $provider->status();
			if ( in_array( $status['state'], array( 'needs_credentials', 'needs_mapping', 'failed' ), true ) ) {
				self::finish_run( $run_id, 'blocked', $status['message'] );
				return;
			}
			$test = $provider->test_connection();
			if ( empty( $test['ok'] ) ) {
				self::finish_run( $run_id, 'failed', $test['message'] );
				return;
			}

			$allow = array_values( array_filter( array_map( 'strval', (array) Settings::get( 'guesty_allowlist', array() ) ) ) );
			if ( ! $allow ) {
				self::finish_run( $run_id, 'blocked', 'No confirmed Guesty listing mappings.' );
				return;
			}

			$processed = 0;
			foreach ( $allow as $listing_id ) {
				$skip = 0;
				do {
					$page = $provider->fetch_page( array( 'listing_id' => $listing_id, 'skip' => $skip ) );
					if ( empty( $page['ok'] ) ) {
						self::finish_run( $run_id, 'failed', $page['message'], $processed );
						return;
					}
					foreach ( $page['items'] as $item ) {
						$estate = self::estate_for_listing( 'guesty', $item['listing_id'] );
						if ( ! $estate ) {
							continue;
						}
						$item['estate_id'] = (int) $estate['id'];
						$item['run_id']    = $run_id;
						Ingest::ingest( $item );
						++$processed;
					}
					$skip += 100;
				} while ( ! empty( $page['more'] ) && $skip < 5000 );
			}
			self::finish_run( $run_id, 'successful', '', $processed );
			Scheduler::enqueue( 'jsdwrh_dedupe' );
		} finally {
			Lease::release( 'guesty_sync', $token );
		}
	}

	/**
	 * Google sync remains blocked without verified rights.
	 *
	 * @param array $args Args.
	 */
	public static function sync_google( $args = array() ) {
		$provider = new GoogleBusiness();
		$status   = $provider->status();
		$run_id   = self::start_run( 'google', 'incremental' );
		self::finish_run( $run_id, 'blocked', $status['message'] );
	}

	/**
	 * Other providers: skip disabled sources.
	 *
	 * @param array $args Args.
	 */
	public static function sync_other( $args = array() ) {
		Scheduler::enqueue( 'jsdwrh_dedupe' );
	}

	/**
	 * Dedupe then rebuild.
	 */
	public static function dedupe() {
		Engine::scan( 0 );
		Scheduler::enqueue( 'jsdwrh_rebuild_summaries' );
	}

	/**
	 * Rebuild snapshots.
	 */
	public static function rebuild_summaries() {
		Builder::rebuild_all();
	}

	/**
	 * Daily health and expiry.
	 */
	public static function health() {
		global $wpdb;
		$table = Schema::table( 'reviews' );
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET published = 0, eligible = 0 WHERE expires_at IS NOT NULL AND expires_at <= %s", Clock::utc_now() ) );
		Builder::rebuild_all();
		\JSDW\ReviewHub\Import\CsvImport::cleanup();
	}

	/**
	 * Monthly reconciliation placeholder that does not delete on empty responses.
	 */
	public static function reconcile() {
		Scheduler::enqueue( 'jsdwrh_sync_ownerrez' );
	}

	/**
	 * Import batch worker.
	 *
	 * @param array $args Args.
	 */
	public static function import_batch( $args = array() ) {
		$batch_id = isset( $args['batch_id'] ) ? (int) $args['batch_id'] : 0;
		if ( ! $batch_id ) {
			return;
		}
		global $wpdb;
		$batch = $wpdb->get_row( $wpdb->prepare( 'SELECT batch_type FROM ' . Schema::table( 'batches' ) . ' WHERE id = %d', $batch_id ), ARRAY_A );
		if ( $batch && 'csv' === $batch['batch_type'] ) {
			self::csv_import( array( 'batch_id' => $batch_id ) );
			return;
		}
		\JSDW\ReviewHub\Import\BatchRunner::run( $batch_id );
	}

	/**
	 * CSV import chunk worker.
	 *
	 * @param array|int $args Args or batch ID.
	 */
	public static function csv_import( $args = array() ) {
		$batch_id = is_array( $args ) ? (int) ( $args['batch_id'] ?? 0 ) : (int) $args;
		if ( $batch_id < 1 ) {
			return;
		}
		\JSDW\ReviewHub\Import\CsvImport::process_chunk( $batch_id );
	}

	/**
	 * Fallback when Action Scheduler is unavailable.
	 *
	 * @param string $hook Hook.
	 * @param array  $args Args.
	 */
	public static function dispatch_fallback( $hook, array $args ) {
		if ( ! wp_next_scheduled( $hook, $args ) ) {
			wp_schedule_single_event( time() + 5, $hook, $args );
		}
	}

	/**
	 * Start a sync run row.
	 *
	 * @param string $provider Provider.
	 * @param string $mode     Mode.
	 * @return int
	 */
	public static function start_run( $provider, $mode ) {
		global $wpdb;
		$wpdb->insert(
			Schema::table( 'sync_runs' ),
			array(
				'provider'      => $provider,
				'mode'          => $mode,
				'status'        => 'running',
				'watermark_utc' => Clock::utc_now(),
				'started_at'    => Clock::utc_now(),
				'created_at'    => Clock::utc_now(),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Finish a run.
	 *
	 * @param int    $run_id    Run ID.
	 * @param string $status    Status.
	 * @param string $error     Error.
	 * @param int    $processed Count.
	 */
	public static function finish_run( $run_id, $status, $error = '', $processed = 0 ) {
		global $wpdb;
		$wpdb->update(
			Schema::table( 'sync_runs' ),
			array(
				'status'      => $status,
				'errors'      => $error,
				'processed'   => (int) $processed,
				'finished_at' => Clock::utc_now(),
			),
			array( 'id' => (int) $run_id )
		);
	}

	/**
	 * Find estate by OwnerRez ID.
	 *
	 * @param string $property_id Property ID.
	 * @return array|null
	 */
	private static function estate_for_ownerrez( $property_id ) {
		foreach ( Repository::estates( true ) as $estate ) {
			if ( (string) $estate['ownerrez_property_id'] === (string) $property_id ) {
				return $estate;
			}
		}
		return null;
	}

	/**
	 * Find a confirmed estate mapped to a provider listing.
	 *
	 * @param string $provider   Provider.
	 * @param string $listing_id Listing ID.
	 * @return array|null
	 */
	private static function estate_for_listing( $provider, $listing_id ) {
		global $wpdb;
		$estate_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT estate_id FROM ' . Schema::table( 'listings' ) . ' WHERE provider = %s AND listing_id = %s AND estate_id > 0 ORDER BY id ASC LIMIT 1',
				$provider,
				(string) $listing_id
			)
		);
		if ( ! $estate_id ) {
			return null;
		}
		foreach ( Repository::estates( true ) as $estate ) {
			if ( (int) $estate['id'] === $estate_id && in_array( $estate['mapping_status'], array( 'confirmed', 'active' ), true ) ) {
				return $estate;
			}
		}
		return null;
	}
}
