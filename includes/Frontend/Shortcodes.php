<?php
/**
 * Public shortcodes. Collisions are detected and never overridden.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shortcode registrar.
 */
class Shortcodes {

	/**
	 * Register shortcodes if names are free.
	 */
	public static function register() {
		$map = array(
			'jsdw_reviews'           => array( __CLASS__, 'reviews' ),
			'jsdw_reviews_directory' => array( __CLASS__, 'directory' ),
			'jsdw_rating'            => array( __CLASS__, 'rating' ),
			'jsdw_review_form'       => array( __CLASS__, 'form' ),
		);
		foreach ( $map as $tag => $cb ) {
			if ( shortcode_exists( $tag ) ) {
				add_action(
					'admin_notices',
					static function () use ( $tag ) {
						if ( ! current_user_can( 'manage_options' ) ) {
							return;
						}
						echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( /* translators: %s shortcode */ __( 'Review Hub did not register [%s] because another plugin already owns that shortcode.', 'jsdw-review-hub' ), $tag ) ) . '</p></div>';
					}
				);
				continue;
			}
			add_shortcode( $tag, $cb );
		}
	}

	/**
	 * [jsdw_reviews]
	 *
	 * @param array $atts Atts.
	 * @return string
	 */
	public static function reviews( $atts ) {
		$atts = shortcode_atts(
			array(
				'property' => 'current',
				'layout'   => '',
				'scope'    => '',
				'limit'    => 10,
				'stars'    => '',
				'autoplay' => 'false',
				'category' => '',
			),
			$atts,
			'jsdw_reviews'
		);

		$layout = $atts['layout'];
		$scope  = $atts['scope'];
		if ( '' === $layout && 'portfolio' === $scope ) {
			$layout = 'carousel';
		}
		if ( 'carousel' === $layout && '' === $scope ) {
			$scope = 'portfolio';
		}
		if ( '' === $layout ) {
			$layout = 'property';
		}

		if ( 'grid' === $layout ) {
			return Renderer::directory(
				array(
					'category' => $atts['category'],
					'per_page' => max( 1, min( 12, (int) $atts['limit'] ) ),
				)
			);
		}

		if ( 'carousel' === $layout || 'portfolio' === $scope ) {
			return Renderer::rail(
				array(
					'layout' => 'carousel',
					'scope'  => 'portfolio',
				)
			);
		}

		$resolved = Resolver::resolve( $atts['property'] );
		if ( $resolved['error'] ) {
			if ( is_admin() || ( defined( 'ELEMENTOR_VERSION' ) && isset( $_GET['elementor-preview'] ) ) ) {
				return Renderer::empty_state( __( 'Select a mapped property to preview reviews.', 'jsdw-review-hub' ) );
			}
			return '';
		}

		return Renderer::rail(
			array(
				'layout' => 'property',
				'estate' => $resolved['estate'],
				'unit'   => $resolved['unit'],
			)
		);
	}

	/**
	 * [jsdw_reviews_directory]
	 *
	 * @param array $atts Atts.
	 * @return string
	 */
	public static function directory( $atts ) {
		$atts = shortcode_atts(
			array(
				'property_filter' => 'buttons',
				'show_counts'     => 'true',
				'filters'         => 'property,unit,source,occasion,rating',
				'per_page'        => 6,
			),
			$atts,
			'jsdw_reviews_directory'
		);
		return Renderer::directory( $atts );
	}

	/**
	 * [jsdw_rating]
	 *
	 * @param array $atts Atts.
	 * @return string
	 */
	public static function rating( $atts ) {
		$atts = shortcode_atts(
			array(
				'property'   => 'current',
				'show_count' => 'true',
			),
			$atts,
			'jsdw_rating'
		);
		$resolved = Resolver::resolve( $atts['property'] );
		if ( $resolved['error'] ) {
			return '';
		}
		return Renderer::rating( $resolved['estate'], 'true' === $atts['show_count'] || '1' === $atts['show_count'] );
	}

	/**
	 * [jsdw_review_form]
	 *
	 * @param array $atts Atts.
	 * @return string
	 */
	public static function form( $atts ) {
		$atts     = shortcode_atts( array( 'property' => 'current' ), $atts, 'jsdw_review_form' );
		$resolved = Resolver::resolve( $atts['property'] );
		return Renderer::form( $resolved['estate'] );
	}
}
