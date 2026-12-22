<?php
/**
 * Parser for an authorized HTML review archive snapshot.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Import;

use JSDW\ReviewHub\Text;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inert HTML parser. Does not fetch remote URLs.
 */
class OalrParser {

	/**
	 * Property codes are taken from the uploaded snapshot. No client map is bundled.
	 *
	 * @return array
	 */
	public static function code_map() {
		return array();
	}

	/**
	 * Parse HTML snapshot.
	 *
	 * @param string $html HTML.
	 * @return array
	 */
	public static function parse( $html ) {
		$records  = array();
		$rejected = array();
		$seen     = array();

		$parts   = preg_split( '/(?=<div class="rev")/', (string) $html );
		$matches = array();
		foreach ( (array) $parts as $part ) {
			if ( 0 !== strpos( ltrim( $part ), '<div class="rev"' ) && false === strpos( $part, '<div class="rev"' ) ) {
				continue;
			}
			if ( ! preg_match( '/<div class="rev"([^>]*)>(.*)/s', $part, $m ) ) {
				continue;
			}
			$matches[] = array( $m[0], $m[1], $m[2] );
		}

		foreach ( $matches as $block ) {
			$attrs = $block[1];
			$bodyh = $block[2];
			$code  = '';
			if ( preg_match( '/data-c="([^"]+)"/', $attrs, $cm ) ) {
				$code = $cm[1];
			}
			if ( '' === $code ) {
				$rejected[] = array( 'reason' => 'missing property code', 'code' => $code );
				continue;
			}
			$map = self::code_map();
			$estate_key = isset( $map[ $code ] ) ? $map[ $code ] : strtolower( preg_replace( '/[^A-Za-z0-9_\-]/', '', $code ) );
			if ( '' === $estate_key ) {
				$rejected[] = array( 'reason' => 'unknown property code', 'code' => $code );
				continue;
			}

			$stars = null;
			if ( preg_match( '/aria-label="([0-9]+) out of 5 stars"/', $bodyh, $sm ) ) {
				$stars = (int) $sm[1];
			} elseif ( preg_match( '/rstars[^>]*>.*?<\/div>/s', $bodyh, $starhtml ) ) {
				$stars = substr_count( $starhtml[0], '★' ) + substr_count( html_entity_decode( $starhtml[0] ), '★' );
				if ( ! $stars ) {
					$stars = substr_count( $starhtml[0], '&#9733;' );
				}
			}

			$text = '';
			if ( preg_match( '/<p[^>]*>(.*?)<\/p>/s', $bodyh, $pm ) ) {
				$text = Text::plain( $pm[1] );
			}
			$name = '';
			if ( preg_match( '/<b>(.*?)<\/b>/s', $bodyh, $nm ) ) {
				$name = Text::plain( $nm[1] );
			}
			$origin = 'unknown';
			if ( preg_match( '/via\s+([^<]+)/i', $bodyh, $om ) ) {
				$label = strtolower( trim( html_entity_decode( $om[1] ) ) );
				if ( false !== strpos( $label, 'google' ) ) {
					$origin = 'google';
				} elseif ( false !== strpos( $label, 'airbnb' ) ) {
					$origin = 'airbnb';
				} elseif ( false !== strpos( $label, 'vrbo' ) ) {
					$origin = 'vrbo';
				} elseif ( false !== strpos( $label, 'direct' ) ) {
					$origin = 'direct';
				} else {
					$origin = 'unknown';
				}
			}

			if ( '' === $text ) {
				$rejected[] = array( 'reason' => 'missing body', 'code' => $code );
				continue;
			}

			$key = $code . '|' . strtolower( $name ) . '|' . md5( $text );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;

			$records[] = array(
				'estate_key'     => $estate_key,
				'property_code'  => $code,
				'display_name'   => $name,
				'body'           => $text,
				'rating'         => $stars,
				'rating_scale'   => 5,
				'origin_source'  => $origin,
				'review_date'    => null,
				'date_precision' => 'unknown',
				'provider'       => 'html_archive',
			);
		}

		$counts = array();
		foreach ( $records as $record ) {
			$ek = $record['estate_key'];
			$os = $record['origin_source'];
			if ( ! isset( $counts[ $ek ] ) ) {
				$counts[ $ek ] = array( 'google' => 0, 'airbnb' => 0, 'vrbo' => 0, 'unknown' => 0, 'direct' => 0, 'total' => 0 );
			}
			if ( ! isset( $counts[ $ek ][ $os ] ) ) {
				$counts[ $ek ][ $os ] = 0;
			}
			++$counts[ $ek ][ $os ];
			++$counts[ $ek ]['total'];
		}

		return array(
			'records'  => $records,
			'rejected' => $rejected,
			'counts'   => $counts,
			'total'    => count( $records ),
		);
	}

	/**
	 * No bundled historical totals. Counts come from the uploaded snapshot.
	 *
	 * @return array
	 */
	public static function historical_targets() {
		return array();
	}
}
