<?php
/**
 * Rating math. Averages use sums, never averages of averages.
 *
 * @package JSDW_ReviewHub
 */

namespace JSDW\ReviewHub;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Score helpers.
 */
class Score {

	/**
	 * Convert a score to a 5-point scale only with an approved rule.
	 *
	 * @param float|null $rating Rating.
	 * @param float      $scale  Scale.
	 * @return float|null
	 */
	public static function to_five( $rating, $scale = 5.0 ) {
		if ( null === $rating || '' === $rating ) {
			return null;
		}
		$rating = (float) $rating;
		$scale  = (float) $scale;
		if ( $scale <= 0 ) {
			return null;
		}
		if ( abs( $scale - 5.0 ) < 0.001 ) {
			return round( $rating, 2 );
		}
		if ( abs( $scale - 10.0 ) < 0.001 ) {
			return round( $rating / 2, 2 );
		}
		return null;
	}

	/**
	 * True when the score is a genuine maximum on its original scale.
	 *
	 * @param float|null $rating Rating.
	 * @param float      $scale  Scale.
	 * @return bool
	 */
	public static function is_maximum( $rating, $scale = 5.0 ) {
		if ( null === $rating || '' === $rating ) {
			return false;
		}
		return abs( (float) $rating - (float) $scale ) < 0.001;
	}

	/**
	 * Average from sum and count.
	 *
	 * @param float $sum   Sum of normalized scores.
	 * @param int   $count Scored count.
	 * @return float|null
	 */
	public static function average( $sum, $count ) {
		$count = (int) $count;
		if ( $count < 1 ) {
			return null;
		}
		return round( ( (float) $sum ) / $count, 2 );
	}

	/**
	 * Format an average for display.
	 *
	 * @param float|null $average Average.
	 * @return string
	 */
	public static function format( $average ) {
		if ( null === $average ) {
			return '';
		}
		return number_format( (float) $average, 2, '.', '' );
	}
}
