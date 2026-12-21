<?php
/**
 * PSR-4 style autoloader for the plugin namespace.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maps class names to includes/ paths.
 */
class Autoload {

	/**
	 * Register the autoloader.
	 */
	public static function register() {
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	/**
	 * Load a namespaced class.
	 *
	 * @param string $class Class name.
	 */
	public static function load( $class ) {
		$prefix = 'JSDW\\ReviewHub\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}

		$relative = substr( $class, strlen( $prefix ) );
		$relative = str_replace( '\\', '/', $relative );
		$path     = JSDWRH_PATH . 'includes/' . $relative . '.php';

		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
}
