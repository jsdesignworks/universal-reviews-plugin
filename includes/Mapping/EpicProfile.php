<?php
/**
 * Optional Epic Rentals configuration profile.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Mapping;

use JSDW\ReviewHub\IDs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Epic profile loader. Preview only until an admin confirms mappings.
 */
class EpicProfile {

	/**
	 * Default estate order and public names.
	 *
	 * @return array
	 */
	public static function estates() {
		return array(
			array( 'estate_key' => 'lakeside', 'display_name' => 'The Great Escape Lakeside', 'button_label' => 'Great Escape Lakeside', 'public_slug' => 'the-great-escape-lakeside', 'sort_order' => 10, 'wp_path' => '/property/the-great-escape-lakeside/' ),
			array( 'estate_key' => 'parkside', 'display_name' => 'The Great Escape Parkside', 'button_label' => 'Great Escape Parkside', 'public_slug' => 'the-great-escape-parkside', 'sort_order' => 20, 'wp_path' => '/property/the-great-escape-parkside/' ),
			array( 'estate_key' => 'sweet', 'display_name' => 'The Sweet Escape', 'button_label' => 'The Sweet Escape', 'public_slug' => 'the-sweet-escape', 'sort_order' => 30, 'wp_path' => '/property/the-sweet-escape/' ),
			array( 'estate_key' => 'louisa', 'display_name' => 'Lake Louisa Chateau', 'button_label' => 'Lake Louisa Chateau', 'public_slug' => 'the-lake-louisa-chateau', 'sort_order' => 40, 'wp_path' => '/property/the-lake-louisa-chateau/' ),
			array( 'estate_key' => 'lucy', 'display_name' => 'Lake Lucy Estate', 'button_label' => 'Lake Lucy Estate', 'public_slug' => 'lake-lucy', 'sort_order' => 50, 'wp_path' => '/property/lake-lucy/' ),
			array( 'estate_key' => 'clear', 'display_name' => 'Clear Lake Casa', 'button_label' => 'Clear Lake Casa', 'public_slug' => 'clear-lake', 'sort_order' => 60, 'wp_path' => '/property/clear-lake/' ),
			array( 'estate_key' => 'jessamine', 'display_name' => 'Jessamine Dream', 'button_label' => 'Jessamine Dream', 'public_slug' => 'jessamine', 'sort_order' => 70, 'wp_path' => '/property/jessamine/' ),
			array( 'estate_key' => 'medina', 'display_name' => 'Medina Mansion', 'button_label' => 'Medina Mansion', 'public_slug' => 'medina-mansion-ohio', 'sort_order' => 80, 'wp_path' => '/property/medina-mansion-ohio/' ),
			array( 'estate_key' => 'ever', 'display_name' => 'The Ever After Estate', 'button_label' => 'Ever After Estate', 'public_slug' => 'the-ever-after-estate', 'sort_order' => 90, 'wp_path' => '', 'active' => 0 ),
		);
	}

	/**
	 * Unit definitions.
	 *
	 * @return array
	 */
	public static function units() {
		return array(
			array( 'estate_key' => 'sweet', 'unit_key' => 'main', 'display_name' => 'The Sweet Escape Main House', 'public_slug' => 'the-sweet-escape-main-house' ),
			array( 'estate_key' => 'sweet', 'unit_key' => 'guest', 'display_name' => 'The Sweet Escape Guest House', 'public_slug' => 'the-sweet-escape-guest-house' ),
			array( 'estate_key' => 'lucy', 'unit_key' => 'speakeasy', 'display_name' => 'Lake Lucy Speakeasy', 'public_slug' => 'lake-lucy-speakeasy' ),
			array( 'estate_key' => 'clear', 'unit_key' => 'main', 'display_name' => 'Clear Lake Casa Main House', 'public_slug' => 'clear-lake-casa-main-house' ),
			array( 'estate_key' => 'clear', 'unit_key' => 'guest', 'display_name' => 'Clear Lake Casa Guest House', 'public_slug' => 'clear-lake-casa-guest-house' ),
			array( 'estate_key' => 'jessamine', 'unit_key' => 'four_br', 'display_name' => 'Jessamine Dream Four Bedroom', 'public_slug' => 'jessamine-dream-four-bedroom' ),
			array( 'estate_key' => 'jessamine', 'unit_key' => 'three_br', 'display_name' => 'Jessamine Dream Three Bedroom', 'public_slug' => 'jessamine-dream-three-bedroom' ),
			array( 'estate_key' => 'ever', 'unit_key' => 'guest_houses', 'display_name' => 'The Ever After Estate Guest Houses', 'public_slug' => 'the-ever-after-estate-guest-houses' ),
		);
	}

	/**
	 * Bundled source map path.
	 *
	 * @return string
	 */
	public static function csv_path() {
		return JSDWRH_PATH . 'profiles/epic/epic-source-map.csv';
	}

	/**
	 * Parse the bundled CSV. Identifiers stay strings. No outbound requests.
	 *
	 * @return array
	 */
	public static function parse_source_map() {
		$path = self::csv_path();
		if ( ! is_readable( $path ) ) {
			return array();
		}
		$fh = fopen( $path, 'r' );
		if ( ! $fh ) {
			return array();
		}
		$header = fgetcsv( $fh );
		$rows   = array();
		while ( ( $data = fgetcsv( $fh ) ) !== false ) {
			if ( count( $data ) < 7 ) {
				continue;
			}
			$row = array();
			foreach ( $header as $i => $col ) {
				$row[ $col ] = isset( $data[ $i ] ) ? (string) $data[ $i ] : '';
			}
			$row['listing_id'] = IDs::str( $row['listing_id'] );
			$rows[]            = $row;
		}
		fclose( $fh );
		return $rows;
	}

	/**
	 * Build a disabled mapping preview. Does not activate mappings.
	 *
	 * @return array
	 */
	public static function preview() {
		return array(
			'profile'  => 'epic',
			'estates'  => self::estates(),
			'units'    => self::units(),
			'sources'  => self::parse_source_map(),
			'notes'    => array(
				'URLs, names, and unit codes are leads, not credentials or verified joins.',
				'No automatic outbound requests are made to CSV URLs.',
				'Mappings stay in preview until an administrator confirms them.',
				'Ever After Estate stays inactive until confirmed.',
				'Keep Sweet Escape full house, main house, and guest house separate.',
			),
		);
	}
}
