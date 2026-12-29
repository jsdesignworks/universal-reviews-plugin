<?php
/**
 * Front-end display helpers for filters, colors, sort, and property links.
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
 * Display settings used by templates and assets.
 */
class Display {

	/**
	 * Allowed public sort keys.
	 *
	 * @return string[]
	 */
	public static function sorts() {
		return array( 'direct', 'newest', 'oldest', 'highest', 'lowest' );
	}

	/**
	 * Default sort for this site.
	 *
	 * @return string
	 */
	public static function default_sort() {
		if ( self::is_hospitality() ) {
			return 'newest';
		}
		$sort = sanitize_key( (string) Settings::get( 'default_sort', 'direct' ) );
		return in_array( $sort, self::sorts(), true ) ? $sort : 'direct';
	}

	/**
	 * Sort keys shown on the public directory and property dialog.
	 * Hospitality keeps Direct in the source filter, not in sort.
	 *
	 * @return string[]
	 */
	public static function public_sorts() {
		if ( self::is_hospitality() ) {
			return array( 'newest', 'oldest', 'highest', 'lowest' );
		}
		return self::sorts();
	}

	/**
	 * Normalize a requested sort value.
	 *
	 * @param string $sort Requested sort.
	 * @return string
	 */
	public static function normalize_sort( $sort ) {
		$sort = sanitize_key( (string) $sort );
		return in_array( $sort, self::public_sorts(), true ) ? $sort : self::default_sort();
	}

	/**
	 * Public source keys for filters. Direct comes first when it exists.
	 * Unknown stays out when a site hides that source.
	 *
	 * @param int $estate_id Optional estate ID.
	 * @return string[]
	 */
	public static function public_sources( $estate_id = 0 ) {
		$sources = array();
		$direct  = false;
		foreach ( Repository::sources( (int) $estate_id ) as $source_key ) {
			$source_key = sanitize_key( (string) $source_key );
			if ( '' === $source_key ) {
				continue;
			}
			if ( self::hide_unknown_source() && 'unknown' === $source_key ) {
				continue;
			}
			if ( self::is_hospitality() && 'direct' === $source_key ) {
				$direct = true;
				continue;
			}
			$sources[] = $source_key;
		}
		if ( $direct ) {
			array_unshift( $sources, 'direct' );
		}
		return $sources;
	}

	/**
	 * Color setting map: setting key => CSS variable and default.
	 *
	 * @return array<string,array{var:string,default:string,label:string}>
	 */
	public static function color_fields() {
		return array(
			'color_stars'        => array(
				'var'     => '--jsdwrh-gold',
				'default' => '#C6A76E',
				'label'   => __( 'Stars', 'jsdw-review-hub' ),
			),
			'color_heading'      => array(
				'var'     => '--jsdwrh-heading',
				'default' => '#162A49',
				'label'   => __( 'Headings', 'jsdw-review-hub' ),
			),
			'color_title'        => array(
				'var'     => '--jsdwrh-title',
				'default' => '#162A49',
				'label'   => __( 'Review titles', 'jsdw-review-hub' ),
			),
			'color_description'  => array(
				'var'     => '--jsdwrh-description',
				'default' => '#24384C',
				'label'   => __( 'Review descriptions', 'jsdw-review-hub' ),
			),
			'color_label'        => array(
				'var'     => '--jsdwrh-label',
				'default' => '#735927',
				'label'   => __( 'Eyebrow labels', 'jsdw-review-hub' ),
			),
			'color_muted'        => array(
				'var'     => '--jsdwrh-muted',
				'default' => '#3D5163',
				'label'   => __( 'Muted text', 'jsdw-review-hub' ),
			),
			'color_source'       => array(
				'var'     => '--jsdwrh-source',
				'default' => '#305E90',
				'label'   => __( 'Source labels', 'jsdw-review-hub' ),
			),
			'color_estate'       => array(
				'var'     => '--jsdwrh-estate',
				'default' => '#735927',
				'label'   => __( 'Property names', 'jsdw-review-hub' ),
			),
			'color_name'         => array(
				'var'     => '--jsdwrh-name',
				'default' => '#162A49',
				'label'   => __( 'Guest names', 'jsdw-review-hub' ),
			),
			'color_link'         => array(
				'var'     => '--jsdwrh-link',
				'default' => '#305E90',
				'label'   => __( 'Links', 'jsdw-review-hub' ),
			),
			'color_button_bg'    => array(
				'var'     => '--jsdwrh-navy',
				'default' => '#132B47',
				'label'   => __( 'Button background', 'jsdw-review-hub' ),
			),
			'color_button_text'  => array(
				'var'     => '--jsdwrh-button-text',
				'default' => '#FFFFFF',
				'label'   => __( 'Button text', 'jsdw-review-hub' ),
			),
			'color_card_bg'      => array(
				'var'     => '--jsdwrh-card-bg',
				'default' => '#FFFFFF',
				'label'   => __( 'Card background', 'jsdw-review-hub' ),
			),
			'color_border'       => array(
				'var'     => '--jsdwrh-line',
				'default' => '#DFE5ED',
				'label'   => __( 'Borders', 'jsdw-review-hub' ),
			),
			'color_surface'      => array(
				'var'     => '--jsdwrh-surface',
				'default' => '#F1F2F3',
				'label'   => __( 'Surface background', 'jsdw-review-hub' ),
			),
		);
	}

	/**
	 * Sanitized color value.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	public static function color( $key ) {
		$fields = self::color_fields();
		$default = isset( $fields[ $key ] ) ? $fields[ $key ]['default'] : '#162A49';
		$value   = sanitize_hex_color( (string) Settings::get( $key, $default ) );
		return $value ? $value : $default;
	}

	/**
	 * Inline CSS custom properties for the current palette.
	 *
	 * @return string
	 */
	public static function inline_css() {
		$rules = array();
		foreach ( self::color_fields() as $key => $field ) {
			$rules[] = $field['var'] . ':' . self::color( $key );
		}
		$rules[] = '--jsdwrh-accent:' . self::color( 'color_link' );
		return '.jsdwrh-root{' . implode( ';', $rules ) . '}';
	}

	/**
	 * Whether the property filter is enabled.
	 *
	 * @param array $args Optional shortcode args.
	 * @return bool
	 */
	public static function property_filter_enabled( array $args = array() ) {
		if ( isset( $args['property_filter'] ) ) {
			$mode = sanitize_key( (string) $args['property_filter'] );
			if ( in_array( $mode, array( 'none', 'off', 'false', '0' ), true ) ) {
				return false;
			}
			if ( in_array( $mode, array( 'dropdown', 'select', 'buttons', 'pills' ), true ) ) {
				return true;
			}
		}
		return (int) Settings::get( 'property_filter_enabled', 1 ) === 1;
	}

	/**
	 * Whether property pills should render.
	 *
	 * @param array $args Optional shortcode args.
	 * @return bool
	 */
	public static function property_pills_enabled( array $args = array() ) {
		if ( ! self::property_filter_enabled( $args ) ) {
			return false;
		}
		if ( isset( $args['property_filter'] ) ) {
			$mode = sanitize_key( (string) $args['property_filter'] );
			if ( in_array( $mode, array( 'buttons', 'pills' ), true ) ) {
				return true;
			}
			if ( in_array( $mode, array( 'dropdown', 'select' ), true ) ) {
				return false;
			}
		}
		return (int) Settings::get( 'property_pills_enabled', 0 ) === 1;
	}

	/**
	 * Whether the current request is a mapped property page.
	 *
	 * @return bool
	 */
	public static function is_property_page() {
		if ( ! is_singular() ) {
			return false;
		}
		$post_id = get_the_ID();
		if ( ! $post_id ) {
			return false;
		}
		$resolved = Resolver::from_post( (int) $post_id );
		return empty( $resolved['error'] ) && ! empty( $resolved['estate'] );
	}

	/**
	 * Public URL for an estate, or empty when none is mapped.
	 *
	 * @param array|null $estate Estate row.
	 * @return string
	 */
	public static function estate_url( $estate ) {
		if ( ! is_array( $estate ) ) {
			return '';
		}
		$post_id = isset( $estate['wp_post_id'] ) ? (int) $estate['wp_post_id'] : 0;
		if ( $post_id ) {
			$url = get_permalink( $post_id );
			if ( $url ) {
				return $url;
			}
		}
		$slug = isset( $estate['public_slug'] ) ? (string) $estate['public_slug'] : '';
		$type = Discovery::property_post_type();
		if ( $slug && $type ) {
			$post = get_page_by_path( $slug, OBJECT, $type );
			if ( $post && 'publish' === $post->post_status ) {
				$url = get_permalink( $post );
				if ( $url ) {
					return $url;
				}
			}
		}
		return '';
	}

	/**
	 * Addressable URL for one published review.
	 *
	 * @param int $review_id Review ID.
	 * @return string
	 */
	public static function review_url( $review_id ) {
		$review_id = (int) $review_id;
		$base      = Resolver::testimonials_url();
		if ( ! $base ) {
			$base = get_permalink();
		}
		if ( ! $base ) {
			$base = home_url( '/' );
		}
		return add_query_arg( 'jsdwrh_review', $review_id, $base ) . '#review-' . $review_id;
	}

	/**
	 * Estate row from a public card.
	 *
	 * @param array $card    Card.
	 * @param array $estates Estate map.
	 * @return array|null
	 */
	public static function card_estate( array $card, array $estates = array() ) {
		$id = isset( $card['estate_id'] ) ? (int) $card['estate_id'] : 0;
		if ( $id && isset( $estates[ $id ] ) ) {
			return $estates[ $id ];
		}
		if ( $id ) {
			return Repository::estate_by_any( (string) $id );
		}
		return null;
	}

	/**
	 * Presentation preset. Classic stays the default for every install.
	 *
	 * @return string
	 */
	public static function presentation() {
		$preset = sanitize_key( (string) apply_filters( 'jsdwrh_presentation', 'classic' ) );
		return 'hospitality' === $preset ? 'hospitality' : 'classic';
	}

	/**
	 * Whether the hospitality presentation is active.
	 *
	 * @return bool
	 */
	public static function is_hospitality() {
		return 'hospitality' === self::presentation();
	}

	/**
	 * Directory page size. Default remains the stored setting.
	 *
	 * @param int $requested Optional shortcode override.
	 * @return int
	 */
	public static function directory_per_page( $requested = 0 ) {
		$stored = (int) Settings::get( 'directory_per_page', 6 );
		$size   = $requested > 0 ? (int) $requested : $stored;
		$size   = (int) apply_filters( 'jsdwrh_directory_per_page', $size );
		return max( 1, min( 24, $size ) );
	}

	/**
	 * Hide an unknown source label when a site asks for that.
	 *
	 * @return bool
	 */
	public static function hide_unknown_source() {
		return (bool) apply_filters( 'jsdwrh_hide_unknown_source', false );
	}

	/**
	 * Format a public count with thousands separators.
	 *
	 * @param int $count Count.
	 * @return string
	 */
	public static function format_count( $count ) {
		return number_format_i18n( (int) $count );
	}

	/**
	 * Count plus review or reviews. Hospitality uses the singular for one review.
	 *
	 * @param int $count Review count.
	 * @return string
	 */
	public static function review_count_label( $count ) {
		$count = (int) $count;
		$noun  = ( self::is_hospitality() && 1 === $count ) ? __( 'review', 'jsdw-review-hub' ) : __( 'reviews', 'jsdw-review-hub' );
		return self::format_count( $count ) . ' ' . $noun;
	}

	/**
	 * Guest-facing sort label.
	 *
	 * @param string $sort Sort key.
	 * @return string
	 */
	public static function sort_label( $sort ) {
		$labels = array(
			'direct'  => __( 'Direct reviews first', 'jsdw-review-hub' ),
			'newest'  => __( 'Most recent', 'jsdw-review-hub' ),
			'oldest'  => __( 'Oldest first', 'jsdw-review-hub' ),
			'highest' => __( 'Highest rated', 'jsdw-review-hub' ),
			'lowest'  => __( 'Lowest rated', 'jsdw-review-hub' ),
		);
		return isset( $labels[ $sort ] ) ? $labels[ $sort ] : $labels['newest'];
	}

	/**
	 * Whether an estate is opted out of public review surfaces.
	 *
	 * @param array|null $estate Estate row.
	 * @return bool
	 */
	public static function estate_opted_out( $estate ) {
		if ( ! is_array( $estate ) ) {
			return false;
		}
		if ( ! empty( $estate['opt_out'] ) ) {
			return true;
		}
		$opt_out = array_map( 'intval', (array) Settings::get( 'opt_out_estates', array() ) );
		return in_array( (int) $estate['id'], $opt_out, true );
	}
}
