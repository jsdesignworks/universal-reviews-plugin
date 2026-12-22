<?php
/**
 * Read-only Guesty Open API reviews adapter.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Providers;

use JSDW\ReviewHub\IDs;
use JSDW\ReviewHub\Security\Http;
use JSDW\ReviewHub\Settings;
use JSDW\ReviewHub\Text;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Guesty provider. Never marks Connected without a successful live test.
 */
class Guesty implements ProviderInterface {

	const BASE = 'https://open-api.guesty.com';

	/**
	 * {@inheritdoc}
	 */
	public function slug() {
		return 'guesty';
	}

	/**
	 * {@inheritdoc}
	 */
	public function label() {
		return 'Guesty';
	}

	/**
	 * {@inheritdoc}
	 */
	public function capabilities() {
		return array(
			'fetch'     => true,
			'store'     => true,
			'display'   => false,
			'summarize' => true,
			'oauth'     => true,
			'read_only' => true,
		);
	}

	/**
	 * Detect credentials without exposing secrets.
	 *
	 * @return array
	 */
	public static function detect_credentials() {
		$env_id     = getenv( 'JSDWRH_GUESTY_CLIENT_ID' );
		$env_secret = getenv( 'JSDWRH_GUESTY_CLIENT_SECRET' );
		if ( $env_id && $env_secret ) {
			return array(
				'present'       => true,
				'source'        => 'environment',
				'client_id'     => (string) $env_id,
				'client_secret' => (string) $env_secret,
			);
		}

		$stored = get_option( 'jsdwrh_guesty_secret', array() );
		if ( is_array( $stored ) && ! empty( $stored['client_id'] ) && ! empty( $stored['client_secret'] ) ) {
			return array(
				'present'       => true,
				'source'        => 'plugin_store',
				'client_id'     => (string) $stored['client_id'],
				'client_secret' => (string) $stored['client_secret'],
			);
		}

		if ( ! function_exists( 'is_plugin_active' ) && defined( 'ABSPATH' ) && is_readable( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$signals = array( 'guesty/guesty.php', 'guesty-for-wp/guesty-for-wp.php' );
		foreach ( $signals as $plugin ) {
			if ( function_exists( 'is_plugin_active' ) && is_plugin_active( $plugin ) ) {
				return array(
					'present'       => false,
					'source'        => 'guesty_plugin_detected',
					'client_id'     => '',
					'client_secret' => '',
					'note'          => 'A Guesty plugin is active. Review Hub does not copy those secrets. Enter dedicated Open API credentials.',
				);
			}
		}

		return array(
			'present'       => false,
			'source'        => 'none',
			'client_id'     => '',
			'client_secret' => '',
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function status() {
		$creds = self::detect_credentials();
		if ( empty( $creds['client_id'] ) || empty( $creds['client_secret'] ) ) {
			if ( 'guesty_plugin_detected' === $creds['source'] ) {
				return array(
					'state'   => 'needs_credentials',
					'label'   => 'Needs credentials',
					'message' => $creds['note'],
				);
			}
			return array(
				'state'   => 'needs_credentials',
				'label'   => 'Needs credentials',
				'message' => 'Add a Guesty Open API client ID and client secret. No live connection has been verified.',
			);
		}

		$last = get_option( 'jsdwrh_guesty_last_test', array() );
		if ( is_array( $last ) && isset( $last['ok'] ) && empty( $last['ok'] ) ) {
			return array(
				'state'   => 'failed',
				'label'   => 'Failed',
				'message' => isset( $last['message'] ) ? (string) $last['message'] : 'The last Guesty connection test failed.',
			);
		}
		if ( is_array( $last ) && ! empty( $last['ok'] ) ) {
			$allow = (array) Settings::get( 'guesty_allowlist', array() );
			if ( ! $allow ) {
				return array(
					'state'   => 'needs_mapping',
					'label'   => 'Needs mapping',
					'message' => 'Guesty responded to a read-only test, but the listing allowlist is empty. Confirm mappings before any review fetch.',
				);
			}
			return array(
				'state'   => 'connected',
				'label'   => 'Connected',
				'message' => 'Guesty Open API responded to the last read-only test.',
			);
		}

		return array(
			'state'   => 'configured',
			'label'   => 'Needs configuration',
			'message' => 'Guesty credentials are stored. Run Test Connection to verify the account. Status is not Connected until a test succeeds.',
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function test_connection() {
		$creds = self::detect_credentials();
		if ( empty( $creds['client_id'] ) || empty( $creds['client_secret'] ) ) {
			$result = array(
				'ok'      => false,
				'state'   => 'needs_credentials',
				'message' => 'No usable Guesty Open API credentials are available to Review Hub.',
			);
			update_option( 'jsdwrh_guesty_last_test', $result, false );
			return $result;
		}

		$token = $this->access_token( true );
		if ( is_wp_error( $token ) ) {
			$result = array(
				'ok'      => false,
				'state'   => 'failed',
				'message' => $token->get_error_message(),
			);
			update_option( 'jsdwrh_guesty_last_test', $result, false );
			return $result;
		}

		$probe = $this->request( '/v1/listings?limit=1' );
		if ( 401 === $probe['code'] || 403 === $probe['code'] ) {
			$result = array(
				'ok'      => false,
				'state'   => 'failed',
				'message' => 'Guesty returned ' . $probe['code'] . '. Check the Open API credentials and account access.',
			);
			update_option( 'jsdwrh_guesty_last_test', $result, false );
			return $result;
		}
		if ( 200 !== $probe['code'] ) {
			$result = array(
				'ok'      => false,
				'state'   => 'failed',
				'message' => $probe['error'] ? $probe['error'] : 'Guesty test failed with HTTP ' . $probe['code'] . '.',
			);
			update_option( 'jsdwrh_guesty_last_test', $result, false );
			return $result;
		}

		$result = array(
			'ok'      => true,
			'state'   => 'connected',
			'message' => 'Guesty account responded to a read-only listings check.',
		);
		update_option( 'jsdwrh_guesty_last_test', $result, false );
		return $result;
	}

	/**
	 * List listings for mapping preview.
	 *
	 * @return array
	 */
	public function list_properties() {
		$result = $this->request( '/v1/listings?limit=100' );
		if ( 200 !== $result['code'] ) {
			return array(
				'ok'      => false,
				'message' => $this->diagnose( $result ),
				'items'   => array(),
			);
		}
		$data  = json_decode( $result['body'], true );
		$rows  = array();
		if ( isset( $data['results'] ) && is_array( $data['results'] ) ) {
			$rows = $data['results'];
		} elseif ( isset( $data['data'] ) && is_array( $data['data'] ) ) {
			$rows = $data['data'];
		} elseif ( isset( $data['items'] ) && is_array( $data['items'] ) ) {
			$rows = $data['items'];
		}
		$items = array();
		foreach ( $rows as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$items[] = array(
				'id'   => IDs::str( $item['_id'] ?? ( $item['id'] ?? '' ) ),
				'name' => sanitize_text_field( $item['title'] ?? ( $item['nickname'] ?? '' ) ),
			);
		}
		return array(
			'ok'      => true,
			'message' => 'Guesty listing list retrieved. No remote settings were changed.',
			'items'   => $items,
		);
	}

	/**
	 * Fetch reviews for allowlisted listings.
	 *
	 * @param array $args Args.
	 * @return array
	 */
	public function fetch_page( array $args ) {
		$allow = array_map( array( IDs::class, 'str' ), (array) Settings::get( 'guesty_allowlist', array() ) );
		$allow = array_values( array_filter( $allow ) );
		if ( ! $allow ) {
			return array(
				'ok'      => false,
				'message' => 'Review fetch blocked until the Guesty listing allowlist is confirmed.',
				'items'   => array(),
			);
		}

		$listing = '';
		if ( ! empty( $args['listing_id'] ) ) {
			$listing = IDs::str( $args['listing_id'] );
			if ( ! in_array( $listing, $allow, true ) ) {
				return array( 'ok' => false, 'message' => 'Listing is not on the Guesty allowlist.', 'items' => array() );
			}
		} else {
			$listing = $allow[0];
		}

		$limit = 100;
		$skip  = isset( $args['skip'] ) ? max( 0, (int) $args['skip'] ) : 0;
		$query = array(
			'listingId' => $listing,
			'limit'     => $limit,
			'skip'      => $skip,
		);
		$result = $this->request( '/v1/reviews?' . http_build_query( $query ) );
		if ( 200 !== $result['code'] ) {
			return array(
				'ok'      => false,
				'message' => $this->diagnose( $result ),
				'items'   => array(),
				'code'    => $result['code'],
			);
		}

		$data  = json_decode( $result['body'], true );
		$rows  = array();
		if ( isset( $data['data'] ) && is_array( $data['data'] ) ) {
			$rows = $data['data'];
		} elseif ( isset( $data['results'] ) && is_array( $data['results'] ) ) {
			$rows = $data['results'];
		}
		$items = array();
		foreach ( $rows as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$normalized = $this->normalize( $item );
			if ( $normalized ) {
				$items[] = $normalized;
			}
		}

		return array(
			'ok'    => true,
			'items' => $items,
			'skip'  => $skip,
			'limit' => $limit,
			'more'  => count( $rows ) >= $limit,
		);
	}

	/**
	 * Normalize a Guesty review. Guest contact fields are discarded.
	 *
	 * @param array $item Raw item.
	 * @return array|null
	 */
	public function normalize( array $item ) {
		$raw = isset( $item['rawReview'] ) && is_array( $item['rawReview'] ) ? $item['rawReview'] : array();
		$body = '';
		foreach ( array( 'public_review', 'publicReview', 'review', 'body', 'content' ) as $key ) {
			if ( ! empty( $raw[ $key ] ) && is_string( $raw[ $key ] ) ) {
				$body = $raw[ $key ];
				break;
			}
			if ( ! empty( $item[ $key ] ) && is_string( $item[ $key ] ) ) {
				$body = $item[ $key ];
				break;
			}
		}
		$body = Text::plain( $body );
		if ( '' === $body ) {
			return null;
		}

		$rating = null;
		foreach ( array( 'overall_rating', 'overallRating', 'rating', 'score' ) as $key ) {
			if ( isset( $raw[ $key ] ) && is_numeric( $raw[ $key ] ) ) {
				$rating = $raw[ $key ];
				break;
			}
			if ( isset( $item[ $key ] ) && is_numeric( $item[ $key ] ) ) {
				$rating = $item[ $key ];
				break;
			}
		}

		$name = '';
		if ( ! empty( $raw['reviewer_name'] ) ) {
			$name = $raw['reviewer_name'];
		} elseif ( ! empty( $raw['reviewer'] ) && is_array( $raw['reviewer'] ) ) {
			$name = trim( ( $raw['reviewer']['first_name'] ?? '' ) . ' ' . ( $raw['reviewer']['last_name'] ?? '' ) );
		} elseif ( ! empty( $item['reviewerName'] ) ) {
			$name = $item['reviewerName'];
		}

		$channel = strtolower( (string) ( $item['channelId'] ?? '' ) );
		$origin  = 'direct';
		if ( false !== strpos( $channel, 'airbnb' ) ) {
			$origin = 'airbnb';
		} elseif ( false !== strpos( $channel, 'homeaway' ) || false !== strpos( $channel, 'vrbo' ) ) {
			$origin = 'vrbo';
		} elseif ( false !== strpos( $channel, 'booking' ) ) {
			$origin = 'booking';
		} elseif ( $channel && 'custom' !== $channel ) {
			$origin = sanitize_key( $channel );
		}

		$date = '';
		if ( ! empty( $item['createdAt'] ) ) {
			$date = substr( (string) $item['createdAt'], 0, 10 );
		}

		return array(
			'provider'             => 'guesty',
			'account_key'          => 'guesty',
			'listing_id'           => IDs::str( $item['listingId'] ?? '' ),
			'external_review_id'   => IDs::str( $item['_id'] ?? ( $item['id'] ?? '' ) ),
			'origin_review_id'     => IDs::str( $item['externalReviewId'] ?? '' ),
			'transport_id'         => IDs::str( $item['_id'] ?? '' ),
			'origin_source'        => $origin,
			'review_date'          => $date ? $date : null,
			'date_precision'       => $date ? 'day' : 'unknown',
			'rating'               => $rating,
			'rating_scale'         => 5,
			'display_name'         => Text::plain( $name ),
			'title'                => '',
			'body'                 => $body,
			'source_updated_at'    => ! empty( $item['updatedAt'] ) ? gmdate( 'Y-m-d H:i:s', strtotime( $item['updatedAt'] ) ) : null,
			'visibility'           => 'public',
			'publication_eligible' => 0,
			'moderation'           => 'pending',
			'tombstone'            => 0,
			'experience_type'      => 'overnight',
		);
	}

	/**
	 * Exchange client credentials for a bearer token. Token is cached, never displayed.
	 *
	 * @param bool $force Refresh.
	 * @return string|\WP_Error
	 */
	private function access_token( $force = false ) {
		$cached = get_option( 'jsdwrh_guesty_token', array() );
		if ( ! $force && is_array( $cached ) && ! empty( $cached['access_token'] ) && ! empty( $cached['expires_at'] ) && (int) $cached['expires_at'] > time() + 120 ) {
			return (string) $cached['access_token'];
		}

		$creds = self::detect_credentials();
		if ( empty( $creds['client_id'] ) || empty( $creds['client_secret'] ) ) {
			return new \WP_Error( 'jsdwrh_guesty_creds', 'Missing Guesty credentials.' );
		}

		$body = http_build_query(
			array(
				'grant_type'    => 'client_credentials',
				'scope'         => 'open-api',
				'client_id'     => $creds['client_id'],
				'client_secret' => $creds['client_secret'],
			),
			'',
			'&'
		);
		$result = Http::post(
			self::BASE . '/oauth2/token',
			array(
				'Accept'       => 'application/json',
				'Content-Type' => 'application/x-www-form-urlencoded',
			),
			$body
		);
		if ( 200 !== $result['code'] ) {
			return new \WP_Error( 'jsdwrh_guesty_token', $this->diagnose( $result ) );
		}
		$data = json_decode( $result['body'], true );
		if ( empty( $data['access_token'] ) ) {
			return new \WP_Error( 'jsdwrh_guesty_token', 'Guesty token response did not include an access token.' );
		}
		$ttl = isset( $data['expires_in'] ) ? (int) $data['expires_in'] : 3600;
		update_option(
			'jsdwrh_guesty_token',
			array(
				'access_token' => (string) $data['access_token'],
				'expires_at'   => time() + max( 300, $ttl - 300 ),
			),
			false
		);
		return (string) $data['access_token'];
	}

	/**
	 * Authenticated GET.
	 *
	 * @param string $path Path.
	 * @return array
	 */
	private function request( $path ) {
		$token = $this->access_token();
		if ( is_wp_error( $token ) ) {
			return array( 'code' => 0, 'body' => '', 'headers' => array(), 'error' => $token->get_error_message() );
		}
		return Http::get(
			self::BASE . $path,
			array(
				'Accept'        => 'application/json',
				'Authorization' => 'Bearer ' . $token,
			)
		);
	}

	/**
	 * Human diagnostic. Tokens are not included.
	 *
	 * @param array $result HTTP result.
	 * @return string
	 */
	private function diagnose( array $result ) {
		if ( 401 === (int) $result['code'] ) {
			return 'Guesty 401: authentication failed.';
		}
		if ( 403 === (int) $result['code'] ) {
			return 'Guesty 403: permission denied or the access token expired.';
		}
		if ( 429 === (int) $result['code'] ) {
			return 'Guesty 429: rate limited. Retry later. Token requests are limited per day.';
		}
		return $result['error'] ? $result['error'] : 'Guesty request failed.';
	}
}
