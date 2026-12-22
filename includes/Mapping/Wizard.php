<?php
/**
 * Mapping preview, confirmation, and conflict checks.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Mapping;

use JSDW\ReviewHub\Audit;
use JSDW\ReviewHub\Clock;
use JSDW\ReviewHub\IDs;
use JSDW\ReviewHub\Persistence\Repository;
use JSDW\ReviewHub\Schema;
use JSDW\ReviewHub\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Mapping wizard operations.
 */
class Wizard {

	/**
	 * Create preview mappings from properties discovered on this site.
	 * Mappings stay unconfirmed until an administrator confirms them.
	 *
	 * @return array
	 */
	public static function preview_discovered_properties() {
		$discovery = self::discover_properties();
		$created   = array();
		$order     = 10;
		foreach ( $discovery['properties'] as $prop ) {
			$id = Repository::upsert_estate(
				array(
					'estate_key'           => sanitize_key( $prop['slug'] ),
					'display_name'         => $prop['title'],
					'public_slug'          => $prop['slug'],
					'wp_post_id'           => (int) $prop['post_id'],
					'ownerrez_property_id' => $prop['ownerrez_property_id'],
					'sort_order'           => $order,
					'mapping_status'       => 'preview',
					'aliases'              => array(
						'button_label' => $prop['title'],
					),
				)
			);
			$created[] = $id;
			$order    += 10;
		}
		update_option(
			'jsdwrh_profile_preview',
			array(
				'profile' => 'discovered',
				'count'   => count( $created ),
			),
			false
		);
		Audit::log( 'discovered_preview_loaded', 'profile', 0, array( 'count' => count( $created ) ) );
		return array(
			'estates' => $created,
			'sources' => array(),
		);
	}

	/**
	 * Confirm mappings after admin review.
	 *
	 * @param array $estate_ids Estate IDs to confirm.
	 * @return array
	 */
	public static function confirm( array $estate_ids ) {
		global $wpdb;
		$table = Schema::table( 'estates' );
		$ok    = array();
		foreach ( $estate_ids as $id ) {
			$id  = (int) $id;
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
			if ( ! $row ) {
				continue;
			}
			$conflicts = self::conflicts_for_estate( $row );
			if ( $conflicts ) {
				continue;
			}
			$wpdb->update(
				$table,
				array(
					'mapping_status' => 'confirmed',
					'updated_at'     => Clock::utc_now(),
				),
				array( 'id' => $id )
			);
			$ok[] = $id;
		}
		Audit::log( 'mappings_confirmed', 'estate', 0, array( 'ids' => $ok ) );
		return $ok;
	}

	/**
	 * Read-only property discovery against the WP CPT.
	 *
	 * @return array
	 */
	public static function discover_properties() {
		$post_type = \JSDW\ReviewHub\Frontend\Discovery::property_post_type();
		if ( '' === $post_type ) {
			return array(
				'post_type'   => '',
				'properties'  => array(),
				'suggestions' => array(),
				'read_only'   => true,
			);
		}
		$meta_key  = Settings::get( 'ownerrez_meta_key', 'ownerrez_property_id' );
		$posts     = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);

		$found = array();
		foreach ( $posts as $post ) {
			$or_id = '';
			if ( function_exists( 'get_field' ) ) {
				$or_id = IDs::str( get_field( $meta_key, $post->ID ) );
			}
			if ( '' === $or_id ) {
				$or_id = IDs::str( get_post_meta( $post->ID, $meta_key, true ) );
			}
			$found[] = array(
				'post_id'              => (int) $post->ID,
				'title'                => get_the_title( $post ),
				'slug'                 => $post->post_name,
				'ownerrez_property_id' => $or_id,
				'permalink'            => get_permalink( $post ),
			);
		}

		$suggestions = array();
		foreach ( Repository::estates( true ) as $estate ) {
			$match = null;
			$confidence = 'none';
			foreach ( $found as $prop ) {
				if ( $prop['slug'] === $estate['public_slug'] ) {
					$match      = $prop;
					$confidence = 'slug';
					break;
				}
			}
			$suggestions[] = array(
				'estate'     => $estate,
				'match'      => $match,
				'confidence' => $confidence,
				'note'       => $match ? 'Slug match is a suggestion only. Confirm before syncing.' : 'No WordPress property matched this estate.',
			);
		}

		return array(
			'post_type'    => $post_type,
			'properties'   => $found,
			'suggestions'  => $suggestions,
			'read_only'    => true,
		);
	}

	/**
	 * Mapping conflict checks.
	 *
	 * @param array $estate Estate row.
	 * @return array
	 */
	public static function conflicts_for_estate( array $estate ) {
		$issues = array();
		if ( empty( $estate['public_slug'] ) ) {
			$issues[] = 'Missing public slug.';
		}
		global $wpdb;
		$table = Schema::table( 'estates' );
		if ( ! empty( $estate['ownerrez_property_id'] ) ) {
			$dup = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE ownerrez_property_id = %s AND id <> %d AND ownerrez_property_id <> ''",
					$estate['ownerrez_property_id'],
					(int) $estate['id']
				)
			);
			if ( $dup ) {
				$issues[] = 'Duplicate OwnerRez property mapping.';
			}
		}
		return $issues;
	}

	/**
	 * Upsert a unit preview.
	 *
	 * @param int   $estate_id Estate ID.
	 * @param array $unit      Unit data.
	 */
	private static function upsert_unit( $estate_id, array $unit ) {
		global $wpdb;
		$table = Schema::table( 'units' );
		$exist = $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM {$table} WHERE estate_id = %d AND unit_key = %s", $estate_id, $unit['unit_key'] )
		);
		$row = array(
			'estate_id'      => $estate_id,
			'unit_key'       => sanitize_key( $unit['unit_key'] ),
			'display_name'   => sanitize_text_field( $unit['display_name'] ),
			'public_slug'    => sanitize_title( $unit['public_slug'] ),
			'mapping_status' => 'preview',
			'updated_at'     => Clock::utc_now(),
		);
		if ( $exist ) {
			$wpdb->update( $table, $row, array( 'id' => (int) $exist ) );
			return;
		}
		$row['created_at'] = Clock::utc_now();
		$wpdb->insert( $table, $row );
	}

	/**
	 * Store a CSV lead as an unassigned listing. No network I/O.
	 *
	 * @param array $row CSV row.
	 */
	private static function upsert_listing_lead( array $row ) {
		global $wpdb;
		$estate = Repository::estate_by_any( $row['estate_key'] );
		if ( ! $estate ) {
			return;
		}
		$unit_id = 0;
		if ( ! empty( $row['unit_key'] ) && 'estate' !== $row['unit_key'] ) {
			$unit_id = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT id FROM ' . Schema::table( 'units' ) . ' WHERE estate_id = %d AND unit_key = %s',
					(int) $estate['id'],
					sanitize_key( $row['unit_key'] )
				)
			);
		}
		$table = Schema::table( 'listings' );
		$provider = sanitize_key( str_replace( ' ', '_', strtolower( $row['provider'] ) ) );
		$listing_id = IDs::str( $row['listing_id'] );
		$exist = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE provider = %s AND listing_id = %s AND estate_id = %d AND unit_id = %d",
				$provider,
				$listing_id,
				(int) $estate['id'],
				$unit_id
			)
		);
		$data = array(
			'estate_id'      => (int) $estate['id'],
			'unit_id'        => $unit_id,
			'provider'       => $provider,
			'listing_id'     => $listing_id,
			'listing_url'    => esc_url_raw( $row['url'] ),
			'mapping_status' => 'unassigned',
			'handling'       => sanitize_key( $row['handling'] ),
			'note'           => sanitize_text_field( $row['note'] ),
			'updated_at'     => Clock::utc_now(),
		);
		if ( $exist ) {
			$wpdb->update( $table, $data, array( 'id' => (int) $exist ) );
			return;
		}
		$data['created_at'] = Clock::utc_now();
		$wpdb->insert( $table, $data );
	}
}
