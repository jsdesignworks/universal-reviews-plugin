<?php
/**
 * Review Hub admin menu and screens.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Admin;

use JSDW\ReviewHub\Audit;
use JSDW\ReviewHub\Capabilities;
use JSDW\ReviewHub\Clock;
use JSDW\ReviewHub\Dedupe\Engine;
use JSDW\ReviewHub\IDs;
use JSDW\ReviewHub\Import\BatchRunner;
use JSDW\ReviewHub\Import\CsvParser;
use JSDW\ReviewHub\Import\OalrParser;
use JSDW\ReviewHub\Mapping\Wizard;
use JSDW\ReviewHub\Persistence\Repository;
use JSDW\ReviewHub\Providers\GoogleBusiness;
use JSDW\ReviewHub\Providers\Guesty;
use JSDW\ReviewHub\Providers\OwnerRez;
use JSDW\ReviewHub\Providers\Registry;
use JSDW\ReviewHub\Queue\Scheduler;
use JSDW\ReviewHub\Schema;
use JSDW\ReviewHub\Settings;
use JSDW\ReviewHub\Setup\Wizard as SetupWizard;
use JSDW\ReviewHub\Summaries\Builder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin UI. Native controls, stable IDs, no secrets in output.
 */
class Menu {

	/**
	 * Register menu.
	 */
	public static function hooks() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_post' ) );
		CsvScreen::hooks();
		add_action( 'admin_init', array( __CLASS__, 'maybe_redirect_wizard' ) );
	}

	/**
	 * Assets on plugin pages only.
	 *
	 * @param string $hook Hook.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( $hook, 'jsdwrh' ) && false === strpos( (string) get_current_screen()->id, 'jsdwrh' ) ) {
			$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
			if ( 0 !== strpos( $page, 'jsdwrh' ) ) {
				return;
			}
		}
		wp_enqueue_style( 'jsdwrh-admin', JSDWRH_URL . 'assets/css/admin.css', array(), JSDWRH_VERSION );
		wp_enqueue_script( 'jsdwrh-admin', JSDWRH_URL . 'assets/js/admin.js', array(), JSDWRH_VERSION, true );
	}

	/**
	 * Redirect to wizard after activation.
	 */
	public static function maybe_redirect_wizard() {
		if ( ! get_transient( 'jsdwrh_activation_redirect' ) ) {
			return;
		}
		delete_transient( 'jsdwrh_activation_redirect' );
		if ( wp_doing_ajax() || ! Capabilities::can_manage() ) {
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=jsdwrh-setup' ) );
		exit;
	}

	/**
	 * Menu pages.
	 */
	public static function menu() {
		$cap = Capabilities::MANAGE;
		add_menu_page( __( 'Review Hub', 'jsdw-review-hub' ), __( 'Review Hub', 'jsdw-review-hub' ), $cap, 'jsdwrh-dashboard', array( __CLASS__, 'render' ), 'dashicons-star-filled', 58 );
		$pages = array(
			'jsdwrh-dashboard'   => __( 'Dashboard', 'jsdw-review-hub' ),
			'jsdwrh-setup'       => __( 'Setup Wizard', 'jsdw-review-hub' ),
			'jsdwrh-reviews'     => __( 'All Reviews', 'jsdw-review-hub' ),
			'jsdwrh-properties'  => __( 'Properties', 'jsdw-review-hub' ),
			'jsdwrh-sources'     => __( 'Sources', 'jsdw-review-hub' ),
			'jsdwrh-duplicates'  => __( 'Duplicate Queue', 'jsdw-review-hub' ),
			'jsdwrh-import'      => __( 'Import / Export', 'jsdw-review-hub' ),
			'jsdwrh-sync'        => __( 'Sync History', 'jsdw-review-hub' ),
			'jsdwrh-schedule'    => __( 'Schedule', 'jsdw-review-hub' ),
			'jsdwrh-display'     => __( 'Display Settings', 'jsdw-review-hub' ),
			'jsdwrh-shortcodes'  => __( 'Shortcodes', 'jsdw-review-hub' ),
			'jsdwrh-placement'   => __( 'Frontend Placement', 'jsdw-review-hub' ),
			'jsdwrh-diagnostics' => __( 'Diagnostics', 'jsdw-review-hub' ),
			'jsdwrh-settings'    => __( 'Settings', 'jsdw-review-hub' ),
		);
		foreach ( $pages as $slug => $label ) {
			add_submenu_page( 'jsdwrh-dashboard', $label, $label, $cap, $slug, array( __CLASS__, 'render' ) );
		}
	}

	/**
	 * Handle admin POST actions.
	 */
	public static function handle_post() {
		if ( empty( $_POST['jsdwrh_action'] ) ) {
			return;
		}
		$action = sanitize_key( wp_unslash( $_POST['jsdwrh_action'] ) );
		if ( in_array( $action, CsvScreen::actions(), true ) ) {
			CsvScreen::handle( $action );
			return;
		}
		if ( ! Capabilities::can_manage() ) {
			return;
		}
		check_admin_referer( 'jsdwrh_admin' );

		switch ( $action ) {
			case 'save_wizard':
				SetupWizard::save_from_post();
				self::notice( __( 'Setup progress saved.', 'jsdw-review-hub' ) );
				break;
			case 'preview_discovered':
				$preview = Wizard::preview_discovered_properties();
				self::notice( sprintf( __( 'Preview mappings created from properties on this site: %d. Mappings are not active until confirmed.', 'jsdw-review-hub' ), count( $preview['estates'] ) ) );
				break;
			case 'confirm_mappings':
				$ids = isset( $_POST['estate_ids'] ) ? array_map( 'absint', (array) $_POST['estate_ids'] ) : array();
				Wizard::confirm( $ids );
				self::notice( __( 'Selected mappings confirmed. Sync still requires credentials and source enablement.', 'jsdw-review-hub' ) );
				break;
			case 'save_ownerrez':
				$email = isset( $_POST['ownerrez_email'] ) ? sanitize_email( wp_unslash( $_POST['ownerrez_email'] ) ) : '';
				$token = isset( $_POST['ownerrez_token'] ) ? trim( (string) wp_unslash( $_POST['ownerrez_token'] ) ) : '';
				if ( $email && $token ) {
					update_option( 'jsdwrh_ownerrez_secret', array( 'email' => $email, 'token' => $token ), false );
					self::notice( __( 'OwnerRez credentials stored. They are never displayed after save.', 'jsdw-review-hub' ) );
				}
				break;
			case 'disconnect_ownerrez':
				delete_option( 'jsdwrh_ownerrez_secret' );
				delete_option( 'jsdwrh_ownerrez_last_test' );
				self::notice( __( 'OwnerRez credentials removed from Review Hub.', 'jsdw-review-hub' ) );
				break;
			case 'detect_guesty':
				$detected = Guesty::detect_credentials();
				$msg      = 'none' === $detected['source']
					? __( 'No existing Guesty connection was detected. Review Hub did not copy any secrets.', 'jsdw-review-hub' )
					: sprintf( /* translators: %s credential source */ __( 'Detection result: %s. Secrets are not displayed.', 'jsdw-review-hub' ), $detected['source'] );
				self::notice( $msg, 'none' === $detected['source'] ? 'error' : 'success' );
				break;
			case 'save_guesty':
				$client_id     = isset( $_POST['guesty_client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['guesty_client_id'] ) ) : '';
				$client_secret = isset( $_POST['guesty_client_secret'] ) ? trim( (string) wp_unslash( $_POST['guesty_client_secret'] ) ) : '';
				if ( $client_id && $client_secret ) {
					update_option( 'jsdwrh_guesty_secret', array( 'client_id' => $client_id, 'client_secret' => $client_secret ), false );
					delete_option( 'jsdwrh_guesty_token' );
					delete_option( 'jsdwrh_guesty_last_test' );
					self::notice( __( 'Guesty credentials stored. They are never displayed after save. Run Test Connection before treating the source as connected.', 'jsdw-review-hub' ) );
				} else {
					self::notice( __( 'Guesty client ID and client secret are both required.', 'jsdw-review-hub' ), 'error' );
				}
				break;
			case 'test_guesty':
				$p = new Guesty();
				$r = $p->test_connection();
				self::notice( $r['message'], ! empty( $r['ok'] ) ? 'success' : 'error' );
				break;
			case 'retrieve_guesty_properties':
				$p = new Guesty();
				$r = $p->list_properties();
				set_transient( 'jsdwrh_guesty_properties', $r, 10 * MINUTE_IN_SECONDS );
				self::notice( $r['message'], ! empty( $r['ok'] ) ? 'success' : 'error' );
				break;
			case 'disconnect_guesty':
				delete_option( 'jsdwrh_guesty_secret' );
				delete_option( 'jsdwrh_guesty_token' );
				delete_option( 'jsdwrh_guesty_last_test' );
				self::notice( __( 'Guesty credentials removed from Review Hub.', 'jsdw-review-hub' ) );
				break;
			case 'save_guesty_allowlist':
				$raw = isset( $_POST['guesty_allowlist'] ) ? sanitize_text_field( wp_unslash( $_POST['guesty_allowlist'] ) ) : '';
				$ids = array_filter( array_map( array( IDs::class, 'str' ), array_map( 'trim', explode( ',', $raw ) ) ) );
				Settings::update( array( 'guesty_allowlist' => array_values( $ids ) ) );
				self::notice( __( 'Guesty allowlist saved. IDs were stored as strings.', 'jsdw-review-hub' ) );
				break;
			case 'sync_guesty':
				Scheduler::enqueue( 'jsdwrh_sync_guesty' );
				\JSDW\ReviewHub\Queue\Jobs::sync_guesty();
				self::notice( __( 'Guesty sync queued. Check Sync History for the recorded result.', 'jsdw-review-hub' ) );
				break;
			case 'test_ownerrez':
				$p = new OwnerRez();
				$r = $p->test_connection();
				self::notice( $r['message'], ! empty( $r['ok'] ) ? 'success' : 'error' );
				break;
			case 'retrieve_ownerrez_properties':
				$p = new OwnerRez();
				$r = $p->list_properties();
				set_transient( 'jsdwrh_or_properties', $r, 10 * MINUTE_IN_SECONDS );
				self::notice( $r['message'], ! empty( $r['ok'] ) ? 'success' : 'error' );
				break;
			case 'sync_now':
				Scheduler::enqueue( 'jsdwrh_sync_ownerrez' );
				\JSDW\ReviewHub\Queue\Jobs::sync_ownerrez();
				self::notice( __( 'Sync queued. Guest pages are not used for collection. Check Sync History for the recorded result.', 'jsdw-review-hub' ) );
				break;
			case 'rebuild':
				Builder::rebuild_all();
				self::notice( __( 'Summaries rebuilt.', 'jsdw-review-hub' ) );
				break;
			case 'save_display':
				$sort = sanitize_key( wp_unslash( $_POST['default_sort'] ?? 'direct' ) );
				if ( ! in_array( $sort, \JSDW\ReviewHub\Frontend\Display::sorts(), true ) ) {
					$sort = 'direct';
				}
				$patch = array(
					'testimonials_page_id'    => absint( $_POST['testimonials_page_id'] ?? 0 ),
					'schema_enabled'          => empty( $_POST['schema_enabled'] ) ? 0 : 1,
					'direct_form_enabled'     => empty( $_POST['direct_form_enabled'] ) ? 0 : 1,
					'default_sort'            => $sort,
					'property_filter_enabled' => empty( $_POST['property_filter_enabled'] ) ? 0 : 1,
					'property_pills_enabled'  => empty( $_POST['property_pills_enabled'] ) ? 0 : 1,
				);
				foreach ( \JSDW\ReviewHub\Frontend\Display::color_fields() as $key => $field ) {
					$color = isset( $_POST[ $key ] ) ? sanitize_hex_color( wp_unslash( $_POST[ $key ] ) ) : '';
					$patch[ $key ] = $color ? $color : $field['default'];
				}
				Settings::update( $patch );
				Builder::rebuild_all();
				self::notice( __( 'Display settings saved.', 'jsdw-review-hub' ) );
				break;
			case 'save_settings':
				Settings::update(
					array(
						'property_post_type'    => sanitize_key( $_POST['property_post_type'] ?? '' ),
						'ownerrez_meta_key'     => sanitize_key( $_POST['ownerrez_meta_key'] ?? 'ownerrez_property_id' ),
						'uninstall_delete_data' => empty( $_POST['uninstall_delete_data'] ) ? 0 : 1,
						'notifications_enabled' => empty( $_POST['notifications_enabled'] ) ? 0 : 1,
					)
				);
				self::notice( __( 'Settings saved.', 'jsdw-review-hub' ) );
				break;
			case 'analyze_site':
				update_option( 'jsdwrh_setup_status', SetupWizard::analyze(), false );
				self::notice( __( 'Website analysis complete. Recommendations are read-only until you apply plugin settings.', 'jsdw-review-hub' ) );
				break;
			case 'moderate':
				self::moderate();
				break;
			case 'dedupe_merge':
				Engine::merge( absint( $_POST['left_id'] ?? 0 ), absint( $_POST['right_id'] ?? 0 ), 'admin' );
				Builder::rebuild_all();
				self::notice( __( 'Occurrences merged.', 'jsdw-review-hub' ) );
				break;
			case 'dedupe_distinct':
				Engine::keep_separate( absint( $_POST['left_id'] ?? 0 ), absint( $_POST['right_id'] ?? 0 ) );
				self::notice( __( 'Marked as distinct.', 'jsdw-review-hub' ) );
				break;
			case 'html_preview':
			case 'oalr_preview':
				self::html_preview();
				break;
			case 'csv_preview':
				self::csv_preview();
				break;
			case 'run_diagnostics':
				update_option( 'jsdwrh_diagnostics', SetupWizard::diagnostics(), false );
				self::notice( __( 'Diagnostics finished.', 'jsdw-review-hub' ) );
				break;
			case 'detect_ownerrez':
				$detected = OwnerRez::detect_credentials();
				$msg      = 'none' === $detected['source']
					? __( 'No existing OwnerRez connection was detected. Review Hub did not copy any secrets.', 'jsdw-review-hub' )
					: sprintf( /* translators: %s credential source */ __( 'Detection result: %s. Secrets are not displayed.', 'jsdw-review-hub' ), $detected['source'] );
				self::notice( $msg, 'none' === $detected['source'] ? 'error' : 'success' );
				break;
			case 'retrieve_ownerrez_inventory':
				$p = new OwnerRez();
				$r = $p->fetch_page( array() );
				set_transient( 'jsdwrh_or_inventory', array( 'ok' => ! empty( $r['ok'] ), 'count' => isset( $r['items'] ) ? count( $r['items'] ) : 0, 'message' => isset( $r['message'] ) ? $r['message'] : '' ), 10 * MINUTE_IN_SECONDS );
				self::notice( ! empty( $r['ok'] ) ? sprintf( __( 'Review inventory page retrieved: %d rows. Nothing was published.', 'jsdw-review-hub' ), count( $r['items'] ) ) : ( $r['message'] ?? __( 'Inventory request failed.', 'jsdw-review-hub' ) ), ! empty( $r['ok'] ) ? 'success' : 'error' );
				break;
			case 'refresh_mapping':
				$preview = Wizard::preview_discovered_properties();
				self::notice( sprintf( __( 'Mapping preview refreshed from properties on this site. %d mappings remain unconfirmed.', 'jsdw-review-hub' ), count( $preview['estates'] ) ) );
				break;
			case 'preview_ownerrez':
				$p = new OwnerRez();
				$r = $p->fetch_page( array() );
				set_transient( 'jsdwrh_or_preview', $r, 10 * MINUTE_IN_SECONDS );
				self::notice( ! empty( $r['ok'] ) ? __( 'Preview loaded. Reviews are not published until eligibility is confirmed.', 'jsdw-review-hub' ) : ( $r['message'] ?? __( 'Preview failed.', 'jsdw-review-hub' ) ), ! empty( $r['ok'] ) ? 'success' : 'error' );
				break;
			case 'test_google':
				$g = new GoogleBusiness();
				$r = $g->test_connection();
				self::notice( $r['message'], ! empty( $r['ok'] ) ? 'success' : 'error' );
				break;
			case 'disconnect_google':
				delete_option( 'jsdwrh_google_oauth' );
				self::notice( __( 'Google credentials removed from Review Hub. Display remains off.', 'jsdw-review-hub' ) );
				break;
			case 'save_google_place':
				$place = isset( $_POST['google_place_id'] ) ? sanitize_text_field( wp_unslash( $_POST['google_place_id'] ) ) : '';
				$url   = isset( $_POST['google_profile_url'] ) ? esc_url_raw( wp_unslash( $_POST['google_profile_url'] ) ) : '';
				Settings::update(
					array(
						'google_place_id'    => $place,
						'google_profile_url' => $url,
					)
				);
				self::notice( __( 'Google Place ID and public profile URL saved. Display stays link only until rights are verified.', 'jsdw-review-hub' ) );
				break;
			case 'rollback_batch':
				BatchRunner::rollback( absint( $_POST['batch_id'] ?? 0 ) );
				self::notice( __( 'Import batch rolled back. Later admin edits on published reviews were preserved.', 'jsdw-review-hub' ) );
				break;
			case 'dedupe_unmerge':
				Engine::unmerge( absint( $_POST['decision_id'] ?? 0 ) );
				Builder::rebuild_all();
				self::notice( __( 'Merge reversed.', 'jsdw-review-hub' ) );
				break;
			case 'export_config':
				$export = array(
					'settings' => Settings::all(),
					'estates'  => Repository::estates( true ),
					'exported' => Clock::utc_now(),
				);
				unset( $export['settings']['ownerrez_allowlist'] );
				set_transient( 'jsdwrh_config_export', $export, HOUR_IN_SECONDS );
				self::notice( __( 'Configuration export prepared. Secrets are not included.', 'jsdw-review-hub' ) );
				break;
			case 'apply_recommendations':
				$analysis = SetupWizard::analyze();
				update_option( 'jsdwrh_setup_status', $analysis, false );
				if ( ! empty( $_POST['apply_cpt'] ) ) {
					Settings::update( array( 'property_post_type' => sanitize_key( $_POST['apply_cpt'] ) ) );
				}
				self::notice( __( 'Non-destructive plugin settings applied. Pages, Elementor, and third-party settings were not changed.', 'jsdw-review-hub' ) );
				break;
			case 'save_allowlist':
				$raw = isset( $_POST['allowlist'] ) ? sanitize_text_field( wp_unslash( $_POST['allowlist'] ) ) : '';
				$ids = array_filter( array_map( array( IDs::class, 'ownerrez_numeric' ), array_map( 'trim', explode( ',', $raw ) ) ) );
				Settings::update( array( 'ownerrez_allowlist' => array_values( $ids ) ) );
				self::notice( __( 'Allowlist saved. IDs were stored as strings.', 'jsdw-review-hub' ) );
				break;
		}
	}

	/**
	 * Render current screen.
	 */
	public static function render() {
		Capabilities::require_manage();
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'jsdwrh-dashboard';
		echo '<div class="wrap jsdwrh-admin" id="jsdwrh-admin-root">';
		echo '<h1>' . esc_html__( 'JSDW Review Hub', 'jsdw-review-hub' ) . '</h1>';
		self::notices();
		$method = 'screen_' . str_replace( 'jsdwrh-', '', $page );
		$method = str_replace( '-', '_', $method );
		if ( method_exists( __CLASS__, $method ) ) {
			self::$method();
		} else {
			self::screen_dashboard();
		}
		echo '</div>';
	}

	/**
	 * Dashboard.
	 */
	private static function screen_dashboard() {
		$summary = Repository::summary( 'portfolio', 0 );
		$count   = $summary ? (int) $summary['eligible_count'] : 0;
		echo '<p>' . esc_html__( 'Review Hub stores published reviews locally. External sources are not contacted while guests browse.', 'jsdw-review-hub' ) . '</p>';
		echo '<ul>';
		echo '<li>' . esc_html( sprintf( __( 'Published eligible reviews: %d', 'jsdw-review-hub' ), $count ) ) . '</li>';
		echo '<li><a href="' . esc_url( admin_url( 'admin.php?page=jsdwrh-setup' ) ) . '">' . esc_html__( 'Open Setup Wizard', 'jsdw-review-hub' ) . '</a></li>';
		echo '</ul>';
		echo '<h2>' . esc_html__( 'Source status', 'jsdw-review-hub' ) . '</h2><table class="widefat striped" id="jsdwrh-dashboard-sources"><thead><tr><th>' . esc_html__( 'Source', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Status', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Detail', 'jsdw-review-hub' ) . '</th></tr></thead><tbody>';
		foreach ( Registry::catalog() as $slug => $meta ) {
			$st = Registry::status_for( $slug );
			echo '<tr><td>' . esc_html( $meta['label'] ) . '</td><td>' . esc_html( $st['label'] ) . '</td><td>' . esc_html( $st['message'] ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Setup wizard.
	 */
	private static function screen_setup() {
		SetupWizard::render();
	}

	/**
	 * Reviews list.
	 */
	private static function screen_reviews() {
		global $wpdb;
		$table = Schema::table( 'reviews' );
		$rows  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC LIMIT 50", ARRAY_A );
		echo '<table class="widefat striped" id="jsdwrh-reviews-table"><thead><tr><th>ID</th><th>' . esc_html__( 'Name', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Source', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Rating', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Moderation', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Actions', 'jsdw-review-hub' ) . '</th></tr></thead><tbody>';
		foreach ( (array) $rows as $row ) {
			echo '<tr><td>' . esc_html( (string) $row['id'] ) . '</td><td>' . esc_html( $row['display_name'] ) . '</td><td>' . esc_html( $row['origin_source'] ) . '</td><td>' . esc_html( (string) $row['rating'] ) . '</td><td>' . esc_html( $row['moderation'] ) . '</td><td>';
			echo '<form method="post">';
			wp_nonce_field( 'jsdwrh_admin' );
			echo '<input type="hidden" name="jsdwrh_action" value="moderate"><input type="hidden" name="review_id" value="' . esc_attr( (string) $row['id'] ) . '">';
			echo '<button class="button" name="moderation" value="approved">' . esc_html__( 'Approve', 'jsdw-review-hub' ) . '</button> ';
			echo '<button class="button" name="moderation" value="rejected">' . esc_html__( 'Reject', 'jsdw-review-hub' ) . '</button>';
			echo '</form></td></tr>';
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No reviews stored yet.', 'jsdw-review-hub' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Properties.
	 */
	private static function screen_properties() {
		$discovery = Wizard::discover_properties();
		echo '<p>' . esc_html__( 'Property discovery is read-only. Review Hub does not create or modify WordPress property posts or ACF values.', 'jsdw-review-hub' ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=jsdwrh-properties&rescanned=1' ) ) . '" id="jsdwrh-rescan-properties">' . esc_html__( 'Rescan Properties', 'jsdw-review-hub' ) . '</a></p>';
		if ( ! empty( $_GET['rescanned'] ) ) {
			echo '<div class="notice notice-success" id="jsdwrh-rescan-notice"><p>' . esc_html__( 'Property discovery rescanned. No WordPress property posts or ACF values were changed.', 'jsdw-review-hub' ) . '</p></div>';
		}
		echo '<form method="post">';
		wp_nonce_field( 'jsdwrh_admin' );
		echo '<input type="hidden" name="jsdwrh_action" value="preview_discovered">';
		echo '<button class="button button-primary" id="jsdwrh-preview-discovered">' . esc_html__( 'Create preview mappings from discovered properties', 'jsdw-review-hub' ) . '</button>';
		echo '</form>';
		echo '<h2>' . esc_html__( 'Mapped properties', 'jsdw-review-hub' ) . '</h2>';
		echo '<form method="post">';
		wp_nonce_field( 'jsdwrh_admin' );
		echo '<input type="hidden" name="jsdwrh_action" value="confirm_mappings">';
		echo '<table class="widefat striped" id="jsdwrh-estates-table"><thead><tr><th></th><th>' . esc_html__( 'Property', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Slug', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Status', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Active', 'jsdw-review-hub' ) . '</th></tr></thead><tbody>';
		foreach ( Repository::estates( true ) as $estate ) {
			echo '<tr><td><input type="checkbox" name="estate_ids[]" value="' . esc_attr( (string) $estate['id'] ) . '" id="jsdwrh-estate-' . esc_attr( (string) $estate['id'] ) . '"></td>';
			echo '<td><label for="jsdwrh-estate-' . esc_attr( (string) $estate['id'] ) . '">' . esc_html( $estate['display_name'] ) . '</label></td>';
			echo '<td>' . esc_html( $estate['public_slug'] ) . '</td><td>' . esc_html( $estate['mapping_status'] ) . '</td><td>' . esc_html( $estate['active'] ? 'yes' : 'no' ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p><button class="button button-primary" id="jsdwrh-confirm-mappings">' . esc_html__( 'Confirm selected mappings', 'jsdw-review-hub' ) . '</button></p></form>';
		echo '<h2>' . esc_html__( 'WordPress property posts', 'jsdw-review-hub' ) . '</h2><ul>';
		foreach ( $discovery['properties'] as $prop ) {
			echo '<li>' . esc_html( $prop['title'] . ' (' . $prop['slug'] . ') OwnerRez ID: ' . ( $prop['ownerrez_property_id'] ? $prop['ownerrez_property_id'] : 'none' ) ) . '</li>';
		}
		if ( ! $discovery['properties'] ) {
			echo '<li>' . esc_html__( 'No published property posts were found for the configured post type.', 'jsdw-review-hub' ) . '</li>';
		}
		echo '</ul>';
	}

	/**
	 * Sources.
	 */
	private static function screen_sources() {
		echo '<h2>' . esc_html__( 'Review sources', 'jsdw-review-hub' ) . '</h2>';
		echo '<p>' . esc_html__( 'Each source is listed once. Open a row to edit connection fields, credentials, and source actions.', 'jsdw-review-hub' ) . '</p>';
		echo '<div class="jsdwrh-source-list" id="jsdwrh-source-list">';
		echo '<div class="jsdwrh-source-head" aria-hidden="true"><span>' . esc_html__( 'Source', 'jsdw-review-hub' ) . '</span><span>' . esc_html__( 'Status', 'jsdw-review-hub' ) . '</span><span>' . esc_html__( 'Mode', 'jsdw-review-hub' ) . '</span><span></span></div>';
		foreach ( Registry::catalog() as $slug => $meta ) {
			self::render_source_row( $slug, $meta );
		}
		echo '</div>';
	}

	/**
	 * Compact source row. Connection fields stay inside the expand.
	 *
	 * @param string $slug Source slug.
	 * @param array  $meta Catalog row.
	 */
	private static function render_source_row( $slug, array $meta ) {
		$st = Registry::status_for( $slug );
		echo '<details class="jsdwrh-source" id="jsdwrh-source-' . esc_attr( $slug ) . '">';
		echo '<summary class="jsdwrh-source-summary">';
		echo '<span class="jsdwrh-source-name">' . esc_html( $meta['label'] ) . '</span>';
		echo '<span class="jsdwrh-source-status">' . esc_html( $st['label'] ) . '</span>';
		echo '<span class="jsdwrh-source-mode">' . esc_html( self::source_mode_label( $meta['mode'] ) ) . '</span>';
		echo '<span class="jsdwrh-source-edit"><span class="jsdwrh-when-closed">' . esc_html__( 'Edit', 'jsdw-review-hub' ) . '</span><span class="jsdwrh-when-open">' . esc_html__( 'Close', 'jsdw-review-hub' ) . '</span></span>';
		echo '</summary>';
		echo '<div class="jsdwrh-source-body">';
		if ( 'ownerrez' === $slug ) {
			self::render_ownerrez_center();
		} elseif ( 'guesty' === $slug ) {
			self::render_guesty_center();
		} elseif ( 'google' === $slug ) {
			self::render_google_center();
		} else {
			echo '<p>' . esc_html( $st['label'] ) . ': ' . esc_html( $st['message'] ) . '</p>';
			echo '<p>' . esc_html__( 'Mode:', 'jsdw-review-hub' ) . ' ' . esc_html( $meta['mode'] ) . '</p>';
		}
		echo '</div></details>';
	}

	/**
	 * Readable catalog mode. Stored mode values are unchanged.
	 *
	 * @param string $mode Catalog mode.
	 * @return string
	 */
	private static function source_mode_label( $mode ) {
		$labels = array(
			'api'                 => __( 'API', 'jsdw-review-hub' ),
			'oauth'               => __( 'OAuth', 'jsdw-review-hub' ),
			'via_channel_manager' => __( 'Via channel manager', 'jsdw-review-hub' ),
			'form'                => __( 'Form', 'jsdw-review-hub' ),
			'archive'             => __( 'Archive', 'jsdw-review-hub' ),
			'discovery'           => __( 'Discovery', 'jsdw-review-hub' ),
			'import_or_link'      => __( 'Import or link', 'jsdw-review-hub' ),
			'link_only'           => __( 'Link only', 'jsdw-review-hub' ),
			'optional'            => __( 'Optional', 'jsdw-review-hub' ),
			'import'              => __( 'Import', 'jsdw-review-hub' ),
		);
		return isset( $labels[ $mode ] ) ? $labels[ $mode ] : $mode;
	}

	/**
	 * OwnerRez connection fields and actions.
	 */
	private static function render_ownerrez_center() {
		$or = Registry::status_for( 'ownerrez' );
		echo '<section class="jsdwrh-source-center" id="jsdwrh-ownerrez-center"><h3>' . esc_html__( 'OwnerRez connection center', 'jsdw-review-hub' ) . '</h3>';
		echo '<p><strong>' . esc_html__( 'Status:', 'jsdw-review-hub' ) . '</strong> ' . esc_html( $or['label'] ) . '</p>';
		echo '<p>' . esc_html( $or['message'] ) . '</p>';
		$detected = OwnerRez::detect_credentials();
		echo '<p>' . esc_html__( 'Credential source:', 'jsdw-review-hub' ) . ' ' . esc_html( $detected['source'] ) . '</p>';
		echo '<form method="post" id="jsdwrh-ownerrez-form">';
		wp_nonce_field( 'jsdwrh_admin' );
		echo '<p><label for="jsdwrh-or-email">' . esc_html__( 'OwnerRez account email', 'jsdw-review-hub' ) . '</label><br><input id="jsdwrh-or-email" name="ownerrez_email" type="email" autocomplete="off"></p>';
		echo '<p><label for="jsdwrh-or-token">' . esc_html__( 'Personal Access Token', 'jsdw-review-hub' ) . '</label><br><input id="jsdwrh-or-token" name="ownerrez_token" type="password" autocomplete="new-password"></p>';
		echo '<p class="jsdwrh-source-actions"><button class="button" name="jsdwrh_action" value="detect_ownerrez" id="jsdwrh-detect-ownerrez">' . esc_html__( 'Detect Existing Connection', 'jsdw-review-hub' ) . '</button> ';
		echo '<button class="button button-primary" name="jsdwrh_action" value="save_ownerrez" id="jsdwrh-save-ownerrez">' . esc_html__( 'Connect OwnerRez', 'jsdw-review-hub' ) . '</button> ';
		echo '<button class="button" name="jsdwrh_action" value="test_ownerrez" id="jsdwrh-test-ownerrez">' . esc_html__( 'Test OwnerRez Connection', 'jsdw-review-hub' ) . '</button> ';
		echo '<button class="button" name="jsdwrh_action" value="retrieve_ownerrez_properties" id="jsdwrh-or-properties">' . esc_html__( 'Retrieve Available Properties', 'jsdw-review-hub' ) . '</button> ';
		echo '<button class="button" name="jsdwrh_action" value="retrieve_ownerrez_inventory" id="jsdwrh-or-inventory">' . esc_html__( 'Retrieve Review Inventory', 'jsdw-review-hub' ) . '</button> ';
		echo '<button class="button" name="jsdwrh_action" value="refresh_mapping" id="jsdwrh-or-refresh-mapping">' . esc_html__( 'Refresh Property Mapping', 'jsdw-review-hub' ) . '</button> ';
		echo '<button class="button" name="jsdwrh_action" value="preview_ownerrez" id="jsdwrh-or-preview">' . esc_html__( 'Preview Reviews', 'jsdw-review-hub' ) . '</button> ';
		echo '<button class="button" name="jsdwrh_action" value="sync_now" id="jsdwrh-or-sync">' . esc_html__( 'Synchronize Reviews', 'jsdw-review-hub' ) . '</button> ';
		echo '<button class="button" name="jsdwrh_action" value="disconnect_ownerrez" id="jsdwrh-or-disconnect">' . esc_html__( 'Disconnect', 'jsdw-review-hub' ) . '</button></p>';
		$estates = Repository::estates( true );
		if ( $estates ) {
			echo '<details class="jsdwrh-source-nested"><summary>' . esc_html__( 'Per property connection tests', 'jsdw-review-hub' ) . '</summary>';
			echo '<p>' . esc_html__( 'Per property tests use the property name in the label.', 'jsdw-review-hub' ) . '</p>';
			foreach ( $estates as $estate ) {
				echo '<p><button class="button" name="jsdwrh_action" value="test_ownerrez" id="jsdwrh-test-or-' . esc_attr( $estate['estate_key'] ) . '">' . esc_html( sprintf( /* translators: %s property name */ __( 'Test OwnerRez Connection for %s', 'jsdw-review-hub' ), $estate['display_name'] ) ) . '</button></p>';
			}
			echo '</details>';
		}
		echo '</form>';
		echo '<form method="post"><p><label for="jsdwrh-allowlist">' . esc_html__( 'OwnerRez property allowlist, comma separated IDs', 'jsdw-review-hub' ) . '</label><br>';
		wp_nonce_field( 'jsdwrh_admin' );
		echo '<input id="jsdwrh-allowlist" name="allowlist" class="regular-text" value="' . esc_attr( implode( ',', (array) Settings::get( 'ownerrez_allowlist', array() ) ) ) . '"> ';
		echo '<button class="button" name="jsdwrh_action" value="save_allowlist">' . esc_html__( 'Save allowlist', 'jsdw-review-hub' ) . '</button></p></form>';
		$props = get_transient( 'jsdwrh_or_properties' );
		if ( is_array( $props ) && ! empty( $props['items'] ) ) {
			echo '<ul>';
			foreach ( $props['items'] as $item ) {
				echo '<li>' . esc_html( $item['name'] . ' ID ' . $item['id'] ) . '</li>';
			}
			echo '</ul>';
		}
		echo '</section>';
	}

	/**
	 * Guesty connection fields and actions.
	 */
	private static function render_guesty_center() {
		$gy = Registry::status_for( 'guesty' );
		echo '<section class="jsdwrh-source-center" id="jsdwrh-guesty-center"><h3>' . esc_html__( 'Guesty connection center', 'jsdw-review-hub' ) . '</h3>';
		echo '<p><strong>' . esc_html__( 'Status:', 'jsdw-review-hub' ) . '</strong> ' . esc_html( $gy['label'] ) . '</p>';
		echo '<p>' . esc_html( $gy['message'] ) . '</p>';
		$gy_detected = Guesty::detect_credentials();
		echo '<p>' . esc_html__( 'Credential source:', 'jsdw-review-hub' ) . ' ' . esc_html( $gy_detected['source'] ) . '</p>';
		echo '<form method="post" id="jsdwrh-guesty-form">';
		wp_nonce_field( 'jsdwrh_admin' );
		echo '<p><label for="jsdwrh-guesty-id">' . esc_html__( 'Guesty Open API client ID', 'jsdw-review-hub' ) . '</label><br><input id="jsdwrh-guesty-id" name="guesty_client_id" autocomplete="off"></p>';
		echo '<p><label for="jsdwrh-guesty-secret">' . esc_html__( 'Guesty Open API client secret', 'jsdw-review-hub' ) . '</label><br><input id="jsdwrh-guesty-secret" name="guesty_client_secret" type="password" autocomplete="new-password"></p>';
		echo '<p class="jsdwrh-source-actions"><button class="button" name="jsdwrh_action" value="detect_guesty" id="jsdwrh-detect-guesty">' . esc_html__( 'Detect Existing Guesty Connection', 'jsdw-review-hub' ) . '</button> ';
		echo '<button class="button button-primary" name="jsdwrh_action" value="save_guesty" id="jsdwrh-save-guesty">' . esc_html__( 'Connect Guesty', 'jsdw-review-hub' ) . '</button> ';
		echo '<button class="button" name="jsdwrh_action" value="test_guesty" id="jsdwrh-test-guesty">' . esc_html__( 'Test Guesty Connection', 'jsdw-review-hub' ) . '</button> ';
		echo '<button class="button" name="jsdwrh_action" value="retrieve_guesty_properties" id="jsdwrh-guesty-properties">' . esc_html__( 'Retrieve Available Guesty Listings', 'jsdw-review-hub' ) . '</button> ';
		echo '<button class="button" name="jsdwrh_action" value="sync_guesty" id="jsdwrh-guesty-sync">' . esc_html__( 'Synchronize Guesty Reviews', 'jsdw-review-hub' ) . '</button> ';
		echo '<button class="button" name="jsdwrh_action" value="disconnect_guesty" id="jsdwrh-guesty-disconnect">' . esc_html__( 'Disconnect Guesty', 'jsdw-review-hub' ) . '</button></p>';
		echo '</form>';
		echo '<form method="post"><p><label for="jsdwrh-guesty-allowlist">' . esc_html__( 'Guesty listing allowlist, comma separated IDs', 'jsdw-review-hub' ) . '</label><br>';
		wp_nonce_field( 'jsdwrh_admin' );
		echo '<input id="jsdwrh-guesty-allowlist" name="guesty_allowlist" class="regular-text" value="' . esc_attr( implode( ',', (array) Settings::get( 'guesty_allowlist', array() ) ) ) . '"> ';
		echo '<button class="button" name="jsdwrh_action" value="save_guesty_allowlist">' . esc_html__( 'Save Guesty allowlist', 'jsdw-review-hub' ) . '</button></p></form>';
		$gy_props = get_transient( 'jsdwrh_guesty_properties' );
		if ( is_array( $gy_props ) && ! empty( $gy_props['items'] ) ) {
			echo '<ul>';
			foreach ( $gy_props['items'] as $item ) {
				echo '<li>' . esc_html( $item['name'] . ' ID ' . $item['id'] ) . '</li>';
			}
			echo '</ul>';
		}
		echo '<p><a href="https://open-api-docs.guesty.com/docs/authentication" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Guesty Open API authentication', 'jsdw-review-hub' ) . '</a></p>';
		echo '</section>';
	}

	/**
	 * Google connection fields and actions.
	 */
	private static function render_google_center() {
		$g = Registry::status_for( 'google' );
		echo '<section class="jsdwrh-source-center" id="jsdwrh-google-center"><h3>' . esc_html__( 'Google connection center', 'jsdw-review-hub' ) . '</h3>';
		echo '<p><strong>' . esc_html( $g['label'] ) . '</strong></p><p>' . esc_html( $g['message'] ) . '</p>';
		echo '<p>' . esc_html__( 'OAuth callback URL:', 'jsdw-review-hub' ) . ' <code>' . esc_html( GoogleBusiness::callback_url() ) . '</code></p>';
		echo '<p>' . esc_html__( 'Google Business Profile, Places, Travel, review links, and syndicated Google reviews are different products. Travel is not a Business Profile. API access does not grant storage or republication rights.', 'jsdw-review-hub' ) . '</p>';
		echo '<form method="post" id="jsdwrh-google-form">';
		wp_nonce_field( 'jsdwrh_admin' );
		echo '<p><label for="jsdwrh-google-place">' . esc_html__( 'Google Place ID', 'jsdw-review-hub' ) . '</label><br><input id="jsdwrh-google-place" name="google_place_id" value="' . esc_attr( (string) Settings::get( 'google_place_id', '' ) ) . '"></p>';
		echo '<p><label for="jsdwrh-google-url">' . esc_html__( 'Public Google profile URL', 'jsdw-review-hub' ) . '</label><br><input id="jsdwrh-google-url" name="google_profile_url" class="regular-text" value="' . esc_attr( (string) Settings::get( 'google_profile_url', '' ) ) . '"></p>';
		echo '<p class="jsdwrh-source-actions"><button class="button button-primary" name="jsdwrh_action" value="save_google_place" id="jsdwrh-save-google">' . esc_html__( 'Connect Google', 'jsdw-review-hub' ) . '</button> ';
		echo '<button class="button" name="jsdwrh_action" value="test_google" id="jsdwrh-test-google">' . esc_html__( 'Test Google Connection', 'jsdw-review-hub' ) . '</button> ';
		echo '<button class="button" name="jsdwrh_action" value="disconnect_google" id="jsdwrh-disconnect-google">' . esc_html__( 'Disconnect Google', 'jsdw-review-hub' ) . '</button></p>';
		echo '</form>';
		echo '<p><a href="https://developers.google.com/my-business/content/policies" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Google Business Profile policies', 'jsdw-review-hub' ) . '</a></p>';
		echo '</section>';
	}

	/**
	 * Duplicates.
	 */
	private static function screen_duplicates() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . Schema::table( 'duplicates' ) . " WHERE status = 'candidate' ORDER BY id DESC LIMIT 50", ARRAY_A );
		echo '<table class="widefat striped" id="jsdwrh-dupes"><thead><tr><th>ID</th><th>' . esc_html__( 'Reason', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Actions', 'jsdw-review-hub' ) . '</th></tr></thead><tbody>';
		foreach ( (array) $rows as $row ) {
			echo '<tr><td>' . esc_html( (string) $row['id'] ) . '</td><td>' . esc_html( $row['reason'] ) . '</td><td>';
			echo '<form method="post" style="display:inline">';
			wp_nonce_field( 'jsdwrh_admin' );
			echo '<input type="hidden" name="left_id" value="' . esc_attr( (string) $row['left_occurrence_id'] ) . '"><input type="hidden" name="right_id" value="' . esc_attr( (string) $row['right_occurrence_id'] ) . '">';
			echo '<button class="button" name="jsdwrh_action" value="dedupe_merge">' . esc_html__( 'Merge', 'jsdw-review-hub' ) . '</button> ';
			echo '<button class="button" name="jsdwrh_action" value="dedupe_distinct">' . esc_html__( 'Keep separate', 'jsdw-review-hub' ) . '</button></form></td></tr>';
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="3">' . esc_html__( 'No duplicate candidates.', 'jsdw-review-hub' ) . '</td></tr>';
		}
		echo '</tbody></table>';
		$merges = $wpdb->get_results( 'SELECT * FROM ' . Schema::table( 'decisions' ) . " WHERE decision_type = 'merge' AND reversed = 0 ORDER BY id DESC LIMIT 20", ARRAY_A );
		echo '<h2>' . esc_html__( 'Recent merges', 'jsdw-review-hub' ) . '</h2><ul>';
		foreach ( (array) $merges as $merge ) {
			echo '<li>' . esc_html( 'Decision ' . $merge['id'] ) . ' ';
			echo '<form method="post" style="display:inline">';
			wp_nonce_field( 'jsdwrh_admin' );
			echo '<input type="hidden" name="decision_id" value="' . esc_attr( (string) $merge['id'] ) . '">';
			echo '<button class="button" name="jsdwrh_action" value="dedupe_unmerge">' . esc_html__( 'Undo merge', 'jsdw-review-hub' ) . '</button></form></li>';
		}
		if ( ! $merges ) {
			echo '<li>' . esc_html__( 'No merges to undo.', 'jsdw-review-hub' ) . '</li>';
		}
		echo '</ul>';
	}

	/**
	 * Import / export.
	 */
	private static function screen_import() {
		echo '<h2>' . esc_html__( 'Authorized HTML archive', 'jsdw-review-hub' ) . '</h2>';
		echo '<form method="post" enctype="multipart/form-data" id="jsdwrh-html-form">';
		wp_nonce_field( 'jsdwrh_admin' );
		echo '<p><label for="jsdwrh-html-file">' . esc_html__( 'Authorized HTML snapshot', 'jsdw-review-hub' ) . '</label><br><input type="file" id="jsdwrh-html-file" name="html_file" accept=".html,.htm"></p>';
		echo '<p><label><input type="checkbox" name="dry_run" value="1" checked> ' . esc_html__( 'Dry run', 'jsdw-review-hub' ) . '</label></p>';
		echo '<button class="button button-primary" name="jsdwrh_action" value="html_preview" id="jsdwrh-html-analyze">' . esc_html__( 'Analyze snapshot', 'jsdw-review-hub' ) . '</button></form>';
		$preview = get_transient( 'jsdwrh_html_preview' );
		if ( is_array( $preview ) ) {
			echo '<h3>' . esc_html__( 'Preview totals', 'jsdw-review-hub' ) . '</h3><pre id="jsdwrh-html-preview">' . esc_html( wp_json_encode( $preview, JSON_PRETTY_PRINT ) ) . '</pre>';
		}
		CsvScreen::render();
		echo '<form method="post">';
		wp_nonce_field( 'jsdwrh_admin' );
		echo '<button class="button" name="jsdwrh_action" value="export_config" id="jsdwrh-export-config">' . esc_html__( 'Export configuration', 'jsdw-review-hub' ) . '</button></form>';
		$export = get_transient( 'jsdwrh_config_export' );
		if ( $export ) {
			echo '<pre id="jsdwrh-config-export">' . esc_html( wp_json_encode( $export, JSON_PRETTY_PRINT ) ) . '</pre>';
		}
	}

	/**
	 * Sync history.
	 */
	private static function screen_sync() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . Schema::table( 'sync_runs' ) . ' ORDER BY id DESC LIMIT 50', ARRAY_A );
		echo '<form method="post">';
		wp_nonce_field( 'jsdwrh_admin' );
		echo '<button class="button button-primary" name="jsdwrh_action" value="sync_now" id="jsdwrh-sync-now">' . esc_html__( 'Sync now', 'jsdw-review-hub' ) . '</button></form>';
		echo '<table class="widefat striped"><thead><tr><th>ID</th><th>Provider</th><th>Status</th><th>Processed</th><th>Errors</th></tr></thead><tbody>';
		foreach ( (array) $rows as $row ) {
			echo '<tr><td>' . esc_html( (string) $row['id'] ) . '</td><td>' . esc_html( $row['provider'] ) . '</td><td>' . esc_html( $row['status'] ) . '</td><td>' . esc_html( (string) $row['processed'] ) . '</td><td>' . esc_html( (string) $row['errors'] ) . '</td></tr>';
		}
		if ( ! $rows ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No sync runs yet.', 'jsdw-review-hub' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Schedule.
	 */
	private static function screen_schedule() {
		echo '<p>' . esc_html__( 'Default weekly run is Sunday 02:00 in the WordPress site timezone. WP-Cron depends on traffic and cannot guarantee an exact minute. WP Engine alternate cron can be configured by the host. Review Hub does not edit wp-config.php.', 'jsdw-review-hub' ) . '</p>';
		$next = Scheduler::next_runs();
		echo '<table class="widefat striped" id="jsdwrh-schedule"><thead><tr><th>' . esc_html__( 'Job', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Next UTC', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Next local', 'jsdw-review-hub' ) . '</th></tr></thead><tbody>';
		foreach ( $next as $hook => $utc ) {
			echo '<tr><td>' . esc_html( $hook ) . '</td><td>' . esc_html( $utc ? $utc : __( 'Not scheduled', 'jsdw-review-hub' ) ) . '</td><td>' . esc_html( Clock::display_local( $utc ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<form method="post">';
		wp_nonce_field( 'jsdwrh_admin' );
		echo '<button class="button" name="jsdwrh_action" value="sync_now">' . esc_html__( 'Sync now', 'jsdw-review-hub' ) . '</button> ';
		echo '<button class="button" name="jsdwrh_action" value="rebuild">' . esc_html__( 'Rebuild caches', 'jsdw-review-hub' ) . '</button></form>';
	}

	/**
	 * Display settings.
	 */
	private static function screen_display() {
		echo '<form method="post" id="jsdwrh-display-form">';
		wp_nonce_field( 'jsdwrh_admin' );
		echo '<p><label for="jsdwrh-testimonials-page">' . esc_html__( 'Testimonials page ID override', 'jsdw-review-hub' ) . '</label><br><input id="jsdwrh-testimonials-page" name="testimonials_page_id" type="number" value="' . esc_attr( (string) Settings::get( 'testimonials_page_id', 0 ) ) . '"></p>';
		echo '<p><label><input type="checkbox" name="schema_enabled" value="1" ' . checked( Settings::get( 'schema_enabled' ), 1, false ) . '> ' . esc_html__( 'Enable structured data for review pages and individual reviews', 'jsdw-review-hub' ) . '</label></p>';
		echo '<p><label><input type="checkbox" name="direct_form_enabled" value="1" ' . checked( Settings::get( 'direct_form_enabled' ), 1, false ) . '> ' . esc_html__( 'Enable direct review form', 'jsdw-review-hub' ) . '</label></p>';
		echo '<p><label><input type="checkbox" name="property_filter_enabled" value="1" ' . checked( Settings::get( 'property_filter_enabled' ), 1, false ) . '> ' . esc_html__( 'Show the property filter', 'jsdw-review-hub' ) . '</label></p>';
		echo '<p><label><input type="checkbox" name="property_pills_enabled" value="1" ' . checked( Settings::get( 'property_pills_enabled' ), 1, false ) . '> ' . esc_html__( 'Use property pills instead of the property dropdown', 'jsdw-review-hub' ) . '</label></p>';
		echo '<p><label for="jsdwrh-default-sort">' . esc_html__( 'Default review sort', 'jsdw-review-hub' ) . '</label><br><select id="jsdwrh-default-sort" name="default_sort">';
		$sort_labels = array(
			'direct'  => __( 'Direct first, then newest', 'jsdw-review-hub' ),
			'newest'  => __( 'Newest first', 'jsdw-review-hub' ),
			'oldest'  => __( 'Oldest first', 'jsdw-review-hub' ),
			'highest' => __( 'Highest rated', 'jsdw-review-hub' ),
			'lowest'  => __( 'Lowest rated', 'jsdw-review-hub' ),
		);
		$current_sort = \JSDW\ReviewHub\Frontend\Display::default_sort();
		foreach ( $sort_labels as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( $current_sort, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
		echo '<h2>' . esc_html__( 'Review colors', 'jsdw-review-hub' ) . '</h2>';
		echo '<div class="jsdwrh-color-grid">';
		foreach ( \JSDW\ReviewHub\Frontend\Display::color_fields() as $key => $field ) {
			echo '<p><label for="jsdwrh-' . esc_attr( $key ) . '">' . esc_html( $field['label'] ) . '</label><br>';
			echo '<input id="jsdwrh-' . esc_attr( $key ) . '" type="color" name="' . esc_attr( $key ) . '" value="' . esc_attr( \JSDW\ReviewHub\Frontend\Display::color( $key ) ) . '"></p>';
		}
		echo '</div>';
		echo '<button class="button button-primary" name="jsdwrh_action" value="save_display">' . esc_html__( 'Save display settings', 'jsdw-review-hub' ) . '</button></form>';
	}

	/**
	 * Shortcodes.
	 */
	private static function screen_shortcodes() {
		$codes = array(
			'[jsdw_reviews property="current" layout="property" limit="10" stars="5"]',
			'[jsdw_reviews property="property-slug" layout="property"]',
			'[jsdw_reviews layout="carousel" scope="portfolio" limit="10" autoplay="false"]',
			'[jsdw_reviews_directory property_filter="dropdown" show_counts="true" filters="property,unit,source,occasion,rating" per_page="6"]',
			'[jsdw_reviews layout="grid" scope="portfolio" category="weddings" limit="6"]',
			'[jsdw_rating property="current" show_count="true"]',
			'[jsdw_review_form property="current"]',
		);
		echo '<p>' . esc_html__( 'Place these in an Elementor Shortcode widget. Review Hub does not replace live page content.', 'jsdw-review-hub' ) . '</p>';
		foreach ( $codes as $i => $code ) {
			echo '<p><code id="jsdwrh-code-' . esc_attr( (string) $i ) . '">' . esc_html( $code ) . '</code> <button type="button" class="button jsdwrh-copy" data-copy="jsdwrh-code-' . esc_attr( (string) $i ) . '">' . esc_html__( 'Copy shortcode', 'jsdw-review-hub' ) . '</button></p>';
		}
	}

	/**
	 * Frontend placement.
	 */
	private static function screen_placement() {
		echo '<p>' . esc_html__( 'Automated Elementor placement is not performed. Use the shortcode guide and place widgets manually after preview.', 'jsdw-review-hub' ) . '</p>';
		echo '<ul>';
		echo '<li>' . esc_html__( 'Homepage: [jsdw_reviews layout="carousel" scope="portfolio" limit="10" autoplay="false"]', 'jsdw-review-hub' ) . '</li>';
		echo '<li>' . esc_html__( 'Property Reviews tab: [jsdw_reviews property="current" layout="property" limit="10" stars="5"]', 'jsdw-review-hub' ) . '</li>';
		echo '<li>' . esc_html__( 'Testimonials page: [jsdw_reviews_directory]', 'jsdw-review-hub' ) . '</li>';
		echo '</ul>';
		$front = home_url( '/' );
		echo '<p><a class="button" href="' . esc_url( $front ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open frontend', 'jsdw-review-hub' ) . '</a></p>';
		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			echo '<p>' . esc_html__( 'Elementor is active. Open the editor for the target page and add a Shortcode widget.', 'jsdw-review-hub' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'Elementor is not active on this site.', 'jsdw-review-hub' ) . '</p>';
		}
	}

	/**
	 * Diagnostics.
	 */
	private static function screen_diagnostics() {
		echo '<form method="post">';
		wp_nonce_field( 'jsdwrh_admin' );
		echo '<button class="button button-primary" name="jsdwrh_action" value="run_diagnostics" id="jsdwrh-run-diagnostics">' . esc_html__( 'Run Complete System Diagnostics', 'jsdw-review-hub' ) . '</button></form>';
		$rows = get_option( 'jsdwrh_diagnostics', array() );
		if ( $rows ) {
			echo '<table class="widefat striped" id="jsdwrh-diagnostics-table"><thead><tr><th>' . esc_html__( 'Check', 'jsdw-review-hub' ) . '</th><th>' . esc_html__( 'Result', 'jsdw-review-hub' ) . '</th></tr></thead><tbody>';
			foreach ( $rows as $row ) {
				echo '<tr><td>' . esc_html( $row['check'] ) . '</td><td>' . esc_html( $row['result'] ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
	}

	/**
	 * Settings.
	 */
	private static function screen_settings() {
		echo '<form method="post">';
		wp_nonce_field( 'jsdwrh_admin' );
		echo '<p><label for="jsdwrh-cpt">' . esc_html__( 'Property post type', 'jsdw-review-hub' ) . '</label><br><input id="jsdwrh-cpt" name="property_post_type" value="' . esc_attr( Settings::get( 'property_post_type' ) ) . '"></p>';
		echo '<p><label for="jsdwrh-meta">' . esc_html__( 'OwnerRez ID meta key', 'jsdw-review-hub' ) . '</label><br><input id="jsdwrh-meta" name="ownerrez_meta_key" value="' . esc_attr( Settings::get( 'ownerrez_meta_key' ) ) . '"></p>';
		echo '<p><label><input type="checkbox" name="notifications_enabled" value="1"> ' . esc_html__( 'Enable optional notifications', 'jsdw-review-hub' ) . '</label></p>';
		echo '<p><label><input type="checkbox" name="uninstall_delete_data" value="1"> ' . esc_html__( 'Delete plugin data on uninstall', 'jsdw-review-hub' ) . '</label></p>';
		echo '<button class="button button-primary" name="jsdwrh_action" value="save_settings">' . esc_html__( 'Save settings', 'jsdw-review-hub' ) . '</button></form>';
	}

	/**
	 * Moderate a review.
	 */
	private static function moderate() {
		global $wpdb;
		$id  = absint( $_POST['review_id'] ?? 0 );
		$mod = sanitize_key( $_POST['moderation'] ?? '' );
		if ( ! $id || ! in_array( $mod, array( 'approved', 'rejected' ), true ) ) {
			return;
		}
		$wpdb->update(
			Schema::table( 'reviews' ),
			array(
				'moderation' => $mod,
				'published'  => 'approved' === $mod ? 1 : 0,
				'eligible'   => 'approved' === $mod ? 1 : 0,
			),
			array( 'id' => $id )
		);
		Builder::rebuild_all();
		Audit::log( 'moderate', 'review', $id, array( 'moderation' => $mod ) );
		self::notice( __( 'Review updated.', 'jsdw-review-hub' ) );
	}

	/**
	 * Parse uploaded HTML archive snapshot.
	 */
	private static function html_preview() {
		$file_key = ! empty( $_FILES['html_file']['tmp_name'] ) ? 'html_file' : 'oalr_file';
		if ( empty( $_FILES[ $file_key ]['tmp_name'] ) ) {
			self::notice( __( 'Choose an HTML snapshot first.', 'jsdw-review-hub' ), 'error' );
			return;
		}
		$html   = file_get_contents( $_FILES[ $file_key ]['tmp_name'] );
		$parsed = OalrParser::parse( $html );
		$preview = array(
			'total'     => $parsed['total'],
			'counts'    => $parsed['counts'],
			'rejected'  => count( $parsed['rejected'] ),
			'dry_run'   => ! empty( $_POST['dry_run'] ),
		);
		set_transient( 'jsdwrh_html_preview', $preview, HOUR_IN_SECONDS );
		$batch = BatchRunner::create( 'html_archive', array( 'records' => $parsed['records'] ), ! empty( $_POST['dry_run'] ) );
		if ( empty( $_POST['dry_run'] ) ) {
			BatchRunner::run( $batch );
		}
		self::notice( __( 'Snapshot analyzed. Historical audit numbers are observations, not live totals. Nothing is published automatically.', 'jsdw-review-hub' ) );
	}

	/**
	 * Preview CSV.
	 */
	private static function csv_preview() {
		if ( empty( $_FILES['csv_file']['tmp_name'] ) ) {
			self::notice( __( 'Choose a CSV file first.', 'jsdw-review-hub' ), 'error' );
			return;
		}
		$parsed = CsvParser::parse( file_get_contents( $_FILES['csv_file']['tmp_name'] ) );
		set_transient( 'jsdwrh_html_preview', array( 'csv_rows' => count( $parsed['rows'] ), 'errors' => $parsed['errors'] ), HOUR_IN_SECONDS );
		self::notice( sprintf( __( 'CSV preview found %d rows.', 'jsdw-review-hub' ), count( $parsed['rows'] ) ) );
	}

	/**
	 * Store a notice.
	 *
	 * @param string $message Message.
	 * @param string $type    Type.
	 */
	private static function notice( $message, $type = 'success' ) {
		set_transient( 'jsdwrh_admin_notice', array( 'message' => $message, 'type' => $type ), 60 );
	}

	/**
	 * Store a notice from another admin screen.
	 *
	 * @param string $message Message.
	 * @param string $type    Type.
	 */
	public static function notice_public( $message, $type = 'success' ) {
		self::notice( $message, $type );
	}

	/**
	 * Print notices.
	 */
	private static function notices() {
		$n = get_transient( 'jsdwrh_admin_notice' );
		if ( ! $n ) {
			return;
		}
		delete_transient( 'jsdwrh_admin_notice' );
		$class = 'error' === $n['type'] ? 'notice-error' : 'notice-success';
		echo '<div class="notice ' . esc_attr( $class ) . '" id="jsdwrh-admin-notice"><p>' . esc_html( $n['message'] ) . '</p></div>';
	}
}
