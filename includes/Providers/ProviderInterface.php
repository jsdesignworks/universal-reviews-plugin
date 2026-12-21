<?php
/**
 * Provider contract.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Source provider interface.
 */
interface ProviderInterface {

	/**
	 * Provider slug.
	 *
	 * @return string
	 */
	public function slug();

	/**
	 * Human label.
	 *
	 * @return string
	 */
	public function label();

	/**
	 * Capability flags.
	 *
	 * @return array
	 */
	public function capabilities();

	/**
	 * Current connection/status payload.
	 *
	 * @return array
	 */
	public function status();

	/**
	 * Test connection without writing remote data.
	 *
	 * @return array
	 */
	public function test_connection();
}
