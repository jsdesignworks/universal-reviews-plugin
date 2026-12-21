<?php
/**
 * Time helpers using WordPress site timezone.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Clock utilities.
 */
class Clock {

	/**
	 * Current UTC datetime string.
	 *
	 * @return string
	 */
	public static function utc_now() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * Current site-local datetime string.
	 *
	 * @return string
	 */
	public static function local_now() {
		return wp_date( 'Y-m-d H:i:s' );
	}

	/**
	 * Next weekly run timestamp in UTC, handling DST gaps and overlaps.
	 *
	 * @param int $weekday 0 Sunday.
	 * @param int $hour    Hour.
	 * @param int $minute  Minute.
	 * @return int Unix timestamp UTC.
	 */
	public static function next_weekly_utc( $weekday, $hour, $minute ) {
		$tz  = wp_timezone();
		$now = new \DateTimeImmutable( 'now', $tz );
		$day = (int) $now->format( 'w' );
		$delta = ( (int) $weekday - $day + 7 ) % 7;

		$candidate = $now->setTime( (int) $hour, (int) $minute, 0 )->modify( '+' . $delta . ' days' );
		if ( $candidate <= $now ) {
			$candidate = $candidate->modify( '+7 days' );
		}

		// If the local time does not exist (DST spring forward), DateTime rolls forward.
		$resolved = new \DateTimeImmutable( $candidate->format( 'Y-m-d H:i:s' ), $tz );
		return $resolved->getTimestamp();
	}

	/**
	 * Format a UTC datetime for admin display.
	 *
	 * @param string|null $utc UTC datetime.
	 * @return string
	 */
	public static function display_local( $utc ) {
		if ( ! $utc ) {
			return __( 'Never', 'jsdw-review-hub' );
		}
		try {
			$dt = new \DateTimeImmutable( $utc, new \DateTimeZone( 'UTC' ) );
			return wp_date( 'Y-m-d H:i:s T', $dt->getTimestamp() );
		} catch ( \Exception $e ) {
			return (string) $utc;
		}
	}
}
