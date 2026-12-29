<?php
/**
 * Conditional front-end assets.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Asset loader.
 */
class Assets {

	/**
	 * Whether assets should load.
	 *
	 * @var bool
	 */
	private static $needed = false;

	/**
	 * Mark assets as needed.
	 */
	public static function need() {
		self::$needed = true;
		if ( did_action( 'wp_enqueue_scripts' ) ) {
			self::enqueue();
		}
	}

	/**
	 * Register hooks.
	 */
	public static function hooks() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue' ), 20 );
		add_action( 'elementor/frontend/after_enqueue_styles', array( __CLASS__, 'maybe_enqueue' ) );
	}

	/**
	 * Detect shortcodes in the current post, including Elementor data.
	 */
	public static function maybe_enqueue() {
		if ( self::$needed ) {
			self::enqueue();
			return;
		}
		if ( is_admin() ) {
			return;
		}
		$post = get_post();
		if ( $post && self::content_has_shortcode( $post->post_content ) ) {
			self::enqueue();
			return;
		}
		if ( $post ) {
			$elementor = get_post_meta( $post->ID, '_elementor_data', true );
			if ( is_string( $elementor ) && self::content_has_shortcode( $elementor ) ) {
				self::enqueue();
			}
		}
	}

	/**
	 * Enqueue versioned assets once.
	 */
	public static function enqueue() {
		if ( wp_script_is( 'jsdwrh-frontend', 'enqueued' ) ) {
			return;
		}
		wp_enqueue_style(
			'jsdwrh-frontend',
			JSDWRH_URL . 'assets/css/frontend.css',
			array(),
			JSDWRH_VERSION
		);
		wp_add_inline_style( 'jsdwrh-frontend', Display::inline_css() );
		if ( Display::is_hospitality() ) {
			wp_enqueue_style(
				'jsdwrh-hospitality',
				JSDWRH_URL . 'assets/css/hospitality.css',
				array( 'jsdwrh-frontend' ),
				JSDWRH_VERSION
			);
		}
		wp_enqueue_script(
			'jsdwrh-frontend',
			JSDWRH_URL . 'assets/js/frontend.js',
			array(),
			JSDWRH_VERSION,
			true
		);
		wp_localize_script(
			'jsdwrh-frontend',
			'jsdwrhFront',
			array(
				'rest'            => esc_url_raw( rest_url( 'jsdwrh/v1' ) ),
				'nonce'           => wp_create_nonce( 'wp_rest' ),
				'defaultSort'     => Display::default_sort(),
				'linkProperties'  => Display::is_property_page() ? 0 : 1,
				'presentation'    => Display::presentation(),
				'hideUnknown'     => Display::hide_unknown_source() ? 1 : 0,
			)
		);
		self::$needed = true;
	}

	/**
	 * Shortcode detection.
	 *
	 * @param string $content Content.
	 * @return bool
	 */
	private static function content_has_shortcode( $content ) {
		return false !== strpos( $content, 'jsdw_reviews' ) || false !== strpos( $content, 'jsdw_rating' ) || false !== strpos( $content, 'jsdw_review_form' );
	}
}
