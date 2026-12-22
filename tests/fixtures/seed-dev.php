<?php
/**
 * Disposable development fixtures. Never ship in the production ZIP as public reviews.
 *
 * @package JSDW_ReviewHub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seed isolated fixture reviews for local UI testing.
 */
function jsdwrh_seed_dev_fixtures() {
	$estates = \JSDW\ReviewHub\Persistence\Repository::estates( true );
	if ( ! $estates ) {
		\JSDW\ReviewHub\Persistence\Repository::upsert_estate(
			array(
				'estate_key'     => 'harbor-house',
				'display_name'   => 'Harbor House',
				'public_slug'    => 'harbor-house',
				'mapping_status' => 'confirmed',
			)
		);
		\JSDW\ReviewHub\Persistence\Repository::upsert_estate(
			array(
				'estate_key'     => 'garden-cottage',
				'display_name'   => 'Garden Cottage',
				'public_slug'    => 'garden-cottage',
				'mapping_status' => 'confirmed',
			)
		);
		$estates = \JSDW\ReviewHub\Persistence\Repository::estates( true );
	}

	$samples = array(
		array( 'Alex P.', 5, 'A bright weekend', 'The house was ready when we arrived and the kitchen made group meals easy.', 'airbnb', '2026-11-02' ),
		array( 'Jordan K.', 5, 'Room for everyone', 'We had space to spread out and still gather for dinner each night.', 'vrbo', '2026-10-20' ),
		array( 'Sam R.', 4, 'Good stay overall', 'The location worked well for our group. We would plan grocery shopping earlier next time.', 'google', '2026-10-08' ),
		array( 'Riley M.', 5, 'Easy group trip', 'Check in was clear and the common areas stayed comfortable for a large family.', 'direct', '2026-09-18' ),
		array( 'Casey L.', 5, 'Quiet mornings', 'Coffee on the patio was the best part of each day.', 'google', '2026-09-01' ),
		array( 'Morgan T.', 5, 'Well organized', 'The layout made it simple for three families to share the house.', 'airbnb', '2026-08-22' ),
		array( 'Jamie S.', 3, 'Mixed experience', 'The property is large. A few amenities needed attention during our stay.', 'vrbo', '2026-08-10' ),
		array( 'Drew H.', 5, 'Great gathering place', 'We used the dining area every evening and appreciated the extra seating.', 'direct', '2026-07-29' ),
		array( 'Avery N.', 5, 'Would return', 'The bedrooms were comfortable and the host notes were useful.', 'google', '2026-07-12' ),
		array( 'Quinn B.', 5, 'Fun for kids', 'The outdoor space kept the children busy between meals.', 'airbnb', '2026-06-30' ),
		array( 'Parker W.', 5, 'Smooth weekend', 'Arrival instructions were accurate and the house matched the photos.', 'vrbo', '2026-06-14' ),
		array( 'Reese C.', 5, 'Good for reunions', 'We hosted relatives from several states and everyone had a place to sleep.', 'google', '2026-05-27' ),
	);

	$i = 0;
	foreach ( $estates as $estate ) {
		if ( ! (int) $estate['active'] ) {
			continue;
		}
		foreach ( $samples as $sample ) {
			++$i;
			\JSDW\ReviewHub\Import\Ingest::ingest(
				array(
					'provider'             => 'fixture',
					'account_key'          => 'local-dev',
					'listing_id'           => $estate['estate_key'],
					'external_review_id'   => 'fix-' . $estate['estate_key'] . '-' . $i,
					'origin_source'        => $sample[4],
					'estate_id'            => (int) $estate['id'],
					'display_name'         => $sample[0],
					'title'                => $sample[2],
					'body'                 => $sample[3],
					'rating'               => $sample[1],
					'rating_scale'         => 5,
					'review_date'          => $sample[5],
					'date_precision'       => 'day',
					'moderation'           => 'approved',
					'publication_eligible' => 1,
					'experience_type'      => 'overnight',
				)
			);
		}
		global $wpdb;
		$wpdb->update(
			\JSDW\ReviewHub\Schema::table( 'estates' ),
			array( 'mapping_status' => 'confirmed' ),
			array( 'id' => (int) $estate['id'] )
		);
	}

	\JSDW\ReviewHub\Summaries\Builder::rebuild_all();
}
