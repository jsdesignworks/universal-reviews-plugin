<?php
/**
 * Plugin settings stored as a single non-autoloaded option.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings accessor.
 */
class Settings {

	const OPTION = 'jsdwrh_settings';

	/**
	 * Default settings. No client properties, domains, or review URLs.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'profile'                 => 'generic',
			'property_post_type'      => '',
			'ownerrez_meta_key'       => 'ownerrez_property_id',
			'guesty_meta_key'         => '',
			'testimonials_page_id'    => 0,
			'testimonials_path'       => '',
			'homepage_limit'          => 10,
			'property_limit'          => 10,
			'directory_per_page'      => 6,
			'property_dialog_page'    => 3,
			'schema_enabled'          => 0,
			'direct_form_enabled'     => 1,
			'notifications_enabled'   => 0,
			'uninstall_delete_data'   => 0,
			'sync_weekday'            => 0,
			'sync_hour'               => 2,
			'sync_minute'             => 0,
			'google_minute_offset'    => 15,
			'other_minute_offset'     => 30,
			'estate_order'            => array(),
			'estate_labels'           => array(),
			'opt_out_estates'         => array(),
			'editorial_pins'          => array(),
			'full_house_on_units'     => 0,
			'demo_mode'               => 0,
			'allowed_outbound_hosts'  => array( 'api.ownerrez.com', 'open-api.guesty.com', 'mybusiness.googleapis.com', 'oauth2.googleapis.com', 'accounts.google.com' ),
			'ownerrez_account_label'  => '',
			'ownerrez_allowlist'      => array(),
			'guesty_allowlist'        => array(),
			'google_location_ids'     => array(),
			'google_place_id'         => '',
			'google_profile_url'      => '',
			'clone_block_sync'        => 0,
		);
	}

	/**
	 * Get merged settings.
	 *
	 * @return array
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		$merged = array_merge( self::defaults(), $stored );
		$merged['allowed_outbound_hosts'] = array_values(
			array_unique(
				array_merge(
					self::defaults()['allowed_outbound_hosts'],
					(array) ( $stored['allowed_outbound_hosts'] ?? array() )
				)
			)
		);
		return $merged;
	}

	/**
	 * Get one setting.
	 *
	 * @param string $key     Key.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$all = self::all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		return $default;
	}

	/**
	 * Persist a partial update.
	 *
	 * @param array $patch Key/value updates.
	 */
	public static function update( array $patch ) {
		$all = self::all();
		foreach ( $patch as $key => $value ) {
			$all[ $key ] = $value;
		}
		update_option( self::OPTION, $all, false );
	}

	/**
	 * Seed defaults on activation.
	 */
	public static function maybe_seed() {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, self::defaults(), '', false );
		}
	}
}
