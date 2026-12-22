<?php
/**
 * Read-only OwnerRez reviews adapter.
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
 * OwnerRez provider.
 */
class OwnerRez implements ProviderInterface {

	const BASE = 'https://api.ownerrez.com';

	/**
	 * {@inheritdoc}
	 */
	public function slug() {
		return 'ownerrez';
	}

	/**
	 * {@inheritdoc}
	 */
	public function label() {
		return 'OwnerRez';
	}

	/**
	 * {@inheritdoc}
	 */
	public function capabilities() {
		return array(
			'fetch'      => true,
			'store'      => true,
			'display'    => false,
			'summarize'  => true,
			'oauth'      => true,
			'read_only'  => true,
		);
	}

	/**
	 * Stable OwnerRez account namespace for review identity.
	 * Display labels are not part of the identity key.
	 *
	 * @return string
	 */
	public static function account_key() {
		return 'ownerrez';
	}

	/**
	 * Canonical OwnerRez listing ID. Only a documented ORP prefix is removed.
	 *
	 * @param mixed $value Raw ID.
	 * @return string
	 */
	public static function canonical_listing_id( $value ) {
		return IDs::ownerrez_numeric( $value );
	}

	/**
	 * Detect credentials without exposing secrets.
	 *
	 * @return array
	 */
	public static function detect_credentials() {
		$env_email = getenv( 'JSDWRH_OWNERREZ_EMAIL' );
		$env_token = getenv( 'JSDWRH_OWNERREZ_TOKEN' );
		if ( $env_email && $env_token ) {
			return array(
				'present' => true,
				'source'  => 'environment',
				'email'   => (string) $env_email,
				'token'   => (string) $env_token,
			);
		}

		$stored = get_option( 'jsdwrh_ownerrez_secret', array() );
		if ( is_array( $stored ) && ! empty( $stored['email'] ) && ! empty( $stored['token'] ) ) {
			return array(
				'present' => true,
				'source'  => 'plugin_store',
				'email'   => (string) $stored['email'],
				'token'   => (string) $stored['token'],
			);
		}

		$plugin_user  = get_option( 'ownerrez_username', '' );
		$plugin_token = get_option( 'ownerrez_token', '' );
		if ( $plugin_user && $plugin_token ) {
			return array(
				'present' => true,
				'source'  => 'ownerrez_plugin_detected',
				'email'   => '',
				'token'   => '',
				'note'    => 'Official OwnerRez plugin credentials were detected. Review Hub does not copy those secrets automatically. Enter a dedicated read-only token or set environment variables.',
			);
		}

		return array(
			'present' => false,
			'source'  => 'none',
			'email'   => '',
			'token'   => '',
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function status() {
		$creds = self::detect_credentials();
		if ( empty( $creds['present'] ) || empty( $creds['token'] ) ) {
			if ( 'ownerrez_plugin_detected' === $creds['source'] ) {
				return array(
					'state'   => 'needs_credentials',
					'label'   => 'Needs credentials',
					'message' => $creds['note'],
				);
			}
			return array(
				'state'   => 'needs_credentials',
				'label'   => 'Needs credentials',
				'message' => 'Add an OwnerRez Personal Access Token or OAuth grant. No live connection has been verified.',
			);
		}

		$last = get_option( 'jsdwrh_ownerrez_last_test', array() );
		if ( is_array( $last ) && isset( $last['ok'] ) && empty( $last['ok'] ) ) {
			return array(
				'state'   => 'failed',
				'label'   => 'Failed',
				'message' => isset( $last['message'] ) ? (string) $last['message'] : 'The last OwnerRez connection test failed.',
			);
		}

		$allow = (array) Settings::get( 'ownerrez_allowlist', array() );
		if ( is_array( $last ) && ! empty( $last['ok'] ) ) {
			if ( ! $allow ) {
				return array(
					'state'   => 'needs_mapping',
					'label'   => 'Needs mapping',
					'message' => 'OwnerRez responded to a read-only test, but the property allowlist is empty. Confirm mappings before any review fetch.',
				);
			}
			return array(
				'state'   => 'connected',
				'label'   => 'Connected',
				'message' => 'OwnerRez responded to the last read-only identity check.',
			);
		}

		if ( ! $allow ) {
			return array(
				'state'   => 'needs_mapping',
				'label'   => 'Needs mapping',
				'message' => 'Credentials are stored, but the property allowlist is empty. Confirm mappings before any review fetch.',
			);
		}

		return array(
			'state'   => 'configured',
			'label'   => 'Needs configuration',
			'message' => 'Credentials and allowlist are present. Run Test Connection to verify the account. Status is not Connected until a test succeeds.',
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function test_connection() {
		$creds = self::detect_credentials();
		if ( empty( $creds['token'] ) ) {
			$result = array(
				'ok'      => false,
				'state'   => 'needs_credentials',
				'message' => 'No usable OwnerRez token is available to Review Hub.',
			);
			update_option( 'jsdwrh_ownerrez_last_test', $result, false );
			return $result;
		}

		$result = $this->request( '/v2/users/me' );
		if ( 401 === $result['code'] ) {
			$out = array( 'ok' => false, 'state' => 'failed', 'message' => 'OwnerRez returned 401. Check the email and token.' );
			update_option( 'jsdwrh_ownerrez_last_test', $out, false );
			return $out;
		}
		if ( 402 === $result['code'] ) {
			$out = array( 'ok' => false, 'state' => 'failed', 'message' => 'OwnerRez returned 402. Reviews need the WordPress Plugin + Integrated Websites premium, or a self-use OAuth app with Grant Access To Me.' );
			update_option( 'jsdwrh_ownerrez_last_test', $out, false );
			return $out;
		}
		if ( 403 === $result['code'] ) {
			$out = array( 'ok' => false, 'state' => 'failed', 'message' => 'OwnerRez returned 403. The credential is not allowed to read this account.' );
			update_option( 'jsdwrh_ownerrez_last_test', $out, false );
			return $out;
		}
		if ( 200 !== $result['code'] ) {
			$out = array( 'ok' => false, 'state' => 'failed', 'message' => $result['error'] ? $result['error'] : 'OwnerRez test failed with HTTP ' . $result['code'] . '.' );
			update_option( 'jsdwrh_ownerrez_last_test', $out, false );
			return $out;
		}

		$out = array(
			'ok'      => true,
			'state'   => 'connected',
			'message' => 'OwnerRez account responded to a read-only identity check.',
		);
		update_option( 'jsdwrh_ownerrez_last_test', $out, false );
		return $out;
	}

	/**
	 * List properties for mapping preview.
	 *
	 * @return array
	 */
	public function list_properties() {
		$result = $this->request( '/v2/properties?limit=100' );
		if ( 200 !== $result['code'] ) {
			return array(
				'ok'      => false,
				'message' => $this->diagnose( $result ),
				'items'   => array(),
			);
		}
		$data  = json_decode( $result['body'], true );
		$items = array();
		foreach ( (array) ( $data['items'] ?? array() ) as $item ) {
			$items[] = array(
				'id'   => IDs::str( $item['id'] ?? '' ),
				'name' => sanitize_text_field( $item['name'] ?? '' ),
				'code' => sanitize_text_field( $item['internal_code'] ?? '' ),
			);
		}
		return array(
			'ok'      => true,
			'message' => 'Property list retrieved. No remote settings were changed.',
			'items'   => $items,
		);
	}

	/**
	 * Fetch one page of reviews.
	 *
	 * @param array $args Args.
	 * @return array
	 */
	public function fetch_page( array $args ) {
		$allow = array_map( array( IDs::class, 'ownerrez_numeric' ), (array) Settings::get( 'ownerrez_allowlist', array() ) );
		if ( ! $allow ) {
			return array(
				'ok'      => false,
				'message' => 'Review fetch blocked until the property allowlist is confirmed.',
				'items'   => array(),
			);
		}

		$query = array(
			'host_review'   => 'false',
			'include_guest' => 'false',
			'limit'         => 100,
		);
		if ( ! empty( $args['property_ids'] ) ) {
			$ids = array();
			foreach ( (array) $args['property_ids'] as $id ) {
				$numeric = IDs::ownerrez_numeric( $id );
				if ( in_array( $numeric, $allow, true ) ) {
					$ids[] = $numeric;
				}
			}
			if ( ! $ids ) {
				return array( 'ok' => false, 'message' => 'No allowlisted property IDs were supplied.', 'items' => array() );
			}
			$query['property_ids'] = implode( ',', $ids );
		} else {
			$query['property_ids'] = implode( ',', $allow );
		}
		if ( ! empty( $args['since_utc'] ) ) {
			$query['since_utc'] = $args['since_utc'];
		}
		if ( ! empty( $args['cursor'] ) ) {
			$query['cursor'] = $args['cursor'];
		}

		$path   = '/v2/reviews?' . http_build_query( $query );
		$result = $this->request( $path );
		if ( 200 !== $result['code'] ) {
			return array(
				'ok'      => false,
				'message' => $this->diagnose( $result ),
				'items'   => array(),
				'code'    => $result['code'],
			);
		}

		$data  = json_decode( $result['body'], true );
		$items = array();
		foreach ( (array) ( $data['items'] ?? array() ) as $item ) {
			$normalized = $this->normalize( $item );
			if ( $normalized ) {
				$items[] = $normalized;
			}
		}

		$next = isset( $data['next_page_url'] ) ? (string) $data['next_page_url'] : '';
		if ( $next ) {
			$valid = Http::validate_pagination( $next, self::BASE . '/v2/reviews' );
			if ( is_wp_error( $valid ) ) {
				return array( 'ok' => false, 'message' => $valid->get_error_message(), 'items' => $items );
			}
		}

		return array(
			'ok'            => true,
			'items'         => $items,
			'next_page_url' => $next,
			'cursor'        => self::cursor_from_url( $next ),
		);
	}

	/**
	 * Normalize an OwnerRez review. Guest identity objects are discarded.
	 *
	 * @param array $item Raw item.
	 * @return array|null
	 */
	public function normalize( array $item ) {
		$reviewer = isset( $item['reviewer'] ) ? strtolower( (string) $item['reviewer'] ) : 'guest';
		if ( 'host' === $reviewer ) {
			return null;
		}
		$active = array_key_exists( 'active', $item ) ? (bool) $item['active'] : (bool) ( $item['visible'] ?? false );
		$site   = strtolower( (string) ( $item['listing_site'] ?? '' ) );
		$origin = 'direct';
		if ( false !== strpos( $site, 'airbnb' ) ) {
			$origin = 'airbnb';
		} elseif ( false !== strpos( $site, 'vrbo' ) ) {
			$origin = 'vrbo';
		} elseif ( $site ) {
			$origin = sanitize_key( $site );
		}

		$date = '';
		$prec = 'unknown';
		if ( ! empty( $item['date'] ) ) {
			$date = substr( (string) $item['date'], 0, 10 );
			$prec = 'day';
		}

		return array(
			'provider'              => 'ownerrez',
			'account_key'           => self::account_key(),
			'listing_id'            => self::canonical_listing_id( $item['property_id'] ?? '' ),
			'external_review_id'    => IDs::str( $item['id'] ?? '' ),
			'origin_review_id'      => IDs::str( $item['listing_site_id'] ?? '' ),
			'transport_id'          => IDs::str( $item['id'] ?? '' ),
			'origin_source'         => $origin,
			'review_date'           => $date ? $date : null,
			'date_precision'        => $prec,
			'rating'                => isset( $item['stars'] ) ? $item['stars'] : null,
			'rating_scale'          => 5,
			'display_name'          => Text::plain( $item['display_name'] ?? '' ),
			'title'                 => Text::plain( $item['title'] ?? '' ),
			'body'                  => Text::plain( $item['body'] ?? '' ),
			'source_updated_at'     => ! empty( $item['updated_utc'] ) ? gmdate( 'Y-m-d H:i:s', strtotime( $item['updated_utc'] ) ) : null,
			'visibility'            => $active ? 'public' : 'hidden',
			'publication_eligible'  => 0,
			'moderation'            => 'pending',
			'tombstone'             => $active ? 0 : 1,
			'experience_type'       => 'overnight',
		);
	}

	/**
	 * Follow pagination until exhausted, bounded.
	 *
	 * @param array $args Args.
	 * @return array
	 */
	public function fetch_all( array $args ) {
		$seen   = array();
		$items  = array();
		$cursor = $args['cursor'] ?? '';
		$pages  = 0;
		do {
			$args['cursor'] = $cursor;
			$page           = $this->fetch_page( $args );
			if ( empty( $page['ok'] ) ) {
				return $page;
			}
			$items = array_merge( $items, $page['items'] );
			$next  = $page['next_page_url'] ?? '';
			$cursor = $page['cursor'] ?? '';
			if ( $cursor && isset( $seen[ $cursor ] ) ) {
				return array( 'ok' => false, 'message' => 'Repeated cursor rejected.', 'items' => $items );
			}
			if ( $cursor ) {
				$seen[ $cursor ] = true;
			}
			++$pages;
		} while ( $cursor && $pages < 50 );

		return array( 'ok' => true, 'items' => $items, 'pages' => $pages );
	}

	/**
	 * Parse cursor from next_page_url.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function cursor_from_url( $url ) {
		if ( ! $url ) {
			return '';
		}
		$query = wp_parse_url( $url, PHP_URL_QUERY );
		parse_str( (string) $query, $vars );
		return isset( $vars['cursor'] ) ? (string) $vars['cursor'] : '';
	}

	/**
	 * Perform an authenticated GET.
	 *
	 * @param string $path Path or URL.
	 * @return array
	 */
	private function request( $path ) {
		$creds = self::detect_credentials();
		if ( empty( $creds['token'] ) ) {
			return array( 'code' => 0, 'body' => '', 'headers' => array(), 'error' => 'Missing credentials' );
		}
		$url = ( 0 === strpos( $path, 'http' ) ) ? $path : self::BASE . $path;
		$headers = array(
			'Accept' => 'application/json',
		);
		if ( ! empty( $creds['email'] ) ) {
			$headers['Authorization'] = 'Basic ' . base64_encode( $creds['email'] . ':' . $creds['token'] );
		} else {
			$headers['Authorization'] = 'Bearer ' . $creds['token'];
		}
		return Http::get( $url, $headers );
	}

	/**
	 * Human diagnostic.
	 *
	 * @param array $result HTTP result.
	 * @return string
	 */
	private function diagnose( array $result ) {
		if ( 401 === (int) $result['code'] ) {
			return 'OwnerRez 401: authentication failed.';
		}
		if ( 402 === (int) $result['code'] ) {
			return 'OwnerRez 402: reviews require premium or a self-use OAuth app.';
		}
		if ( 403 === (int) $result['code'] ) {
			return 'OwnerRez 403: permission denied.';
		}
		if ( 429 === (int) $result['code'] ) {
			return 'OwnerRez 429: rate limited. Retry later.';
		}
		return $result['error'] ? $result['error'] : 'OwnerRez request failed.';
	}
}
