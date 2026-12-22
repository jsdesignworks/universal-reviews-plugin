<?php
/**
 * Discover property post types and testimonials pages on the current site.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Frontend;

use JSDW\ReviewHub\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read-only site discovery. No client defaults.
 */
class Discovery {

	/**
	 * Property post type for this site.
	 *
	 * @return string
	 */
	public static function property_post_type() {
		$saved = sanitize_key( (string) Settings::get( 'property_post_type', '' ) );
		if ( $saved && post_type_exists( $saved ) ) {
			return $saved;
		}
		return self::detect_property_post_type();
	}

	/**
	 * Detect a property-like public post type.
	 *
	 * @return string
	 */
	public static function detect_property_post_type() {
		$candidates = array( 'property', 'properties', 'listing', 'listings', 'rental', 'rentals', 'vacation_rental', 'accommodation', 'accommodations' );
		foreach ( $candidates as $type ) {
			if ( post_type_exists( $type ) ) {
				return $type;
			}
		}

		$types = get_post_types( array( 'public' => true ), 'objects' );
		foreach ( $types as $type ) {
			if ( in_array( $type->name, array( 'post', 'page', 'attachment' ), true ) ) {
				continue;
			}
			$haystack = strtolower( $type->name . ' ' . $type->label );
			if ( preg_match( '/property|listing|rental|accommodation/', $haystack ) ) {
				return $type->name;
			}
		}

		return '';
	}

	/**
	 * Testimonials page ID discovered on this site.
	 *
	 * @return int
	 */
	public static function testimonials_page_id() {
		$saved = (int) Settings::get( 'testimonials_page_id', 0 );
		if ( $saved && get_post_status( $saved ) ) {
			return $saved;
		}

		global $wpdb;
		$found = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('page','post') AND post_content LIKE %s ORDER BY post_type = 'page' DESC, ID ASC LIMIT 1",
				'%[jsdw_reviews_directory%'
			)
		);
		if ( $found ) {
			return $found;
		}

		foreach ( array( 'testimonials', 'reviews' ) as $slug ) {
			$page = get_page_by_path( $slug );
			if ( $page && 'publish' === $page->post_status ) {
				return (int) $page->ID;
			}
		}

		return 0;
	}

	/**
	 * Testimonials URL on the current host, or empty when none is found.
	 *
	 * @return string
	 */
	public static function testimonials_url() {
		$page_id = self::testimonials_page_id();
		if ( $page_id ) {
			$url = get_permalink( $page_id );
			if ( $url ) {
				return $url;
			}
		}
		return '';
	}
}
