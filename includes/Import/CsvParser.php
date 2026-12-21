<?php
/**
 * Authorized CSV review import parser.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Import;

use JSDW\ReviewHub\IDs;
use JSDW\ReviewHub\Text;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CSV parser with formula rejection.
 */
class CsvParser {

	/**
	 * Parse CSV contents.
	 *
	 * @param string $csv CSV text.
	 * @return array
	 */
	public static function parse( $csv ) {
		$fh = fopen( 'php://temp', 'r+' );
		fwrite( $fh, $csv );
		rewind( $fh );
		$header = fgetcsv( $fh );
		$rows   = array();
		$errors = array();
		if ( ! $header ) {
			fclose( $fh );
			return array( 'rows' => array(), 'errors' => array( 'Missing header row.' ) );
		}
		$header = array_map( 'strtolower', array_map( 'trim', $header ) );
		$line   = 1;
		while ( ( $data = fgetcsv( $fh ) ) !== false ) {
			++$line;
			$row = array();
			foreach ( $header as $i => $col ) {
				$val = isset( $data[ $i ] ) ? (string) $data[ $i ] : '';
				if ( Text::is_formula( $val ) ) {
					$errors[] = 'Formula rejected on line ' . $line;
					continue 2;
				}
				$row[ $col ] = $val;
			}
			if ( isset( $row['listing_id'] ) ) {
				$row['listing_id'] = IDs::str( $row['listing_id'] );
			}
			if ( isset( $row['external_review_id'] ) ) {
				$row['external_review_id'] = IDs::str( $row['external_review_id'] );
			}
			$rows[] = $row;
		}
		fclose( $fh );
		return array( 'rows' => $rows, 'errors' => $errors );
	}

	/**
	 * Template header.
	 *
	 * @return string
	 */
	public static function template() {
		return "estate_key,unit_key,provider,listing_id,external_review_id,origin_source,review_date,date_precision,rating,rating_scale,display_name,title,body,experience_type\n";
	}
}
