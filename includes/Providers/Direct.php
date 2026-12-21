<?php
/**
 * Direct guest review submissions.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Providers;

use JSDW\ReviewHub\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Direct reviews provider.
 */
class Direct implements ProviderInterface {

	/**
	 * {@inheritdoc}
	 */
	public function slug() {
		return 'direct';
	}

	/**
	 * {@inheritdoc}
	 */
	public function label() {
		return 'Direct bookings';
	}

	/**
	 * {@inheritdoc}
	 */
	public function capabilities() {
		return array(
			'fetch'     => false,
			'store'     => true,
			'display'   => true,
			'summarize' => true,
			'form'      => true,
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function status() {
		if ( ! Settings::get( 'direct_form_enabled', 1 ) ) {
			return array(
				'state'   => 'disabled',
				'label'   => 'Disabled',
				'message' => 'The direct review form is disabled.',
			);
		}
		return array(
			'state'   => 'configured',
			'label'   => 'Needs configuration',
			'message' => 'Direct submissions are stored as pending moderation. No verified-stay badge is assigned without independent proof.',
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function test_connection() {
		return array(
			'ok'      => true,
			'state'   => 'configured',
			'message' => 'Direct reviews do not use an external API. Submissions require consent and moderation.',
		);
	}
}
