<?php
/**
 * Readable structured data for review pages and individual reviews.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Frontend;

use JSDW\ReviewHub\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * JSON-LD builder. Output stays aligned with the visible review text.
 */
class SchemaMarkup {

	/**
	 * Print JSON-LD when structured data is enabled.
	 *
	 * @param array $graph Graph nodes.
	 */
	public static function print_graph( array $graph ) {
		if ( ! (int) Settings::get( 'schema_enabled', 1 ) ) {
			return;
		}
		$graph = array_values( array_filter( $graph ) );
		if ( ! $graph ) {
			return;
		}
		$payload = array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);
		echo '<script type="application/ld+json">' . wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>';
	}

	/**
	 * Collection graph for a review list.
	 *
	 * @param array      $cards   Public cards with full body.
	 * @param array      $summary Summary tally.
	 * @param array|null $estate  Optional estate scope.
	 * @param string     $page_url Canonical page URL.
	 * @param string     $name    Page name.
	 * @return array
	 */
	public static function collection_graph( array $cards, array $summary, $estate, $page_url, $name ) {
		$graph   = array();
		$list    = array();
		$reviews = array();
		foreach ( $cards as $index => $card ) {
			$review = self::review_node( $card, $estate );
			if ( ! $review ) {
				continue;
			}
			$reviews[] = $review;
			$list[]    = array(
				'@type'    => 'ListItem',
				'position' => $index + 1,
				'url'      => $review['url'],
				'item'     => array(
					'@id' => $review['@id'],
				),
			);
		}

		$page = array(
			'@type'       => 'CollectionPage',
			'@id'         => trailingslashit( $page_url ) . '#reviews',
			'url'         => $page_url,
			'name'        => $name,
			'description' => self::collection_description( $summary, $estate ),
			'mainEntity'  => array(
				'@type'           => 'ItemList',
				'numberOfItems'   => count( $list ),
				'itemListElement' => $list,
			),
		);
		$graph[] = $page;

		$aggregate = self::aggregate_node( $summary, $estate, $page_url );
		if ( $aggregate ) {
			$graph[] = $aggregate;
		}

		return array_merge( $graph, $reviews );
	}

	/**
	 * One Review node.
	 *
	 * @param array      $card   Public card.
	 * @param array|null $estate Optional estate.
	 * @return array|null
	 */
	public static function review_node( array $card, $estate = null ) {
		$body = isset( $card['body'] ) && '' !== $card['body'] ? (string) $card['body'] : (string) ( $card['excerpt'] ?? '' );
		if ( '' === $body ) {
			return null;
		}
		$url = ! empty( $card['review_url'] ) ? (string) $card['review_url'] : Display::review_url( (int) $card['id'] );
		$node = array(
			'@type'      => 'Review',
			'@id'        => $url,
			'url'        => $url,
			'reviewBody' => $body,
			'author'     => array(
				'@type' => 'Person',
				'name'  => (string) ( $card['display_name'] ?? '' ),
			),
		);
		if ( ! empty( $card['title'] ) ) {
			$node['name'] = (string) $card['title'];
		}
		if ( ! empty( $card['review_date'] ) ) {
			$node['datePublished'] = (string) $card['review_date'];
		}
		if ( isset( $card['rating'] ) && null !== $card['rating'] ) {
			$node['reviewRating'] = array(
				'@type'       => 'Rating',
				'ratingValue' => (float) $card['rating'],
				'bestRating'  => 5,
				'worstRating' => 1,
			);
		}
		$item = self::item_reviewed( $card, $estate );
		if ( $item ) {
			$node['itemReviewed'] = $item;
		}
		if ( ! empty( $card['source_label'] ) ) {
			$node['publisher'] = array(
				'@type' => 'Organization',
				'name'  => (string) $card['source_label'],
			);
		}
		return $node;
	}

	/**
	 * Aggregate rating node for a property or portfolio.
	 *
	 * @param array      $summary  Summary.
	 * @param array|null $estate   Estate.
	 * @param string     $page_url Page URL.
	 * @return array|null
	 */
	public static function aggregate_node( array $summary, $estate, $page_url ) {
		$count = isset( $summary['scored_count'] ) ? (int) $summary['scored_count'] : 0;
		$avg   = isset( $summary['average'] ) ? $summary['average'] : null;
		if ( $count < 1 || null === $avg ) {
			return null;
		}
		$item = self::item_reviewed( array( 'estate_name' => $estate ? $estate['display_name'] : get_bloginfo( 'name' ), 'property_url' => $estate ? Display::estate_url( $estate ) : home_url( '/' ) ), $estate );
		if ( ! $item ) {
			return null;
		}
		$item['@id'] = trailingslashit( $page_url ) . '#reviewed-item';
		$item['aggregateRating'] = array(
			'@type'       => 'AggregateRating',
			'ratingValue' => (float) $avg,
			'bestRating'  => 5,
			'worstRating' => 1,
			'reviewCount' => $count,
			'ratingCount' => $count,
		);
		return $item;
	}

	/**
	 * Reviewed item for a card or estate.
	 *
	 * @param array      $card   Card.
	 * @param array|null $estate Estate.
	 * @return array|null
	 */
	private static function item_reviewed( array $card, $estate = null ) {
		$name = '';
		$url  = '';
		if ( is_array( $estate ) ) {
			$name = (string) $estate['display_name'];
			$url  = Display::estate_url( $estate );
		}
		if ( '' === $name && ! empty( $card['estate_name'] ) ) {
			$name = (string) $card['estate_name'];
		}
		if ( '' === $url && ! empty( $card['property_url'] ) ) {
			$url = (string) $card['property_url'];
		}
		if ( '' === $name ) {
			$name = get_bloginfo( 'name' );
		}
		$item = array(
			'@type' => 'LodgingBusiness',
			'name'  => $name,
		);
		if ( $url ) {
			$item['url'] = $url;
		}
		return $item;
	}

	/**
	 * Plain-language collection description for schema and visible intros.
	 *
	 * @param array      $summary Summary.
	 * @param array|null $estate  Estate.
	 * @return string
	 */
	public static function collection_description( array $summary, $estate = null ) {
		$count = isset( $summary['eligible_count'] ) ? (int) $summary['eligible_count'] : 0;
		$avg   = isset( $summary['average'] ) ? $summary['average'] : null;
		$scope = $estate ? (string) $estate['display_name'] : get_bloginfo( 'name' );
		if ( $count && null !== $avg ) {
			if ( \JSDW\ReviewHub\Frontend\Display::is_hospitality() && 1 === $count ) {
				return sprintf(
					/* translators: 1: property or site name 2: average rating */
					__( '%1$s has 1 published guest review with an average rating of %2$s out of 5.', 'jsdw-review-hub' ),
					$scope,
					\JSDW\ReviewHub\Score::format( $avg )
				);
			}
			return sprintf(
				/* translators: 1: property or site name 2: review count 3: average rating */
				__( '%1$s has %2$d published guest reviews with an average rating of %3$s out of 5.', 'jsdw-review-hub' ),
				$scope,
				$count,
				\JSDW\ReviewHub\Score::format( $avg )
			);
		}
		return sprintf(
			/* translators: %s property or site name */
			__( 'Published guest reviews for %s.', 'jsdw-review-hub' ),
			$scope
		);
	}
}
