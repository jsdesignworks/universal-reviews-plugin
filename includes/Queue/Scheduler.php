<?php
/**
 * Action Scheduler integration with a plugin-specific group.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub\Queue;

use JSDW\ReviewHub\Clock;
use JSDW\ReviewHub\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Job scheduler.
 */
class Scheduler {

	const GROUP = 'jsdw-review-hub';

	/**
	 * Hook registrations.
	 */
	public static function hooks() {
		add_action( 'jsdwrh_sync_ownerrez', array( Jobs::class, 'sync_ownerrez' ), 10, 1 );
		add_action( 'jsdwrh_sync_guesty', array( Jobs::class, 'sync_guesty' ), 10, 1 );
		add_action( 'jsdwrh_sync_google', array( Jobs::class, 'sync_google' ), 10, 1 );
		add_action( 'jsdwrh_sync_other', array( Jobs::class, 'sync_other' ), 10, 1 );
		add_action( 'jsdwrh_dedupe', array( Jobs::class, 'dedupe' ) );
		add_action( 'jsdwrh_rebuild_summaries', array( Jobs::class, 'rebuild_summaries' ) );
		add_action( 'jsdwrh_health', array( Jobs::class, 'health' ) );
		add_action( 'jsdwrh_reconcile', array( Jobs::class, 'reconcile' ) );
		add_action( 'jsdwrh_import_batch', array( Jobs::class, 'import_batch' ), 10, 1 );
		add_action( 'jsdwrh_csv_import', array( Jobs::class, 'csv_import' ), 10, 1 );
	}

	/**
	 * Whether Action Scheduler is ready.
	 *
	 * @return bool
	 */
	public static function ready() {
		return function_exists( 'as_schedule_recurring_action' ) && function_exists( 'as_enqueue_async_action' );
	}

	/**
	 * Schedule recurring jobs once.
	 */
	public static function schedule_defaults() {
		if ( ! self::ready() ) {
			return;
		}
		$weekday = (int) Settings::get( 'sync_weekday', 0 );
		$hour    = (int) Settings::get( 'sync_hour', 2 );
		$minute  = (int) Settings::get( 'sync_minute', 0 );

		self::ensure_recurring( 'jsdwrh_sync_ownerrez', Clock::next_weekly_utc( $weekday, $hour, $minute ), WEEK_IN_SECONDS );
		self::ensure_recurring( 'jsdwrh_sync_guesty', Clock::next_weekly_utc( $weekday, $hour, $minute + 5 ), WEEK_IN_SECONDS );
		self::ensure_recurring( 'jsdwrh_sync_google', Clock::next_weekly_utc( $weekday, $hour, $minute + (int) Settings::get( 'google_minute_offset', 15 ) ), WEEK_IN_SECONDS );
		self::ensure_recurring( 'jsdwrh_sync_other', Clock::next_weekly_utc( $weekday, $hour, $minute + (int) Settings::get( 'other_minute_offset', 30 ) ), WEEK_IN_SECONDS );
		self::ensure_recurring( 'jsdwrh_health', time() + HOUR_IN_SECONDS, DAY_IN_SECONDS );
		self::ensure_recurring( 'jsdwrh_reconcile', time() + DAY_IN_SECONDS, MONTH_IN_SECONDS );
	}

	/**
	 * Schedule a recurring action if missing.
	 *
	 * @param string $hook     Hook.
	 * @param int    $start    Start timestamp.
	 * @param int    $interval Interval.
	 */
	public static function ensure_recurring( $hook, $start, $interval ) {
		if ( ! self::ready() ) {
			return;
		}
		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( $hook, array(), self::GROUP ) ) {
			return;
		}
		as_schedule_recurring_action( $start, $interval, $hook, array(), self::GROUP, true );
	}

	/**
	 * Enqueue a unique async action.
	 *
	 * @param string $hook Hook.
	 * @param array  $args Args. No secrets.
	 * @return int
	 */
	public static function enqueue( $hook, array $args = array(), $unique = true ) {
		if ( ! self::ready() ) {
			Jobs::dispatch_fallback( $hook, $args );
			return 0;
		}
		return (int) as_enqueue_async_action( $hook, $args, self::GROUP, (bool) $unique );
	}

	/**
	 * Cancel only this plugin's pending actions.
	 */
	public static function cancel_pending() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), self::GROUP );
		}
	}

	/**
	 * Next scheduled timestamps for admin display.
	 *
	 * @return array
	 */
	public static function next_runs() {
		$out = array();
		if ( ! function_exists( 'as_next_scheduled_action' ) ) {
			return $out;
		}
		foreach ( array( 'jsdwrh_sync_ownerrez', 'jsdwrh_sync_guesty', 'jsdwrh_sync_google', 'jsdwrh_sync_other', 'jsdwrh_health', 'jsdwrh_reconcile' ) as $hook ) {
			$next = as_next_scheduled_action( $hook, array(), self::GROUP );
			$out[ $hook ] = $next ? gmdate( 'Y-m-d H:i:s', (int) $next ) : '';
		}
		return $out;
	}
}
