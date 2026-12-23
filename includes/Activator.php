<?php
/**
 * Activation.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub;

use JSDW\ReviewHub\Queue\Scheduler;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Activator.
 */
class Activator {

	/**
	 * Activate plugin.
	 */
	public static function activate() {
		Schema::install();
		Settings::maybe_seed();
		Settings::maybe_migrate();
		Capabilities::grant_admin();
		update_option( 'jsdwrh_clone_fingerprint', md5( home_url() . '|' . ABSPATH ), false );
		set_transient( 'jsdwrh_activation_redirect', 1, 60 );
		if ( Scheduler::ready() ) {
			Scheduler::schedule_defaults();
		}
	}
}
