<?php
/**
 * Plugin Name:       JSDW Review Hub
 * Plugin URI:        https://jsdesignworks.com
 * Description:       Reusable guest review hub for vacation rental sites. Optional Epic Rentals profile. Read-only source adapters, mapping wizard, and scoped review displays.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            JS Design Works, LLC
 * Author URI:        https://jsdesignworks.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       jsdw-review-hub
 * Domain Path:       /languages
 *
 * @package JSDW_ReviewHub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'JSDWRH_LOADED' ) ) {
	return;
}

define( 'JSDWRH_LOADED', true );
define( 'JSDWRH_VERSION', '1.0.0' );
define( 'JSDWRH_DB_VERSION', '1.0.1' );
define( 'JSDWRH_FILE', __FILE__ );
define( 'JSDWRH_PATH', plugin_dir_path( __FILE__ ) );
define( 'JSDWRH_URL', plugin_dir_url( __FILE__ ) );
define( 'JSDWRH_BASENAME', plugin_basename( __FILE__ ) );
define( 'JSDWRH_SLUG', 'jsdw-review-hub' );

require_once JSDWRH_PATH . 'includes/Autoload.php';
\JSDW\ReviewHub\Autoload::register();

$jsdwrh_as = JSDWRH_PATH . 'vendor/action-scheduler/action-scheduler.php';
if ( file_exists( $jsdwrh_as ) ) {
	require_once $jsdwrh_as;
}

register_activation_hook( __FILE__, array( '\JSDW\ReviewHub\Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\JSDW\ReviewHub\Deactivator', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		\JSDW\ReviewHub\Plugin::instance()->boot();
	},
	20
);
