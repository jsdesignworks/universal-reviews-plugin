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
		\WP_CLI::success( 'Batch marked rolled back. Previous occurrences and admin edits are preserved.' );
	}
}
