<?php
/**
 * Identifier helpers. External IDs stay strings end to end.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * String-safe identifier utilities.
 */
class IDs {

	/**
	 * Normalize an identifier to a trimmed string without numeric coercion.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function str( $value ) {
		if ( null === $value ) {
			return '';
		}
		if ( is_bool( $value ) ) {
			return $value ? '1' : '0';
		}
		if ( is_int( $value ) ) {
			return (string) $value;
		}
		if ( is_float( $value ) ) {
			// Avoid scientific notation for large IDs that arrived as floats.
			return rtrim( rtrim( sprintf( '%.0f', $value ), '0' ), '.' );
		}
		return trim( (string) $value );
	}

	/**
	 * True when the value is a non-empty digit string, including 19-digit Airbnb IDs.
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	public static function is_digit_id( $value ) {
		$id = self::str( $value );
		return '' !== $id && (bool) preg_match( '/^[0-9]+$/', $id );
	}

	/**
	 * Round-trip a 19-digit ID through JSON without losing precision.
	 *
	 * @param string $id Identifier.
	 * @return string
	 */
	public static function json_round_trip( $id ) {
		$encoded = wp_json_encode( array( 'id' => self::str( $id ) ) );
		$decoded = json_decode( (string) $encoded, true );
		return isset( $decoded['id'] ) ? self::str( $decoded['id'] ) : '';
	}

	/**
	 * Strip an ORP prefix while keeping the numeric string.
	 *
	 * @param mixed $value Raw OwnerRez property ID.
	 * @return string
	 */
	public static function ownerrez_numeric( $value ) {
		$id = self::str( $value );
		if ( preg_match( '/^ORP([0-9]+)$/i', $id, $m ) ) {
			return $m[1];
		}
		return $id;
	}
}
