<?php
/**
 * Authorized CSV review import parser.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Import;

use JSDW\ReviewHub\IDs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Streaming CSV parser. Formula prefixes are neutralized on export, not used to drop review text.
 */
class CsvParser {

	const MAX_BYTES = 2097152;
	const MAX_ROWS  = 10000;
	const MAX_FIELD = 20000;

	/**
	 * Required template headers.
	 *
	 * @return string[]
	 */
	public static function template_headers() {
		return array( 'estate_key', 'unit_key', 'provider', 'listing_id', 'external_review_id', 'origin_source', 'review_date', 'date_precision', 'rating', 'rating_scale', 'display_name', 'title', 'body', 'experience_type' );
	}

	/**
	 * Parse a CSV file path.
	 *
	 * @param string $path      File path.
	 * @param string $delimiter Delimiter or empty to detect.
	 * @return array
	 */
	public static function parse_file( $path, $delimiter = '' ) {
		$errors = array();
		if ( ! is_readable( $path ) ) {
			return self::fail( 'The CSV file could not be read.' );
		}
		$size = filesize( $path );
		if ( false === $size || $size < 1 ) {
			return self::fail( 'The CSV file is empty.' );
		}
		if ( $size > self::MAX_BYTES ) {
			return self::fail( 'The CSV file is larger than the 2 MB limit.' );
		}
		$raw = file_get_contents( $path );
		if ( false === $raw ) {
			return self::fail( 'The CSV file could not be read.' );
		}
		if ( false !== strpos( $raw, "\0" ) ) {
			return self::fail( 'The file contains binary data and is not a CSV.' );
		}
		if ( ! mb_check_encoding( $raw, 'UTF-8' ) ) {
			return self::fail( 'The CSV must be UTF-8. Save the export as UTF-8 and upload it again.' );
		}
		$digest = hash_file( 'sha256', $path );
		if ( 0 === strpos( $raw, "\xEF\xBB\xBF" ) ) {
			$raw = substr( $raw, 3 );
		}

		$delimiter = self::normalize_delimiter( $delimiter, $raw );
		$fh        = fopen( 'php://temp', 'r+' );
		fwrite( $fh, $raw );
		rewind( $fh );

		$header = fgetcsv( $fh, 0, $delimiter, '"', '' );
		if ( ! $header ) {
			fclose( $fh );
			return self::fail( 'Missing header row.' );
		}
		$header = array_map(
			static function ( $col ) {
				return strtolower( trim( (string) $col ) );
			},
			$header
		);
		if ( count( $header ) !== count( array_unique( $header ) ) ) {
			fclose( $fh );
			return self::fail( 'The header row contains duplicate column names.' );
		}
		if ( in_array( '', $header, true ) ) {
			fclose( $fh );
			return self::fail( 'The header row contains an empty column name.' );
		}

		$rows      = array();
		$record_no = 1;
		while ( ( $data = fgetcsv( $fh, 0, $delimiter, '"', '' ) ) !== false ) {
			++$record_no;
			if ( 1 === count( $data ) && null === $data[0] ) {
				continue;
			}
			if ( count( $data ) !== count( $header ) ) {
				$errors[] = 'Record ' . $record_no . ' has ' . count( $data ) . ' fields, expected ' . count( $header ) . '.';
				continue;
			}
			$row = array();
			foreach ( $header as $i => $col ) {
				$val = (string) $data[ $i ];
				if ( strlen( $val ) > self::MAX_FIELD ) {
					$errors[] = 'Record ' . $record_no . ' has a field longer than the limit.';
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
			$row['_record_no'] = $record_no;
			$rows[]            = $row;
			if ( count( $rows ) > self::MAX_ROWS ) {
				fclose( $fh );
				return self::fail( 'The CSV has more than ' . self::MAX_ROWS . ' data rows.' );
			}
		}
		fclose( $fh );

		return array(
			'headers'   => $header,
			'rows'      => $rows,
			'errors'    => $errors,
			'delimiter' => $delimiter,
			'digest'    => $digest ? $digest : hash( 'sha256', $raw ),
		);
	}

	/**
	 * Parse a JSON array of review objects into the same row shape as CSV.
	 *
	 * @param string $path File path.
	 * @return array
	 */
	public static function parse_json_file( $path ) {
		if ( ! is_readable( $path ) ) {
			return self::fail( 'The JSON file could not be read.' );
		}
		$size = filesize( $path );
		if ( false === $size || $size < 1 || $size > self::MAX_BYTES ) {
			return self::fail( 'The JSON file is empty or larger than the 2 MB limit.' );
		}
		$raw = file_get_contents( $path );
		if ( false === $raw || false !== strpos( $raw, "\0" ) ) {
			return self::fail( 'The JSON file is not readable text.' );
		}
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			return self::fail( 'JSON import expects an array of review objects.' );
		}
		if ( isset( $data['reviews'] ) && is_array( $data['reviews'] ) ) {
			$data = $data['reviews'];
		}
		$rows = array();
		foreach ( array_values( $data ) as $index => $item ) {
			if ( ! is_array( $item ) ) {
				return self::fail( 'JSON record ' . ( $index + 1 ) . ' is not an object.' );
			}
			$row = array();
			foreach ( $item as $key => $value ) {
				if ( is_array( $value ) || is_object( $value ) ) {
					return self::fail( 'JSON record ' . ( $index + 1 ) . ' has a nested field that cannot be imported.' );
				}
				$row[ strtolower( trim( (string) $key ) ) ] = (string) $value;
			}
			if ( isset( $row['listing_id'] ) ) {
				$row['listing_id'] = IDs::str( $row['listing_id'] );
			}
			if ( isset( $row['external_review_id'] ) ) {
				$row['external_review_id'] = IDs::str( $row['external_review_id'] );
			}
			$row['_record_no'] = $index + 1;
			$rows[]            = $row;
			if ( count( $rows ) > self::MAX_ROWS ) {
				return self::fail( 'The JSON file has more than ' . self::MAX_ROWS . ' records.' );
			}
		}
		$headers = array();
		foreach ( $rows as $row ) {
			foreach ( array_keys( $row ) as $key ) {
				if ( '_record_no' !== $key ) {
					$headers[ $key ] = true;
				}
			}
		}
		return array(
			'headers'   => array_keys( $headers ),
			'rows'      => $rows,
			'errors'    => array(),
			'delimiter' => '',
			'digest'    => hash_file( 'sha256', $path ),
		);
	}

	/**
	 * Parse CSV contents. Kept for existing callers.
	 *
	 * @param string $csv CSV text.
	 * @return array
	 */
	public static function parse( $csv ) {
		$tmp = tempnam( sys_get_temp_dir(), 'jsdwrh' );
		file_put_contents( $tmp, $csv );
		$parsed = self::parse_file( $tmp );
		unlink( $tmp );
		return $parsed;
	}

	/**
	 * Template with synthetic example rows.
	 *
	 * @return string
	 */
	public static function template() {
		$lines   = array();
		$lines[] = implode( ',', self::template_headers() );
		$lines[] = 'harbor-house,,example_pms,LIST-100,REV-100,airbnb,2026-04-12,day,5,5,Alex P.,Bright weekend,"The kitchen made group meals easy.",stay';
		$lines[] = 'garden-cottage,,example_pms,LIST-200,REV-200,unknown,2026-03-02,day,4,5,Jordan K.,,"Quiet mornings and a clear arrival note.",stay';
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Detect or validate a delimiter.
	 *
	 * @param string $delimiter Requested delimiter.
	 * @param string $raw       CSV text.
	 * @return string
	 */
	private static function normalize_delimiter( $delimiter, $raw ) {
		$map = array(
			'comma'     => ',',
			'semicolon' => ';',
			'tab'       => "\t",
			','         => ',',
			';'         => ';',
			"\t"        => "\t",
		);
		if ( isset( $map[ $delimiter ] ) ) {
			return $map[ $delimiter ];
		}
		$first = strtok( $raw, "\n" );
		$first = false === $first ? '' : $first;
		$counts = array(
			','  => substr_count( $first, ',' ),
			';'  => substr_count( $first, ';' ),
			"\t" => substr_count( $first, "\t" ),
		);
		arsort( $counts );
		$best = (string) array_key_first( $counts );
		return $counts[ $best ] > 0 ? $best : ',';
	}

	/**
	 * Fatal parse result.
	 *
	 * @param string $message Message.
	 * @return array
	 */
	private static function fail( $message ) {
		return array(
			'headers'   => array(),
			'rows'      => array(),
			'errors'    => array( $message ),
			'delimiter' => ',',
			'digest'    => '',
		);
	}
}
