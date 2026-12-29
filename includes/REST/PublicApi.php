<?php
/**
 * Public read-only REST endpoints and moderated submission.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\REST;

use JSDW\ReviewHub\Clock;
use JSDW\ReviewHub\Import\Ingest;
use JSDW\ReviewHub\Persistence\Repository;
use JSDW\ReviewHub\Schema;
use JSDW\ReviewHub\Summaries\Builder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST registrar.
 */
class PublicApi {

	/**
	 * Register routes.
	 */
	public static function register() {
		register_rest_route(
			'jsdwrh/v1',
			'/reviews',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'collection' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'jsdwrh/v1',
			'/reviews/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'detail' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'jsdwrh/v1',
			'/summary',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'summary' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'jsdwrh/v1',
			'/submit',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'submit' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Published collection.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function collection( $request ) {
		$sort = \JSDW\ReviewHub\Frontend\Display::normalize_sort( (string) $request->get_param( 'sort' ) );
		$limit_param = $request->get_param( 'limit' );
		if ( null === $limit_param || '' === $limit_param ) {
			$limit_param = $request->get_param( 'per_page' );
		}
		$args = array(
			'limit'  => max( 1, min( 24, (int) ( $limit_param ?: 6 ) ) ),
			'sort'   => $sort,
			'cursor' => sanitize_text_field( (string) $request->get_param( 'cursor' ) ),
			'search' => substr( sanitize_text_field( (string) $request->get_param( 'search' ) ), 0, 80 ),
		);
		if ( $request->get_param( 'estate_id' ) ) {
			$args['estate_id'] = absint( $request->get_param( 'estate_id' ) );
		}
		$property_param = $request->get_param( 'jsdwrh_property' ) ? $request->get_param( 'jsdwrh_property' ) : $request->get_param( 'property' );
		if ( $property_param ) {
			$estate = Repository::estate_by_any( sanitize_title( $property_param ) );
			if ( ! $estate || (int) $estate['active'] !== 1 || \JSDW\ReviewHub\Frontend\Display::estate_opted_out( $estate ) ) {
				return new \WP_REST_Response( array( 'items' => array(), 'total' => 0, 'next' => '' ), 200 );
			}
			$args['estate_id'] = (int) $estate['id'];
		}
		if ( $request->get_param( 'unit' ) ) {
			$args['unit_id'] = absint( $request->get_param( 'unit' ) );
		}
		if ( $request->get_param( 'source' ) ) {
			$source = sanitize_key( $request->get_param( 'source' ) );
			if ( ! ( \JSDW\ReviewHub\Frontend\Display::is_hospitality() && \JSDW\ReviewHub\Frontend\Display::hide_unknown_source() && ( '' === $source || 'unknown' === $source ) ) ) {
				$args['source'] = $source;
			}
		}
		if ( $request->get_param( 'occasion' ) ) {
			$args['occasion'] = sanitize_text_field( $request->get_param( 'occasion' ) );
		}
		if ( $request->get_param( 'rating' ) ) {
			$args['rating'] = absint( $request->get_param( 'rating' ) );
		}

		$result = Repository::query_public( $args );
		$map    = Builder::estate_map();
		$items  = array();
		foreach ( $result['items'] as $row ) {
			$estate = isset( $map[ (int) $row['estate_id'] ] ) ? $map[ (int) $row['estate_id'] ] : null;
			if ( $estate && ( ! (int) $estate['active'] || (int) $estate['retired'] ) ) {
				continue;
			}
			$items[] = Repository::public_card( $row, true, $map );
		}

		$estate_id = isset( $args['estate_id'] ) ? (int) $args['estate_id'] : 0;
		$sources   = array();
		$source_keys = \JSDW\ReviewHub\Frontend\Display::is_hospitality()
			? \JSDW\ReviewHub\Frontend\Display::public_sources( $estate_id )
			: Repository::sources( $estate_id );
		foreach ( $source_keys as $source_key ) {
			if ( \JSDW\ReviewHub\Frontend\Display::hide_unknown_source() && ( '' === $source_key || 'unknown' === $source_key ) ) {
				continue;
			}
			$sources[] = array(
				'value' => $source_key,
				'label' => Repository::source_label( $source_key ),
			);
		}
		$response = new \WP_REST_Response(
			array(
				'items'   => $items,
				'total'   => (int) $result['total'],
				'next'    => $result['next'],
				'filters' => array(
					'sources'   => $sources,
					'occasions' => Repository::occasions( $estate_id ),
				),
			),
			200
		);
		$response->header( 'Cache-Control', 'public, max-age=60' );
		return $response;
	}

	/**
	 * Single published review.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function detail( $request ) {
		$row = Repository::public_review( (int) $request['id'] );
		if ( ! $row ) {
			return new \WP_Error( 'jsdwrh_not_found', 'Review not found.', array( 'status' => 404 ) );
		}
		$map    = Builder::estate_map();
		$estate = isset( $map[ (int) $row['estate_id'] ] ) ? $map[ (int) $row['estate_id'] ] : null;
		if ( $estate && ( ! (int) $estate['active'] || (int) $estate['retired'] || \JSDW\ReviewHub\Frontend\Display::estate_opted_out( $estate ) ) ) {
			return new \WP_Error( 'jsdwrh_not_found', 'Review not found.', array( 'status' => 404 ) );
		}
		return new \WP_REST_Response( Repository::public_card( $row, true, $map ), 200 );
	}

	/**
	 * Summary for a scope.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function summary( $request ) {
		$estate_id = absint( $request->get_param( 'estate_id' ) );
		if ( $estate_id ) {
			$estate = Repository::estate_by_any( (string) $estate_id );
			if ( $estate && \JSDW\ReviewHub\Frontend\Display::estate_opted_out( $estate ) ) {
				return new \WP_REST_Response( array( 'average' => null, 'count' => 0 ), 200 );
			}
			$summary = Repository::summary( 'estate', $estate_id );
		} else {
			$summary = Repository::summary( 'portfolio', 0 );
		}
		if ( ! $summary ) {
			return new \WP_REST_Response( array( 'average' => null, 'count' => 0 ), 200 );
		}
		return new \WP_REST_Response(
			array(
				'average' => $summary['average'] ? (float) $summary['average'] : null,
				'count'   => (int) $summary['eligible_count'],
			),
			200
		);
	}

	/**
	 * Moderated direct submission.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function submit( $request ) {
		if ( $request->get_param( 'company' ) ) {
			return new \WP_REST_Response( array( 'ok' => true ), 200 );
		}
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$key = 'jsdwrh_rl_' . md5( $ip );
		$hits = (int) get_transient( $key );
		if ( $hits > 5 ) {
			return new \WP_Error( 'jsdwrh_rate', 'Please wait before submitting another review.', array( 'status' => 429 ) );
		}
		set_transient( $key, $hits + 1, 10 * MINUTE_IN_SECONDS );

		if ( ! $request->get_param( 'consent' ) ) {
			return new \WP_Error( 'jsdwrh_consent', 'Publication consent is required.', array( 'status' => 400 ) );
		}
		$body = sanitize_textarea_field( (string) $request->get_param( 'body' ) );
		$name = sanitize_text_field( (string) $request->get_param( 'display_name' ) );
		if ( strlen( $body ) < 20 || '' === $name ) {
			return new \WP_Error( 'jsdwrh_invalid', 'Please include a display name and a longer review.', array( 'status' => 400 ) );
		}

		$result = Ingest::ingest(
			array(
				'provider'             => 'direct',
				'account_key'          => 'direct',
				'listing_id'           => (string) absint( $request->get_param( 'estate_id' ) ),
				'external_review_id'   => 'direct_' . wp_generate_password( 12, false, false ),
				'origin_source'        => 'direct',
				'estate_id'            => absint( $request->get_param( 'estate_id' ) ),
				'display_name'         => $name,
				'title'                => sanitize_text_field( (string) $request->get_param( 'title' ) ),
				'body'                 => $body,
				'rating'               => absint( $request->get_param( 'rating' ) ),
				'rating_scale'         => 5,
				'review_date'          => gmdate( 'Y-m-d' ),
				'date_precision'       => 'day',
				'moderation'           => 'pending',
				'publication_eligible' => 0,
			)
		);

		return new \WP_REST_Response(
			array(
				'ok'      => true,
				'message' => 'Thank you. Your review is pending moderation.',
				'id'      => $result['review_id'],
			),
			201
		);
	}
}
