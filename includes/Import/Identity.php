<?php
/**
 * Shared occurrence identity for CSV imports and native adapters.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Import;

use JSDW\ReviewHub\IDs;
use JSDW\ReviewHub\Providers\Guesty;
use JSDW\ReviewHub\Providers\OwnerRez;
use JSDW\ReviewHub\Text;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Identity helpers. Upload method is provenance, not provider.
 */
class Identity {

	/**
	 * Stable account namespace for a provider.
	 *
	 * @param string $provider Provider slug.
	 * @param string $account  Requested account.
	 * @return string
	 */
	public static function account_key( $provider, $account = '' ) {
		$provider = sanitize_key( $provider );
		if ( 'ownerrez' === $provider ) {
			return OwnerRez::account_key();
		}
		if ( 'guesty' === $provider ) {
			return 'guesty';
		}
		$account = trim( (string) $account );
		return '' !== $account ? $account : $provider;
	}

	/**
	 * Canonical listing ID for identity comparison.
	 *
	 * @param string $provider Provider.
	 * @param mixed  $listing  Raw listing ID.
	 * @return string
	 */
	public static function listing_id( $provider, $listing ) {
		$raw = IDs::str( $listing );
		if ( 'ownerrez' === sanitize_key( $provider ) ) {
			return OwnerRez::canonical_listing_id( $raw );
		}
		return $raw;
	}

	/**
	 * External review ID, or a deterministic fallback when absent.
	 *
	 * @param array $record Record.
	 * @return string
	 */
	public static function external_review_id( array $record ) {
		$id = IDs::str( $record['external_review_id'] ?? '' );
		if ( '' !== $id ) {
			return $id;
		}
		$parts = array(
			'v'       => '1',
			'account' => (string) ( $record['account_key'] ?? '' ),
			'estate'  => (string) ( $record['estate_id'] ?? '' ),
			'unit'    => (string) ( $record['unit_id'] ?? '' ),
			'source'  => (string) ( $record['origin_source'] ?? '' ),
			'author'  => Text::normalize_compare( $record['display_name'] ?? '' ),
			'date'    => (string) ( $record['review_date'] ?? '' ),
			'prec'    => (string) ( $record['date_precision'] ?? '' ),
			'rating'  => (string) ( $record['rating'] ?? '' ),
			'scale'   => (string) ( $record['rating_scale'] ?? '' ),
			'text'    => Text::normalize_compare( $record['body'] ?? '' ),
		);
		if ( '' === $parts['author'] || '' === $parts['date'] || '' === $parts['text'] ) {
			return '';
		}
		return 'fb1_' . substr( hash( 'sha256', wp_json_encode( $parts ) ), 0, 32 );
	}

	/**
	 * Comparison key for similar review text on the same property.
	 *
	 * @param int    $estate_id Estate.
	 * @param int    $unit_id   Unit.
	 * @param string $body      Body.
	 * @return string
	 */
	public static function comparison_key( $estate_id, $unit_id, $body ) {
		return hash( 'sha256', (int) $estate_id . '|' . (int) $unit_id . '|' . Text::normalize_compare( $body ) );
	}

	/**
	 * Content checksum used to detect changed payloads.
	 *
	 * @param array $record Record.
	 * @return string
	 */
	public static function content_checksum( array $record ) {
		return hash(
			'sha256',
			wp_json_encode(
				array(
					'estate'  => (int) ( $record['estate_id'] ?? 0 ),
					'unit'    => (int) ( $record['unit_id'] ?? 0 ),
					'date'    => (string) ( $record['review_date'] ?? '' ),
					'rating'  => (string) ( $record['rating'] ?? '' ),
					'scale'   => (string) ( $record['rating_scale'] ?? '' ),
					'name'    => (string) ( $record['display_name'] ?? '' ),
					'title'   => (string) ( $record['title'] ?? '' ),
					'body'    => Text::normalize_compare( $record['body'] ?? '' ),
					'origin'  => (string) ( $record['origin_source'] ?? '' ),
				)
			)
		);
	}
}
