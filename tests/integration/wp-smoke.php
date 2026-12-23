<?php
/**
 * Local WordPress smoke checks. Run with: wp eval-file tests/integration/wp-smoke.php
 *
 * @package JSDW_ReviewHub
 */

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "WordPress is required.\n" );
	exit( 1 );
}

$fail = 0;
$pass = 0;
$check = static function ( $cond, $msg ) use ( &$fail, &$pass ) {
	if ( $cond ) {
		++$pass;
		echo "PASS  $msg\n";
	} else {
		++$fail;
		echo "FAIL  $msg\n";
	}
};

$check( defined( 'JSDWRH_VERSION' ) && '1.2.0' === JSDWRH_VERSION, 'plugin version 1.2.0' );
$check( '1.2.0' === get_option( 'jsdwrh_db_version' ), 'database version 1.2.0' );
$check( 'direct' === \JSDW\ReviewHub\Frontend\Display::default_sort(), 'default sort is direct first' );
$check( 1 === (int) \JSDW\ReviewHub\Settings::get( 'property_filter_enabled', 0 ), 'property filter is on by default' );
$check( 0 === (int) \JSDW\ReviewHub\Settings::get( 'property_pills_enabled', 1 ), 'property pills are off by default' );
$check( $wpdb_ready = (bool) $GLOBALS['wpdb']->get_var( "SHOW TABLES LIKE '" . $GLOBALS['wpdb']->prefix . "jsdwrh_csv_previews'" ), 'CSV preview table exists' );
$check( class_exists( '\JSDW\ReviewHub\Plugin' ), 'plugin class loaded' );
$check( shortcode_exists( 'jsdw_reviews' ), 'jsdw_reviews registered' );
$check( shortcode_exists( 'jsdw_reviews_directory' ), 'directory shortcode registered' );
$check( shortcode_exists( 'jsdw_rating' ), 'rating shortcode registered' );
$check( shortcode_exists( 'jsdw_review_form' ), 'form shortcode registered' );

global $wpdb;
$table = $wpdb->prefix . 'jsdwrh_reviews';
$check( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table, 'reviews table exists' );

$id = '1584564011533642394';
$check( \JSDW\ReviewHub\IDs::json_round_trip( $id ) === $id, '19-digit ID survives WordPress JSON' );

$unknown = do_shortcode( '[jsdw_reviews property="not-a-real-property"]' );
$check( '' === $unknown, 'unknown property fails closed' );

$home = do_shortcode( '[jsdw_reviews layout="carousel" scope="portfolio" limit="10"]' );
$check( false !== strpos( $home, 'jsdwrh-portfolio' ), 'homepage shortcode renders portfolio rail' );
$check( false === strpos( $home, 'data-jsdwrh-view' ), 'homepage does not open a property dialog' );
$testimonials = \JSDW\ReviewHub\Frontend\Discovery::testimonials_url();
if ( $testimonials ) {
	$check( false !== strpos( $testimonials, home_url() ) || 0 === strpos( $testimonials, '/' ), 'testimonials URL stays on the current site' );
} else {
	$check( false === strpos( $home, 'Read more' ) || false === strpos( $home, 'href=""' ), 'homepage does not invent a review-page URL when no testimonials page exists' );
}

$request = new WP_REST_Request( 'GET', '/jsdwrh/v1/reviews' );
$request->set_param( 'limit', 3 );
$response = rest_do_request( $request );
$data     = $response->get_data();
$check( 200 === $response->get_status(), 'public collection returns 200' );
$check( isset( $data['items'] ) && count( $data['items'] ) <= 3, 'public collection is paginated' );
if ( ! empty( $data['items'][0] ) ) {
	$check( empty( $data['items'][0]['booking_id'] ), 'public card has no booking id' );
}

$detail = rest_do_request( new WP_REST_Request( 'GET', '/jsdwrh/v1/reviews/999999' ) );
$check( 404 === $detail->get_status(), 'unpublished or missing review fails closed' );

$status = \JSDW\ReviewHub\Providers\Registry::status_for( 'ownerrez' );
$check( 'needs_credentials' === $status['state'], 'OwnerRez stays needs credentials without a token' );
$guesty = \JSDW\ReviewHub\Providers\Registry::status_for( 'guesty' );
$check( 'needs_credentials' === $guesty['state'], 'Guesty stays needs credentials without a client secret' );
$check( isset( \JSDW\ReviewHub\Providers\Registry::adapters()['guesty'] ), 'Guesty adapter is registered' );
$check( isset( \JSDW\ReviewHub\Providers\Registry::adapters()['ownerrez'] ), 'OwnerRez adapter is registered' );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
