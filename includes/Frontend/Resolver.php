<?php
/**
 * Resolve property scope from shortcode attributes. Unknown IDs fail closed.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Frontend;

use JSDW\ReviewHub\Persistence\Repository;
use JSDW\ReviewHub\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Property resolver.
 */
class Resolver {

	/**
	 * Resolve a property argument.
	 *
	 * @param string $property current, slug, or post ID.
	 * @return array{estate:?array,unit:?array,error:string}
	 */
	public static function resolve( $property ) {
		$property = trim( (string) $property );
		if ( '' === $property || 'current' === $property ) {
			$post_id = get_the_ID();
			if ( ! $post_id ) {
				return array( 'estate' => null, 'unit' => null, 'error' => 'no_current_property' );
			}
			return self::from_post( (int) $post_id );
		}

		$estate = Repository::estate_by_any( $property );
		if ( $estate ) {
			return array( 'estate' => $estate, 'unit' => null, 'error' => '' );
		}

		global $wpdb;
		$unit = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . \JSDW\ReviewHub\Schema::table( 'units' ) . ' WHERE public_slug = %s OR unit_key = %s', $property, $property ),
			ARRAY_A
		);
		if ( $unit ) {
			$estate = Repository::estate_by_any( (string) $unit['estate_id'] );
			return array( 'estate' => $estate, 'unit' => $unit, 'error' => $estate ? '' : 'unknown_property' );
		}

		if ( ctype_digit( $property ) ) {
			return self::from_post( (int) $property );
		}

		return array( 'estate' => null, 'unit' => null, 'error' => 'unknown_property' );
	}

	/**
	 * Resolve from a WP post ID.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function from_post( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return array( 'estate' => null, 'unit' => null, 'error' => 'unknown_property' );
		}

		foreach ( Repository::estates( true ) as $estate ) {
			if ( (int) $estate['wp_post_id'] === (int) $post_id || $estate['public_slug'] === $post->post_name ) {
				return array( 'estate' => $estate, 'unit' => null, 'error' => '' );
			}
		}

		global $wpdb;
		$unit = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . \JSDW\ReviewHub\Schema::table( 'units' ) . ' WHERE wp_post_id = %d OR public_slug = %s', $post_id, $post->post_name ),
			ARRAY_A
		);
		if ( $unit ) {
			$estate = Repository::estate_by_any( (string) $unit['estate_id'] );
			return array( 'estate' => $estate, 'unit' => $unit, 'error' => '' );
		}

		$meta_key = Settings::get( 'ownerrez_meta_key', 'ownerrez_property_id' );
		$or_id    = get_post_meta( $post_id, $meta_key, true );
		if ( $or_id ) {
			foreach ( Repository::estates( true ) as $estate ) {
				if ( (string) $estate['ownerrez_property_id'] === (string) $or_id ) {
					return array( 'estate' => $estate, 'unit' => null, 'error' => '' );
				}
			}
		}

		return array( 'estate' => null, 'unit' => null, 'error' => 'unknown_property' );
	}

	/**
	 * Testimonials URL that stays on the current host.
	 *
	 * @return string
	 */
	public static function testimonials_url() {
		static $cached = null;
		if ( null !== $cached ) {
			return $cached;
		}
		$page_id = (int) Settings::get( 'testimonials_page_id', 0 );
		if ( $page_id ) {
			$url = get_permalink( $page_id );
			if ( $url ) {
				$cached = $url;
				return $cached;
			}
		}
		$page = get_page_by_path( 'reviews' );
		if ( $page ) {
			$cached = get_permalink( $page );
			return $cached;
		}
		$cached = home_url( Settings::get( 'testimonials_path', '/reviews/' ) );
		return $cached;
	}
}
