<?php
/**
 * Server-side renderer shared by shortcodes and admin previews.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Frontend;

use JSDW\ReviewHub\Persistence\Repository;
use JSDW\ReviewHub\Score;
use JSDW\ReviewHub\Settings;
use JSDW\ReviewHub\Summaries\Builder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renderer.
 */
class Renderer {

	/**
	 * Unique instance counter.
	 *
	 * @var int
	 */
	private static $seq = 0;

	/**
	 * Render a property or homepage rail.
	 *
	 * @param array $args Args.
	 * @return string
	 */
	public static function rail( array $args ) {
		Assets::need();
		++self::$seq;
		$uid     = 'jsdwrh-' . self::$seq . '-' . wp_unique_id();
		$layout  = $args['layout'];
		$home    = ( 'carousel' === $layout || 'portfolio' === ( $args['scope'] ?? '' ) );
		$estate  = $args['estate'] ?? null;
		$unit    = $args['unit'] ?? null;
		$payload = null;

		if ( $home ) {
			$payload = Repository::rail( 'portfolio', 0, 'carousel' );
			if ( ! $payload ) {
				$payload = Builder::homepage_rail();
			}
		} else {
			if ( ! $estate ) {
				return self::empty_state( __( 'Reviews are not available for this property.', 'jsdw-review-hub' ) );
			}
			if ( Display::estate_opted_out( $estate ) ) {
				return '';
			}
			$scope_type = $unit ? 'unit' : 'estate';
			$scope_id   = $unit ? (int) $unit['id'] : (int) $estate['id'];
			$payload    = Repository::rail( $scope_type, $scope_id, 'property' );
			if ( ! $payload ) {
				$payload = Builder::property_rail( (int) $estate['id'], $unit ? (int) $unit['id'] : 0 );
			}
		}

		$cards   = isset( $payload['cards'] ) ? $payload['cards'] : array();
		$summary = isset( $payload['summary'] ) ? $payload['summary'] : array();
		$heading = isset( $payload['heading'] ) ? $payload['heading'] : 'empty';
		$label   = $home ? __( 'Across our properties', 'jsdw-review-hub' ) : ( $estate ? $estate['display_name'] : '' );
		if ( Display::is_hospitality() ) {
			$title = ( 'recent' === $heading ) ? __( 'Recent guest reviews', 'jsdw-review-hub' ) : __( 'Guest reviews', 'jsdw-review-hub' );
		} else {
			$title = ( 'recent' === $heading ) ? __( 'Recent guest reviews', 'jsdw-review-hub' ) : __( 'Five-star stays', 'jsdw-review-hub' );
		}
		$avg     = isset( $summary['average'] ) ? $summary['average'] : null;
		$count   = isset( $summary['eligible_count'] ) ? (int) $summary['eligible_count'] : 0;
		$reviews_url = Resolver::testimonials_url();
		$link_properties = (bool) $home;
		$map = Builder::estate_map();
		foreach ( $cards as $index => $card ) {
			if ( empty( $card['id'] ) ) {
				continue;
			}
			// Cached rail payloads can predate site filters such as hidden unknown sources.
			$row = Repository::public_review( (int) $card['id'] );
			if ( $row ) {
				$cards[ $index ] = Repository::public_card( $row, true, $map );
			}
		}
		$page_url = $estate ? Display::estate_url( $estate ) : ( $reviews_url ? $reviews_url : home_url( '/' ) );
		if ( ! $page_url ) {
			$page_url = home_url( '/' );
		}

		ob_start();
		include JSDWRH_PATH . 'templates/rail.php';
		SchemaMarkup::print_graph(
			SchemaMarkup::collection_graph(
				$cards,
				is_array( $summary ) ? $summary : array(),
				$estate,
				$page_url,
				$home ? __( 'Guest reviews', 'jsdw-review-hub' ) : ( $estate ? $estate['display_name'] . ' ' . __( 'guest reviews', 'jsdw-review-hub' ) : __( 'Guest reviews', 'jsdw-review-hub' ) )
			)
		);
		return (string) ob_get_clean();
	}

	/**
	 * Directory renderer.
	 *
	 * @param array $args Args.
	 * @return string
	 */
	public static function directory( array $args ) {
		Assets::need();
		++self::$seq;
		$uid = 'jsdwrh-dir-' . self::$seq . '-' . wp_unique_id();

		$estates = Repository::estates();
		$counts  = array();
		$all     = Repository::summary( 'directory', 0 );
		if ( ! $all ) {
			Builder::write_directory_counts();
			$all = Repository::summary( 'directory', 0 );
		}
		$all_count   = $all ? (int) $all['button_count'] : 0;
		$estate_sums = Repository::summaries_by_type( 'directory_estate' );
		$public_estates = array();
		foreach ( $estates as $estate ) {
			if ( Display::estate_opted_out( $estate ) ) {
				continue;
			}
			$sum = isset( $estate_sums[ (int) $estate['id'] ] ) ? $estate_sums[ (int) $estate['id'] ] : null;
			$counts[ (int) $estate['id'] ] = $sum ? (int) $sum['button_count'] : 0;
			$public_estates[] = $estate;
		}
		$estates = $public_estates;
		if ( Display::is_hospitality() ) {
			usort(
				$estates,
				static function ( $left, $right ) {
					return strcasecmp( (string) $left['display_name'], (string) $right['display_name'] );
				}
			);
		}

		$selected_slug = '';
		if ( isset( $_GET['jsdwrh_property'] ) ) {
			$selected_slug = sanitize_title( wp_unslash( $_GET['jsdwrh_property'] ) );
		} elseif ( isset( $_GET['property'] ) && ! get_query_var( 'property' ) ) {
			$selected_slug = sanitize_title( wp_unslash( $_GET['property'] ) );
		}
		$selected      = null;
		if ( $selected_slug ) {
			$selected = Repository::estate_by_any( $selected_slug );
			if ( ! $selected || Display::estate_opted_out( $selected ) ) {
				$selected      = null;
				$selected_slug = '';
			}
		}

		$requested_page = isset( $args['per_page'] ) ? (int) $args['per_page'] : 0;
		$query_args = array(
			'limit' => Display::directory_per_page( $requested_page ),
			'sort'  => Display::normalize_sort( isset( $_GET['sort'] ) ? wp_unslash( $_GET['sort'] ) : '' ),
		);
		if ( $selected ) {
			$query_args['estate_id'] = (int) $selected['id'];
		}
		if ( ! empty( $_GET['unit'] ) ) {
			$query_args['unit_id'] = absint( $_GET['unit'] );
		}
		if ( ! empty( $_GET['source'] ) ) {
			$source = sanitize_key( wp_unslash( $_GET['source'] ) );
			if ( ! ( Display::is_hospitality() && Display::hide_unknown_source() && ( '' === $source || 'unknown' === $source ) ) ) {
				$query_args['source'] = $source;
			}
		}
		if ( ! empty( $_GET['occasion'] ) ) {
			$query_args['occasion'] = sanitize_text_field( wp_unslash( $_GET['occasion'] ) );
		}
		if ( ! empty( $_GET['rating'] ) ) {
			$query_args['rating'] = (int) $_GET['rating'];
		}
		if ( ! empty( $_GET['q'] ) ) {
			$query_args['search'] = sanitize_text_field( wp_unslash( $_GET['q'] ) );
		}
		if ( ! empty( $args['category'] ) ) {
			$query_args['category'] = sanitize_key( $args['category'] );
		}

		$result = Repository::query_public( $query_args );
		$map    = Builder::estate_map();
		$cards  = array();
		foreach ( $result['items'] as $row ) {
			$cards[] = Repository::public_card( $row, true, $map );
		}

		$featured_review = null;
		if ( ! empty( $_GET['jsdwrh_review'] ) ) {
			$featured_row = Repository::public_review( absint( $_GET['jsdwrh_review'] ) );
			if ( $featured_row ) {
				$featured_review = Repository::public_card( $featured_row, true, $map );
			}
		}

		$filter_enabled = Display::property_filter_enabled( $args );
		$pills_enabled  = Display::property_pills_enabled( $args );
		$link_properties = ! Display::is_property_page();
		$sort           = $query_args['sort'];
		$per_page       = (int) $query_args['limit'];
		$presentation   = Display::presentation();
		$show_intro     = (bool) apply_filters( 'jsdwrh_directory_show_intro', true );
		$summary        = $selected ? Repository::summary( 'estate', (int) $selected['id'] ) : Repository::summary( 'portfolio', 0 );
		if ( ! $summary ) {
			$summary = $all ? $all : array();
		}
		$page_url = Resolver::testimonials_url();
		if ( ! $page_url ) {
			$page_url = get_permalink() ? get_permalink() : home_url( '/' );
		}

		ob_start();
		$directory_template = Display::is_hospitality() ? 'templates/directory-hospitality.php' : 'templates/directory.php';
		include JSDWRH_PATH . $directory_template;
		$schema_cards = $cards;
		if ( $featured_review ) {
			array_unshift( $schema_cards, $featured_review );
		}
		SchemaMarkup::print_graph(
			SchemaMarkup::collection_graph(
				$schema_cards,
				is_array( $summary ) ? $summary : array(),
				$selected,
				$page_url,
				__( 'Guest reviews', 'jsdw-review-hub' )
			)
		);
		return (string) ob_get_clean();
	}

	/**
	 * Rating badge.
	 *
	 * @param array|null $estate Estate.
	 * @param bool       $show_count Show count.
	 * @return string
	 */
	public static function rating( $estate, $show_count = true ) {
		if ( ! $estate ) {
			return '';
		}
		$summary = Repository::summary( 'estate', (int) $estate['id'] );
		if ( ! $summary || ! $summary['scored_count'] ) {
			return '<span class="jsdwrh-rating jsdwrh-rating--empty">' . esc_html__( 'No rating yet', 'jsdw-review-hub' ) . '</span>';
		}
		$html = '<span class="jsdwrh-rating"><span class="jsdwrh-stars" aria-hidden="true">★</span> <b>' . esc_html( Score::format( $summary['average'] ) ) . '</b> / 5';
		if ( $show_count ) {
			$html .= ' · ' . esc_html( (string) (int) $summary['eligible_count'] ) . ' ' . esc_html__( 'reviews', 'jsdw-review-hub' );
		}
		$html .= '</span>';
		return $html;
	}

	/**
	 * Empty state.
	 *
	 * @param string $message Message.
	 * @return string
	 */
	public static function empty_state( $message ) {
		return '<div class="jsdwrh-empty">' . esc_html( $message ) . '</div>';
	}

	/**
	 * Direct review form.
	 *
	 * @param array|null $estate Estate.
	 * @return string
	 */
	public static function form( $estate ) {
		Assets::need();
		if ( ! Settings::get( 'direct_form_enabled', 1 ) ) {
			return '';
		}
		ob_start();
		include JSDWRH_PATH . 'templates/form.php';
		return (string) ob_get_clean();
	}

	/**
	 * Directory button label, configurable per estate.
	 *
	 * @param array $estate Estate row.
	 * @return string
	 */
	public static function button_label( array $estate ) {
		$labels = \JSDW\ReviewHub\Settings::get( 'estate_labels', array() );
		if ( ! empty( $labels[ $estate['estate_key'] ] ) ) {
			return (string) $labels[ $estate['estate_key'] ];
		}
		$aliases = json_decode( (string) ( $estate['aliases'] ?? '' ), true );
		if ( is_array( $aliases ) && ! empty( $aliases['button_label'] ) ) {
			return (string) $aliases['button_label'];
		}
		return (string) $estate['display_name'];
	}

	/**
	 * Star markup.
	 *
	 * @param float|null $rating Rating.
	 * @return string
	 */
	public static function stars( $rating ) {
		if ( null === $rating ) {
			return '';
		}
		$label = sprintf( /* translators: %s rating */ __( '%s out of 5 stars', 'jsdw-review-hub' ), (string) $rating );
		if ( Display::is_hospitality() ) {
			$pct = max( 0, min( 100, ( (float) $rating / 5 ) * 100 ) );
			return '<span class="jsdwrh-stars jsdwrh-stars--meter" role="img" aria-label="' . esc_attr( $label ) . '"><span class="jsdwrh-stars-track" aria-hidden="true"><span class="jsdwrh-stars-fill" style="width:' . esc_attr( (string) round( $pct, 2 ) ) . '%"></span></span></span>';
		}
		$full = (int) round( (float) $rating );
		$full = max( 0, min( 5, $full ) );
		return '<span class="jsdwrh-stars" aria-label="' . esc_attr( $label ) . '">' . str_repeat( '★', $full ) . str_repeat( '☆', 5 - $full ) . '</span>';
	}
}
