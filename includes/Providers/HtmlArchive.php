<?php
/**
 * Authorized HTML archive import. Remote fetch stays off.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HTML archive adapter.
 */
class HtmlArchive implements ProviderInterface {

	/**
	 * {@inheritdoc}
	 */
	public function slug() {
		return 'html_archive';
	}

	/**
	 * {@inheritdoc}
	 */
	public function label() {
		return 'Authorized HTML archive';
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
			'message' => 'Upload an authorized HTML snapshot. Remote collection is disabled. Unlabeled origins stay unknown. Nothing is auto-published.',
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function test_connection() {
		return array(
			'ok'      => false,
			'state'   => 'import_only',
			'message' => 'HTML archive import uses a local snapshot. No remote request is made, and this is not a live connection.',
		);
	}
}
