<?php
/**
 * Privacy exporter and eraser for direct submissions.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Privacy;

use JSDW\ReviewHub\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Privacy integration.
 */
class Privacy {

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	/**
	 * Register exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['jsdw-review-hub'] = array(
			'exporter_friendly_name' => __( 'JSDW Review Hub', 'jsdw-review-hub' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['jsdw-review-hub'] = array(
			'eraser_friendly_name' => __( 'JSDW Review Hub', 'jsdw-review-hub' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export by display name match is intentionally unused. Direct reviews do not store emails.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function export( $email, $page = 1 ) {
		return array(
			'data' => array(),
			'done' => true,
		);
	}

	/**
	 * Direct reviews do not store emails, so erasure is a no-op with confirmation.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array
	 */
	public static function erase( $email, $page = 1 ) {
		return array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array( __( 'Review Hub public records do not store guest email addresses.', 'jsdw-review-hub' ) ),
			'done'           => true,
		);
	}
}
