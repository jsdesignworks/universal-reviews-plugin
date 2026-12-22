<?php
/**
 * WP-CLI commands.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\CLI;

use JSDW\ReviewHub\Import\BatchRunner;
use JSDW\ReviewHub\Import\OalrParser;
use JSDW\ReviewHub\Mapping\Wizard;
use JSDW\ReviewHub\Providers\Registry;
use JSDW\ReviewHub\Queue\Scheduler;
use JSDW\ReviewHub\Summaries\Builder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CLI command group.
 */
class Commands {

	/**
	 * Register commands.
	 */
	public static function register() {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
			return;
		}
		\WP_CLI::add_command( 'jsdwrh', __CLASS__ );
	}

	/**
	 * Show source and mapping status.
	 *
	 * ## EXAMPLES
	 *
	 *     wp jsdwrh status
	 *
	 * @when after_wp_load
	 */
	public function status() {
		foreach ( Registry::catalog() as $slug => $meta ) {
			$status = Registry::status_for( $slug );
			\WP_CLI::log( $slug . ': ' . $status['label'] . ' - ' . $status['message'] );
		}
	}

	/**
	 * Preview mappings from properties discovered on this site.
	 *
	 * @when after_wp_load
	 */
	public function preview_discovered() {
		$preview = Wizard::preview_discovered_properties();
		\WP_CLI::success( 'Created ' . count( $preview['estates'] ) . ' preview mappings. Mappings remain unconfirmed.' );
	}

	/**
	 * Enqueue a scoped sync.
	 *
	 * ## OPTIONS
	 *
	 * [--provider=<provider>]
	 * : Provider slug.
	 *
	 * [--dry-run]
	 * : Report without fetching.
	 *
	 * @param array $args Args.
	 * @param array $assoc Assoc.
	 */
	public function sync( $args, $assoc ) {
		$provider = isset( $assoc['provider'] ) ? $assoc['provider'] : 'ownerrez';
		if ( ! empty( $assoc['dry-run'] ) ) {
			$status = Registry::status_for( $provider );
			\WP_CLI::log( 'Dry run: ' . $status['message'] );
			return;
		}
		$hook = 'jsdwrh_sync_other';
		if ( 'ownerrez' === $provider ) {
			$hook = 'jsdwrh_sync_ownerrez';
		} elseif ( 'guesty' === $provider ) {
			$hook = 'jsdwrh_sync_guesty';
		} elseif ( 'google' === $provider ) {
			$hook = 'jsdwrh_sync_google';
		}
		Scheduler::enqueue( $hook );
		\WP_CLI::success( 'Sync enqueued.' );
	}

	/**
	 * Rebuild summaries and rails.
	 *
	 * @when after_wp_load
	 */
	public function rebuild() {
		Builder::rebuild_all();
		\WP_CLI::success( 'Summaries rebuilt.' );
	}

	/**
	 * Parse an HTML archive snapshot without importing.
	 *
	 * ## OPTIONS
	 *
	 * --file=<file>
	 * : HTML snapshot path.
	 *
	 * @param array $args Args.
	 * @param array $assoc Assoc.
	 */
	public function html_preview( $args, $assoc ) {
		$html = file_get_contents( $assoc['file'] );
		$parsed = OalrParser::parse( $html );
		\WP_CLI::log( wp_json_encode( array( 'total' => $parsed['total'], 'counts' => $parsed['counts'], 'rejected' => count( $parsed['rejected'] ) ) ) );
	}

	/**
	 * Seed isolated fixture reviews. Disposable development sites only.
	 *
	 * @when after_wp_load
	 */
	public function seed() {
		if ( ! defined( 'JSDWRH_ALLOW_SEED' ) || ! JSDWRH_ALLOW_SEED ) {
			\WP_CLI::error( 'Seeding is restricted to disposable development sites with JSDWRH_ALLOW_SEED.' );
		}
		if ( 'production' === wp_get_environment_type() ) {
			\WP_CLI::error( 'Seeding is blocked in production.' );
		}
		require_once JSDWRH_PATH . 'tests/fixtures/seed-dev.php';
		jsdwrh_seed_dev_fixtures();
		\WP_CLI::success( 'Development fixtures seeded. Do not use this data on a public site.' );
	}

	/**
	 * Roll back an import batch.
	 *
	 * ## OPTIONS
	 *
	 * --batch=<id>
	 * : Batch ID.
	 *
	 * @param array $args Args.
	 * @param array $assoc Assoc.
	 */
	public function rollback( $args, $assoc ) {
		BatchRunner::rollback( (int) $assoc['batch'] );
		\WP_CLI::success( 'Batch rollback finished. CSV batches remove only unchanged reviews created by that batch.' );
	}

	/**
	 * Preview a CSV or JSON review file without writing canonical reviews.
	 *
	 * ## OPTIONS
	 *
	 * --file=<file>
	 * : CSV or JSON path.
	 *
	 * [--provider=<provider>]
	 * : Source slug.
	 *
	 * [--account=<account>]
	 * : Account namespace.
	 *
	 * @param array $args Args.
	 * @param array $assoc Assoc.
	 */
	public function csv_preview( $args, $assoc ) {
		$result = \JSDW\ReviewHub\Import\CsvImport::create_preview_from_path(
			$assoc['file'],
			array(
				'provider' => isset( $assoc['provider'] ) ? $assoc['provider'] : '',
				'account'  => isset( $assoc['account'] ) ? $assoc['account'] : '',
			)
		);
		if ( empty( $result['ok'] ) ) {
			\WP_CLI::error( $result['message'] );
		}
		$preview = \JSDW\ReviewHub\Import\CsvImport::preview( (int) $result['preview_id'] );
		\WP_CLI::log( wp_json_encode( array( 'preview_id' => (int) $result['preview_id'], 'digest' => $preview['file_digest'], 'totals' => json_decode( (string) $preview['totals'], true ) ) ) );
	}

	/**
	 * Import validated rows from a confirmed CSV preview.
	 *
	 * ## OPTIONS
	 *
	 * --preview=<id>
	 * : Preview ID.
	 *
	 * [--ack-held]
	 * : Acknowledge held rows.
	 *
	 * @param array $args Args.
	 * @param array $assoc Assoc.
	 */
	public function csv_import( $args, $assoc ) {
		$result = \JSDW\ReviewHub\Import\CsvImport::confirm( (int) $assoc['preview'], ! empty( $assoc['ack-held'] ) );
		if ( empty( $result['batch_id'] ) ) {
			\WP_CLI::error( $result['message'] );
		}
		$batch_id = (int) $result['batch_id'];
		do {
			$chunk = \JSDW\ReviewHub\Import\CsvImport::process_chunk( $batch_id );
		} while ( empty( $chunk['done'] ) && ! empty( $chunk['ok'] ) );
		\WP_CLI::success( 'CSV batch ' . $batch_id . ' finished chunk processing.' );
	}

	/**
	 * Preview rollback impact for a CSV batch.
	 *
	 * ## OPTIONS
	 *
	 * --batch=<id>
	 * : Batch ID.
	 *
	 * @param array $args Args.
	 * @param array $assoc Assoc.
	 */
	public function csv_rollback_preview( $args, $assoc ) {
		\WP_CLI::log( wp_json_encode( \JSDW\ReviewHub\Import\CsvImport::rollback_preview( (int) $assoc['batch'] ) ) );
	}
}
