<?php
/**
 * Authorized CSV/JSON import provider.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CSV import adapter.
 */
class CsvImport implements ProviderInterface {

	/**
	 * {@inheritdoc}
	 */
	public function slug() {
		return 'csv';
	}

	/**
	 * {@inheritdoc}
	 */
	public function label() {
		return 'Authorized CSV or JSON';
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
			'message' => 'Upload an authorized export. Imported rows stay unpublished until eligibility is confirmed.',
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function test_connection() {
		return array(
			'ok'      => true,
			'state'   => 'import_only',
			'message' => 'CSV import does not open a remote connection.',
		);
	}
}
