<?php
/**
 * Resumable setup wizard and read-only site analysis.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Setup;

use JSDW\ReviewHub\Mapping\Wizard as MappingWizard;
use JSDW\ReviewHub\Persistence\Repository;
use JSDW\ReviewHub\Providers\Registry;
use JSDW\ReviewHub\Queue\Scheduler;
use JSDW\ReviewHub\Schema;
use JSDW\ReviewHub\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Setup wizard.
 */
class Wizard {

	/**
	 * Steps.
	 *
	 * @return array
	 */
	public static function steps() {
		return array(
			1 => __( 'Website Detection', 'jsdw-review-hub' ),
			2 => __( 'Configuration Profile', 'jsdw-review-hub' ),
			3 => __( 'Property Discovery', 'jsdw-review-hub' ),
			4 => __( 'Provider Connections', 'jsdw-review-hub' ),
			5 => __( 'Historical Review Import', 'jsdw-review-hub' ),
			6 => __( 'Duplicate Prevention', 'jsdw-review-hub' ),
			7 => __( 'Synchronization', 'jsdw-review-hub' ),
			8 => __( 'Frontend Configuration', 'jsdw-review-hub' ),
			9 => __( 'Final Verification', 'jsdw-review-hub' ),
		);
	}

	/**
	 * Current wizard state.
	 *
	 * @return array
	 */
	public static function state() {
		$state = get_option( 'jsdwrh_wizard', array() );
		if ( ! is_array( $state ) ) {
			$state = array();
		}
		return array_merge(
			array(
				'step'    => 1,
				'profile' => 'generic',
				'skipped' => array(),
				'saved'   => array(),
			),
			$state
		);
	}

	/**
	 * Save progress from POST.
	 */
	public static function save_from_post() {
		$state = self::state();
		$step  = isset( $_POST['wizard_step'] ) ? max( 1, min( 9, absint( $_POST['wizard_step'] ) ) ) : 1;
		$dir   = isset( $_POST['wizard_dir'] ) ? sanitize_key( wp_unslash( $_POST['wizard_dir'] ) ) : 'save';
		if ( isset( $_POST['profile'] ) ) {
			$state['profile'] = sanitize_key( wp_unslash( $_POST['profile'] ) );
			Settings::update( array( 'profile' => $state['profile'] ) );
			if ( ! in_array( $state['profile'], array( 'generic', 'custom' ), true ) ) {
				$state['profile'] = 'generic';
			}
		}
		if ( 'skip' === $dir ) {
			$state['skipped'][] = $step;
		}
		if ( 'prev' === $dir ) {
			$state['step'] = max( 1, $step - 1 );
		} elseif ( 'next' === $dir || 'skip' === $dir ) {
			$state['step'] = min( 9, $step + 1 );
		} else {
			$state['step'] = $step;
		}
		$state['saved'][ $step ] = time();
		update_option( 'jsdwrh_wizard', $state, false );
	}

	/**
	 * Render wizard.
	 */
	public static function render() {
		$state = self::state();
		$step  = (int) $state['step'];
		$steps = self::steps();
		echo '<ol class="jsdwrh-wizard-steps" id="jsdwrh-wizard-steps">';
		foreach ( $steps as $num => $label ) {
			echo '<li' . ( $num === $step ? ' aria-current="step"' : '' ) . '>' . esc_html( $num . '. ' . $label ) . '</li>';
		}
		echo '</ol>';
		echo '<form method="post" id="jsdwrh-wizard-form">';
		wp_nonce_field( 'jsdwrh_admin' );
		echo '<input type="hidden" name="jsdwrh_action" value="save_wizard">';
		echo '<input type="hidden" name="wizard_step" value="' . esc_attr( (string) $step ) . '">';
		echo '<h2>' . esc_html( $steps[ $step ] ) . '</h2>';
		self::render_step( $step, $state );
		echo '<p class="jsdwrh-wizard-nav">';
		echo '<button class="button" name="wizard_dir" value="prev" id="jsdwrh-wizard-prev">' . esc_html__( 'Previous', 'jsdw-review-hub' ) . '</button> ';
		echo '<button class="button" name="wizard_dir" value="save" id="jsdwrh-wizard-save">' . esc_html__( 'Save Progress', 'jsdw-review-hub' ) . '</button> ';
		echo '<button class="button button-primary" name="wizard_dir" value="next" id="jsdwrh-wizard-continue">' . esc_html__( 'Continue', 'jsdw-review-hub' ) . '</button> ';
		echo '<button class="button" name="wizard_dir" value="skip" id="jsdwrh-wizard-skip">' . esc_html__( 'Skip Optional Step', 'jsdw-review-hub' ) . '</button>';
		echo '</p></form>';
		echo '<form method="post" style="margin-top:12px">';
		wp_nonce_field( 'jsdwrh_admin' );
		echo '<button class="button" name="jsdwrh_action" value="analyze_site" id="jsdwrh-analyze-site">' . esc_html__( 'Analyze Website and Recommend Configuration', 'jsdw-review-hub' ) . '</button></form>';
	}

	/**
	 * Step body.
	 *
	 * @param int   $step  Step.
	 * @param array $state State.
	 */
	private static function render_step( $step, array $state ) {
		switch ( $step ) {
			case 1:
				$analysis = self::analyze();
				echo '<p>' . esc_html__( 'Detection is read-only. No pages, Elementor data, or third-party settings are changed.', 'jsdw-review-hub' ) . '</p><ul>';
				foreach ( $analysis['checks'] as $check ) {
					echo '<li>' . esc_html( $check ) . '</li>';
				}
				echo '</ul>';
				break;
			case 2:
				echo '<p><label><input type="radio" name="profile" value="generic" ' . checked( $state['profile'], 'generic', false ) . '> ' . esc_html__( 'Generic property site', 'jsdw-review-hub' ) . '</label></p>';
				echo '<p><label><input type="radio" name="profile" value="custom" ' . checked( $state['profile'], 'custom', false ) . '> ' . esc_html__( 'Custom', 'jsdw-review-hub' ) . '</label></p>';
				echo '<p>' . esc_html__( 'Review Hub discovers properties and the testimonials page from this site. No client property list is loaded by default.', 'jsdw-review-hub' ) . '</p>';
				break;
			case 3:
				$d = MappingWizard::discover_properties();
				echo '<p>' . esc_html__( 'Suggestions are not bindings. Confirm mappings on the Properties screen.', 'jsdw-review-hub' ) . '</p><ul>';
				foreach ( $d['suggestions'] as $s ) {
					echo '<li>' . esc_html( $s['estate']['display_name'] . ': ' . $s['note'] ) . '</li>';
				}
				echo '</ul>';
				break;
			case 4:
				foreach ( array( 'ownerrez', 'guesty', 'google', 'direct' ) as $slug ) {
					$st = Registry::status_for( $slug );
					echo '<p><strong>' . esc_html( $slug ) . ':</strong> ' . esc_html( $st['label'] . '. ' . $st['message'] ) . '</p>';
				}
				echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=jsdwrh-sources' ) ) . '">' . esc_html__( 'Open Sources', 'jsdw-review-hub' ) . '</a></p>';
				break;
			case 5:
				echo '<p>' . esc_html__( 'Upload an authorized HTML, CSV, or JSON snapshot on Import / Export. Dry run first. Do not auto-publish.', 'jsdw-review-hub' ) . '</p>';
				break;
			case 6:
				echo '<p>' . esc_html__( 'Duplicate prevention uses occurrence IDs, fingerprints, and a human review queue. Unrelated short reviews stay separate.', 'jsdw-review-hub' ) . '</p>';
				break;
			case 7:
				echo '<p>' . esc_html( Scheduler::ready() ? __( 'Action Scheduler is available.', 'jsdw-review-hub' ) : __( 'Action Scheduler is not ready yet.', 'jsdw-review-hub' ) ) . '</p>';
				echo '<p>' . esc_html__( 'Weekly sync defaults to Sunday 02:00 site time after mappings and credentials are confirmed.', 'jsdw-review-hub' ) . '</p>';
				break;
			case 8:
				echo '<p>' . esc_html__( 'Copy shortcodes from the Shortcodes screen into Elementor. Review Hub will not overwrite existing widgets.', 'jsdw-review-hub' ) . '</p>';
				break;
			case 9:
				$status = self::completion();
				echo '<p>' . esc_html( sprintf( __( 'Setup completion: %d percent. Completion requires real validation, not button clicks.', 'jsdw-review-hub' ), $status['percent'] ) ) . '</p><ul>';
				foreach ( $status['items'] as $item ) {
					echo '<li>' . esc_html( $item ) . '</li>';
				}
				echo '</ul>';
				break;
		}
	}

	/**
	 * Read-only analysis.
	 *
	 * @return array
	 */
	public static function analyze() {
		$checks = array();
		$checks[] = 'WordPress ' . get_bloginfo( 'version' );
		$checks[] = defined( 'ELEMENTOR_VERSION' ) ? 'Elementor detected' : 'Elementor not detected';
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$checks[] = is_plugin_active( 'ownerrez/ownerrez.php' ) || get_option( 'ownerrez_username' ) ? 'OwnerRez plugin signals detected' : 'Official OwnerRez plugin not detected';
		$detected_type = \JSDW\ReviewHub\Frontend\Discovery::property_post_type();
		$checks[]      = $detected_type ? 'Property post type detected: ' . $detected_type : 'No property post type was detected on this site';
		$testimonials  = \JSDW\ReviewHub\Frontend\Discovery::testimonials_page_id();
		$checks[]      = $testimonials ? 'Testimonials page detected: ' . get_the_title( $testimonials ) : 'No testimonials page was detected on this site';
		$checks[]      = is_plugin_active( 'guesty/guesty.php' ) ? 'A Guesty plugin signal was detected' : 'No Guesty plugin signal was detected';
		return array( 'checks' => $checks );
	}

	/**
	 * Completion based on real state.
	 *
	 * @return array
	 */
	public static function completion() {
		$items = array();
		$done  = 0;
		$total = 5;
		$estates = Repository::estates( true );
		if ( $estates ) {
			++$done;
			$items[] = 'Properties loaded: ' . count( $estates );
		} else {
			$items[] = 'Required: discover or create property mappings';
		}
		$confirmed = 0;
		foreach ( $estates as $estate ) {
			if ( in_array( $estate['mapping_status'], array( 'confirmed', 'active' ), true ) ) {
				++$confirmed;
			}
		}
		if ( $confirmed ) {
			++$done;
			$items[] = 'Confirmed mappings: ' . $confirmed;
		} else {
			$items[] = 'Required: confirm at least one mapping';
		}
		$or = Registry::status_for( 'ownerrez' );
		$gy = Registry::status_for( 'guesty' );
		if ( 'needs_credentials' !== $or['state'] || 'needs_credentials' !== $gy['state'] ) {
			++$done;
			$items[] = 'A channel manager credential is present';
		} else {
			$items[] = 'Awaiting credentials: OwnerRez or Guesty';
		}
		$summary = \JSDW\ReviewHub\Persistence\Repository::summary( 'portfolio', 0 );
		if ( $summary && (int) $summary['eligible_count'] > 0 ) {
			++$done;
			$items[] = 'Published reviews present';
		} else {
			$items[] = 'Optional until import: published reviews';
		}
		if ( Scheduler::ready() ) {
			++$done;
			$items[] = 'Scheduler ready';
		} else {
			$items[] = 'Scheduler not ready';
		}
		return array(
			'percent' => (int) round( 100 * $done / $total ),
			'items'   => $items,
		);
	}

	/**
	 * Diagnostics rows.
	 *
	 * @return array
	 */
	public static function diagnostics() {
		global $wpdb;
		$rows   = array();
		$rows[] = array( 'check' => 'PHP', 'result' => PHP_VERSION );
		$rows[] = array( 'check' => 'DB version', 'result' => (string) get_option( 'jsdwrh_db_version' ) );
		$table  = Schema::table( 'reviews' );
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		$rows[] = array( 'check' => 'Reviews table', 'result' => $exists ? 'present' : 'missing' );
		$rows[] = array( 'check' => 'Action Scheduler', 'result' => Scheduler::ready() ? 'ready' : 'unavailable' );
		$rows[] = array( 'check' => 'OwnerRez', 'result' => Registry::status_for( 'ownerrez' )['label'] );
		$rows[] = array( 'check' => 'Guesty', 'result' => Registry::status_for( 'guesty' )['label'] );
		$rows[] = array( 'check' => 'Google', 'result' => Registry::status_for( 'google' )['label'] );
		$rows[] = array( 'check' => 'Property post type', 'result' => \JSDW\ReviewHub\Frontend\Discovery::property_post_type() ? \JSDW\ReviewHub\Frontend\Discovery::property_post_type() : 'not detected' );
		$rows[] = array( 'check' => 'Clone sync block', 'result' => Settings::get( 'clone_block_sync' ) ? 'blocked' : 'off' );
		return $rows;
	}
}
