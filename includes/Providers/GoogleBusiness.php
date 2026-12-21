<?php
/**
 * Google Business Profile adapter. Display stays off until rights are verified.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Providers;

use JSDW\ReviewHub\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Google Business Profile provider.
 */
class GoogleBusiness implements ProviderInterface {

	/**
	 * {@inheritdoc}
	 */
	public function slug() {
		return 'google';
	}

	/**
	 * {@inheritdoc}
	 */
	public function label() {
		return 'Google Business Profile';
	}

	/**
	 * {@inheritdoc}
	 */
	public function capabilities() {
		return array(
			'fetch'     => true,
			'store'     => false,
			'display'   => false,
			'summarize' => false,
			'oauth'     => true,
			'ttl_days'  => 30,
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function status() {
		$token = getenv( 'JSDWRH_GOOGLE_ACCESS_TOKEN' );
		$oauth = get_option( 'jsdwrh_google_oauth', array() );
		if ( ! $token && ( empty( $oauth['connected'] ) ) ) {
			return array(
				'state'   => 'needs_credentials',
				'label'   => 'Needs credentials',
				'message' => 'Google Business Profile is not connected. Places samples and Google Travel totals are not a complete Google inventory. Public display stays off until rights are verified.',
			);
		}
		$locations = (array) Settings::get( 'google_location_ids', array() );
		if ( ! $locations ) {
			return array(
				'state'   => 'needs_mapping',
				'label'   => 'Needs mapping',
				'message' => 'OAuth material is present, but no managed location is assigned. An account-level profile cannot be applied wholesale to each home.',
			);
		}
		return array(
			'state'   => 'link_only',
			'label'   => 'Link only',
			'message' => 'Google content is isolated. A verified profile link is the default until storage and display rights are confirmed. Temporary storage, when allowed, is at most 30 days.',
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function test_connection() {
		$token = getenv( 'JSDWRH_GOOGLE_ACCESS_TOKEN' );
		if ( ! $token ) {
			return array(
				'ok'      => false,
				'state'   => 'needs_credentials',
				'message' => 'No Google access token is available. Complete OAuth in Sources after creating a Google Cloud project.',
			);
		}
		return array(
			'ok'      => false,
			'state'   => 'needs_credentials',
			'message' => 'A token is present in the environment, but this test site did not complete a live Google reviews.list call. Connection is not marked successful.',
		);
	}

	/**
	 * OAuth callback URL for this site.
	 *
	 * @return string
	 */
	public static function callback_url() {
		return admin_url( 'admin.php?page=jsdwrh-sources&jsdwrh_google_oauth=1' );
	}
}
