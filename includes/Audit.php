<?php
/**
 * Audit log writer. Stores metadata only.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Audit helper.
 */
class Audit {

	/**
	 * Record an event.
	 *
	 * @param string $action      Action key.
	 * @param string $object_type Object type.
	 * @param int    $object_id   Object ID.
	 * @param array  $meta        Non-secret metadata.
	 */
	public static function log( $action, $object_type = '', $object_id = 0, array $meta = array() ) {
		global $wpdb;
		$safe = self::redact( $meta );
		$wpdb->insert(
			Schema::table( 'audit' ),
			array(
				'actor_id'    => get_current_user_id(),
				'action'      => sanitize_key( $action ),
				'object_type' => sanitize_key( $object_type ),
				'object_id'   => (int) $object_id,
				'meta'        => wp_json_encode( $safe ),
				'created_at'  => Clock::utc_now(),
			),
			array( '%d', '%s', '%s', '%d', '%s', '%s' )
		);
	}

	/**
	 * Strip secrets from metadata.
	 *
	 * @param array $meta Meta.
	 * @return array
	 */
	public static function redact( array $meta ) {
		$blocked = array( 'token', 'password', 'secret', 'authorization', 'api_key', 'access_token', 'refresh_token', 'guest_email', 'email' );
		$out     = array();
		foreach ( $meta as $key => $value ) {
			$lk = strtolower( (string) $key );
			foreach ( $blocked as $needle ) {
				if ( false !== strpos( $lk, $needle ) ) {
					$out[ $key ] = '[redacted]';
					continue 2;
				}
			}
			if ( is_array( $value ) ) {
				$out[ $key ] = self::redact( $value );
			} else {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}
}
