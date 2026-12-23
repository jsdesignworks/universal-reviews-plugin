<?php
/**
 * Plugin bootstrap.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub;

use JSDW\ReviewHub\Admin\Menu;
use JSDW\ReviewHub\CLI\Commands;
use JSDW\ReviewHub\Frontend\Assets;
use JSDW\ReviewHub\Frontend\Shortcodes;
use JSDW\ReviewHub\Privacy\Privacy;
use JSDW\ReviewHub\Queue\Scheduler;
use JSDW\ReviewHub\REST\PublicApi;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin singleton.
 */
class Plugin {

	/**
	 * Instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Singleton.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Boot hooks.
	 */
	public function boot() {
		load_plugin_textdomain( 'jsdw-review-hub', false, dirname( JSDWRH_BASENAME ) . '/languages' );
		Schema::maybe_upgrade();
		Settings::maybe_migrate();
		Capabilities::grant_admin();
		$this->detect_clone();

		Scheduler::hooks();
		add_action( 'init', array( Scheduler::class, 'schedule_defaults' ), 30 );
		add_action( 'rest_api_init', array( PublicApi::class, 'register' ) );
		add_action( 'init', array( Shortcodes::class, 'register' ) );
		Assets::hooks();
		Privacy::hooks();
		Commands::register();

		if ( is_admin() ) {
			Menu::hooks();
		}

		add_action( 'wp_enqueue_scripts', array( Assets::class, 'maybe_enqueue' ), 5 );
	}

	/**
	 * Block sync after a site clone until an admin clears the flag.
	 */
	private function detect_clone() {
		$fp  = md5( home_url() . '|' . ABSPATH );
		$old = get_option( 'jsdwrh_clone_fingerprint', '' );
		if ( $old && $old !== $fp ) {
			Settings::update( array( 'clone_block_sync' => 1 ) );
		}
		if ( ! $old ) {
			update_option( 'jsdwrh_clone_fingerprint', $fp, false );
		}
	}
}
