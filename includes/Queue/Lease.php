<?php
/**
 * Atomic expiring leases.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Queue;

use JSDW\ReviewHub\Clock;
use JSDW\ReviewHub\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lease helper.
 */
class Lease {

	/**
	 * Acquire a lease.
	 *
	 * @param string $key     Lease key.
	 * @param int    $ttl     Seconds.
	 * @return string Owner token or empty.
	 */
	public static function acquire( $key, $ttl = 300 ) {
		global $wpdb;
		$table = Schema::table( 'leases' );
		$now   = Clock::utc_now();
		$token = wp_generate_password( 20, false, false );

		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE expires_at < %s", $now ) );

		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$table} (lease_key, owner_token, expires_at, heartbeat_at) VALUES (%s, %s, %s, %s)",
				$key,
				$token,
				gmdate( 'Y-m-d H:i:s', time() + (int) $ttl ),
				$now
			)
		);

		return $inserted ? $token : '';
	}

	/**
	 * Heartbeat.
	 *
	 * @param string $key   Key.
	 * @param string $token Token.
	 * @param int    $ttl   TTL.
	 * @return bool
	 */
	public static function heartbeat( $key, $token, $ttl = 300 ) {
		global $wpdb;
		$table = Schema::table( 'leases' );
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET heartbeat_at = %s, expires_at = %s WHERE lease_key = %s AND owner_token = %s",
				Clock::utc_now(),
				gmdate( 'Y-m-d H:i:s', time() + (int) $ttl ),
				$key,
				$token
			)
		);
		return (bool) $updated;
	}

	/**
	 * Release a lease.
	 *
	 * @param string $key   Key.
	 * @param string $token Token.
	 */
	public static function release( $key, $token ) {
		global $wpdb;
		$wpdb->delete(
			Schema::table( 'leases' ),
			array(
				'lease_key'   => $key,
				'owner_token' => $token,
			),
			array( '%s', '%s' )
		);
	}
}
