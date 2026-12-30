<?php
/**
 * Shared review rail.
 *
 * @package JSDW_ReviewHub
 *
 * @var string $uid
 * @var bool   $home
 * @var array  $cards
 * @var array  $summary
 * @var string $heading
 * @var string $label
 * @var string $title
 * @var mixed  $avg
 * @var int    $count
 * @var string $reviews_url
 * @var array|null $estate
 * @var bool   $link_properties
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dialog_id = $uid . '-dialog';
$detail_id = $uid . '-detail';
$link_properties = ! empty( $link_properties );
$default_sort = \JSDW\ReviewHub\Frontend\Display::default_sort();
$hospitality_count_label = \JSDW\ReviewHub\Frontend\Display::is_hospitality()
	? \JSDW\ReviewHub\Frontend\Display::review_count_label( $count )
	: '';
$single_property_review = \JSDW\ReviewHub\Frontend\Display::is_hospitality() && ! $home && 1 === count( $cards );
$dialog_sources = \JSDW\ReviewHub\Frontend\Display::is_hospitality()
	? \JSDW\ReviewHub\Frontend\Display::public_sources( $estate ? (int) $estate['id'] : 0 )
	: \JSDW\ReviewHub\Persistence\Repository::sources( $estate ? (int) $estate['id'] : 0 );
$summary_text = \JSDW\ReviewHub\Frontend\SchemaMarkup::collection_description( is_array( $summary ) ? $summary : array(), $estate );
?>
<section class="jsdwrh-root jsdwrh-strip<?php echo $home ? ' jsdwrh-portfolio' : ''; ?><?php echo \JSDW\ReviewHub\Frontend\Display::is_hospitality() ? ' jsdwrh-hospitality' : ''; ?>" id="<?php echo esc_attr( $uid ); ?>" data-jsdwrh-rail data-presentation="<?php echo esc_attr( \JSDW\ReviewHub\Frontend\Display::presentation() ); ?>" data-home="<?php echo $home ? '1' : '0'; ?>" data-estate="<?php echo $estate ? esc_attr( (string) (int) $estate['id'] ) : '0'; ?>" data-estate-name="<?php echo $estate ? esc_attr( $estate['display_name'] ) : ''; ?>" data-link-properties="<?php echo $link_properties ? '1' : '0'; ?>" aria-label="<?php echo esc_attr( $home ? __( 'Featured guest reviews', 'jsdw-review-hub' ) : $label . ' ' . __( 'reviews', 'jsdw-review-hub' ) ); ?>">
	<div class="jsdwrh-strip-top">
		<div>
			<div class="jsdwrh-label"><?php echo esc_html( $label ); ?></div>
			<h2 class="jsdwrh-heading"><?php echo esc_html( $title ); ?></h2>
			<?php if ( $count && null !== $avg ) : ?>
				<div class="jsdwrh-summary"><?php echo \JSDW\ReviewHub\Frontend\Display::is_hospitality() ? \JSDW\ReviewHub\Frontend\Renderer::stars( $avg ) : '<span aria-hidden="true">★</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <b><?php echo esc_html( \JSDW\ReviewHub\Score::format( $avg ) ); ?></b> / 5 · <?php echo esc_html( \JSDW\ReviewHub\Frontend\Display::is_hospitality() ? $hospitality_count_label : (string) $count . ' ' . __( 'reviews', 'jsdw-review-hub' ) ); ?></div>
			<?php endif; ?>
			<p class="jsdwrh-aeo-summary"><?php echo esc_html( $summary_text ); ?></p>
		</div>
		<?php if ( count( $cards ) > 1 ) : ?>
		<div class="jsdwrh-arrows">
			<button type="button" class="jsdwrh-arrow" data-jsdwrh-prev aria-label="<?php echo esc_attr__( 'Previous review', 'jsdw-review-hub' ); ?>">
				<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 5L8 12L15 19"/></svg>
			</button>
			<button type="button" class="jsdwrh-arrow" data-jsdwrh-next aria-label="<?php echo esc_attr__( 'Next review', 'jsdw-review-hub' ); ?>">
				<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 5L16 12L9 19"/></svg>
			</button>
		</div>
		<?php endif; ?>
	</div>
	<?php if ( ! $cards ) : ?>
		<div class="jsdwrh-empty"><?php echo esc_html__( 'No guest reviews are published for this view yet.', 'jsdw-review-hub' ); ?></div>
	<?php else : ?>
	<div class="jsdwrh-rail" tabindex="0" role="region" aria-label="<?php echo esc_attr__( 'Featured reviews', 'jsdw-review-hub' ); ?>">
		<?php foreach ( $cards as $card ) : ?>
			<?php
			$show_full          = true;
			$context            = 'rail';
			$noscript_fallback  = false;
			include JSDWRH_PATH . 'templates/card.php';
			?>
		<?php endforeach; ?>
	</div>
	<div class="jsdwrh-bottom">
		<small data-jsdwrh-range aria-live="polite"></small>
		<div class="jsdwrh-track" aria-hidden="true"><div data-jsdwrh-track></div></div>
		<?php if ( $home && $reviews_url ) : ?>
			<a class="jsdwrh-primary" href="<?php echo esc_url( $reviews_url ); ?>"><?php echo esc_html__( 'Read more', 'jsdw-review-hub' ); ?></a>
		<?php elseif ( ! $home && empty( $single_property_review ) ) : ?>
			<button type="button" class="jsdwrh-primary" data-jsdwrh-view aria-haspopup="dialog"><?php echo esc_html( \JSDW\ReviewHub\Frontend\Display::is_hospitality() ? __( 'All reviews', 'jsdw-review-hub' ) : __( 'View more', 'jsdw-review-hub' ) ); ?></button>
			<?php if ( $reviews_url ) : ?>
			<noscript>
				<a class="jsdwrh-primary" href="<?php echo esc_url( add_query_arg( 'jsdwrh_property', $estate ? $estate['public_slug'] : '', $reviews_url ) ); ?>"><?php echo esc_html( \JSDW\ReviewHub\Frontend\Display::is_hospitality() ? __( 'All reviews', 'jsdw-review-hub' ) : __( 'View more', 'jsdw-review-hub' ) ); ?></a>
			</noscript>
			<?php endif; ?>
		<?php endif; ?>
	</div>
	<?php endif; ?>
</section>
<?php if ( $home && \JSDW\ReviewHub\Frontend\Display::is_hospitality() ) : ?>
<dialog class="jsdwrh-root jsdwrh-detail jsdwrh-hospitality" id="<?php echo esc_attr( $detail_id ); ?>" data-jsdwrh-detail aria-label="<?php echo esc_attr__( 'Full review', 'jsdw-review-hub' ); ?>">
	<div class="jsdwrh-detail-top">
		<h2><?php echo esc_html__( 'Guest review', 'jsdw-review-hub' ); ?></h2>
		<button type="button" class="jsdwrh-dismiss" data-jsdwrh-detail-close aria-label="<?php echo esc_attr__( 'Close review', 'jsdw-review-hub' ); ?>">
			<svg width="18" height="18" viewBox="0 0 20 20" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 4L16 16M16 4L4 16"/></svg>
		</button>
	</div>
	<div class="jsdwrh-detail-body" data-jsdwrh-detail-body></div>
</dialog>
<?php endif; ?>
<?php if ( ! $home && $estate ) : ?>
<dialog class="jsdwrh-root jsdwrh-dialog<?php echo \JSDW\ReviewHub\Frontend\Display::is_hospitality() ? ' jsdwrh-hospitality' : ''; ?>" id="<?php echo esc_attr( $dialog_id ); ?>" data-jsdwrh-dialog aria-labelledby="<?php echo esc_attr( $uid ); ?>-title">
	<div class="jsdwrh-dialog-top">
		<div>
			<div class="jsdwrh-label"><?php echo esc_html__( 'All guest reviews', 'jsdw-review-hub' ); ?></div>
			<h2 id="<?php echo esc_attr( $uid ); ?>-title"><?php echo esc_html( $estate['display_name'] ); ?></h2>
			<?php if ( $count && null !== $avg ) : ?>
				<div class="jsdwrh-summary"><?php echo \JSDW\ReviewHub\Frontend\Display::is_hospitality() ? \JSDW\ReviewHub\Frontend\Renderer::stars( $avg ) : '<span aria-hidden="true">★</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <b><?php echo esc_html( \JSDW\ReviewHub\Score::format( $avg ) ); ?></b> / 5 · <?php echo esc_html( \JSDW\ReviewHub\Frontend\Display::is_hospitality() ? $hospitality_count_label : (string) $count . ' ' . __( 'reviews', 'jsdw-review-hub' ) ); ?></div>
			<?php endif; ?>
		</div>
		<button type="button" class="jsdwrh-dismiss" data-jsdwrh-close aria-label="<?php echo esc_attr__( 'Close reviews', 'jsdw-review-hub' ); ?>">
			<svg width="18" height="18" viewBox="0 0 20 20" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 4L16 16M16 4L4 16"/></svg>
		</button>
	</div>
	<div class="jsdwrh-dialog-body">
		<form class="jsdwrh-tools" data-jsdwrh-dialog-tools method="get">
			<label class="jsdwrh-field jsdwrh-field-search" for="<?php echo esc_attr( $uid ); ?>-q">
				<span class="screen-reader-text"><?php echo esc_html__( 'Search reviews', 'jsdw-review-hub' ); ?></span>
				<input type="search" id="<?php echo esc_attr( $uid ); ?>-q" name="q" placeholder="<?php echo esc_attr__( 'Search reviews', 'jsdw-review-hub' ); ?>">
			</label>
			<label class="jsdwrh-field" for="<?php echo esc_attr( $uid ); ?>-occ">
				<span class="screen-reader-text"><?php echo esc_html__( 'Occasion', 'jsdw-review-hub' ); ?></span>
				<select id="<?php echo esc_attr( $uid ); ?>-occ" name="occasion">
					<option value=""><?php echo esc_html__( 'All occasions', 'jsdw-review-hub' ); ?></option>
					<?php foreach ( \JSDW\ReviewHub\Persistence\Repository::occasions( (int) $estate['id'] ) as $occasion ) : ?>
						<option value="<?php echo esc_attr( $occasion ); ?>"><?php echo esc_html( $occasion ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label class="jsdwrh-field" for="<?php echo esc_attr( $uid ); ?>-src">
				<span class="screen-reader-text"><?php echo esc_html__( 'Source', 'jsdw-review-hub' ); ?></span>
				<select id="<?php echo esc_attr( $uid ); ?>-src" name="source">
					<option value=""><?php echo esc_html__( 'All sources', 'jsdw-review-hub' ); ?></option>
					<?php foreach ( $dialog_sources as $source_key ) : ?>
						<?php if ( \JSDW\ReviewHub\Frontend\Display::hide_unknown_source() && 'unknown' === $source_key ) { continue; } ?>
						<option value="<?php echo esc_attr( $source_key ); ?>"><?php echo esc_html( \JSDW\ReviewHub\Persistence\Repository::source_label( $source_key ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label class="jsdwrh-field" for="<?php echo esc_attr( $uid ); ?>-rate">
				<span class="screen-reader-text"><?php echo esc_html__( 'Rating', 'jsdw-review-hub' ); ?></span>
				<select id="<?php echo esc_attr( $uid ); ?>-rate" name="rating"><option value=""><?php echo esc_html__( 'All ratings', 'jsdw-review-hub' ); ?></option>
				<?php for ( $i = 5; $i >= 1; $i-- ) : ?>
					<option value="<?php echo esc_attr( (string) $i ); ?>"><?php echo esc_html( (string) $i ); ?></option>
				<?php endfor; ?>
				</select>
			</label>
			<label class="jsdwrh-field" for="<?php echo esc_attr( $uid ); ?>-sort">
				<span class="screen-reader-text"><?php echo esc_html__( 'Sort', 'jsdw-review-hub' ); ?></span>
				<select id="<?php echo esc_attr( $uid ); ?>-sort" name="sort">
					<?php if ( \JSDW\ReviewHub\Frontend\Display::is_hospitality() ) : ?>
						<?php foreach ( \JSDW\ReviewHub\Frontend\Display::public_sorts() as $sort_key ) : ?>
							<option value="<?php echo esc_attr( $sort_key ); ?>" <?php selected( $default_sort, $sort_key ); ?>><?php echo esc_html( \JSDW\ReviewHub\Frontend\Display::sort_label( $sort_key ) ); ?></option>
						<?php endforeach; ?>
					<?php else : ?>
					<option value="direct" <?php selected( $default_sort, 'direct' ); ?>><?php echo esc_html__( 'Direct first, then newest', 'jsdw-review-hub' ); ?></option>
					<option value="newest" <?php selected( $default_sort, 'newest' ); ?>><?php echo esc_html__( 'Newest first', 'jsdw-review-hub' ); ?></option>
					<option value="oldest" <?php selected( $default_sort, 'oldest' ); ?>><?php echo esc_html__( 'Oldest first', 'jsdw-review-hub' ); ?></option>
					<option value="highest" <?php selected( $default_sort, 'highest' ); ?>><?php echo esc_html__( 'Highest rated', 'jsdw-review-hub' ); ?></option>
					<option value="lowest" <?php selected( $default_sort, 'lowest' ); ?>><?php echo esc_html__( 'Lowest rated', 'jsdw-review-hub' ); ?></option>
					<?php endif; ?>
				</select>
			</label>
			<button type="button" class="jsdwrh-link jsdwrh-reset" data-jsdwrh-reset><?php echo esc_html__( 'Reset', 'jsdw-review-hub' ); ?></button>
		</form>
		<div class="jsdwrh-count" data-jsdwrh-count role="status"></div>
		<div class="jsdwrh-grid" data-jsdwrh-results></div>
		<div class="jsdwrh-more" data-jsdwrh-more></div>
		<noscript>
			<div class="jsdwrh-grid">
				<?php foreach ( $cards as $card ) : ?>
					<?php
					$home               = false;
					$show_full          = true;
					$context            = 'directory';
					$noscript_fallback  = true;
					include JSDWRH_PATH . 'templates/card.php';
					?>
				<?php endforeach; ?>
			</div>
		</noscript>
	</div>
</dialog>
<dialog class="jsdwrh-root jsdwrh-detail<?php echo \JSDW\ReviewHub\Frontend\Display::is_hospitality() ? ' jsdwrh-hospitality' : ''; ?>" id="<?php echo esc_attr( $detail_id ); ?>" data-jsdwrh-detail aria-label="<?php echo esc_attr__( 'Full review', 'jsdw-review-hub' ); ?>">
	<?php if ( \JSDW\ReviewHub\Frontend\Display::is_hospitality() ) : ?>
	<div class="jsdwrh-detail-top">
		<h2><?php echo esc_html__( 'Guest review', 'jsdw-review-hub' ); ?></h2>
		<button type="button" class="jsdwrh-dismiss" data-jsdwrh-detail-close aria-label="<?php echo esc_attr__( 'Close review', 'jsdw-review-hub' ); ?>">
			<svg width="18" height="18" viewBox="0 0 20 20" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 4L16 16M16 4L4 16"/></svg>
		</button>
	</div>
	<?php endif; ?>
	<div class="jsdwrh-detail-body" data-jsdwrh-detail-body></div>
	<?php if ( ! \JSDW\ReviewHub\Frontend\Display::is_hospitality() ) : ?>
	<form method="dialog"><button class="jsdwrh-primary"><?php echo esc_html__( 'Close review', 'jsdw-review-hub' ); ?></button></form>
	<?php endif; ?>
</dialog>
<?php endif; ?>
