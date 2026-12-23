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
			'schema_enabled'          => 1,
			'default_sort'            => 'direct',
			'property_filter_enabled' => 1,
			'property_pills_enabled'  => 0,
			'color_stars'             => '#C6A76E',
			'color_heading'           => '#162A49',
			'color_title'             => '#162A49',
			'color_description'       => '#24384C',
			'color_label'             => '#735927',
			'color_muted'             => '#3D5163',
			'color_source'            => '#305E90',
			'color_estate'            => '#735927',
			'color_name'              => '#162A49',
			'color_link'              => '#305E90',
			'color_button_bg'         => '#132B47',
			'color_button_text'       => '#FFFFFF',
			'color_card_bg'           => '#FFFFFF',
			'color_border'            => '#DFE5ED',
			'color_surface'           => '#F1F2F3',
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

	/**
	 * Apply upgrade-safe display defaults on existing installs.
	 *
	 * File replacement does not re-run activation, so this runs on boot.
	 */
	public static function maybe_migrate() {
		$current = (string) get_option( 'jsdwrh_plugin_version', '' );
		if ( $current && version_compare( $current, '1.2.0', '>=' ) ) {
			return;
		}

		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$patch = array(
			'default_sort'            => 'direct',
			'property_filter_enabled' => 1,
			'property_pills_enabled'  => 0,
		);

		if ( ! array_key_exists( 'schema_enabled', $stored ) || 0 === (int) $stored['schema_enabled'] ) {
			$patch['schema_enabled'] = 1;
		}

		foreach ( self::defaults() as $key => $value ) {
			if ( 0 === strpos( $key, 'color_' ) && ! array_key_exists( $key, $stored ) ) {
				$patch[ $key ] = $value;
			}
		}

		if ( false === get_option( self::OPTION, false ) ) {
			self::maybe_seed();
		} else {
			self::update( $patch );
		}

		update_option( 'jsdwrh_plugin_version', defined( 'JSDWRH_VERSION' ) ? JSDWRH_VERSION : '1.2.0', false );

		if ( class_exists( '\JSDW\ReviewHub\Summaries\Builder' ) ) {
			\JSDW\ReviewHub\Summaries\Builder::rebuild_all();
		}
	}
}
