<?php
/**
 * Hospitality testimonials directory.
 *
 * @package JSDW_ReviewHub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$action = \JSDW\ReviewHub\Frontend\Resolver::testimonials_url();
if ( ! $action ) {
	$action = get_permalink();
}
if ( ! $action ) {
	$action = home_url( '/' );
}
$sort            = isset( $sort ) ? $sort : \JSDW\ReviewHub\Frontend\Display::default_sort();
$filter_enabled  = ! empty( $filter_enabled );
$link_properties = ! empty( $link_properties );
$per_page        = isset( $per_page ) ? (int) $per_page : 6;
$show_intro      = ! isset( $show_intro ) || ! empty( $show_intro );
$shown           = count( $cards );
$total           = (int) $result['total'];
$average         = isset( $summary['average'] ) ? $summary['average'] : null;
$summary_count   = isset( $summary['eligible_count'] ) ? (int) $summary['eligible_count'] : $all_count;
$source_now      = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
if ( \JSDW\ReviewHub\Frontend\Display::hide_unknown_source() && 'unknown' === $source_now ) {
	$source_now = '';
}
$source_estate   = $selected ? (int) $selected['id'] : 0;
$source_keys     = \JSDW\ReviewHub\Frontend\Display::public_sources( $source_estate );
$filters_active  = $selected || ! empty( $_GET['q'] ) || ! empty( $_GET['rating'] ) || '' !== $source_now || ( isset( $_GET['sort'] ) && \JSDW\ReviewHub\Frontend\Display::normalize_sort( wp_unslash( $_GET['sort'] ) ) !== \JSDW\ReviewHub\Frontend\Display::default_sort() ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
?>
<section class="jsdwrh-root jsdwrh-directory jsdwrh-hospitality" id="<?php echo esc_attr( $uid ); ?>" data-jsdwrh-directory data-presentation="hospitality" data-limit="<?php echo esc_attr( (string) $per_page ); ?>" data-next="<?php echo esc_attr( $result['next'] ); ?>" data-total="<?php echo esc_attr( (string) $total ); ?>" data-property="<?php echo $selected ? esc_attr( $selected['public_slug'] ) : ''; ?>" data-link-properties="<?php echo $link_properties ? '1' : '0'; ?>" data-default-sort="<?php echo esc_attr( \JSDW\ReviewHub\Frontend\Display::default_sort() ); ?>">
	<?php if ( $show_intro ) : ?>
	<div class="jsdwrh-stay-intro">
		<div class="jsdwrh-stay-intro-copy">
			<p class="jsdwrh-label"><?php echo esc_html__( 'Guest reviews', 'jsdw-review-hub' ); ?></p>
			<h2 class="jsdwrh-heading"><?php echo esc_html__( 'What guests are saying', 'jsdw-review-hub' ); ?></h2>
			<p><?php echo esc_html__( 'Read recent stays, then filter by home, rating, or a few words from the review.', 'jsdw-review-hub' ); ?></p>
		</div>
		<?php if ( $summary_count && null !== $average ) : ?>
		<div class="jsdwrh-stay-score">
			<p class="jsdwrh-stay-score-value"><b><?php echo esc_html( \JSDW\ReviewHub\Score::format( $average ) ); ?></b> <span>/ 5</span></p>
			<?php echo \JSDW\ReviewHub\Frontend\Renderer::stars( $average ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<p class="jsdwrh-stay-score-count"><?php echo esc_html( sprintf( /* translators: %s review count */ __( 'Based on %s guest reviews', 'jsdw-review-hub' ), \JSDW\ReviewHub\Frontend\Display::format_count( $summary_count ) ) ); ?></p>
		</div>
		<?php endif; ?>
	</div>
	<?php endif; ?>

	<?php if ( ! empty( $featured_review ) ) : ?>
		<section class="jsdwrh-featured-review" aria-labelledby="<?php echo esc_attr( $uid ); ?>-featured">
			<h2 id="<?php echo esc_attr( $uid ); ?>-featured"><?php echo esc_html__( 'Selected review', 'jsdw-review-hub' ); ?></h2>
			<?php
			$card      = $featured_review;
			$home      = false;
			$show_full = true;
			$context   = 'directory';
			include JSDWRH_PATH . 'templates/card.php';
			?>
		</section>
	<?php endif; ?>

	<form class="jsdwrh-directory-form jsdwrh-stay-toolbar" method="get" action="<?php echo esc_url( $action ); ?>">
		<div class="jsdwrh-stay-toolbar-row">
			<label class="jsdwrh-field jsdwrh-field-search" for="<?php echo esc_attr( $uid ); ?>-q">
				<span class="screen-reader-text"><?php echo esc_html__( 'Search reviews', 'jsdw-review-hub' ); ?></span>
				<input type="search" id="<?php echo esc_attr( $uid ); ?>-q" name="q" value="<?php echo isset( $_GET['q'] ) ? esc_attr( sanitize_text_field( wp_unslash( $_GET['q'] ) ) ) : ''; ?>" placeholder="<?php echo esc_attr__( 'Search reviews', 'jsdw-review-hub' ); ?>" autocomplete="off">
			</label>
			<button type="button" class="jsdwrh-stay-filters-toggle" data-jsdwrh-filters-toggle aria-expanded="false" aria-controls="<?php echo esc_attr( $uid ); ?>-filters"><?php echo esc_html__( 'Filters', 'jsdw-review-hub' ); ?></button>
			<label class="jsdwrh-field jsdwrh-stay-sort-compact" for="<?php echo esc_attr( $uid ); ?>-sort-mobile">
				<span class="screen-reader-text"><?php echo esc_html__( 'Sort by', 'jsdw-review-hub' ); ?></span>
				<select id="<?php echo esc_attr( $uid ); ?>-sort-mobile" data-jsdwrh-sort-proxy>
					<?php foreach ( \JSDW\ReviewHub\Frontend\Display::public_sorts() as $sort_key ) : ?>
						<option value="<?php echo esc_attr( $sort_key ); ?>" <?php selected( $sort, $sort_key ); ?>><?php echo esc_html( \JSDW\ReviewHub\Frontend\Display::sort_label( $sort_key ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
		</div>
		<div class="jsdwrh-tools jsdwrh-stay-filters" id="<?php echo esc_attr( $uid ); ?>-filters" data-jsdwrh-filters>
			<?php if ( $filter_enabled ) : ?>
				<label class="jsdwrh-field jsdwrh-stay-property" for="<?php echo esc_attr( $uid ); ?>-property">
					<span class="screen-reader-text"><?php echo esc_html__( 'Property', 'jsdw-review-hub' ); ?></span>
					<select id="<?php echo esc_attr( $uid ); ?>-property" name="jsdwrh_property">
						<option value=""><?php echo esc_html( sprintf( /* translators: %s count */ __( 'All properties (%s)', 'jsdw-review-hub' ), \JSDW\ReviewHub\Frontend\Display::format_count( $all_count ) ) ); ?></option>
						<?php foreach ( $estates as $estate ) : ?>
							<?php $estate_count = isset( $counts[ (int) $estate['id'] ] ) ? (int) $counts[ (int) $estate['id'] ] : 0; ?>
							<?php if ( $estate_count < 1 && ! ( $selected && (int) $selected['id'] === (int) $estate['id'] ) ) { continue; } ?>
							<option value="<?php echo esc_attr( $estate['public_slug'] ); ?>" <?php selected( $selected ? $selected['public_slug'] : '', $estate['public_slug'] ); ?>>
								<?php echo esc_html( \JSDW\ReviewHub\Frontend\Renderer::button_label( $estate ) . ' (' . \JSDW\ReviewHub\Frontend\Display::format_count( $estate_count ) . ')' ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</label>
			<?php endif; ?>
			<label class="jsdwrh-field jsdwrh-stay-source" for="<?php echo esc_attr( $uid ); ?>-src">
				<span class="screen-reader-text"><?php echo esc_html__( 'Source', 'jsdw-review-hub' ); ?></span>
				<select id="<?php echo esc_attr( $uid ); ?>-src" name="source">
					<option value=""><?php echo esc_html__( 'All sources', 'jsdw-review-hub' ); ?></option>
					<?php foreach ( $source_keys as $source_key ) : ?>
						<option value="<?php echo esc_attr( $source_key ); ?>" <?php selected( $source_now, $source_key ); ?>><?php echo esc_html( \JSDW\ReviewHub\Persistence\Repository::source_label( $source_key ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label class="jsdwrh-field" for="<?php echo esc_attr( $uid ); ?>-rate">
				<span class="screen-reader-text"><?php echo esc_html__( 'Rating', 'jsdw-review-hub' ); ?></span>
				<select id="<?php echo esc_attr( $uid ); ?>-rate" name="rating">
					<option value=""><?php echo esc_html__( 'All ratings', 'jsdw-review-hub' ); ?></option>
					<?php for ( $i = 5; $i >= 1; $i-- ) : ?>
						<option value="<?php echo esc_attr( (string) $i ); ?>" <?php selected( isset( $_GET['rating'] ) ? (int) $_GET['rating'] : 0, $i ); ?>><?php echo esc_html( sprintf( /* translators: %d stars */ _n( '%d star', '%d stars', $i, 'jsdw-review-hub' ), $i ) ); ?></option>
					<?php endfor; ?>
				</select>
			</label>
			<label class="jsdwrh-field jsdwrh-stay-sort" for="<?php echo esc_attr( $uid ); ?>-sort">
				<span class="screen-reader-text"><?php echo esc_html__( 'Sort by', 'jsdw-review-hub' ); ?></span>
				<select id="<?php echo esc_attr( $uid ); ?>-sort" name="sort">
					<?php foreach ( \JSDW\ReviewHub\Frontend\Display::public_sorts() as $sort_key ) : ?>
						<option value="<?php echo esc_attr( $sort_key ); ?>" <?php selected( $sort, $sort_key ); ?>><?php echo esc_html( \JSDW\ReviewHub\Frontend\Display::sort_label( $sort_key ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<button type="submit" class="jsdwrh-primary jsdwrh-stay-apply"><?php echo esc_html__( 'Apply filters', 'jsdw-review-hub' ); ?></button>
			<a class="jsdwrh-link jsdwrh-reset jsdwrh-stay-clear" href="<?php echo esc_url( $action ); ?>" <?php echo $filters_active ? '' : 'hidden'; ?>><?php echo esc_html__( 'Clear filters', 'jsdw-review-hub' ); ?></a>
			<button type="button" class="jsdwrh-stay-filters-close" data-jsdwrh-filters-close><?php echo esc_html__( 'Show reviews', 'jsdw-review-hub' ); ?></button>
		</div>
	</form>

	<div class="jsdwrh-count" data-jsdwrh-count aria-live="polite" role="status">
		<?php
		echo esc_html(
			sprintf(
				/* translators: 1: shown 2: total */
				__( 'Showing %1$s of %2$s reviews', 'jsdw-review-hub' ),
				\JSDW\ReviewHub\Frontend\Display::format_count( $shown ),
				\JSDW\ReviewHub\Frontend\Display::format_count( $total )
			)
		);
		if ( $selected ) {
			echo ' ' . esc_html( sprintf( /* translators: %s property */ __( 'for %s', 'jsdw-review-hub' ), $selected['display_name'] ) );
		}
		?>
	</div>
	<div class="jsdwrh-grid" id="<?php echo esc_attr( $uid ); ?>-results" data-jsdwrh-results>
		<?php if ( ! $cards ) : ?>
			<div class="jsdwrh-empty">
				<p><?php echo esc_html__( 'No reviews matched your search.', 'jsdw-review-hub' ); ?></p>
				<a class="jsdwrh-link" href="<?php echo esc_url( $action ); ?>"><?php echo esc_html__( 'Clear filters', 'jsdw-review-hub' ); ?></a>
			</div>
		<?php else : ?>
			<?php foreach ( $cards as $card ) : ?>
				<?php
				$home      = false;
				$show_full = true;
				$context   = 'directory';
				include JSDWRH_PATH . 'templates/card.php';
				?>
			<?php endforeach; ?>
		<?php endif; ?>
	</div>
	<div class="jsdwrh-more" data-jsdwrh-more>
		<?php if ( $result['next'] ) : ?>
			<button type="button" class="jsdwrh-primary" data-jsdwrh-load><?php echo esc_html__( 'Load more reviews', 'jsdw-review-hub' ); ?></button>
		<?php endif; ?>
		<p class="jsdwrh-stay-status" data-jsdwrh-status hidden></p>
	</div>
	<dialog class="jsdwrh-root jsdwrh-detail jsdwrh-hospitality" id="<?php echo esc_attr( $uid ); ?>-detail" data-jsdwrh-detail aria-labelledby="<?php echo esc_attr( $uid ); ?>-detail-title">
		<div class="jsdwrh-detail-top">
			<h2 id="<?php echo esc_attr( $uid ); ?>-detail-title"><?php echo esc_html__( 'Guest review', 'jsdw-review-hub' ); ?></h2>
			<button type="button" class="jsdwrh-dismiss" data-jsdwrh-detail-close aria-label="<?php echo esc_attr__( 'Close review', 'jsdw-review-hub' ); ?>">
				<svg width="18" height="18" viewBox="0 0 20 20" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 4L16 16M16 4L4 16"/></svg>
			</button>
		</div>
		<div class="jsdwrh-detail-body" data-jsdwrh-detail-body></div>
	</dialog>
</section>
