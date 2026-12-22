<?php
/**
 * Restricted outbound HTTP. Approved hosts only. No credential forwarding on redirects.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Security;

use JSDW\ReviewHub\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HTTP helper.
 */
class Http {

	/**
	 * GET an approved URL.
	 *
	 * @param string $url     URL.
	 * @param array  $headers Headers.
	 * @param array  $args    Extra args.
	 * @return array{code:int,body:string,headers:array,error:string}
	 */
	public static function get( $url, array $headers = array(), array $args = array() ) {
		$check = self::validate_url( $url );
		if ( is_wp_error( $check ) ) {
			return array(
				'code'    => 0,
				'body'    => '',
				'headers' => array(),
				'error'   => $check->get_error_message(),
			);
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => isset( $args['timeout'] ) ? (int) $args['timeout'] : 20,
				'redirection' => 0,
				'headers'     => $headers,
				'user-agent'  => 'JSDW-Review-Hub/' . JSDWRH_VERSION . '; WordPress',
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'code'    => 0,
				'body'    => '',
				'headers' => array(),
				'error'   => $response->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 300 && $code < 400 ) {
			return array(
				'code'    => $code,
				'body'    => '',
				'headers' => array(),
				'error'   => 'Redirect blocked to protect credentials.',
			);
		}

		return array(
			'code'    => $code,
			'body'    => (string) wp_remote_retrieve_body( $response ),
			'headers' => wp_remote_retrieve_headers( $response )->getAll(),
			'error'   => '',
		);
	}

	/**
	 * POST an approved URL. Redirects are not followed.
	 *
	 * @param string $url     URL.
	 * @param array  $headers Headers.
	 * @param string $body    Body.
	 * @param array  $args    Extra args.
	 * @return array{code:int,body:string,headers:array,error:string}
	 */
	public static function post( $url, array $headers, $body, array $args = array() ) {
		$check = self::validate_url( $url );
		if ( is_wp_error( $check ) ) {
			return array(
				'code'    => 0,
				'body'    => '',
				'headers' => array(),
				'error'   => $check->get_error_message(),
			);
		}

		$response = wp_remote_post(
			$url,
			array(
				'timeout'     => isset( $args['timeout'] ) ? (int) $args['timeout'] : 20,
				'redirection' => 0,
				'headers'     => $headers,
				'body'        => $body,
				'user-agent'  => 'JSDW-Review-Hub/' . JSDWRH_VERSION . '; WordPress',
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'code'    => 0,
				'body'    => '',
				'headers' => array(),
				'error'   => $response->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 300 && $code < 400 ) {
			return array(
				'code'    => $code,
				'body'    => '',
				'headers' => array(),
				'error'   => 'Redirect blocked to protect credentials.',
			);
		}

		return array(
			'code'    => $code,
			'body'    => (string) wp_remote_retrieve_body( $response ),
			'headers' => wp_remote_retrieve_headers( $response )->getAll(),
			'error'   => '',
		);
	}

	/**
	 * Validate outbound URL.
	 *
	 * @param string $url URL.
	 * @return true|\WP_Error
	 */
	public static function validate_url( $url ) {
		$parts = wp_parse_url( $url );
		if ( empty( $parts['scheme'] ) || 'https' !== strtolower( $parts['scheme'] ) ) {
			return new \WP_Error( 'jsdwrh_https', 'Only HTTPS outbound requests are allowed.' );
		}
		$host = isset( $parts['host'] ) ? strtolower( $parts['host'] ) : '';
		if ( '' === $host ) {
			return new \WP_Error( 'jsdwrh_host', 'Missing host.' );
		}
		if ( self::is_private_host( $host ) ) {
			return new \WP_Error( 'jsdwrh_private', 'Private network targets are blocked.' );
		}
		$allowed = (array) Settings::get( 'allowed_outbound_hosts', array() );
		if ( ! in_array( $host, $allowed, true ) ) {
			return new \WP_Error( 'jsdwrh_host_denied', 'Host is not on the approved outbound list.' );
		}
		return true;
	}

	/**
	 * Validate a pagination URL against the original host and path prefix.
	 *
	 * @param string $url      Next URL.
	 * @param string $base     Base API URL.
	 * @return true|\WP_Error
	 */
	public static function validate_pagination( $url, $base ) {
		if ( 0 === strpos( $url, '/' ) ) {
			$parsed = wp_parse_url( $base );
			$url    = $parsed['scheme'] . '://' . $parsed['host'] . $url;
		}
		$ok = self::validate_url( $url );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$next = wp_parse_url( $url );
		$orig = wp_parse_url( $base );
		if ( strtolower( $next['host'] ) !== strtolower( $orig['host'] ) ) {
			return new \WP_Error( 'jsdwrh_cross_origin', 'Cross-origin pagination rejected.' );
		}
		return true;
	}

	/**
	 * Private or local host check.
	 *
	 * @param string $host Host.
	 * @return bool
	 */
	public static function is_private_host( $host ) {
		if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) ) {
			return true;
		}
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return ! filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
		}
		return false;
	}
}
