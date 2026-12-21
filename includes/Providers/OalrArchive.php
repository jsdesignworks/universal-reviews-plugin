<?php
/**
 * OALR archive import provider. Remote fetch stays off until markup is inspected and authorized.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * OALR archive adapter.
 */
class OalrArchive implements ProviderInterface {

	/**
	 * {@inheritdoc}
	 */
	public function slug() {
		return 'oalr';
	}

	/**
	 * {@inheritdoc}
	 */
	public function label() {
		return 'Original OALR website reviews';
	}

	/**
	 * {@inheritdoc}
	 */
	public function capabilities() {
		return array(
			'fetch'     => false,
			'store'     => true,
			'display'   => false,
			'summarize' => true,
			'import'    => true,
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function status() {
		return array(
			'state'   => 'import_only',
			'label'   => 'Import only',
			'message' => 'Use an authorized HTML snapshot. Remote collection is disabled by default. Unlabeled origins stay unknown. Nothing is auto-published.',
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function test_connection() {
		return array(
			'ok'      => true,
			'state'   => 'import_only',
			'message' => 'OALR archive import uses a local snapshot. No remote request is made from this test.',
		);
	}
}
