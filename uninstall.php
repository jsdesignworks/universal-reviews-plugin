<?php
/**
 * Uninstall handler. Deletes plugin data only when the admin opted in.
 *
 * @package JSDW_ReviewHub
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$settings = get_option( 'jsdwrh_settings', array() );
$delete   = is_array( $settings ) && ! empty( $settings['uninstall_delete_data'] );

if ( ! $delete ) {
	return;
}

global $wpdb;

$tables = array(
	'estates',
	'units',
	'sources',
	'listings',
	'reviews',
	'occurrences',
	'duplicates',
	'decisions',
	'batches',
	'audit',
	'sync_runs',
	'leases',
	'summaries',
	'rails',
	'csv_previews',
	'csv_rows',
	'csv_journal',
	'csv_presets',
);

foreach ( $tables as $suffix ) {
	$table = $wpdb->prefix . 'jsdwrh_' . $suffix;
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
}

$options = array(
	'jsdwrh_settings',
	'jsdwrh_db_version',
	'jsdwrh_wizard',
	'jsdwrh_profile_preview',
	'jsdwrh_activation_redirect',
	'jsdwrh_clone_fingerprint',
	'jsdwrh_diagnostics',
	'jsdwrh_setup_status',
	'jsdwrh_ownerrez_secret',
	'jsdwrh_ownerrez_last_test',
	'jsdwrh_guesty_secret',
	'jsdwrh_guesty_token',
	'jsdwrh_guesty_last_test',
	'jsdwrh_google_oauth',
);

foreach ( $options as $option ) {
	delete_option( $option );
}

$role = get_role( 'administrator' );
if ( $role ) {
	foreach ( array( 'jsdwrh_manage', 'jsdwrh_moderate', 'jsdwrh_sync', 'jsdwrh_import' ) as $cap ) {
		$role->remove_cap( $cap );
	}
}
