<?php
/**
 * CSV import admin screens, downloads, and mutations.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Admin;

use JSDW\ReviewHub\Import\CsvImport;
use JSDW\ReviewHub\Import\CsvParser;
use JSDW\ReviewHub\Persistence\Repository;
use JSDW\ReviewHub\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CSV workflow UI.
 */
class CsvScreen {

	/**
	 * Actions handled here.
	 *
	 * @return string[]
	 */
	public static function actions() {
		return array( 'csv_upload', 'csv_map', 'csv_bind', 'csv_confirm', 'csv_chunk', 'csv_rollback', 'csv_takeover', 'csv_decide', 'csv_resume' );
	}

	/**
	 * Register download handlers.
	 */
	public static function hooks() {
		add_action( 'admin_post_jsdwrh_csv_template', array( __CLASS__, 'download_template' ) );
		add_action( 'admin_post_jsdwrh_csv_exceptions', array( __CLASS__, 'download_exceptions' ) );
		add_action( 'admin_post_jsdwrh_csv_comparisons', array( __CLASS__, 'download_comparisons' ) );
	}

	/**
	 * Handle a CSV mutation.
	 *
	 * @param string $action Action.
	 */
	public static function handle( $action ) {
		if ( ! CsvImport::can_import() ) {
			wp_die( esc_html__( 'You do not have permission to import reviews.', 'jsdw-review-hub' ), 403 );
		}
		check_admin_referer( 'jsdwrh_csv_' . $action );
		$preview_id = isset( $_POST['preview_id'] ) ? absint( $_POST['preview_id'] ) : 0;
		$result     = array( 'ok' => false, 'message' => 'Unknown CSV action.' );

		if ( 'csv_upload' === $action ) {
			$result = CsvImport::create_preview(
				isset( $_FILES['csv_file'] ) ? $_FILES['csv_file'] : array(),
				array(
					'provider'  => sanitize_key( wp_unslash( $_POST['provider'] ?? '' ) ),
					'account'   => sanitize_text_field( wp_unslash( $_POST['account_key'] ?? '' ) ),
					'delimiter' => sanitize_key( wp_unslash( $_POST['delimiter'] ?? '' ) ),
				)
			);
			if ( ! empty( $result['ok'] ) ) {
				wp_safe_redirect( admin_url( 'admin.php?page=jsdwrh-import&preview=' . (int) $result['preview_id'] . '&step=map' ) );
				exit;
			}
		} elseif ( 'csv_map' === $action ) {
			$columns = array();
			foreach ( CsvParser::template_headers() as $field ) {
				$columns[ $field ] = isset( $_POST['map'][ $field ] ) ? sanitize_text_field( wp_unslash( $_POST['map'][ $field ] ) ) : '';
			}
			$result = CsvImport::save_mapping( $preview_id, $columns, absint( $_POST['single_estate_id'] ?? 0 ) );
			if ( ! empty( $result['ok'] ) ) {
				wp_safe_redirect( admin_url( 'admin.php?page=jsdwrh-import&preview=' . $preview_id . '&step=match' ) );
				exit;
			}
		} elseif ( 'csv_bind' === $action ) {
			$result = CsvImport::save_binding( $preview_id, sanitize_text_field( wp_unslash( $_POST['listing_id'] ?? '' ) ), absint( $_POST['estate_id'] ?? 0 ) );
			if ( ! empty( $result['ok'] ) ) {
				wp_safe_redirect( admin_url( 'admin.php?page=jsdwrh-import&preview=' . $preview_id . '&step=match' ) );
				exit;
			}
		} elseif ( 'csv_confirm' === $action ) {
			$result = CsvImport::confirm( $preview_id, ! empty( $_POST['ack_held'] ) );
			if ( ! empty( $result['batch_id'] ) ) {
				wp_safe_redirect( admin_url( 'admin.php?page=jsdwrh-import&batch=' . (int) $result['batch_id'] ) );
				exit;
			}
		} elseif ( 'csv_chunk' === $action ) {
			CsvImport::process_chunk( absint( $_POST['batch_id'] ?? 0 ) );
			wp_safe_redirect( admin_url( 'admin.php?page=jsdwrh-import&batch=' . absint( $_POST['batch_id'] ?? 0 ) ) );
			exit;
		} elseif ( 'csv_resume' === $action ) {
			CsvImport::resume( absint( $_POST['batch_id'] ?? 0 ) );
			wp_safe_redirect( admin_url( 'admin.php?page=jsdwrh-import&batch=' . absint( $_POST['batch_id'] ?? 0 ) ) );
			exit;
		} elseif ( 'csv_rollback' === $action ) {
			CsvImport::rollback( absint( $_POST['batch_id'] ?? 0 ) );
			wp_safe_redirect( admin_url( 'admin.php?page=jsdwrh-import&batch=' . absint( $_POST['batch_id'] ?? 0 ) ) );
			exit;
		} elseif ( 'csv_decide' === $action ) {
			$result = CsvImport::decide_pair( $preview_id, sanitize_text_field( wp_unslash( $_POST['pair_key'] ?? '' ) ), sanitize_key( wp_unslash( $_POST['decision'] ?? '' ) ) );
			if ( ! empty( $result['ok'] ) ) {
				wp_safe_redirect( admin_url( 'admin.php?page=jsdwrh-import&preview=' . $preview_id . '&step=review&status=suspected_duplicate' ) );
				exit;
			}
		} elseif ( 'csv_takeover' === $action ) {
			$result = CsvImport::takeover( $preview_id );
			if ( ! empty( $result['ok'] ) ) {
				wp_safe_redirect( admin_url( 'admin.php?page=jsdwrh-import&preview=' . $preview_id ) );
				exit;
			}
		}

		Menu::notice_public( $result['message'], ! empty( $result['ok'] ) ? 'success' : 'error' );
	}

	/**
	 * Render the CSV panel and any active preview or batch.
	 */
	public static function render() {
		echo '<section class="jsdwrh-panel" id="jsdwrh-csv-import"><h2>' . esc_html__( 'CSV review import', 'jsdw-review-hub' ) . '</h2>';
		echo '<ol class="jsdwrh-wizard-steps" aria-label="' . esc_attr__( 'CSV import steps', 'jsdw-review-hub' ) . '">';
		foreach ( array( 'Upload', 'Map columns', 'Match properties', 'Review results', 'Import validated reviews', 'Verify batch' ) as $label ) {
			echo '<li>' . esc_html( $label ) . '</li>';
		}
		echo '</ol>';
		echo '<p>' . esc_html__( 'Upload one review file. Map columns, match properties, review held rows, then import validated rows as pending and unpublished. Reference files are not imported automatically.', 'jsdw-review-hub' ) . '</p>';
		echo '<p>' . esc_html__( 'Limits: CSV or JSON, UTF-8, 2 MB, 10,000 rows. Dates use YYYY-MM-DD. Review text is required. Empty title and unit are allowed.', 'jsdw-review-hub' ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=jsdwrh_csv_template' ), 'jsdwrh_csv_template' ) ) . '">' . esc_html__( 'Download CSV template', 'jsdw-review-hub' ) . '</a></p>';
		echo '<p>' . esc_html__( 'Template columns: estate_key, unit_key, provider, listing_id, external_review_id, origin_source, review_date, date_precision, rating, rating_scale, display_name, title, body, experience_type. Date precision day keeps the calendar date. Rating scale must be positive.', 'jsdw-review-hub' ) . '</p>';

		$batch_id = isset( $_GET['batch'] ) ? absint( $_GET['batch'] ) : 0;
		if ( $batch_id ) {
			self::render_batch( $batch_id );
			echo '</section>';
			self::render_history();
			return;
		}

		$preview_id = isset( $_GET['preview'] ) ? absint( $_GET['preview'] ) : 0;
		if ( $preview_id ) {
			self::render_preview( $preview_id );
			echo '</section>';
			self::render_history();
			return;
		}

		echo '<form method="post" enctype="multipart/form-data" id="jsdwrh-csv-upload">';
		wp_nonce_field( 'jsdwrh_csv_csv_upload' );
		echo '<input type="hidden" name="jsdwrh_action" value="csv_upload">';
		echo '<p><label for="jsdwrh-csv-file">' . esc_html__( 'CSV or JSON file', 'jsdw-review-hub' ) . '</label><br><input type="file" id="jsdwrh-csv-file" name="csv_file" accept=".csv,.json,text/csv,application/json" required></p>';
		echo '<p><label for="jsdwrh-csv-provider">' . esc_html__( 'Source slug', 'jsdw-review-hub' ) . '</label><br><input id="jsdwrh-csv-provider" name="provider" value="" required></p>';
		echo '<p><label for="jsdwrh-csv-account">' . esc_html__( 'Account namespace', 'jsdw-review-hub' ) . '</label><br><input id="jsdwrh-csv-account" name="account_key" value=""></p>';
		echo '<p><label for="jsdwrh-csv-delimiter">' . esc_html__( 'Delimiter', 'jsdw-review-hub' ) . '</label><br><select id="jsdwrh-csv-delimiter" name="delimiter"><option value="">' . esc_html__( 'Detect', 'jsdw-review-hub' ) . '</option><option value="comma">' . esc_html__( 'Comma', 'jsdw-review-hub' ) . '</option><option value="semicolon">' . esc_html__( 'Semicolon', 'jsdw-review-hub' ) . '</option><option value="tab">' . esc_html__( 'Tab', 'jsdw-review-hub' ) . '</option></select></p>';
		echo '<p><button class="button button-primary" id="jsdwrh-csv-preview">' . esc_html__( 'Upload and preview', 'jsdw-review-hub' ) . '</button></p></form>';
		echo '</section>';
		self::render_history();
	}

	/**
	 * Preview steps.
	 *
	 * @param int $preview_id Preview.
	 */
	private static function render_preview( $preview_id ) {
		$preview = CsvImport::preview( $preview_id );
		if ( ! $preview ) {
			echo '<p>' . esc_html__( 'This preview is missing, expired, or belongs to another user.', 'jsdw-review-hub' ) . '</p>';
			if ( current_user_can( 'manage_options' ) ) {
				echo '<form method="post">';
				wp_nonce_field( 'jsdwrh_csv_csv_takeover' );
				echo '<input type="hidden" name="jsdwrh_action" value="csv_takeover">';
				echo '<input type="hidden" name="preview_id" value="' . esc_attr( (string) $preview_id ) . '">';
				echo '<p><button class="button">' . esc_html__( 'Take over this preview', 'jsdw-review-hub' ) . '</button></p></form>';
			}
			return;
		}
		$map    = json_decode( (string) $preview['mapping'], true );
		$totals = json_decode( (string) $preview['totals'], true );
		$step   = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : 'review';
		$user   = get_userdata( (int) $preview['actor_id'] );
		echo '<p>' . esc_html( sprintf( 'File %1$s. Actor %2$s. Source %3$s. Account %4$s. Mapping %5$s. Expires %6$s UTC. Digest %7$s.', $preview['file_name'], $user ? $user->user_login : (string) $preview['actor_id'], $preview['source_slug'], $preview['account_key'], $preview['mapping_digest'], $preview['expires_at'], $preview['file_digest'] ) ) . '</p>';
		echo '<p>' . esc_html( sprintf( 'Rows %1$d. Ready %2$d. Held %3$d.', (int) ( $totals['rows'] ?? 0 ), (int) ( $totals['ready'] ?? 0 ), (int) ( $totals['held'] ?? 0 ) ) ) . '</p>';
		if ( ! empty( $totals['origins'] ) && is_array( $totals['origins'] ) ) {
			$bits = array();
			foreach ( $totals['origins'] as $origin => $count ) {
				$bits[] = $origin . ' ' . (int) $count;
			}
			echo '<p>' . esc_html( 'Origins: ' . implode( ', ', $bits ) ) . '</p>';
		}
		if ( ! empty( $totals['properties'] ) && is_array( $totals['properties'] ) ) {
			echo '<p>' . esc_html( sprintf( 'Properties represented: %d.', count( $totals['properties'] ) ) ) . '</p>';
		}
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=jsdwrh-import&preview=' . $preview_id . '&step=map' ) ) . '">' . esc_html__( 'Map columns', 'jsdw-review-hub' ) . '</a> | ';
		echo '<a href="' . esc_url( admin_url( 'admin.php?page=jsdwrh-import&preview=' . $preview_id . '&step=match' ) ) . '">' . esc_html__( 'Match properties', 'jsdw-review-hub' ) . '</a> | ';
		echo '<a href="' . esc_url( admin_url( 'admin.php?page=jsdwrh-import&preview=' . $preview_id . '&step=review' ) ) . '">' . esc_html__( 'Review results', 'jsdw-review-hub' ) . '</a></p>';

		if ( 'map' === $step ) {
			echo '<h3>' . esc_html__( 'Sample rows', 'jsdw-review-hub' ) . '</h3>';
			$sample = CsvImport::rows( $preview_id, '', 1 );
			echo '<div class="jsdwrh-table-wrap"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Record', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Sample', 'jsdw-review-hub' ) . '</th></tr></thead><tbody>';
			foreach ( array_slice( $sample['rows'], 0, 3 ) as $row ) {
				$payload = json_decode( (string) $row['payload'], true );
				$bits    = array();
				foreach ( (array) $payload as $key => $value ) {
					if ( '_record_no' === $key ) {
						continue;
					}
					$bits[] = $key . ': ' . $value;
				}
				echo '<tr><td>' . esc_html( (string) $row['record_no'] ) . '</td><td>' . esc_html( implode( ' | ', $bits ) ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
			echo '<form method="post" id="jsdwrh-csv-map">';
			wp_nonce_field( 'jsdwrh_csv_csv_map' );
			echo '<input type="hidden" name="jsdwrh_action" value="csv_map">';
			echo '<input type="hidden" name="preview_id" value="' . esc_attr( (string) $preview_id ) . '">';
			echo '<div class="jsdwrh-table-wrap"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Field', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'CSV column', 'jsdw-review-hub' ) . '</th></tr></thead><tbody>';
			foreach ( CsvParser::template_headers() as $field ) {
				echo '<tr><td><label for="jsdwrh-map-' . esc_attr( $field ) . '">' . esc_html( $field ) . '</label></td><td><select id="jsdwrh-map-' . esc_attr( $field ) . '" name="map[' . esc_attr( $field ) . ']"><option value="">' . esc_html__( 'Ignore', 'jsdw-review-hub' ) . '</option>';
				foreach ( (array) ( $map['headers'] ?? array() ) as $header ) {
					echo '<option value="' . esc_attr( $header ) . '" ' . selected( $map['columns'][ $field ] ?? '', $header, false ) . '>' . esc_html( $header ) . '</option>';
				}
				echo '</select></td></tr>';
			}
			echo '</tbody></table></div>';
			echo '<p><label for="jsdwrh-single-estate">' . esc_html__( 'Single property if the file has no property column', 'jsdw-review-hub' ) . '</label><br><select id="jsdwrh-single-estate" name="single_estate_id"><option value="0">' . esc_html__( 'None', 'jsdw-review-hub' ) . '</option>';
			foreach ( Repository::estates( true ) as $estate ) {
				echo '<option value="' . esc_attr( (string) $estate['id'] ) . '">' . esc_html( $estate['display_name'] ) . '</option>';
			}
			echo '</select></p><p><button class="button button-primary">' . esc_html__( 'Save column mapping', 'jsdw-review-hub' ) . '</button></p></form>';
			return;
		}

		if ( 'match' === $step ) {
			self::render_matches( $preview_id );
			return;
		}

		$filter = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$page   = isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1;
		echo '<p>';
		foreach ( array( '' => 'All', 'ready' => 'Ready', 'invalid' => 'Invalid', 'unmapped' => 'Unmapped', 'conflicting' => 'Conflicting', 'existing' => 'Existing', 'suspected_duplicate' => 'Suspected duplicate', 'held' => 'Held' ) as $key => $label ) {
			echo '<a href="' . esc_url( admin_url( 'admin.php?page=jsdwrh-import&preview=' . $preview_id . '&step=review&status=' . $key ) ) . '">' . esc_html( $label ) . '</a> ';
		}
		echo '</p>';
		echo '<p><a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=jsdwrh_csv_exceptions&preview=' . $preview_id ), 'jsdwrh_csv_exceptions' ) ) . '">' . esc_html__( 'Download exceptions', 'jsdw-review-hub' ) . '</a> | ';
		echo '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=jsdwrh_csv_comparisons&preview=' . $preview_id ), 'jsdwrh_csv_comparisons' ) ) . '">' . esc_html__( 'Download duplicate comparisons', 'jsdw-review-hub' ) . '</a></p>';
		$data = CsvImport::rows( $preview_id, $filter, $page );
		echo '<div class="jsdwrh-table-wrap"><table class="widefat striped" id="jsdwrh-csv-rows"><thead><tr><th>' . esc_html__( 'Record', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Status', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Reason', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Property', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Listing', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Review ID', 'jsdw-review-hub' ) . '</th></tr></thead><tbody>';
		foreach ( $data['rows'] as $row ) {
			echo '<tr><td>' . esc_html( (string) $row['record_no'] ) . '</td><td>' . esc_html( $row['status'] ) . '</td><td>' . esc_html( $row['reason'] ) . '</td><td>' . esc_html( (string) $row['estate_id'] ) . '</td><td>' . esc_html( $row['listing_id'] ) . '</td><td>' . esc_html( $row['external_review_id'] ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		$pages = (int) ceil( max( 1, (int) $data['total'] ) / 25 );
		if ( $pages > 1 ) {
			echo '<p>';
			for ( $i = 1; $i <= min( $pages, 20 ); $i++ ) {
				echo '<a href="' . esc_url( admin_url( 'admin.php?page=jsdwrh-import&preview=' . $preview_id . '&step=review&status=' . $filter . '&paged=' . $i ) ) . '">' . esc_html( (string) $i ) . '</a> ';
			}
			echo '</p>';
		}
		self::render_pairs( $preview_id );
		$ready = (int) ( $totals['ready'] ?? 0 );
		$held  = (int) ( $totals['held'] ?? 0 );
		echo '<form method="post" id="jsdwrh-csv-confirm">';
		wp_nonce_field( 'jsdwrh_csv_csv_confirm' );
		echo '<input type="hidden" name="jsdwrh_action" value="csv_confirm">';
		echo '<input type="hidden" name="preview_id" value="' . esc_attr( (string) $preview_id ) . '">';
		echo '<p>' . esc_html( sprintf( 'Import %1$d validated rows as pending moderation and unpublished. %2$d rows stay held.', $ready, $held ) ) . '</p>';
		if ( $held > 0 ) {
			echo '<p><label><input type="checkbox" name="ack_held" value="1" required> ' . esc_html__( 'I acknowledge the held rows will not be imported.', 'jsdw-review-hub' ) . '</label></p>';
		}
		$disabled = $ready < 1 || 'ready' !== $preview['status'];
		echo '<p><button class="button button-primary" ' . disabled( $disabled, true, false ) . ' id="jsdwrh-csv-import-button">' . esc_html__( 'Import validated reviews', 'jsdw-review-hub' ) . '</button></p></form>';
	}

	/**
	 * Side by side duplicate pairs.
	 *
	 * @param int $preview_id Preview.
	 */
	private static function render_pairs( $preview_id ) {
		global $wpdb;
		$keys = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT pair_key FROM ' . Schema::table( 'csv_rows' ) . " WHERE preview_id = %d AND pair_key <> '' ORDER BY pair_key ASC LIMIT 30", $preview_id ) );
		if ( ! $keys ) {
			return;
		}
		echo '<h3>' . esc_html__( 'Duplicate comparisons', 'jsdw-review-hub' ) . '</h3>';
		foreach ( $keys as $key ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'csv_rows' ) . ' WHERE preview_id = %d AND pair_key = %s ORDER BY record_no ASC', $preview_id, $key ), ARRAY_A );
			echo '<div class="jsdwrh-pair"><p>' . esc_html( 'Pair ' . $key ) . '</p><div class="jsdwrh-pair-cols">';
			foreach ( (array) $rows as $row ) {
				$payload = json_decode( (string) $row['payload'], true );
				echo '<div><p>' . esc_html( 'Record ' . $row['record_no'] . '. Review ' . $row['external_review_id'] ) . '</p>';
				echo '<p>' . esc_html( (string) ( $payload['display_name'] ?? '' ) ) . '</p>';
				echo '<p>' . esc_html( (string) ( $payload['review_date'] ?? '' ) . ' ' . (string) ( $payload['origin_source'] ?? '' ) . ' ' . (string) ( $payload['rating'] ?? '' ) ) . '</p>';
				echo '<p>' . esc_html( (string) ( $payload['body'] ?? '' ) ) . '</p></div>';
			}
			echo '</div>';
			echo '<form method="post">';
			wp_nonce_field( 'jsdwrh_csv_csv_decide' );
			echo '<input type="hidden" name="jsdwrh_action" value="csv_decide">';
			echo '<input type="hidden" name="preview_id" value="' . esc_attr( (string) $preview_id ) . '">';
			echo '<input type="hidden" name="pair_key" value="' . esc_attr( $key ) . '">';
			echo '<p><button class="button" name="decision" value="keep_separate">' . esc_html__( 'Keep separate', 'jsdw-review-hub' ) . '</button> ';
			echo '<button class="button" name="decision" value="skip">' . esc_html__( 'Skip duplicate', 'jsdw-review-hub' ) . '</button> ';
			echo '<button class="button" name="decision" value="link">' . esc_html__( 'Link occurrence', 'jsdw-review-hub' ) . '</button></p></form></div>';
		}
	}

	/**
	 * Distinct listing matches.
	 *
	 * @param int $preview_id Preview.
	 */
	private static function render_matches( $preview_id ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT listing_id, estate_id, status, COUNT(*) AS total FROM ' . Schema::table( 'csv_rows' ) . ' WHERE preview_id = %d GROUP BY listing_id, estate_id, status ORDER BY listing_id ASC', $preview_id ), ARRAY_A );
		echo '<div class="jsdwrh-table-wrap"><table class="widefat striped" id="jsdwrh-csv-matches"><thead><tr><th>' . esc_html__( 'Listing ID', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Property ID', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Status', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Rows', 'jsdw-review-hub' ) . '</th></tr></thead><tbody>';
		foreach ( (array) $rows as $row ) {
			echo '<tr><td>' . esc_html( $row['listing_id'] ) . '</td><td>' . esc_html( (string) $row['estate_id'] ) . '</td><td>' . esc_html( $row['status'] ) . '</td><td>' . esc_html( (string) $row['total'] ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		echo '<form method="post" id="jsdwrh-csv-bind">';
		wp_nonce_field( 'jsdwrh_csv_csv_bind' );
		echo '<input type="hidden" name="jsdwrh_action" value="csv_bind">';
		echo '<input type="hidden" name="preview_id" value="' . esc_attr( (string) $preview_id ) . '">';
		echo '<p><label for="jsdwrh-bind-listing">' . esc_html__( 'Listing ID', 'jsdw-review-hub' ) . '</label><br><input id="jsdwrh-bind-listing" name="listing_id" required></p>';
		echo '<p><label for="jsdwrh-bind-estate">' . esc_html__( 'Confirmed property', 'jsdw-review-hub' ) . '</label><br><select id="jsdwrh-bind-estate" name="estate_id">';
		foreach ( Repository::estates( true ) as $estate ) {
			if ( in_array( $estate['mapping_status'], array( 'confirmed', 'active' ), true ) ) {
				echo '<option value="' . esc_attr( (string) $estate['id'] ) . '">' . esc_html( $estate['display_name'] ) . '</option>';
			}
		}
		echo '</select></p><p><button class="button">' . esc_html__( 'Save listing binding', 'jsdw-review-hub' ) . '</button></p></form>';
	}

	/**
	 * Batch progress.
	 *
	 * @param int $batch_id Batch.
	 */
	private static function render_batch( $batch_id ) {
		global $wpdb;
		$batch = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'batches' ) . ' WHERE id = %d', $batch_id ), ARRAY_A );
		if ( ! $batch ) {
			echo '<p>' . esc_html__( 'Batch not found.', 'jsdw-review-hub' ) . '</p>';
			return;
		}
		$progress = json_decode( (string) $batch['progress'], true );
		$user     = get_userdata( (int) $batch['created_by'] );
		echo '<h3>' . esc_html( sprintf( 'Batch %d', $batch_id ) ) . '</h3>';
		echo '<p>' . esc_html( 'Status: ' . $batch['status'] . '. Actor: ' . ( $user ? $user->user_login : (string) $batch['created_by'] ) . '. Source: ' . $batch['source_slug'] . '. Digest: ' . $batch['file_digest'] . '.' ) . '</p>';
		echo '<p>' . esc_html( 'Created: ' . (int) ( $progress['created'] ?? 0 ) . '. Held: ' . (int) ( $progress['held'] ?? 0 ) . '. Failed: ' . (int) ( $progress['failed'] ?? 0 ) . '.' ) . '</p>';
		if ( 'csv' !== $batch['batch_type'] ) {
			echo '<p>' . esc_html__( 'This legacy batch does not use the CSV ownership journal.', 'jsdw-review-hub' ) . '</p>';
			return;
		}
		if ( in_array( $batch['status'], array( 'queued', 'running', 'paused', 'completed_holds' ), true ) ) {
			echo '<form method="post">';
			wp_nonce_field( 'jsdwrh_csv_csv_chunk' );
			echo '<input type="hidden" name="jsdwrh_action" value="csv_chunk">';
			echo '<input type="hidden" name="batch_id" value="' . esc_attr( (string) $batch_id ) . '">';
			echo '<p><button class="button button-primary" id="jsdwrh-csv-run-chunk">' . esc_html__( 'Run next chunk', 'jsdw-review-hub' ) . '</button></p></form>';
			echo '<form method="post">';
			wp_nonce_field( 'jsdwrh_csv_csv_resume' );
			echo '<input type="hidden" name="jsdwrh_action" value="csv_resume">';
			echo '<input type="hidden" name="batch_id" value="' . esc_attr( (string) $batch_id ) . '">';
			echo '<p><button class="button" id="jsdwrh-csv-resume">' . esc_html__( 'Resume held work', 'jsdw-review-hub' ) . '</button></p></form>';
		}
		$impact = CsvImport::rollback_preview( $batch_id );
		if ( ! empty( $impact['ok'] ) && ! in_array( $batch['status'], array( 'rolled_back' ), true ) ) {
			echo '<p>' . esc_html( $impact['message'] . ' Safe rows: ' . (int) $impact['safe'] . '. Conflicts: ' . count( $impact['conflicts'] ) . '.' ) . '</p>';
			echo '<form method="post">';
			wp_nonce_field( 'jsdwrh_csv_csv_rollback' );
			echo '<input type="hidden" name="jsdwrh_action" value="csv_rollback">';
			echo '<input type="hidden" name="batch_id" value="' . esc_attr( (string) $batch_id ) . '">';
			echo '<p><button class="button" id="jsdwrh-csv-rollback">' . esc_html__( 'Confirm rollback', 'jsdw-review-hub' ) . '</button></p></form>';
		}
	}

	/**
	 * Import history.
	 */
	private static function render_history() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT id, batch_type, status, file_digest, created_by, created_at, updated_at FROM ' . Schema::table( 'batches' ) . ' ORDER BY id DESC LIMIT 20', ARRAY_A );
		echo '<h2>' . esc_html__( 'Import history', 'jsdw-review-hub' ) . '</h2><div class="jsdwrh-table-wrap"><table class="widefat striped" id="jsdwrh-batches"><thead><tr><th>ID</th><th>' . esc_html__( 'Type', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Status', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Actor', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Digest', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Updated', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Open', 'jsdw-review-hub' ) . '</th></tr></thead><tbody>';
		foreach ( (array) $rows as $row ) {
			echo '<tr><td>' . esc_html( (string) $row['id'] ) . '</td><td>' . esc_html( $row['batch_type'] ) . '</td><td>' . esc_html( $row['status'] ) . '</td><td>' . esc_html( (string) $row['created_by'] ) . '</td><td>' . esc_html( $row['file_digest'] ) . '</td><td>' . esc_html( $row['updated_at'] ) . '</td><td><a href="' . esc_url( admin_url( 'admin.php?page=jsdwrh-import&batch=' . (int) $row['id'] ) ) . '">' . esc_html__( 'View batch', 'jsdw-review-hub' ) . '</a></td></tr>';
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="7">' . esc_html__( 'No import batches yet.', 'jsdw-review-hub' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Download the synthetic template.
	 */
	public static function download_template() {
		if ( ! CsvImport::can_import() ) {
			wp_die( esc_html__( 'You do not have permission to import reviews.', 'jsdw-review-hub' ), 403 );
		}
		check_admin_referer( 'jsdwrh_csv_template' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="jsdw-review-hub-template.csv"' );
		echo CsvParser::template(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Download exception rows.
	 */
	public static function download_exceptions() {
		self::download_csv( 'jsdwrh_csv_exceptions', 'jsdw-review-hub-exceptions.csv', 'exceptions' );
	}

	/**
	 * Download duplicate comparisons.
	 */
	public static function download_comparisons() {
		self::download_csv( 'jsdwrh_csv_comparisons', 'jsdw-review-hub-duplicates.csv', 'comparisons' );
	}

	/**
	 * Shared permission-checked CSV download.
	 *
	 * @param string $nonce Nonce action.
	 * @param string $name  Filename.
	 * @param string $kind  exceptions or comparisons.
	 */
	private static function download_csv( $nonce, $name, $kind ) {
		if ( ! CsvImport::can_import() ) {
			wp_die( esc_html__( 'You do not have permission to import reviews.', 'jsdw-review-hub' ), 403 );
		}
		check_admin_referer( $nonce );
		$preview_id = isset( $_GET['preview'] ) ? absint( $_GET['preview'] ) : 0;
		if ( ! CsvImport::preview( $preview_id ) ) {
			wp_die( esc_html__( 'Preview not found.', 'jsdw-review-hub' ), 404 );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		echo 'comparisons' === $kind ? CsvImport::comparisons_csv( $preview_id ) : CsvImport::exceptions_csv( $preview_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}
}
