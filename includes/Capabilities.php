<?php
/**
 * Dedicated plugin capabilities.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Capability helpers.
 */
class Capabilities {

	const MANAGE   = 'jsdwrh_manage';
	const MODERATE = 'jsdwrh_moderate';
	const SYNC     = 'jsdwrh_sync';
	const IMPORT   = 'jsdwrh_import';

	/**
	 * Grant plugin capabilities to administrators.
	 */
	public static function grant_admin() {
		$role = get_role( 'administrator' );
		if ( ! $role ) {
			return;
		}
		foreach ( self::all() as $cap ) {
			$role->add_cap( $cap );
		}
	}

	/**
	 * All plugin capabilities.
	 *
	 * @return string[]
	 */
	public static function all() {
		return array( self::MANAGE, self::MODERATE, self::SYNC, self::IMPORT );
	}

	/**
	 * Whether the current user can manage the plugin.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( self::MANAGE ) || current_user_can( 'manage_options' );
	}

	/**
	 * Require manage capability or die.
	 */
	public static function require_manage() {
		if ( ! self::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to manage Review Hub.', 'jsdw-review-hub' ), 403 );
		}
	}
}
