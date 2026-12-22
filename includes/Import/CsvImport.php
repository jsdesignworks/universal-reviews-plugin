<?php
/**
 * Durable CSV preview, commit, chunk processing, and owned rollback.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Import;

use JSDW\ReviewHub\Audit;
use JSDW\ReviewHub\Capabilities;
use JSDW\ReviewHub\Clock;
use JSDW\ReviewHub\IDs;
use JSDW\ReviewHub\Persistence\Repository;
use JSDW\ReviewHub\Queue\Lease;
use JSDW\ReviewHub\Queue\Scheduler;
use JSDW\ReviewHub\Schema;
use JSDW\ReviewHub\Settings;
use JSDW\ReviewHub\Summaries\Builder;
use JSDW\ReviewHub\Text;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CSV import service. Preview writes private staging only.
 */
class CsvImport {

	const PARSER_VERSION = '1.1.0';
	const CHUNK          = 50;

	/**
	 * Whether the current user may import.
	 *
	 * @return bool
	 */
	public static function can_import() {
		return current_user_can( Capabilities::IMPORT ) || Capabilities::can_manage();
	}

	/**
	 * Create a preview from an uploaded file.
	 *
	 * @param array $file     Uploaded file.
	 * @param array $config   Provider, account, delimiter.
	 * @return array
	 */
	public static function create_preview( array $file, array $config ) {
		if ( ! self::can_import() ) {
			return array( 'ok' => false, 'message' => 'You do not have permission to import reviews.' );
		}
		if ( empty( $file['tmp_name'] ) || ! empty( $file['error'] ) ) {
			return array( 'ok' => false, 'message' => 'Choose a CSV file. Upload error code: ' . (int) ( $file['error'] ?? 0 ) . '.' );
		}
		$name = sanitize_file_name( $file['name'] ?? 'upload.csv' );
		$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'csv', 'json' ), true ) ) {
			return array( 'ok' => false, 'message' => 'Only CSV or JSON review files are accepted.' );
		}

		return self::store_preview( $file['tmp_name'], $name, $config );
	}

	/**
	 * Create a preview from a server-side file. CLI and tests only.
	 *
	 * @param string $path   Readable path.
	 * @param array  $config Provider, account, delimiter.
	 * @return array
	 */
	public static function create_preview_from_path( $path, array $config ) {
		if ( ! self::can_import() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return array( 'ok' => false, 'message' => 'You do not have permission to import reviews.' );
		}
		if ( ! is_readable( $path ) ) {
			return array( 'ok' => false, 'message' => 'The import file could not be read.' );
		}
		return self::store_preview( $path, sanitize_file_name( basename( $path ) ), $config );
	}

	/**
	 * Parse and persist a private preview.
	 *
	 * @param string $path   File path.
	 * @param string $name   Display name.
	 * @param array  $config Config.
	 * @return array
	 */
	private static function store_preview( $path, $name, array $config ) {
		$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( 'json' === $ext ) {
			$parsed = CsvParser::parse_json_file( $path );
		} elseif ( 'csv' === $ext ) {
			$parsed = CsvParser::parse_file( $path, $config['delimiter'] ?? '' );
		} else {
			return array( 'ok' => false, 'message' => 'Only CSV or JSON review files are accepted.' );
		}
		if ( $parsed['errors'] && ! $parsed['rows'] ) {
			return array( 'ok' => false, 'message' => implode( ' ', $parsed['errors'] ) );
		}

		$provider = sanitize_key( $config['provider'] ?? '' );
		$account  = Identity::account_key( $provider, $config['account'] ?? '' );
		if ( '' === $provider ) {
			return array( 'ok' => false, 'message' => 'Choose a source slug before preview.' );
		}

		$providers = array();
		foreach ( $parsed['rows'] as $row ) {
			if ( ! empty( $row['provider'] ) ) {
				$providers[ sanitize_key( $row['provider'] ) ] = true;
			}
		}
		if ( count( $providers ) > 1 ) {
			return array( 'ok' => false, 'message' => 'This file mixes providers. Split the export or map one source account.' );
		}
		if ( 1 === count( $providers ) ) {
			$file_provider = (string) array_key_first( $providers );
			if ( $file_provider && $file_provider !== $provider ) {
				return array( 'ok' => false, 'message' => 'The file provider does not match the selected source account.' );
			}
		}

		$mapping = self::auto_map( $parsed['headers'] );
		$preset  = self::load_preset( $provider, $account );
		if ( $preset ) {
			foreach ( $preset as $field => $header ) {
				if ( '' === ( $mapping[ $field ] ?? '' ) && in_array( $header, $parsed['headers'], true ) ) {
					$mapping[ $field ] = $header;
				}
			}
		}
		global $wpdb;
		$key = wp_generate_password( 20, false, false );
		$wpdb->insert(
			Schema::table( 'csv_previews' ),
			array(
				'preview_key'    => $key,
				'actor_id'       => get_current_user_id(),
				'source_slug'    => $provider,
				'account_key'    => $account,
				'file_name'      => $name,
				'file_digest'    => $parsed['digest'],
				'mapping_digest' => hash( 'sha256', wp_json_encode( $mapping ) ),
				'parser_version' => self::PARSER_VERSION,
				'status'         => 'previewing',
				'mapping'        => wp_json_encode(
					array(
						'columns'          => $mapping,
						'delimiter'        => $parsed['delimiter'],
						'single_estate_id' => 0,
						'headers'          => $parsed['headers'],
					)
				),
				'totals'         => wp_json_encode( array( 'parse_errors' => $parsed['errors'] ) ),
				'expires_at'     => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
				'created_at'     => Clock::utc_now(),
				'updated_at'     => Clock::utc_now(),
			)
		);
		$preview_id = (int) $wpdb->insert_id;
		if ( $preview_id < 1 ) {
			return array( 'ok' => false, 'message' => 'The preview could not be stored.' );
		}

		foreach ( $parsed['rows'] as $row ) {
			$wpdb->insert(
				Schema::table( 'csv_rows' ),
				array(
					'preview_id' => $preview_id,
					'record_no'  => (int) $row['_record_no'],
					'checksum'   => hash( 'sha256', wp_json_encode( $row ) ),
					'status'     => 'parsed',
					'reason'     => '',
					'payload'    => wp_json_encode( $row ),
					'created_at' => Clock::utc_now(),
					'updated_at' => Clock::utc_now(),
				)
			);
		}
		self::rebuild_preview( $preview_id );
		Audit::log( 'csv_preview', 'preview', $preview_id, array( 'rows' => count( $parsed['rows'] ), 'digest' => $parsed['digest'] ) );
		return array( 'ok' => true, 'preview_id' => $preview_id, 'message' => 'Preview stored. Canonical reviews were not changed.' );
	}

	/**
	 * Save column mapping and regenerate decisions.
	 *
	 * @param int   $preview_id Preview.
	 * @param array $columns    Field to header.
	 * @param int   $estate_id  Optional single property.
	 * @return array
	 */
	public static function save_mapping( $preview_id, array $columns, $estate_id = 0 ) {
		$preview = self::preview( $preview_id );
		if ( ! $preview ) {
			return array( 'ok' => false, 'message' => 'Preview not found or expired.' );
		}
		$used = array();
		foreach ( $columns as $field => $header ) {
			$header = strtolower( trim( (string) $header ) );
			if ( '' === $header ) {
				continue;
			}
			if ( isset( $used[ $header ] ) ) {
				return array( 'ok' => false, 'message' => 'Two fields cannot use the same column: ' . $header . '.' );
			}
			$used[ $header ] = $field;
			$columns[ $field ] = $header;
		}
		$map = json_decode( (string) $preview['mapping'], true );
		$map['columns']          = $columns;
		$map['single_estate_id'] = (int) $estate_id;
		global $wpdb;
		$wpdb->update(
			Schema::table( 'csv_previews' ),
			array(
				'mapping'        => wp_json_encode( $map ),
				'mapping_digest' => hash( 'sha256', wp_json_encode( $columns ) ),
				'updated_at'     => Clock::utc_now(),
			),
			array( 'id' => (int) $preview_id )
		);
		self::save_preset( $preview['source_slug'], $preview['account_key'], $columns );
		self::rebuild_preview( $preview_id );
		return array( 'ok' => true, 'message' => 'Column mapping saved. Review the regenerated preview.' );
	}

	/**
	 * Bind a source listing to a confirmed property and regenerate the preview.
	 *
	 * @param int    $preview_id Preview.
	 * @param string $listing_id Listing.
	 * @param int    $estate_id  Estate.
	 * @return array
	 */
	public static function save_binding( $preview_id, $listing_id, $estate_id ) {
		$preview = self::preview( $preview_id );
		$estate  = self::estate_by_id( $estate_id );
		if ( ! $preview || ! $estate ) {
			return array( 'ok' => false, 'message' => 'Choose an existing property mapping.' );
		}
		if ( ! in_array( $estate['mapping_status'], array( 'confirmed', 'active' ), true ) || empty( $estate['active'] ) ) {
			return array( 'ok' => false, 'message' => 'Bind listings only to a confirmed active property.' );
		}
		global $wpdb;
		$listing = Identity::listing_id( $preview['source_slug'], $listing_id );
		$exists  = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM ' . Schema::table( 'listings' ) . ' WHERE provider = %s AND account_key = %s AND listing_id = %s AND estate_id = %d',
				$preview['source_slug'],
				$preview['account_key'],
				$listing,
				(int) $estate_id
			)
		);
		$row = array(
			'estate_id'      => (int) $estate_id,
			'unit_id'        => 0,
			'provider'       => $preview['source_slug'],
			'account_key'    => $preview['account_key'],
			'listing_id'     => $listing,
			'mapping_status' => 'confirmed',
			'handling'       => 'csv',
			'updated_at'     => Clock::utc_now(),
		);
		if ( $exists ) {
			$wpdb->update( Schema::table( 'listings' ), $row, array( 'id' => (int) $exists ) );
		} else {
			$row['created_at'] = Clock::utc_now();
			$wpdb->insert( Schema::table( 'listings' ), $row );
		}
		self::rebuild_preview( $preview_id );
		Audit::log( 'csv_binding', 'estate', (int) $estate_id, array( 'listing_id' => $listing ) );
		return array( 'ok' => true, 'message' => 'Listing binding saved. Affected rows were rechecked.' );
	}

	/**
	 * Confirm import of ready rows.
	 *
	 * @param int  $preview_id Preview.
	 * @param bool $ack_held   Held rows acknowledged.
	 * @return array
	 */
	public static function confirm( $preview_id, $ack_held ) {
		$preview = self::preview( $preview_id );
		if ( ! $preview ) {
			return array( 'ok' => false, 'message' => 'Preview not found, expired, or owned by another user.' );
		}
		$totals = json_decode( (string) $preview['totals'], true );
		$ready  = (int) ( $totals['ready'] ?? 0 );
		$held   = (int) ( $totals['held'] ?? 0 );
		if ( $ready < 1 ) {
			return array( 'ok' => false, 'message' => 'No validated rows are ready to import.' );
		}
		if ( $held > 0 && ! $ack_held ) {
			return array( 'ok' => false, 'message' => 'Acknowledge held rows before importing only the validated rows.' );
		}

		self::rebuild_preview( $preview_id );
		$preview = self::preview( $preview_id );
		$totals  = json_decode( (string) $preview['totals'], true );
		if ( (int) ( $totals['ready'] ?? 0 ) !== $ready ) {
			return array( 'ok' => false, 'message' => 'The preview changed during confirmation. Review it again.' );
		}

		$key = hash( 'sha256', $preview_id . '|' . $preview['file_digest'] . '|' . $preview['mapping_digest'] );
		global $wpdb;
		$existing = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Schema::table( 'batches' ) . ' WHERE idempotency_key = %s AND batch_type = %s', $key, 'csv' ) );
		if ( $existing ) {
			return array( 'ok' => true, 'batch_id' => (int) $existing, 'message' => 'This preview already has an import batch.' );
		}

		$batch_id = BatchRunner::create(
			'csv',
			array(
				'preview_id' => (int) $preview_id,
				'ready'      => $ready,
				'held'       => $held,
			),
			false
		);
		$wpdb->update(
			Schema::table( 'batches' ),
			array(
				'status'          => 'queued',
				'file_digest'     => $preview['file_digest'],
				'source_slug'     => $preview['source_slug'],
				'account_key'     => $preview['account_key'],
				'preview_id'      => (int) $preview_id,
				'idempotency_key' => $key,
				'progress'        => wp_json_encode( array( 'processed' => 0, 'created' => 0, 'held' => $held ) ),
				'updated_at'      => Clock::utc_now(),
			),
			array( 'id' => $batch_id )
		);
		$wpdb->update( Schema::table( 'csv_previews' ), array( 'status' => 'queued', 'updated_at' => Clock::utc_now() ), array( 'id' => (int) $preview_id ) );
		Scheduler::enqueue( 'jsdwrh_csv_import', array( 'batch_id' => $batch_id ) );
		self::process_chunk( $batch_id );
		Audit::log( 'csv_import_confirmed', 'batch', $batch_id, array( 'ready' => $ready, 'held' => $held ) );
		return array( 'ok' => true, 'batch_id' => $batch_id, 'message' => 'Import queued. Validated rows are stored as pending and unpublished.' );
	}

	/**
	 * Process one chunk.
	 *
	 * @param int $batch_id Batch.
	 * @return array
	 */
	public static function process_chunk( $batch_id ) {
		global $wpdb;
		$batch = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'batches' ) . ' WHERE id = %d', (int) $batch_id ), ARRAY_A );
		if ( ! $batch || 'csv' !== $batch['batch_type'] ) {
			return array( 'ok' => false, 'message' => 'CSV batch not found.' );
		}
		if ( in_array( $batch['status'], array( 'completed', 'completed_holds', 'rolled_back', 'rollback_conflicts' ), true ) ) {
			return array( 'ok' => true, 'message' => 'Batch is already finished.', 'done' => true );
		}
		$token = Lease::acquire( 'csv_batch_' . (int) $batch_id, 120 );
		if ( ! $token ) {
			return array( 'ok' => false, 'message' => 'Another worker holds this batch.' );
		}
		$wpdb->update( Schema::table( 'batches' ), array( 'status' => 'running', 'updated_at' => Clock::utc_now() ), array( 'id' => (int) $batch_id ) );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . Schema::table( 'csv_rows' ) . ' WHERE preview_id = %d AND status = %s ORDER BY record_no ASC LIMIT %d',
				(int) $batch['preview_id'],
				'ready',
				self::CHUNK
			),
			ARRAY_A
		);
		$created = 0;
		$failed  = 0;
		foreach ( (array) $rows as $row ) {
			$payload = json_decode( (string) $row['payload'], true );
			$map     = json_decode( (string) self::preview_raw( (int) $batch['preview_id'] )['mapping'], true );
			$mapped  = self::apply_columns( is_array( $payload ) ? $payload : array(), $map['columns'] ?? array() );
			$check   = self::classify_row( $mapped, $batch['source_slug'], $batch['account_key'], is_array( $map ) ? $map : array(), (string) $row['decision'] );
			if ( 'ready' !== $check['status'] ) {
				$wpdb->update(
					Schema::table( 'csv_rows' ),
					array( 'status' => 'held', 'reason' => $check['reason'], 'updated_at' => Clock::utc_now() ),
					array( 'id' => (int) $row['id'] )
				);
				continue;
			}
			$result = Ingest::insert_pending(
				$check['record'],
				array(
					'batch_id' => (int) $batch_id,
					'row_id'   => (int) $row['id'],
					'actor_id' => (int) $batch['created_by'],
				)
			);
			if ( 'created' === $result['status'] && $result['review_id'] > 0 && $result['occurrence_id'] > 0 ) {
				$wpdb->update( Schema::table( 'csv_rows' ), array( 'status' => 'imported', 'reason' => 'pending moderation', 'updated_at' => Clock::utc_now() ), array( 'id' => (int) $row['id'] ) );
				++$created;
			} elseif ( 'unchanged' === $result['status'] ) {
				$wpdb->update( Schema::table( 'csv_rows' ), array( 'status' => 'existing', 'reason' => $result['reason'], 'updated_at' => Clock::utc_now() ), array( 'id' => (int) $row['id'] ) );
			} elseif ( 'conflict' === $result['status'] ) {
				$wpdb->update( Schema::table( 'csv_rows' ), array( 'status' => 'conflicting', 'reason' => $result['reason'], 'updated_at' => Clock::utc_now() ), array( 'id' => (int) $row['id'] ) );
				++$failed;
			} else {
				$wpdb->update( Schema::table( 'csv_rows' ), array( 'status' => 'held', 'reason' => $result['reason'], 'updated_at' => Clock::utc_now() ), array( 'id' => (int) $row['id'] ) );
				++$failed;
			}
		}

		$remaining = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Schema::table( 'csv_rows' ) . ' WHERE preview_id = %d AND status = %s', (int) $batch['preview_id'], 'ready' ) );
		$held      = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Schema::table( 'csv_rows' ) . " WHERE preview_id = %d AND status NOT IN ('imported','existing')", (int) $batch['preview_id'] ) );
		$progress  = json_decode( (string) $batch['progress'], true );
		$progress  = is_array( $progress ) ? $progress : array();
		$progress['created'] = (int) ( $progress['created'] ?? 0 ) + $created;
		$progress['failed']  = (int) ( $progress['failed'] ?? 0 ) + $failed;
		$progress['held']    = $held;
		$status = 'running';
		if ( 0 === $remaining ) {
			$status = $held > 0 ? 'completed_holds' : 'completed';
			Builder::rebuild_all();
		} else {
			Scheduler::enqueue( 'jsdwrh_csv_import', array( 'batch_id' => (int) $batch_id ), false );
		}
		$wpdb->update(
			Schema::table( 'batches' ),
			array(
				'status'     => $status,
				'progress'   => wp_json_encode( $progress ),
				'updated_at' => Clock::utc_now(),
			),
			array( 'id' => (int) $batch_id )
		);
		Lease::release( 'csv_batch_' . (int) $batch_id, $token );
		return array( 'ok' => true, 'done' => 0 === $remaining, 'created' => $created, 'remaining' => $remaining );
	}

	/**
	 * Preview rollback impact.
	 *
	 * @param int $batch_id Batch.
	 * @return array
	 */
	public static function rollback_preview( $batch_id ) {
		global $wpdb;
		$batch = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'batches' ) . ' WHERE id = %d', (int) $batch_id ), ARRAY_A );
		if ( ! $batch || 'csv' !== $batch['batch_type'] ) {
			return array( 'ok' => false, 'message' => 'Only CSV batches with an ownership journal can use this rollback.' );
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'csv_journal' ) . ' WHERE batch_id = %d AND action = %s', (int) $batch_id, 'created' ), ARRAY_A );
		$safe = 0;
		$conflicts = array();
		foreach ( (array) $rows as $row ) {
			$reason = self::rollback_conflict( $row );
			if ( $reason ) {
				$conflicts[] = array( 'review_id' => (int) $row['review_id'], 'reason' => $reason );
			} else {
				++$safe;
			}
		}
		return array(
			'ok'        => true,
			'safe'      => $safe,
			'conflicts' => $conflicts,
			'message'   => 'Rollback will remove only unchanged pending reviews created by this batch.',
		);
	}

	/**
	 * Confirm rollback.
	 *
	 * @param int $batch_id Batch.
	 * @return array
	 */
	public static function rollback( $batch_id ) {
		global $wpdb;
		$preview = self::rollback_preview( $batch_id );
		if ( empty( $preview['ok'] ) ) {
			return $preview;
		}
		$token = Lease::acquire( 'csv_rollback_' . (int) $batch_id, 120 );
		if ( ! $token ) {
			return array( 'ok' => false, 'message' => 'Rollback is already running.' );
		}
		$wpdb->update( Schema::table( 'batches' ), array( 'status' => 'rolling_back', 'updated_at' => Clock::utc_now() ), array( 'id' => (int) $batch_id ) );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'csv_journal' ) . ' WHERE batch_id = %d AND action = %s ORDER BY id DESC', (int) $batch_id, 'created' ), ARRAY_A );
		$removed = 0;
		$conflicts = 0;
		foreach ( (array) $rows as $row ) {
			$reason = self::rollback_conflict( $row );
			if ( $reason ) {
				++$conflicts;
				continue;
			}
			$wpdb->delete( Schema::table( 'occurrences' ), array( 'id' => (int) $row['occurrence_id'] ), array( '%d' ) );
			$wpdb->delete( Schema::table( 'reviews' ), array( 'id' => (int) $row['review_id'] ), array( '%d' ) );
			$wpdb->update( Schema::table( 'csv_journal' ), array( 'action' => 'rolled_back' ), array( 'id' => (int) $row['id'] ) );
			++$removed;
		}
		$status = $conflicts ? 'rollback_conflicts' : 'rolled_back';
		$wpdb->update( Schema::table( 'batches' ), array( 'status' => $status, 'updated_at' => Clock::utc_now() ), array( 'id' => (int) $batch_id ) );
		Builder::rebuild_all();
		Lease::release( 'csv_rollback_' . (int) $batch_id, $token );
		Audit::log( 'csv_rollback', 'batch', (int) $batch_id, array( 'removed' => $removed, 'conflicts' => $conflicts ) );
		return array(
			'ok'        => 0 === $conflicts,
			'removed'   => $removed,
			'conflicts' => $conflicts,
			'message'   => $conflicts ? 'Rollback finished with conflicts. Unchanged owned rows were removed.' : 'Rollback removed unchanged reviews created by this batch.',
		);
	}

	/**
	 * Load a preview owned by the current user.
	 *
	 * @param int $preview_id Preview.
	 * @return array|null
	 */
	public static function preview( $preview_id ) {
		$row = self::preview_raw( $preview_id );
		if ( ! $row ) {
			return null;
		}
		if ( $row['expires_at'] < Clock::utc_now() ) {
			return null;
		}
		if ( (int) $row['actor_id'] !== get_current_user_id() && ! current_user_can( 'manage_options' ) && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return null;
		}
		return $row;
	}

	/**
	 * Paginated preview rows.
	 *
	 * @param int    $preview_id Preview.
	 * @param string $status     Filter.
	 * @param int    $page       Page.
	 * @return array
	 */
	public static function rows( $preview_id, $status = '', $page = 1 ) {
		global $wpdb;
		$page  = max( 1, (int) $page );
		$limit = 25;
		$off   = ( $page - 1 ) * $limit;
		$table = Schema::table( 'csv_rows' );
		if ( $status ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE preview_id = %d AND status = %s", (int) $preview_id, $status ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE preview_id = %d AND status = %s ORDER BY record_no ASC LIMIT %d OFFSET %d", (int) $preview_id, $status, $limit, $off ), ARRAY_A );
		} else {
			$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE preview_id = %d", (int) $preview_id ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE preview_id = %d ORDER BY record_no ASC LIMIT %d OFFSET %d", (int) $preview_id, $limit, $off ), ARRAY_A );
		}
		return array( 'total' => $total, 'rows' => $rows ?: array(), 'page' => $page );
	}

	/**
	 * Exception CSV for download.
	 *
	 * @param int $preview_id Preview.
	 * @return string
	 */
	public static function exceptions_csv( $preview_id ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT record_no, status, reason, listing_id, external_review_id FROM ' . Schema::table( 'csv_rows' ) . " WHERE preview_id = %d AND status NOT IN ('ready','imported') ORDER BY record_no ASC", (int) $preview_id ), ARRAY_A );
		$out  = "record_no,status,reason,listing_id,external_review_id\n";
		foreach ( (array) $rows as $row ) {
			$out .= implode(
				',',
				array(
					(int) $row['record_no'],
					self::csv_cell( $row['status'] ),
					self::csv_cell( $row['reason'] ),
					self::csv_cell( $row['listing_id'] ),
					self::csv_cell( $row['external_review_id'] ),
				)
			) . "\n";
		}
		return $out;
	}

	/**
	 * Delete expired previews and their row payloads.
	 */
	public static function cleanup() {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . Schema::table( 'csv_previews' ) . ' WHERE expires_at < %s AND status IN (%s,%s)', Clock::utc_now(), 'previewing', 'ready' ) );
		foreach ( (array) $ids as $id ) {
			$wpdb->delete( Schema::table( 'csv_rows' ), array( 'preview_id' => (int) $id ), array( '%d' ) );
			$wpdb->update( Schema::table( 'csv_previews' ), array( 'status' => 'expired', 'updated_at' => Clock::utc_now() ), array( 'id' => (int) $id ) );
		}
	}

	/**
	 * Rebuild row decisions for a preview.
	 *
	 * @param int $preview_id Preview.
	 */
	public static function rebuild_preview( $preview_id ) {
		global $wpdb;
		$preview = self::preview_raw( $preview_id );
		if ( ! $preview ) {
			return;
		}
		$map  = json_decode( (string) $preview['mapping'], true );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'csv_rows' ) . ' WHERE preview_id = %d ORDER BY record_no ASC', (int) $preview_id ), ARRAY_A );
		$seen_ids = array();
		$pairs    = array();
		$prepared = array();
		$origins    = array();
		$properties = array();
		foreach ( (array) $rows as $row ) {
			if ( in_array( $row['status'], array( 'imported', 'existing', 'skipped' ), true ) && 'ready' !== $preview['status'] ) {
				$prepared[ (int) $row['id'] ] = array(
					'status' => $row['status'],
					'reason' => $row['reason'],
					'record' => array(
						'estate_id'          => (int) $row['estate_id'],
						'unit_id'            => (int) $row['unit_id'],
						'listing_id'         => $row['listing_id'],
						'external_review_id' => $row['external_review_id'],
					),
					'pair_key' => $row['pair_key'],
				);
				continue;
			}
			$raw    = json_decode( (string) $row['payload'], true );
			$mapped = self::apply_columns( is_array( $raw ) ? $raw : array(), $map['columns'] ?? array() );
			$origin = sanitize_key( $mapped['origin_source'] ? $mapped['origin_source'] : 'unknown' );
			$origins[ $origin ] = ( $origins[ $origin ] ?? 0 ) + 1;
			$prop = $mapped['estate_key'] ? $mapped['estate_key'] : ( $mapped['listing_id'] ? $mapped['listing_id'] : 'unassigned' );
			$properties[ $prop ] = ( $properties[ $prop ] ?? 0 ) + 1;
			$check  = self::classify_row( $mapped, $preview['source_slug'], $preview['account_key'], $map, (string) $row['decision'] );
			$prepared[ (int) $row['id'] ] = $check;
			if ( ! empty( $check['record']['external_review_id'] ) ) {
				$ext = $check['record']['listing_id'] . '|' . $check['record']['external_review_id'];
				if ( isset( $seen_ids[ $ext ] ) ) {
					$prepared[ (int) $row['id'] ]['status'] = 'held';
					$prepared[ (int) $row['id'] ]['reason'] = 'duplicate external review ID in this file';
				}
				$seen_ids[ $ext ] = true;
			}
			if ( ! empty( $check['record']['body'] ) ) {
				$key = Identity::comparison_key( (int) ( $check['record']['estate_id'] ?? 0 ), (int) ( $check['record']['unit_id'] ?? 0 ), $check['record']['body'] );
				if ( empty( $check['record']['estate_id'] ) ) {
					$key = Identity::comparison_key( 0, 0, $mapped['estate_key'] . '|' . $check['record']['body'] );
				}
				$pairs[ $key ][] = (int) $row['id'];
			}
		}
		foreach ( $pairs as $key => $ids ) {
			if ( count( $ids ) < 2 ) {
				continue;
			}
			foreach ( $ids as $id ) {
				$decision = '';
				foreach ( (array) $rows as $stored ) {
					if ( (int) $stored['id'] === (int) $id ) {
						$decision = (string) $stored['decision'];
						break;
					}
				}
				if ( 'keep_separate' === $decision ) {
					$prepared[ $id ]['pair_key'] = $key;
					continue;
				}
				if ( 'skip' === $decision ) {
					$prepared[ $id ]['status']   = 'skipped';
					$prepared[ $id ]['reason']   = 'Skipped as a duplicate after review.';
					$prepared[ $id ]['pair_key'] = $key;
					continue;
				}
				if ( in_array( $prepared[ $id ]['status'], array( 'ready', 'unmapped', 'held', 'suspected_duplicate' ), true ) ) {
					$prepared[ $id ]['status']   = 'suspected_duplicate';
					$prepared[ $id ]['reason']   = 'Same property text matches another row. Both rows stay held until reviewed.';
					$prepared[ $id ]['pair_key'] = $key;
				}
			}
		}

		$counts = array();
		foreach ( $prepared as $id => $check ) {
			$status = $check['status'];
			$counts[ $status ] = ( $counts[ $status ] ?? 0 ) + 1;
			$wpdb->update(
				Schema::table( 'csv_rows' ),
				array(
					'status'             => $status,
					'reason'             => $check['reason'],
					'estate_id'          => (int) ( $check['record']['estate_id'] ?? 0 ),
					'unit_id'            => (int) ( $check['record']['unit_id'] ?? 0 ),
					'listing_id'         => (string) ( $check['record']['listing_id'] ?? '' ),
					'external_review_id' => (string) ( $check['record']['external_review_id'] ?? '' ),
					'pair_key'           => (string) ( $check['pair_key'] ?? '' ),
					'updated_at'         => Clock::utc_now(),
				),
				array( 'id' => (int) $id )
			);
		}
		$ready = (int) ( $counts['ready'] ?? 0 );
		$total = count( $prepared );
		$wpdb->update(
			Schema::table( 'csv_previews' ),
			array(
				'status'     => 'ready',
				'totals'     => wp_json_encode(
					array(
						'rows'       => $total,
						'ready'      => $ready,
						'held'       => $total - $ready,
						'counts'     => $counts,
						'origins'    => $origins,
						'properties' => $properties,
					)
				),
				'updated_at' => Clock::utc_now(),
			),
			array( 'id' => (int) $preview_id )
		);
	}

	/**
	 * Classify one mapped row.
	 *
	 * @param array  $row      Mapped row.
	 * @param string $provider Provider.
	 * @param string $account  Account.
	 * @param array  $map      Mapping.
	 * @return array
	 */
	public static function classify_row( array $row, $provider, $account, array $map, $decision = '' ) {
		$record = array(
			'estate_key'          => sanitize_title( $row['estate_key'] ?? '' ),
			'unit_key'            => sanitize_key( $row['unit_key'] ?? '' ),
			'provider'            => sanitize_key( $provider ),
			'account_key'         => $account,
			'listing_id'          => Identity::listing_id( $provider, $row['listing_id'] ?? '' ),
			'external_review_id'  => IDs::str( $row['external_review_id'] ?? '' ),
			'origin_source'       => sanitize_key( $row['origin_source'] ?? 'unknown' ),
			'review_date'         => trim( (string) ( $row['review_date'] ?? '' ) ),
			'date_precision'      => sanitize_key( $row['date_precision'] ?? 'day' ),
			'rating'              => trim( (string) ( $row['rating'] ?? '' ) ),
			'rating_scale'        => trim( (string) ( $row['rating_scale'] ?? '5' ) ),
			'display_name'        => Text::plain( $row['display_name'] ?? '' ),
			'title'               => Text::plain( $row['title'] ?? '' ),
			'body'                => Text::plain( $row['body'] ?? '' ),
			'experience_type'     => sanitize_key( $row['experience_type'] ?? 'stay' ),
			'estate_id'           => 0,
			'unit_id'             => 0,
		);
		if ( '' === $record['origin_source'] ) {
			$record['origin_source'] = 'unknown';
		}
		if ( '' === $record['body'] ) {
			return array( 'status' => 'invalid', 'reason' => 'Review text is required.', 'record' => $record );
		}
		if ( '' !== $record['review_date'] && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $record['review_date'] ) ) {
			return array( 'status' => 'invalid', 'reason' => 'Date must use YYYY-MM-DD. Today is not substituted.', 'record' => $record );
		}
		if ( '' !== $record['review_date'] ) {
			$parts = array_map( 'intval', explode( '-', $record['review_date'] ) );
			if ( ! checkdate( $parts[1], $parts[2], $parts[0] ) ) {
				return array( 'status' => 'invalid', 'reason' => 'Date is not a real calendar day.', 'record' => $record );
			}
		}
		if ( ! is_numeric( $record['rating'] ) || ! is_numeric( $record['rating_scale'] ) || (float) $record['rating_scale'] <= 0 ) {
			return array( 'status' => 'invalid', 'reason' => 'Rating and a positive rating scale are required.', 'record' => $record );
		}
		if ( (float) $record['rating'] < 0 || (float) $record['rating'] > (float) $record['rating_scale'] ) {
			return array( 'status' => 'invalid', 'reason' => 'Rating is outside the declared scale.', 'record' => $record );
		}

		$resolved = self::resolve_destination( $record, $map );
		if ( empty( $resolved['ok'] ) ) {
			$record['estate_id'] = (int) ( $resolved['estate_id'] ?? 0 );
			return array( 'status' => $resolved['status'], 'reason' => $resolved['reason'], 'record' => $record );
		}
		$record['estate_id'] = (int) $resolved['estate_id'];
		$record['unit_id']   = (int) $resolved['unit_id'];
		if ( '' === $record['listing_id'] ) {
			$record['listing_id'] = $record['estate_key'] ? $record['estate_key'] : (string) $record['estate_id'];
		}
		$fallback = Identity::external_review_id( $record );
		if ( '' === $fallback ) {
			return array( 'status' => 'held', 'reason' => 'No stable review ID and the fallback identity is too weak.', 'record' => $record );
		}
		$record['external_review_id'] = $fallback;

		global $wpdb;
		$existing = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, review_id FROM ' . Schema::table( 'occurrences' ) . ' WHERE provider = %s AND account_key = %s AND listing_id = %s AND external_review_id = %s',
				$record['provider'],
				$record['account_key'],
				$record['listing_id'],
				$record['external_review_id']
			),
			ARRAY_A
		);
		if ( $existing ) {
			$review = $wpdb->get_row( $wpdb->prepare( 'SELECT body, estate_id, unit_id FROM ' . Schema::table( 'reviews' ) . ' WHERE id = %d', (int) $existing['review_id'] ), ARRAY_A );
			$same   = $review && Text::normalize_compare( $review['body'] ) === Text::normalize_compare( $record['body'] ) && (int) $review['estate_id'] === (int) $record['estate_id'] && (int) $review['unit_id'] === (int) $record['unit_id'];
			if ( $same ) {
				return array( 'status' => 'existing', 'reason' => 'This occurrence is already stored. Import will not change it.', 'record' => $record );
			}
			return array( 'status' => 'conflicting', 'reason' => 'The same review identity is already stored with different content or destination.', 'record' => $record );
		}
		$bodies = $wpdb->get_col( $wpdb->prepare( 'SELECT body FROM ' . Schema::table( 'reviews' ) . ' WHERE estate_id = %d AND unit_id = %d', $record['estate_id'], $record['unit_id'] ) );
		if ( 'keep_separate' !== $decision ) {
			foreach ( (array) $bodies as $body ) {
				if ( Text::normalize_compare( $body ) === Text::normalize_compare( $record['body'] ) ) {
					return array( 'status' => 'suspected_duplicate', 'reason' => 'Text matches an existing review on this property. The incoming row stays held.', 'record' => $record );
				}
			}
		}
		return array( 'status' => 'ready', 'reason' => 'Validated. Import stores this row as pending and unpublished.', 'record' => $record );
	}

	/**
	 * Resolve property without guessing from names.
	 *
	 * @param array $record Record.
	 * @param array $map    Mapping.
	 * @return array
	 */
	private static function resolve_destination( array $record, array $map ) {
		$estate = null;
		if ( ! empty( $map['single_estate_id'] ) ) {
			$estate = self::estate_by_id( (int) $map['single_estate_id'] );
		} elseif ( '' !== $record['estate_key'] ) {
			$estate = Repository::estate_by_any( $record['estate_key'] );
		}

		$by_listing = null;
		if ( '' !== $record['listing_id'] ) {
			$by_listing = self::estate_for_listing( $record['provider'], $record['account_key'], $record['listing_id'] );
		}
		if ( $estate && $by_listing && (int) $estate['id'] !== (int) $by_listing['id'] ) {
			return array( 'ok' => false, 'status' => 'conflicting', 'reason' => 'The property key and listing ID point to different properties.', 'estate_id' => (int) $estate['id'] );
		}
		if ( ! $estate && $by_listing ) {
			$estate = $by_listing;
		}
		if ( ! $estate ) {
			return array( 'ok' => false, 'status' => 'unmapped', 'reason' => 'No confirmed property matches this row.', 'estate_id' => 0 );
		}
		if ( ! in_array( $estate['mapping_status'], array( 'confirmed', 'active' ), true ) ) {
			return array( 'ok' => false, 'status' => 'held', 'reason' => 'The property mapping is not confirmed.', 'estate_id' => (int) $estate['id'] );
		}
		if ( empty( $estate['active'] ) || ! empty( $estate['retired'] ) || ! empty( $estate['opt_out'] ) ) {
			return array( 'ok' => false, 'status' => 'held', 'reason' => 'The property is inactive or opted out.', 'estate_id' => (int) $estate['id'] );
		}
		if ( '' !== $record['listing_id'] && 'ownerrez' === $record['provider'] ) {
			$bound = Identity::listing_id( 'ownerrez', $estate['ownerrez_property_id'] );
			$listed = self::listing_confirmed( $record['provider'], $record['account_key'], $record['listing_id'], (int) $estate['id'] );
			if ( $bound && $bound !== $record['listing_id'] && ! $listed ) {
				return array( 'ok' => false, 'status' => 'conflicting', 'reason' => 'The listing ID does not match the confirmed property binding.', 'estate_id' => (int) $estate['id'] );
			}
			if ( ! $bound && ! $listed ) {
				return array( 'ok' => false, 'status' => 'unmapped', 'reason' => 'The listing ID is not bound to this confirmed property.', 'estate_id' => (int) $estate['id'] );
			}
			$allow_raw = (array) Settings::get( 'ownerrez_allowlist', array() );
			if ( $allow_raw ) {
				$canon = array();
				foreach ( $allow_raw as $id ) {
					$canon[] = Identity::listing_id( 'ownerrez', $id );
				}
				if ( ! in_array( $record['listing_id'], $canon, true ) ) {
					return array( 'ok' => false, 'status' => 'held', 'reason' => 'The listing ID is not on the saved allowlist.', 'estate_id' => (int) $estate['id'] );
				}
			}
		} elseif ( '' !== $record['listing_id'] && ! self::listing_confirmed( $record['provider'], $record['account_key'], $record['listing_id'], (int) $estate['id'] ) && '' === $record['estate_key'] && empty( $map['single_estate_id'] ) ) {
			return array( 'ok' => false, 'status' => 'unmapped', 'reason' => 'Save a listing binding for this source account.', 'estate_id' => (int) $estate['id'] );
		}

		$unit_id = 0;
		if ( '' !== $record['unit_key'] ) {
			global $wpdb;
			$unit = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT * FROM ' . Schema::table( 'units' ) . ' WHERE estate_id = %d AND (unit_key = %s OR public_slug = %s)',
					(int) $estate['id'],
					$record['unit_key'],
					$record['unit_key']
				),
				ARRAY_A
			);
			if ( ! $unit ) {
				return array( 'ok' => false, 'status' => 'held', 'reason' => 'The unit does not belong to the matched property.', 'estate_id' => (int) $estate['id'] );
			}
			$unit_id = (int) $unit['id'];
		}
		return array( 'ok' => true, 'estate_id' => (int) $estate['id'], 'unit_id' => $unit_id );
	}

	/**
	 * Auto-map known headers.
	 *
	 * @param array $headers Headers.
	 * @return array
	 */
	public static function auto_map( array $headers ) {
		$aliases = array(
			'estate_key'         => array( 'estate_key', 'property', 'property_key', 'property_slug' ),
			'unit_key'           => array( 'unit_key', 'unit', 'unit_id' ),
			'provider'           => array( 'provider', 'source' ),
			'listing_id'         => array( 'listing_id', 'property_id', 'external_property_id' ),
			'external_review_id' => array( 'external_review_id', 'review_id', 'id' ),
			'origin_source'      => array( 'origin_source', 'channel', 'platform' ),
			'review_date'        => array( 'review_date', 'date' ),
			'date_precision'     => array( 'date_precision' ),
			'rating'             => array( 'rating', 'stars', 'score' ),
			'rating_scale'       => array( 'rating_scale', 'scale' ),
			'display_name'       => array( 'display_name', 'author', 'reviewer', 'name' ),
			'title'              => array( 'title' ),
			'body'               => array( 'body', 'review', 'review_text', 'text' ),
			'experience_type'    => array( 'experience_type' ),
		);
		$map = array();
		foreach ( $aliases as $field => $names ) {
			$map[ $field ] = '';
			foreach ( $names as $name ) {
				if ( in_array( $name, $headers, true ) ) {
					$map[ $field ] = $name;
					break;
				}
			}
		}
		return $map;
	}

	/**
	 * Apply column map to a raw row.
	 *
	 * @param array $raw     Raw row.
	 * @param array $columns Map.
	 * @return array
	 */
	private static function apply_columns( array $raw, array $columns ) {
		$out = array();
		foreach ( CsvParser::template_headers() as $field ) {
			$header = $columns[ $field ] ?? $field;
			$out[ $field ] = ( '' !== $header && isset( $raw[ $header ] ) ) ? $raw[ $header ] : '';
		}
		return $out;
	}

	/**
	 * Raw preview row.
	 *
	 * @param int $preview_id Preview.
	 * @return array|null
	 */
	private static function preview_raw( $preview_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'csv_previews' ) . ' WHERE id = %d', (int) $preview_id ), ARRAY_A );
	}

	/**
	 * Estate by ID.
	 *
	 * @param int $id ID.
	 * @return array|null
	 */
	private static function estate_by_id( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'estates' ) . ' WHERE id = %d', (int) $id ), ARRAY_A );
	}

	/**
	 * Confirmed estate for a listing binding.
	 *
	 * @param string $provider Provider.
	 * @param string $account  Account.
	 * @param string $listing  Listing.
	 * @return array|null
	 */
	private static function estate_for_listing( $provider, $account, $listing ) {
		global $wpdb;
		$estate_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT estate_id FROM ' . Schema::table( 'listings' ) . ' WHERE provider = %s AND listing_id = %s AND mapping_status = %s AND (account_key = %s OR account_key = %s) ORDER BY id ASC LIMIT 1',
				$provider,
				$listing,
				'confirmed',
				$account,
				''
			)
		);
		if ( ! $estate_id && 'ownerrez' === $provider ) {
			foreach ( Repository::estates( true ) as $estate ) {
				if ( Identity::listing_id( 'ownerrez', $estate['ownerrez_property_id'] ) === $listing ) {
					return $estate;
				}
			}
		}
		return $estate_id ? self::estate_by_id( $estate_id ) : null;
	}

	/**
	 * Whether a listing binding is confirmed for the estate.
	 *
	 * @param string $provider Provider.
	 * @param string $account  Account.
	 * @param string $listing  Listing.
	 * @param int    $estate   Estate.
	 * @return bool
	 */
	private static function listing_confirmed( $provider, $account, $listing, $estate ) {
		$found = self::estate_for_listing( $provider, $account, $listing );
		return $found && (int) $found['id'] === (int) $estate;
	}

	/**
	 * Rollback conflict reason, or empty if safe.
	 *
	 * @param array $journal Journal row.
	 * @return string
	 */
	private static function rollback_conflict( array $journal ) {
		global $wpdb;
		$review = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'reviews' ) . ' WHERE id = %d', (int) $journal['review_id'] ), ARRAY_A );
		if ( ! $review ) {
			return '';
		}
		if ( 'pending' !== $review['moderation'] || ! empty( $review['published'] ) || ! empty( $review['eligible'] ) ) {
			return 'review was moderated, published, or made eligible';
		}
		$current = hash( 'sha256', wp_json_encode( array(
			'moderation' => $review['moderation'],
			'published'  => $review['published'],
			'eligible'   => $review['eligible'],
			'updated_at' => $review['updated_at'],
		) ) );
		if ( $journal['after_checksum'] && $current !== $journal['after_checksum'] ) {
			return 'review changed after import';
		}
		$others = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Schema::table( 'occurrences' ) . ' WHERE review_id = %d AND id <> %d', (int) $journal['review_id'], (int) $journal['occurrence_id'] ) );
		if ( $others > 0 ) {
			return 'review has another occurrence';
		}
		return '';
	}

	/**
	 * Save mapping preset without customer rows.
	 *
	 * @param string $source  Source.
	 * @param string $account Account.
	 * @param array  $columns Columns.
	 */
	private static function load_preset( $source, $account ) {
		global $wpdb;
		$raw = $wpdb->get_var( $wpdb->prepare( 'SELECT mapping FROM ' . Schema::table( 'csv_presets' ) . ' WHERE source_slug = %s AND account_key = %s', $source, $account ) );
		$map = $raw ? json_decode( (string) $raw, true ) : array();
		return is_array( $map ) ? $map : array();
	}

	/**
	 * Save mapping preset without customer rows.
	 *
	 * @param string $source  Source.
	 * @param string $account Account.
	 * @param array  $columns Columns.
	 */
	private static function save_preset( $source, $account, array $columns ) {
		global $wpdb;
		$table = Schema::table( 'csv_presets' );
		$id    = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE source_slug = %s AND account_key = %s", $source, $account ) );
		$row   = array(
			'source_slug' => $source,
			'account_key' => $account,
			'mapping'     => wp_json_encode( $columns ),
			'updated_at'  => Clock::utc_now(),
		);
		if ( $id ) {
			$wpdb->update( $table, $row, array( 'id' => (int) $id ) );
			return;
		}
		$wpdb->insert( $table, $row );
	}

	/**
	 * Record a duplicate decision for every row in a pair.
	 *
	 * @param int    $preview_id Preview.
	 * @param string $pair_key   Pair key.
	 * @param string $decision   keep_separate, skip, or link.
	 * @return array
	 */
	public static function decide_pair( $preview_id, $pair_key, $decision ) {
		$preview = self::preview( $preview_id );
		if ( ! $preview || '' === $pair_key ) {
			return array( 'ok' => false, 'message' => 'Preview or duplicate pair not found.' );
		}
		if ( ! in_array( $decision, array( 'keep_separate', 'skip', 'link' ), true ) ) {
			return array( 'ok' => false, 'message' => 'Choose keep separate, skip, or link.' );
		}
		if ( 'link' === $decision ) {
			return array( 'ok' => false, 'message' => 'Linking is held because these rows do not yet have a confirmed canonical review.' );
		}
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . Schema::table( 'csv_rows' ) . ' SET decision = %s, updated_at = %s WHERE preview_id = %d AND pair_key = %s', $decision, Clock::utc_now(), (int) $preview_id, $pair_key ) );
		self::rebuild_preview( $preview_id );
		Audit::log( 'csv_pair_decision', 'preview', (int) $preview_id, array( 'decision' => $decision ) );
		return array( 'ok' => true, 'message' => 'Duplicate decision saved. The preview was rechecked.' );
	}

	/**
	 * Let an administrator take over another user's preview.
	 *
	 * @param int $preview_id Preview.
	 * @return array
	 */
	public static function takeover( $preview_id ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return array( 'ok' => false, 'message' => 'Only an administrator can take over a preview.' );
		}
		$row = self::preview_raw( $preview_id );
		if ( ! $row ) {
			return array( 'ok' => false, 'message' => 'Preview not found.' );
		}
		global $wpdb;
		$wpdb->update( Schema::table( 'csv_previews' ), array( 'actor_id' => get_current_user_id(), 'updated_at' => Clock::utc_now() ), array( 'id' => (int) $preview_id ) );
		Audit::log( 'csv_takeover', 'preview', (int) $preview_id, array( 'previous_actor' => (int) $row['actor_id'] ) );
		return array( 'ok' => true, 'message' => 'Preview takeover recorded.' );
	}

	/**
	 * Resume a batch that still has ready rows.
	 *
	 * @param int $batch_id Batch.
	 * @return array
	 */
	public static function resume( $batch_id ) {
		global $wpdb;
		$batch = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'batches' ) . ' WHERE id = %d', (int) $batch_id ), ARRAY_A );
		if ( ! $batch || 'csv' !== $batch['batch_type'] ) {
			return array( 'ok' => false, 'message' => 'CSV batch not found.' );
		}
		if ( in_array( $batch['status'], array( 'rolled_back', 'rolling_back' ), true ) ) {
			return array( 'ok' => false, 'message' => 'A rolled back batch cannot resume.' );
		}
		$wpdb->update( Schema::table( 'batches' ), array( 'status' => 'queued', 'updated_at' => Clock::utc_now() ), array( 'id' => (int) $batch_id ) );
		return self::process_chunk( $batch_id );
	}

	/**
	 * Duplicate comparison CSV.
	 *
	 * @param int $preview_id Preview.
	 * @return string
	 */
	public static function comparisons_csv( $preview_id ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT record_no, pair_key, listing_id, external_review_id, reason, payload FROM ' . Schema::table( 'csv_rows' ) . " WHERE preview_id = %d AND pair_key <> '' ORDER BY pair_key ASC, record_no ASC", (int) $preview_id ), ARRAY_A );
		$out  = "pair_key,record_no,listing_id,external_review_id,reason\n";
		foreach ( (array) $rows as $row ) {
			$out .= implode(
				',',
				array(
					self::csv_cell( $row['pair_key'] ),
					(int) $row['record_no'],
					self::csv_cell( $row['listing_id'] ),
					self::csv_cell( $row['external_review_id'] ),
					self::csv_cell( $row['reason'] ),
				)
			) . "\n";
		}
		return $out;
	}

	/**
	 * Escape a CSV cell and neutralize formulas.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private static function csv_cell( $value ) {
		$value = (string) $value;
		if ( Text::is_formula( $value ) ) {
			$value = "'" . $value;
		}
		return '"' . str_replace( '"', '""', $value ) . '"';
	}
}
