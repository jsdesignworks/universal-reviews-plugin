<?php
/**
 * Deactivation. Preserves reviewed data.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub;

use JSDW\ReviewHub\Queue\Scheduler;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deactivator.
 */
class Deactivator {

	/**
	 * Deactivate plugin.
	 */
	public static function deactivate() {
		Scheduler::cancel_pending();
	}
}
