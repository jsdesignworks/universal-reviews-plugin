<?php
/**
 * Versioned database schema.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates and upgrades plugin tables.
 */
class Schema {

	/**
	 * Table name with WP prefix.
	 *
	 * @param string $suffix Table suffix without prefix.
	 * @return string
	 */
	public static function table( $suffix ) {
		global $wpdb;
		return $wpdb->prefix . 'jsdwrh_' . $suffix;
	}

	/**
	 * Install or upgrade schema.
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$t       = static function ( $suffix ) {
			return Schema::table( $suffix );
		};

		$sql = array();

		$sql[] = "CREATE TABLE {$t('estates')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			estate_key varchar(64) NOT NULL,
			display_name varchar(191) NOT NULL,
			public_slug varchar(191) NOT NULL,
			wp_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			ownerrez_property_id varchar(64) NOT NULL DEFAULT '',
			active tinyint(1) NOT NULL DEFAULT 1,
			retired tinyint(1) NOT NULL DEFAULT 0,
			sort_order int(11) NOT NULL DEFAULT 0,
			opt_out tinyint(1) NOT NULL DEFAULT 0,
			inherit_full_house tinyint(1) NOT NULL DEFAULT 0,
			mapping_status varchar(32) NOT NULL DEFAULT 'preview',
			aliases longtext NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY estate_key (estate_key),
			UNIQUE KEY public_slug (public_slug),
			KEY wp_post_id (wp_post_id),
			KEY active_sort (active, retired, sort_order)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('units')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			estate_id bigint(20) unsigned NOT NULL,
			unit_key varchar(64) NOT NULL,
			display_name varchar(191) NOT NULL,
			public_slug varchar(191) NOT NULL,
			wp_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			ownerrez_property_id varchar(64) NOT NULL DEFAULT '',
			active tinyint(1) NOT NULL DEFAULT 1,
			inherit_full_house tinyint(1) NOT NULL DEFAULT 0,
			mapping_status varchar(32) NOT NULL DEFAULT 'preview',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY estate_unit (estate_id, unit_key),
			KEY public_slug (public_slug),
			KEY wp_post_id (wp_post_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('sources')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			site_id bigint(20) unsigned NOT NULL DEFAULT 1,
			provider varchar(64) NOT NULL,
			account_key varchar(191) NOT NULL DEFAULT '',
			transport varchar(64) NOT NULL DEFAULT '',
			status varchar(32) NOT NULL DEFAULT 'needs_credentials',
			rights_fetch tinyint(1) NOT NULL DEFAULT 0,
			rights_store tinyint(1) NOT NULL DEFAULT 0,
			rights_display tinyint(1) NOT NULL DEFAULT 0,
			rights_summarize tinyint(1) NOT NULL DEFAULT 0,
			attribution_required tinyint(1) NOT NULL DEFAULT 1,
			retention_days int(11) NOT NULL DEFAULT 0,
			health varchar(32) NOT NULL DEFAULT 'unknown',
			last_success_at datetime NULL,
			checkpoint longtext NULL,
			credential_ref varchar(191) NOT NULL DEFAULT '',
			settings longtext NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY site_provider_account (site_id, provider, account_key),
			KEY status (status)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('listings')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source_id bigint(20) unsigned NOT NULL DEFAULT 0,
			estate_id bigint(20) unsigned NOT NULL DEFAULT 0,
			unit_id bigint(20) unsigned NOT NULL DEFAULT 0,
			provider varchar(64) NOT NULL,
			listing_id varchar(64) NOT NULL DEFAULT '',
			account_key varchar(191) NOT NULL DEFAULT '',
			listing_url text NULL,
			original_source varchar(64) NOT NULL DEFAULT '',
			mapping_status varchar(32) NOT NULL DEFAULT 'unassigned',
			handling varchar(32) NOT NULL DEFAULT 'verify',
			note text NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY provider_listing_scope (provider, listing_id, estate_id, unit_id),
			KEY listing_lookup (provider, listing_id),
			KEY estate_id (estate_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('reviews')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			estate_id bigint(20) unsigned NOT NULL DEFAULT 0,
			unit_id bigint(20) unsigned NOT NULL DEFAULT 0,
			review_date date NULL,
			date_precision varchar(16) NOT NULL DEFAULT 'day',
			rating decimal(4,2) NULL,
			rating_scale decimal(4,2) NOT NULL DEFAULT 5.00,
			stars_normalized decimal(4,2) NULL,
			display_name varchar(191) NOT NULL DEFAULT '',
			title text NULL,
			body longtext NULL,
			locale varchar(16) NOT NULL DEFAULT '',
			reply_body text NULL,
			moderation varchar(32) NOT NULL DEFAULT 'pending',
			published tinyint(1) NOT NULL DEFAULT 0,
			experience_type varchar(32) NOT NULL DEFAULT 'overnight',
			occasion varchar(64) NOT NULL DEFAULT '',
			tags varchar(191) NOT NULL DEFAULT '',
			origin_source varchar(64) NOT NULL DEFAULT 'unknown',
			winning_occurrence_id bigint(20) unsigned NOT NULL DEFAULT 0,
			fingerprint varchar(64) NOT NULL DEFAULT '',
			eligible tinyint(1) NOT NULL DEFAULT 0,
			expires_at datetime NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY scope_published_date (estate_id, unit_id, published, eligible, review_date, id),
			KEY estate_published_date (estate_id, published, eligible, review_date, id),
			KEY scope_stars (estate_id, published, eligible, stars_normalized, review_date, id),
			KEY fingerprint (fingerprint),
			KEY origin_source (origin_source),
			KEY moderation (moderation)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('occurrences')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			review_id bigint(20) unsigned NOT NULL DEFAULT 0,
			source_id bigint(20) unsigned NOT NULL DEFAULT 0,
			estate_id bigint(20) unsigned NOT NULL DEFAULT 0,
			unit_id bigint(20) unsigned NOT NULL DEFAULT 0,
			provider varchar(64) NOT NULL,
			account_key varchar(191) NOT NULL DEFAULT '',
			listing_id varchar(64) NOT NULL DEFAULT '',
			external_review_id varchar(64) NOT NULL DEFAULT '',
			origin_review_id varchar(64) NOT NULL DEFAULT '',
			transport_id varchar(64) NOT NULL DEFAULT '',
			origin_source varchar(64) NOT NULL DEFAULT '',
			source_url text NULL,
			fingerprint varchar(64) NOT NULL DEFAULT '',
			version varchar(64) NOT NULL DEFAULT '',
			source_updated_at datetime NULL,
			last_seen_run bigint(20) unsigned NOT NULL DEFAULT 0,
			visibility varchar(32) NOT NULL DEFAULT 'unknown',
			publication_eligible tinyint(1) NOT NULL DEFAULT 0,
			tombstone tinyint(1) NOT NULL DEFAULT 0,
			hold_from_aggregates tinyint(1) NOT NULL DEFAULT 0,
			payload_meta longtext NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY occurrence_identity (provider, account_key, listing_id, external_review_id),
			KEY review_id (review_id),
			KEY fingerprint (fingerprint),
			KEY origin_lookup (origin_source, origin_review_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('duplicates')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			estate_id bigint(20) unsigned NOT NULL DEFAULT 0,
			left_occurrence_id bigint(20) unsigned NOT NULL,
			right_occurrence_id bigint(20) unsigned NOT NULL,
			score decimal(5,2) NOT NULL DEFAULT 0,
			reason varchar(191) NOT NULL DEFAULT '',
			status varchar(32) NOT NULL DEFAULT 'candidate',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY pair (left_occurrence_id, right_occurrence_id),
			KEY estate_status (estate_id, status)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('decisions')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			decision_type varchar(32) NOT NULL,
			left_id bigint(20) unsigned NOT NULL DEFAULT 0,
			right_id bigint(20) unsigned NOT NULL DEFAULT 0,
			review_id bigint(20) unsigned NOT NULL DEFAULT 0,
			actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
			notes text NULL,
			reversed tinyint(1) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY pair (left_id, right_id),
			KEY review_id (review_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('batches')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			batch_type varchar(32) NOT NULL,
			status varchar(32) NOT NULL DEFAULT 'pending',
			dry_run tinyint(1) NOT NULL DEFAULT 1,
			totals longtext NULL,
			failed_csv longtext NULL,
			file_digest varchar(64) NOT NULL DEFAULT '',
			source_slug varchar(64) NOT NULL DEFAULT '',
			account_key varchar(191) NOT NULL DEFAULT '',
			preview_id bigint(20) unsigned NOT NULL DEFAULT 0,
			idempotency_key varchar(64) NOT NULL DEFAULT '',
			progress longtext NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY preview_id (preview_id),
			KEY idempotency_key (idempotency_key)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('csv_previews')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			preview_key varchar(64) NOT NULL,
			actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
			source_slug varchar(64) NOT NULL DEFAULT '',
			account_key varchar(191) NOT NULL DEFAULT '',
			file_name varchar(191) NOT NULL DEFAULT '',
			file_digest varchar(64) NOT NULL DEFAULT '',
			mapping_digest varchar(64) NOT NULL DEFAULT '',
			parser_version varchar(16) NOT NULL DEFAULT '',
			status varchar(32) NOT NULL DEFAULT 'previewing',
			mapping longtext NULL,
			totals longtext NULL,
			expires_at datetime NOT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY preview_key (preview_key),
			KEY actor_status (actor_id, status),
			KEY expires_at (expires_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('csv_rows')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			preview_id bigint(20) unsigned NOT NULL,
			record_no int(11) NOT NULL DEFAULT 0,
			checksum varchar(64) NOT NULL DEFAULT '',
			status varchar(32) NOT NULL DEFAULT 'ready',
			reason varchar(191) NOT NULL DEFAULT '',
			estate_id bigint(20) unsigned NOT NULL DEFAULT 0,
			unit_id bigint(20) unsigned NOT NULL DEFAULT 0,
			listing_id varchar(64) NOT NULL DEFAULT '',
			external_review_id varchar(64) NOT NULL DEFAULT '',
			pair_key varchar(64) NOT NULL DEFAULT '',
			decision varchar(32) NOT NULL DEFAULT '',
			payload longtext NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY preview_status (preview_id, status),
			KEY preview_record (preview_id, record_no)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('csv_journal')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			batch_id bigint(20) unsigned NOT NULL,
			row_id bigint(20) unsigned NOT NULL DEFAULT 0,
			action varchar(32) NOT NULL,
			review_id bigint(20) unsigned NOT NULL DEFAULT 0,
			occurrence_id bigint(20) unsigned NOT NULL DEFAULT 0,
			ownership varchar(32) NOT NULL DEFAULT '',
			after_checksum varchar(64) NOT NULL DEFAULT '',
			actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY batch_action (batch_id, action),
			KEY review_id (review_id),
			KEY occurrence_id (occurrence_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('csv_presets')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source_slug varchar(64) NOT NULL,
			account_key varchar(191) NOT NULL DEFAULT '',
			mapping longtext NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY source_account (source_slug, account_key)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('audit')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
			action varchar(64) NOT NULL,
			object_type varchar(32) NOT NULL DEFAULT '',
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			meta longtext NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY action_created (action, created_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('sync_runs')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			provider varchar(64) NOT NULL,
			account_key varchar(191) NOT NULL DEFAULT '',
			estate_id bigint(20) unsigned NOT NULL DEFAULT 0,
			mode varchar(32) NOT NULL DEFAULT 'incremental',
			status varchar(32) NOT NULL DEFAULT 'queued',
			watermark_utc datetime NULL,
			checkpoint longtext NULL,
			attempts int(11) NOT NULL DEFAULT 0,
			processed int(11) NOT NULL DEFAULT 0,
			errors longtext NULL,
			started_at datetime NULL,
			finished_at datetime NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY provider_status (provider, status),
			KEY created_at (created_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('leases')} (
			lease_key varchar(191) NOT NULL,
			owner_token varchar(64) NOT NULL,
			expires_at datetime NOT NULL,
			heartbeat_at datetime NOT NULL,
			PRIMARY KEY  (lease_key),
			KEY expires_at (expires_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('summaries')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			scope_type varchar(32) NOT NULL,
			scope_id bigint(20) unsigned NOT NULL DEFAULT 0,
			generation bigint(20) unsigned NOT NULL DEFAULT 1,
			eligible_count int(11) NOT NULL DEFAULT 0,
			scored_count int(11) NOT NULL DEFAULT 0,
			score_sum decimal(12,2) NOT NULL DEFAULT 0,
			average decimal(4,2) NULL,
			five_star_count int(11) NOT NULL DEFAULT 0,
			distribution longtext NULL,
			button_count int(11) NOT NULL DEFAULT 0,
			expires_at datetime NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY scope (scope_type, scope_id),
			KEY generation (generation)
		) $charset;";

		$sql[] = "CREATE TABLE {$t('rails')} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			scope_type varchar(32) NOT NULL,
			scope_id bigint(20) unsigned NOT NULL DEFAULT 0,
			layout varchar(32) NOT NULL DEFAULT 'property',
			generation bigint(20) unsigned NOT NULL DEFAULT 1,
			payload longtext NOT NULL,
			expires_at datetime NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY scope_layout (scope_type, scope_id, layout)
		) $charset;";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}

		self::migrate_listing_identity();
		update_option( 'jsdwrh_db_version', JSDWRH_DB_VERSION, false );
	}

	/**
	 * Allow the same listing ID on different source accounts.
	 */
	private static function migrate_listing_identity() {
		global $wpdb;
		$table = self::table( 'listings' );
		$dupes = $wpdb->get_var( "SELECT COUNT(*) FROM (SELECT provider, account_key, listing_id, estate_id, unit_id, COUNT(*) AS total FROM {$table} GROUP BY provider, account_key, listing_id, estate_id, unit_id HAVING total > 1) AS grouped" );
		if ( (int) $dupes > 0 ) {
			return;
		}
		$indexes = $wpdb->get_results( "SHOW INDEX FROM {$table}", ARRAY_A );
		$names   = array();
		foreach ( (array) $indexes as $index ) {
			$names[ $index['Key_name'] ] = true;
		}
		if ( isset( $names['provider_listing_scope'] ) ) {
			$wpdb->query( "ALTER TABLE {$table} DROP INDEX provider_listing_scope" );
		}
		if ( empty( $names['provider_account_listing'] ) ) {
			$wpdb->query( "ALTER TABLE {$table} ADD UNIQUE KEY provider_account_listing (provider, account_key, listing_id, estate_id, unit_id)" );
		}
	}

	/**
	 * Upgrade if needed.
	 */
	public static function maybe_upgrade() {
		$current = get_option( 'jsdwrh_db_version', '' );
		if ( JSDWRH_DB_VERSION !== $current ) {
			self::install();
		}
	}
}
