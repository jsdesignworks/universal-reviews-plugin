<?php
/**
 * Provider registry and source catalog.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registry of adapters and disabled discovery profiles.
 */
class Registry {

	/**
	 * Instantiated adapters.
	 *
	 * @return ProviderInterface[]
	 */
	public static function adapters() {
		return array(
			'ownerrez'      => new OwnerRez(),
			'guesty'        => new Guesty(),
			'google'        => new GoogleBusiness(),
			'direct'        => new Direct(),
			'html_archive'  => new HtmlArchive(),
			'csv'           => new CsvImport(),
		);
	}

	/**
	 * Full source catalog including link-only and discovery profiles.
	 *
	 * @return array
	 */
	public static function catalog() {
		$core = array(
			'ownerrez'     => array( 'label' => 'OwnerRez', 'mode' => 'api', 'default' => 'needs_credentials' ),
			'guesty'       => array( 'label' => 'Guesty', 'mode' => 'api', 'default' => 'needs_credentials' ),
			'airbnb'       => array( 'label' => 'Airbnb', 'mode' => 'via_channel_manager', 'default' => 'needs_mapping' ),
			'vrbo'         => array( 'label' => 'Vrbo', 'mode' => 'via_channel_manager', 'default' => 'needs_mapping' ),
			'google'       => array( 'label' => 'Google Business Profile', 'mode' => 'oauth', 'default' => 'needs_credentials' ),
			'google_travel'=> array( 'label' => 'Google Travel', 'mode' => 'discovery', 'default' => 'link_only' ),
			'direct'       => array( 'label' => 'Direct bookings', 'mode' => 'form', 'default' => 'configured' ),
			'html_archive' => array( 'label' => 'Authorized HTML archive', 'mode' => 'archive', 'default' => 'import_only' ),
			'expedia'      => array( 'label' => 'Expedia', 'mode' => 'discovery', 'default' => 'disabled' ),
			'hotels'       => array( 'label' => 'Hotels.com', 'mode' => 'discovery', 'default' => 'disabled' ),
			'trustindex'   => array( 'label' => 'Trustindex', 'mode' => 'discovery', 'default' => 'disabled' ),
			'birdeye'      => array( 'label' => 'Birdeye', 'mode' => 'discovery', 'default' => 'disabled' ),
			'yelp'         => array( 'label' => 'Yelp', 'mode' => 'import_or_link', 'default' => 'link_only' ),
			'giftly'       => array( 'label' => 'Giftly', 'mode' => 'discovery', 'default' => 'disabled' ),
			'tripadvisor'  => array( 'label' => 'Tripadvisor', 'mode' => 'import_or_link', 'default' => 'link_only' ),
			'booking'      => array( 'label' => 'Booking.com', 'mode' => 'import_or_link', 'default' => 'link_only' ),
			'weddingwire'  => array( 'label' => 'WeddingWire', 'mode' => 'import_or_link', 'default' => 'link_only' ),
			'theknot'      => array( 'label' => 'The Knot', 'mode' => 'import_or_link', 'default' => 'link_only' ),
			'zola'         => array( 'label' => 'Zola', 'mode' => 'import_or_link', 'default' => 'link_only' ),
			'peerspace'    => array( 'label' => 'Peerspace', 'mode' => 'link_only', 'default' => 'link_only' ),
			'swimply'      => array( 'label' => 'Swimply', 'mode' => 'link_only', 'default' => 'link_only' ),
			'facebook'     => array( 'label' => 'Facebook Recommendations', 'mode' => 'import_or_link', 'default' => 'link_only' ),
			'rentbyowner'  => array( 'label' => 'Rent By Owner', 'mode' => 'discovery', 'default' => 'disabled' ),
			'wanderlog'    => array( 'label' => 'Wanderlog', 'mode' => 'discovery', 'default' => 'disabled' ),
			'stayandplay'  => array( 'label' => 'Stay and Play', 'mode' => 'discovery', 'default' => 'disabled' ),
			'bedroomvillas'=> array( 'label' => 'BedroomVillas', 'mode' => 'discovery', 'default' => 'disabled' ),
			'houfy'        => array( 'label' => 'Houfy', 'mode' => 'optional', 'default' => 'disabled' ),
			'floridarentals'=> array( 'label' => 'FloridaRentals.com', 'mode' => 'optional', 'default' => 'disabled' ),
			'giggster'     => array( 'label' => 'Giggster', 'mode' => 'optional', 'default' => 'disabled' ),
			'eventective'  => array( 'label' => 'Eventective', 'mode' => 'optional', 'default' => 'disabled' ),
			'weddingspot'  => array( 'label' => 'Wedding Spot', 'mode' => 'optional', 'default' => 'disabled' ),
			'bbb'          => array( 'label' => 'BBB', 'mode' => 'optional', 'default' => 'disabled' ),
			'trustpilot'   => array( 'label' => 'Trustpilot', 'mode' => 'optional', 'default' => 'disabled' ),
			'csv'          => array( 'label' => 'Authorized CSV or JSON', 'mode' => 'import', 'default' => 'import_only' ),
		);
		return $core;
	}

	/**
	 * Status for a catalog source.
	 *
	 * @param string $slug Source slug.
	 * @return array
	 */
	public static function status_for( $slug ) {
		$adapters = self::adapters();
		if ( isset( $adapters[ $slug ] ) ) {
			return $adapters[ $slug ]->status();
		}
		$catalog = self::catalog();
		if ( ! isset( $catalog[ $slug ] ) ) {
			return array(
				'state'   => 'disabled',
				'label'   => 'Disabled',
				'message' => 'Unknown source.',
			);
		}
		$mode = $catalog[ $slug ]['default'];
		$labels = array(
			'needs_credentials' => 'Needs credentials',
			'needs_mapping'     => 'Needs mapping',
			'link_only'         => 'Link only',
			'import_only'       => 'Import only',
			'disabled'          => 'Disabled',
			'configured'        => 'Needs configuration',
		);
		return array(
			'state'   => $mode,
			'label'   => isset( $labels[ $mode ] ) ? $labels[ $mode ] : 'Disabled',
			'message' => 'This source has no live connection. Import or public links require authorization. Discovery profiles do not assert that reviews exist.',
		);
	}
}
