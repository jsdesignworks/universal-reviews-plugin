<?php
/**
 * Text normalization and excerpt helpers.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Text utilities. Comparison may normalize, display keeps original text.
 */
class Text {

	/**
	 * Normalize text for fingerprint comparison only.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	public static function normalize_compare( $text ) {
		$text = wp_strip_all_tags( (string) $text );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( class_exists( 'Normalizer' ) ) {
			$normalized = \Normalizer::normalize( $text, \Normalizer::FORM_C );
			if ( is_string( $normalized ) ) {
				$text = $normalized;
			}
		}
		$text = preg_replace( '/\s+/u', ' ', $text );
		return strtolower( trim( (string) $text ) );
	}

	/**
	 * Plain body for storage and display. No rewritten copy.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	public static function plain( $text ) {
		$text = wp_strip_all_tags( (string) $text );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( $text );
	}

	/**
	 * Short excerpt without rewriting meaning.
	 *
	 * @param string $text  Body.
	 * @param int    $limit Character limit.
	 * @return string
	 */
	public static function excerpt( $text, $limit = 142 ) {
		$text = self::plain( $text );
		if ( function_exists( 'mb_strlen' ) ) {
			if ( mb_strlen( $text ) <= $limit ) {
				return $text;
			}
			$cut = mb_substr( $text, 0, $limit );
			$cut = preg_replace( '/\s+\S*$/u', '', $cut );
			return rtrim( (string) $cut ) . '...';
		}
		if ( strlen( $text ) <= $limit ) {
			return $text;
		}
		$cut = substr( $text, 0, $limit );
		$cut = preg_replace( '/\s+\S*$/', '', $cut );
		return rtrim( (string) $cut ) . '...';
	}

	/**
	 * Initials from a display name.
	 *
	 * @param string $name Display name.
	 * @return string
	 */
	public static function initials( $name ) {
		$name  = trim( (string) $name );
		$parts = preg_split( '/\s+/', $name );
		$out   = '';
		foreach ( (array) $parts as $part ) {
			if ( '' === $part ) {
				continue;
			}
			$out .= strtoupper( substr( $part, 0, 1 ) );
			if ( strlen( $out ) >= 2 ) {
				break;
			}
		}
		return $out ? $out : '?';
	}

	/**
	 * Month and year label. Empty when date missing.
	 *
	 * @param string|null $date        Date.
	 * @param string      $precision   Precision.
	 * @return string
	 */
	public static function month_year( $date, $precision = 'day' ) {
		if ( ! $date || 'unknown' === $precision ) {
			return '';
		}
		$ts = strtotime( $date . ' 00:00:00 UTC' );
		if ( ! $ts ) {
			return '';
		}
		if ( 'year' === $precision ) {
			return gmdate( 'Y', $ts );
		}
		return gmdate( 'M Y', $ts );
	}

	/**
	 * Permitted fingerprint.
	 *
	 * @param array $parts Fingerprint parts.
	 * @return string
	 */
	public static function fingerprint( array $parts ) {
		$normalized = array(
			'estate' => self::normalize_compare( $parts['estate'] ?? '' ),
			'unit'   => self::normalize_compare( $parts['unit'] ?? '' ),
			'source' => self::normalize_compare( $parts['source'] ?? '' ),
			'author' => self::normalize_compare( $parts['author'] ?? '' ),
			'scale'  => (string) ( $parts['scale'] ?? '5' ),
			'date'   => (string) ( $parts['date'] ?? '' ),
			'prec'   => (string) ( $parts['precision'] ?? '' ),
			'text'   => self::normalize_compare( $parts['text'] ?? '' ),
		);
		return hash( 'sha256', wp_json_encode( $normalized ) );
	}

	/**
	 * Reject spreadsheet formula injection.
	 *
	 * @param string $value Cell.
	 * @return bool
	 */
	public static function is_formula( $value ) {
		$value = ltrim( (string) $value );
		return '' !== $value && in_array( $value[0], array( '=', '+', '-', '@' ), true );
	}
}
