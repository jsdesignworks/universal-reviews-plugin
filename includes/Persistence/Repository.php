<?php
/**
 * Data access for plugin tables.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Persistence;

use JSDW\ReviewHub\Clock;
use JSDW\ReviewHub\IDs;
use JSDW\ReviewHub\Schema;
use JSDW\ReviewHub\Score;
use JSDW\ReviewHub\Text;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Repository.
 */
class Repository {

	/**
	 * Active estates in display order.
	 *
	 * @param bool $include_inactive Include inactive.
	 * @return array
	 */
	public static function estates( $include_inactive = false ) {
		global $wpdb;
		$table = Schema::table( 'estates' );
		$sql   = "SELECT * FROM {$table}";
		if ( ! $include_inactive ) {
			$sql .= ' WHERE active = 1 AND retired = 0';
		}
		$sql .= ' ORDER BY sort_order ASC, display_name ASC';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return $wpdb->get_results( $sql, ARRAY_A ) ?: array();
	}

	/**
	 * Estate IDs hidden from public review queries.
	 *
	 * @return int[]
	 */
	public static function opted_out_estate_ids() {
		$ids = array();
		foreach ( self::estates( true ) as $estate ) {
			if ( \JSDW\ReviewHub\Frontend\Display::estate_opted_out( $estate ) ) {
				$ids[] = (int) $estate['id'];
			}
		}
		return $ids;
	}

	/**
	 * Estate by slug, key, or ID.
	 *
	 * @param string $value Identifier.
	 * @return array|null
	 */
	public static function estate_by_any( $value ) {
		global $wpdb;
		$table = Schema::table( 'estates' );
		$value = (string) $value;
		if ( ctype_digit( $value ) ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d OR wp_post_id = %d", (int) $value, (int) $value ), ARRAY_A );
			if ( $row ) {
				return $row;
			}
		}
		return $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE public_slug = %s OR estate_key = %s", $value, $value ),
			ARRAY_A
		);
	}

	/**
	 * Units for an estate.
	 *
	 * @param int $estate_id Estate ID.
	 * @return array
	 */
	public static function units_for_estate( $estate_id ) {
		global $wpdb;
		$table = Schema::table( 'units' );
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE estate_id = %d ORDER BY display_name ASC", (int) $estate_id ),
			ARRAY_A
		) ?: array();
	}

	/**
	 * Summary row.
	 *
	 * @param string $scope_type Scope type.
	 * @param int    $scope_id   Scope ID.
	 * @return array|null
	 */
	public static function summaries_by_type( $scope_type ) {
		global $wpdb;
		$table = Schema::table( 'summaries' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE scope_type = %s", $scope_type ),
			ARRAY_A
		) ?: array();
		$map = array();
		foreach ( $rows as $row ) {
			$map[ (int) $row['scope_id'] ] = $row;
		}
		return $map;
	}

	/**
	 * Summary row.
	 *
	 * @param string $scope_type Scope type.
	 * @param int    $scope_id   Scope ID.
	 * @return array|null
	 */
	public static function summary( $scope_type, $scope_id ) {
		global $wpdb;
		$table = Schema::table( 'summaries' );
		return $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE scope_type = %s AND scope_id = %d", $scope_type, (int) $scope_id ),
			ARRAY_A
		);
	}

	/**
	 * Rail payload.
	 *
	 * @param string $scope_type Scope type.
	 * @param int    $scope_id   Scope ID.
	 * @param string $layout     Layout.
	 * @return array|null
	 */
	public static function rail( $scope_type, $scope_id, $layout ) {
		global $wpdb;
		$table = Schema::table( 'rails' );
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE scope_type = %s AND scope_id = %d AND layout = %s",
				$scope_type,
				(int) $scope_id,
				$layout
			),
			ARRAY_A
		);
		if ( ! $row ) {
			return null;
		}
		$payload = json_decode( (string) $row['payload'], true );
		return is_array( $payload ) ? $payload : null;
	}

	/**
	 * Public review by ID. Unpublished and ineligible records fail closed.
	 *
	 * @param int $id Review ID.
	 * @return array|null
	 */
	public static function public_review( $id ) {
		global $wpdb;
		$table = Schema::table( 'reviews' );
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE id = %d AND published = 1 AND eligible = 1 AND moderation = 'approved'",
				(int) $id
			),
			ARRAY_A
		);
		if ( ! $row ) {
			return null;
		}
		if ( ! empty( $row['expires_at'] ) && $row['expires_at'] < Clock::utc_now() ) {
			return null;
		}
		$estate = self::estate_by_any( (string) (int) $row['estate_id'] );
		if ( $estate && \JSDW\ReviewHub\Frontend\Display::estate_opted_out( $estate ) ) {
			return null;
		}
		return $row;
	}

	/**
	 * Query published reviews with keyset pagination.
	 *
	 * @param array $args Query args.
	 * @return array{items:array,next:string,total:int}
	 */
	public static function query_public( array $args ) {
		global $wpdb;
		$table = Schema::table( 'reviews' );

		$where  = array( 'published = 1', 'eligible = 1', "moderation = 'approved'", '(expires_at IS NULL OR expires_at > %s)' );
		$params = array( Clock::utc_now() );

		if ( ! empty( $args['estate_id'] ) ) {
			$estate = self::estate_by_any( (string) (int) $args['estate_id'] );
			if ( $estate && \JSDW\ReviewHub\Frontend\Display::estate_opted_out( $estate ) ) {
				return array(
					'items' => array(),
					'next'  => '',
					'total' => 0,
				);
			}
			$where[]  = 'estate_id = %d';
			$params[] = (int) $args['estate_id'];
		} else {
			$blocked = self::opted_out_estate_ids();
			if ( $blocked ) {
				$where[] = 'estate_id NOT IN (' . implode( ',', $blocked ) . ')';
			}
		}
		if ( isset( $args['unit_id'] ) && '' !== $args['unit_id'] && null !== $args['unit_id'] ) {
			$where[]  = 'unit_id = %d';
			$params[] = (int) $args['unit_id'];
		}
		if ( ! empty( $args['source'] ) ) {
			$where[]  = 'origin_source = %s';
			$params[] = sanitize_key( $args['source'] );
		}
		if ( ! empty( $args['occasion'] ) ) {
			$where[]  = 'occasion = %s';
			$params[] = sanitize_text_field( $args['occasion'] );
		}
		if ( ! empty( $args['category'] ) ) {
			$where[]  = 'tags LIKE %s';
			$params[] = '%' . $wpdb->esc_like( sanitize_key( $args['category'] ) ) . '%';
		}
		if ( isset( $args['rating'] ) && '' !== $args['rating'] ) {
			$where[]  = 'stars_normalized >= %f AND stars_normalized < %f';
			$params[] = (float) $args['rating'];
			$params[] = (float) $args['rating'] + 1;
		}
		if ( ! empty( $args['experience_type'] ) ) {
			$where[]  = 'experience_type = %s';
			$params[] = sanitize_key( $args['experience_type'] );
		} else {
			$where[] = "experience_type = 'overnight'";
		}
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( sanitize_text_field( $args['search'] ) ) . '%';
			$where[]  = '(display_name LIKE %s OR title LIKE %s OR body LIKE %s OR occasion LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		if ( ! empty( $args['five_star_only'] ) ) {
			$where[] = 'stars_normalized >= 4.999';
		}

		$sort = \JSDW\ReviewHub\Frontend\Display::normalize_sort( isset( $args['sort'] ) ? $args['sort'] : '' );
		$order_map = array(
			'direct'  => "CASE WHEN origin_source = 'direct' THEN 0 ELSE 1 END ASC, review_date DESC, id DESC",
			'newest'  => 'review_date DESC, id DESC',
			'oldest'  => 'review_date ASC, id ASC',
			'highest' => 'stars_normalized DESC, review_date DESC, id DESC',
			'lowest'  => 'stars_normalized ASC, review_date DESC, id DESC',
		);
		$order = isset( $order_map[ $sort ] ) ? $order_map[ $sort ] : $order_map['direct'];

		$limit = isset( $args['limit'] ) ? max( 1, min( 24, (int) $args['limit'] ) ) : 6;

		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE " . implode( ' AND ', $where );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) );

		$cursor_sql = '';
		if ( ! empty( $args['cursor'] ) ) {
			$decoded = json_decode( base64_decode( (string) $args['cursor'] ), true );
			if ( is_array( $decoded ) && isset( $decoded['id'] ) ) {
				if ( 'direct' === $sort ) {
					$last_direct = ( isset( $decoded['source'] ) && 'direct' === $decoded['source'] );
					if ( $last_direct ) {
						$cursor_sql = " AND ((origin_source = 'direct' AND (review_date < %s OR (review_date = %s AND id < %d) OR (review_date IS NULL AND id < %d))) OR origin_source <> 'direct')";
						$params[]   = $decoded['date'];
						$params[]   = $decoded['date'];
						$params[]   = (int) $decoded['id'];
						$params[]   = (int) $decoded['id'];
					} else {
						$cursor_sql = " AND origin_source <> 'direct' AND (review_date < %s OR (review_date = %s AND id < %d) OR (review_date IS NULL AND id < %d))";
						$params[]   = $decoded['date'];
						$params[]   = $decoded['date'];
						$params[]   = (int) $decoded['id'];
						$params[]   = (int) $decoded['id'];
					}
				} elseif ( 'oldest' === $sort ) {
					$cursor_sql = ' AND (review_date > %s OR (review_date = %s AND id > %d) OR (review_date IS NULL AND id > %d))';
					$params[]   = $decoded['date'];
					$params[]   = $decoded['date'];
					$params[]   = (int) $decoded['id'];
					$params[]   = (int) $decoded['id'];
				} elseif ( 'highest' === $sort || 'lowest' === $sort ) {
					$cmp        = 'highest' === $sort ? '<' : '>';
					$cursor_sql = " AND (stars_normalized {$cmp} %f OR (stars_normalized = %f AND (review_date < %s OR (review_date = %s AND id < %d))))";
					$params[]   = (float) $decoded['stars'];
					$params[]   = (float) $decoded['stars'];
					$params[]   = $decoded['date'];
					$params[]   = $decoded['date'];
					$params[]   = (int) $decoded['id'];
				} else {
					$cursor_sql = ' AND (review_date < %s OR (review_date = %s AND id < %d) OR (review_date IS NULL AND id < %d))';
					$params[]   = $decoded['date'];
					$params[]   = $decoded['date'];
					$params[]   = (int) $decoded['id'];
					$params[]   = (int) $decoded['id'];
				}
			}
		}

		$sql = "SELECT * FROM {$table} WHERE " . implode( ' AND ', $where ) . $cursor_sql . " ORDER BY {$order} LIMIT %d";
		$params[] = $limit + 1;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ) ?: array();

		$next = '';
		if ( count( $rows ) > $limit ) {
			$rows = array_slice( $rows, 0, $limit );
			$last = end( $rows );
			$next = base64_encode(
				wp_json_encode(
					array(
						'id'     => (int) $last['id'],
						'date'   => $last['review_date'],
						'stars'  => $last['stars_normalized'],
						'source' => $last['origin_source'],
					)
				)
			);
		}

		return array(
			'items' => $rows,
			'next'  => $next,
			'total' => $total,
		);
	}

	/**
	 * Upsert estate from preview data.
	 *
	 * @param array $data Estate data.
	 * @return int
	 */
	public static function upsert_estate( array $data ) {
		global $wpdb;
		$table = Schema::table( 'estates' );
		$now   = Clock::utc_now();
		$key   = sanitize_key( $data['estate_key'] );
		$exist = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE estate_key = %s", $key ) );

		$row = array(
			'estate_key'            => $key,
			'display_name'          => sanitize_text_field( $data['display_name'] ),
			'public_slug'           => sanitize_title( $data['public_slug'] ),
			'wp_post_id'            => isset( $data['wp_post_id'] ) ? (int) $data['wp_post_id'] : 0,
			'ownerrez_property_id'  => IDs::str( $data['ownerrez_property_id'] ?? '' ),
			'active'                => isset( $data['active'] ) ? (int) $data['active'] : 1,
			'retired'               => isset( $data['retired'] ) ? (int) $data['retired'] : 0,
			'sort_order'            => isset( $data['sort_order'] ) ? (int) $data['sort_order'] : 0,
			'opt_out'               => isset( $data['opt_out'] ) ? (int) $data['opt_out'] : 0,
			'inherit_full_house'    => isset( $data['inherit_full_house'] ) ? (int) $data['inherit_full_house'] : 0,
			'mapping_status'        => sanitize_key( $data['mapping_status'] ?? 'preview' ),
			'aliases'               => wp_json_encode( $data['aliases'] ?? array() ),
			'updated_at'            => $now,
		);

		if ( $exist ) {
			$wpdb->update( $table, $row, array( 'id' => (int) $exist ) );
			return (int) $exist;
		}

		$row['created_at'] = $now;
		$wpdb->insert( $table, $row );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Sanitize a review row for public output.
	 *
	 * @param array $row      Review row.
	 * @param bool  $full     Include full body.
	 * @param array $estates  Estate map by ID.
	 * @return array
	 */
	public static function public_card( array $row, $full = false, array $estates = array() ) {
		$estate      = isset( $estates[ (int) $row['estate_id'] ] ) ? $estates[ (int) $row['estate_id'] ] : null;
		$estate_name = $estate ? $estate['display_name'] : '';
		$body        = (string) $row['body'];
		$property_url = $estate ? \JSDW\ReviewHub\Frontend\Display::estate_url( $estate ) : '';
		$source      = (string) $row['origin_source'];
		$source_label = self::source_label( $source );
		if ( \JSDW\ReviewHub\Frontend\Display::hide_unknown_source() && ( '' === $source || 'unknown' === $source ) ) {
			$source_label = '';
		}
		$card = array(
			'id'            => (int) $row['id'],
			'estate_id'     => (int) $row['estate_id'],
			'unit_id'       => (int) $row['unit_id'],
			'estate_name'   => $estate_name,
			'estate_slug'   => $estate ? (string) $estate['public_slug'] : '',
			'property_url'  => $property_url,
			'review_url'    => \JSDW\ReviewHub\Frontend\Display::review_url( (int) $row['id'] ),
			'display_name'  => $row['display_name'],
			'initials'      => Text::initials( $row['display_name'] ),
			'review_date'   => $row['review_date'],
			'date_label'    => Text::month_year( $row['review_date'], $row['date_precision'] ),
			'source'        => $source,
			'source_label'  => $source_label,
			'rating'        => null !== $row['stars_normalized'] ? (float) $row['stars_normalized'] : null,
			'title'         => $row['title'],
			'excerpt'       => Text::excerpt( $body ),
			'body'          => $full ? $body : '',
			'occasion'      => $row['occasion'],
			'experience'    => $row['experience_type'],
			'image_url'     => '',
			'image_alt'     => '',
			'neighborhood'  => '',
			'body_length'   => function_exists( 'mb_strlen' ) ? mb_strlen( $body ) : strlen( $body ),
		);
		/**
		 * Allow a site integration to add public card fields such as a property image.
		 *
		 * @param array      $card   Public card.
		 * @param array      $row    Review row.
		 * @param array|null $estate Estate row.
		 */
		return apply_filters( 'jsdwrh_public_card', $card, $row, $estate );
	}

	/**
	 * Human source label.
	 *
	 * @param string $source Source key.
	 * @return string
	 */
	public static function occasions( $estate_id = 0 ) {
		global $wpdb;
		$table = Schema::table( 'reviews' );
		if ( $estate_id ) {
			$rows = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT occasion FROM {$table} WHERE estate_id = %d AND published = 1 AND eligible = 1 AND occasion <> '' ORDER BY occasion ASC", (int) $estate_id ) );
		} else {
			$rows = $wpdb->get_col( "SELECT DISTINCT occasion FROM {$table} WHERE published = 1 AND eligible = 1 AND occasion <> '' ORDER BY occasion ASC" );
		}
		return $rows ? $rows : array();
	}

	/**
	 * Distinct published origin sources.
	 *
	 * @param int $estate_id Optional estate ID.
	 * @return array
	 */
	public static function sources( $estate_id = 0 ) {
		global $wpdb;
		$table = Schema::table( 'reviews' );
		if ( $estate_id ) {
			$rows = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT origin_source FROM {$table} WHERE estate_id = %d AND published = 1 AND eligible = 1 AND origin_source <> '' ORDER BY origin_source ASC", (int) $estate_id ) );
		} else {
			$rows = $wpdb->get_col( "SELECT DISTINCT origin_source FROM {$table} WHERE published = 1 AND eligible = 1 AND origin_source <> '' ORDER BY origin_source ASC" );
		}
		return $rows ? $rows : array();
	}

	/**
	 * Human source label.
	 *
	 * @param string $source Source key.
	 * @return string
	 */
	public static function source_label( $source ) {
		$map = array(
			'google'     => 'Google',
			'airbnb'     => 'Airbnb',
			'vrbo'       => 'Vrbo',
			'direct'     => 'Direct',
			'ownerrez'   => 'OwnerRez',
			'yelp'       => 'Yelp',
			'tripadvisor'=> 'Tripadvisor',
			'booking'    => 'Booking.com',
			'weddingwire'=> 'WeddingWire',
			'theknot'    => 'The Knot',
			'zola'       => 'Zola',
			'peerspace'  => 'Peerspace',
			'swimply'    => 'Swimply',
			'facebook'   => 'Facebook',
			'unknown'    => 'Unknown',
			'guesty'     => 'Guesty',
			'html_archive' => 'Archive',
			'oalr'       => 'Archive',
		);
		$key = strtolower( (string) $source );
		return isset( $map[ $key ] ) ? $map[ $key ] : ucfirst( $key );
	}
}
