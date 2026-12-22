<?php
/**
 * Local CSV import checks. Run with: wp eval-file tests/integration/csv-import.php
 *
 * Optional private file: JSDWRH_CSV_FILE=/path/to/reviews.csv
 *
 * @package JSDW_ReviewHub
 */

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "WordPress is required.\n" );
	exit( 1 );
}

$fail  = 0;
$pass  = 0;
$check = static function ( $cond, $msg ) use ( &$fail, &$pass ) {
	if ( $cond ) {
		++$pass;
		echo "PASS  $msg\n";
	} else {
		++$fail;
		echo "FAIL  $msg\n";
	}
};

wp_set_current_user( 1 );
\JSDW\ReviewHub\Schema::install();
\JSDW\ReviewHub\Schema::install();

global $wpdb;
$prefix = $wpdb->prefix;
$check( '1.1.0' === get_option( 'jsdwrh_db_version' ), 'schema upgrade is idempotent at 1.1.0' );

$estate = $wpdb->get_row( "SELECT * FROM {$prefix}jsdwrh_estates WHERE estate_key = 'harbor-house'", ARRAY_A );
if ( ! $estate ) {
	$now = gmdate( 'Y-m-d H:i:s' );
	$wpdb->insert(
		$prefix . 'jsdwrh_estates',
		array(
			'estate_key'     => 'harbor-house',
			'display_name'   => 'Harbor House',
			'public_slug'    => 'harbor-house',
			'mapping_status' => 'confirmed',
			'active'         => 1,
			'created_at'     => $now,
			'updated_at'     => $now,
		)
	);
	$estate = $wpdb->get_row( "SELECT * FROM {$prefix}jsdwrh_estates WHERE estate_key = 'harbor-house'", ARRAY_A );
}
$wpdb->update(
	$prefix . 'jsdwrh_estates',
	array(
		'mapping_status' => 'confirmed',
		'active'         => 1,
	),
	array( 'id' => (int) $estate['id'] )
);
$check( ! empty( $estate['id'] ), 'confirmed local property exists' );

$csv = "estate_key,unit_key,provider,listing_id,external_review_id,origin_source,review_date,date_precision,rating,rating_scale,display_name,title,body,experience_type\n";
$csv .= "harbor-house,,example_pms,LIST-100,REV-LOCAL-1,airbnb,2026-04-12,day,5,5,Alex P.,Bright weekend,\"The kitchen, porch, and quiet rooms were easy.\",stay\n";
$csv .= "harbor-house,,example_pms,LIST-100,REV-LOCAL-2,vrbo,2026-04-13,day,4,5,Jordan K.,,\"A second stay with different text.\",stay\n";
$csv .= "harbor-house,,example_pms,LIST-100,REV-LOCAL-3,unknown,2026-04-14,day,5,5,Alex P.,,\"The kitchen, porch, and quiet rooms were easy.\",stay\n";
$path = tempnam( sys_get_temp_dir(), 'jsdwcsv' ) . '.csv';
file_put_contents( $path, $csv );

$before_reviews = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$prefix}jsdwrh_reviews" );
$preview        = \JSDW\ReviewHub\Import\CsvImport::create_preview_from_path(
	$path,
	array(
		'provider' => 'example_pms',
		'account'  => 'harbor-account',
	)
);
$check( ! empty( $preview['ok'] ), 'synthetic CSV preview stores' );
$preview_id = (int) ( $preview['preview_id'] ?? 0 );
$row        = \JSDW\ReviewHub\Import\CsvImport::preview( $preview_id );
$totals     = $row ? json_decode( (string) $row['totals'], true ) : array();
$check( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$prefix}jsdwrh_reviews" ) === $before_reviews, 'preview does not write canonical reviews' );
$check( (int) ( $totals['counts']['suspected_duplicate'] ?? 0 ) === 2, 'same-property matching text holds both rows' );

$wpdb->query( $wpdb->prepare( "UPDATE {$prefix}jsdwrh_csv_rows SET decision = 'keep_separate' WHERE preview_id = %d AND pair_key <> ''", $preview_id ) );
\JSDW\ReviewHub\Import\CsvImport::rebuild_preview( $preview_id );
$row    = \JSDW\ReviewHub\Import\CsvImport::preview( $preview_id );
$totals = json_decode( (string) $row['totals'], true );
$check( (int) ( $totals['ready'] ?? 0 ) === 3, 'keep separate makes the validated rows ready' );

$confirm = \JSDW\ReviewHub\Import\CsvImport::confirm( $preview_id, true );
$check( ! empty( $confirm['batch_id'] ), 'confirm creates a CSV batch' );
$batch_id = (int) $confirm['batch_id'];
do {
	$chunk = \JSDW\ReviewHub\Import\CsvImport::process_chunk( $batch_id );
} while ( empty( $chunk['done'] ) && ! empty( $chunk['ok'] ) );

$created = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$prefix}jsdwrh_csv_rows WHERE preview_id = %d AND status = 'imported'", $preview_id ) );
$check( 3 === $created, 'validated rows persist as imported' );
$stored = $wpdb->get_results( "SELECT moderation, published, eligible FROM {$prefix}jsdwrh_reviews WHERE id IN (SELECT review_id FROM {$prefix}jsdwrh_csv_journal WHERE batch_id = " . (int) $batch_id . ")", ARRAY_A );
$all_pending = 3 === count( $stored );
foreach ( (array) $stored as $item ) {
	if ( 'pending' !== $item['moderation'] || ! empty( $item['published'] ) || ! empty( $item['eligible'] ) ) {
		$all_pending = false;
	}
}
$check( $all_pending, 'each imported review is pending, unpublished, and not eligible' );
$pending = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$prefix}jsdwrh_reviews WHERE moderation = 'pending' AND published = 0 AND eligible = 0 AND body LIKE 'The kitchen%'" );
$check( $pending >= 1, 'imported reviews stay pending and unpublished' );
$public = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$prefix}jsdwrh_reviews WHERE published = 1 AND body LIKE 'The kitchen, porch%'" );
$check( 0 === $public, 'imported reviews are not public' );

$again = \JSDW\ReviewHub\Import\CsvImport::create_preview_from_path(
	$path,
	array(
		'provider' => 'example_pms',
		'account'  => 'harbor-account',
	)
);
$second = \JSDW\ReviewHub\Import\CsvImport::preview( (int) $again['preview_id'] );
$second_totals = json_decode( (string) $second['totals'], true );
$check( (int) ( $second_totals['counts']['existing'] ?? 0 ) + (int) ( $second_totals['counts']['suspected_duplicate'] ?? 0 ) >= 3, 'second preview does not treat stored reviews as new ready rows' );

$rollback = \JSDW\ReviewHub\Import\CsvImport::rollback( $batch_id );
$check( ! empty( $rollback['ok'] ) && 3 === (int) $rollback['removed'], 'rollback removes unchanged batch-owned reviews' );
$left = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$prefix}jsdwrh_csv_journal WHERE batch_id = %d AND action = 'created'", $batch_id ) );
$check( 0 === $left, 'rollback journal no longer claims created reviews' );
$repeat = \JSDW\ReviewHub\Import\CsvImport::rollback( $batch_id );
$check( 0 === (int) ( $repeat['removed'] ?? 0 ), 'repeat rollback is a no-op' );

$private = getenv( 'JSDWRH_CSV_FILE' );
if ( $private && is_readable( $private ) ) {
	$parsed = \JSDW\ReviewHub\Import\CsvParser::parse_file( $private );
	$check( hash_file( 'sha256', $private ) === $parsed['digest'], 'private file digest matches the uploaded bytes' );
	$ids = array();
	foreach ( $parsed['rows'] as $item ) {
		$ids[ $item['external_review_id'] ] = true;
	}
	$check( count( $parsed['rows'] ) === count( $ids ), 'private file external IDs are distinct' );
	$preview = \JSDW\ReviewHub\Import\CsvImport::create_preview_from_path(
		$private,
		array(
			'provider' => 'ownerrez',
			'account'  => 'ownerrez',
		)
	);
	$check( ! empty( $preview['ok'] ), 'private CSV preview stores without importing' );
	$private_preview = \JSDW\ReviewHub\Import\CsvImport::preview( (int) $preview['preview_id'] );
	$private_totals  = json_decode( (string) $private_preview['totals'], true );
	$pair_rows       = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$prefix}jsdwrh_csv_rows WHERE preview_id = %d AND status = 'suspected_duplicate'", (int) $preview['preview_id'] ) );
	$pair_keys       = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT pair_key) FROM {$prefix}jsdwrh_csv_rows WHERE preview_id = %d AND pair_key <> ''", (int) $preview['preview_id'] ) );
	echo 'PRIVATE rows=' . (int) ( $private_totals['rows'] ?? 0 ) . ' pairs=' . $pair_keys . ' flagged=' . $pair_rows . ' ready=' . (int) ( $private_totals['ready'] ?? 0 ) . "\n";
	$check( 0 === (int) ( $private_totals['ready'] ?? 0 ) || (int) ( $private_totals['ready'] ?? 0 ) < (int) ( $private_totals['rows'] ?? 0 ), 'private preview does not auto-import held or unmapped rows' );
	$check( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$prefix}jsdwrh_reviews WHERE published = 1 AND moderation = 'pending'" ) === 0, 'private preview leaves public reviews unchanged' );
}

@unlink( $path );
echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
