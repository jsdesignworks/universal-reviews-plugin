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
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dialog_id = $uid . '-dialog';
$detail_id = $uid . '-detail';
?>
<section class="jsdwrh-root jsdwrh-strip<?php echo $home ? ' jsdwrh-portfolio' : ''; ?>" id="<?php echo esc_attr( $uid ); ?>" data-jsdwrh-rail data-home="<?php echo $home ? '1' : '0'; ?>" data-estate="<?php echo $estate ? esc_attr( (string) (int) $estate['id'] ) : '0'; ?>" data-estate-name="<?php echo $estate ? esc_attr( $estate['display_name'] ) : ''; ?>" aria-label="<?php echo esc_attr( $home ? __( 'Featured guest reviews', 'jsdw-review-hub' ) : $label . ' ' . __( 'reviews', 'jsdw-review-hub' ) ); ?>">
	<div class="jsdwrh-strip-top">
		<div>
			<div class="jsdwrh-label"><?php echo esc_html( $label ); ?></div>
			<h2 class="jsdwrh-heading"><?php echo esc_html( $title ); ?></h2>
			<?php if ( $count && null !== $avg ) : ?>
				<div class="jsdwrh-summary"><span aria-hidden="true">★</span> <b><?php echo esc_html( \JSDW\ReviewHub\Score::format( $avg ) ); ?></b> / 5 · <?php echo esc_html( (string) $count ); ?> <?php echo esc_html__( 'reviews', 'jsdw-review-hub' ); ?></div>
			<?php endif; ?>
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
			<article class="jsdwrh-card">
				<div class="jsdwrh-person">
					<span class="jsdwrh-avatar" aria-hidden="true"><?php echo esc_html( $card['initials'] ); ?></span>
					<div>
						<b><?php echo esc_html( $card['display_name'] ); ?></b>
						<?php if ( $card['date_label'] ) : ?><br><small><?php echo esc_html( $card['date_label'] ); ?></small><?php endif; ?>
					</div>
					<span class="jsdwrh-source"><?php echo esc_html( $card['source_label'] ); ?></span>
				</div>
				<?php echo \JSDW\ReviewHub\Frontend\Renderer::stars( $card['rating'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php if ( $home && ! empty( $card['estate_name'] ) ) : ?>
					<div class="jsdwrh-estate"><?php echo esc_html( $card['estate_name'] ); ?></div>
				<?php endif; ?>
				<?php if ( ! empty( $card['title'] ) ) : ?>
					<h3><?php echo esc_html( $card['title'] ); ?></h3>
				<?php endif; ?>
				<p><?php echo esc_html( $card['excerpt'] ); ?></p>
				<?php if ( $home && $reviews_url ) : ?>
					<a class="jsdwrh-link" href="<?php echo esc_url( $reviews_url ); ?>"><?php echo esc_html__( 'Read more', 'jsdw-review-hub' ); ?></a>
				<?php elseif ( ! $home ) : ?>
					<button type="button" class="jsdwrh-link" data-jsdwrh-read="<?php echo esc_attr( (string) (int) $card['id'] ); ?>"><?php echo esc_html__( 'Read review', 'jsdw-review-hub' ); ?></button>
				<?php endif; ?>
			</article>
		<?php endforeach; ?>
	</div>
	<div class="jsdwrh-bottom">
		<small data-jsdwrh-range aria-live="polite"></small>
		<div class="jsdwrh-track" aria-hidden="true"><div data-jsdwrh-track></div></div>
		<?php if ( $home && $reviews_url ) : ?>
			<a class="jsdwrh-primary" href="<?php echo esc_url( $reviews_url ); ?>"><?php echo esc_html__( 'Read more', 'jsdw-review-hub' ); ?></a>
		<?php elseif ( ! $home ) : ?>
			<button type="button" class="jsdwrh-primary" data-jsdwrh-view aria-haspopup="dialog"><?php echo esc_html__( 'View more', 'jsdw-review-hub' ); ?></button>
			<?php if ( $reviews_url ) : ?>
			<noscript>
				<a class="jsdwrh-primary" href="<?php echo esc_url( add_query_arg( 'jsdwrh_property', $estate ? $estate['public_slug'] : '', $reviews_url ) ); ?>"><?php echo esc_html__( 'View more', 'jsdw-review-hub' ); ?></a>
			</noscript>
			<?php endif; ?>
		<?php endif; ?>
	</div>
	<?php endif; ?>
</section>
<?php if ( ! $home && $estate ) : ?>
<dialog class="jsdwrh-root jsdwrh-dialog" id="<?php echo esc_attr( $dialog_id ); ?>" data-jsdwrh-dialog aria-labelledby="<?php echo esc_attr( $uid ); ?>-title">
	<div class="jsdwrh-dialog-top">
		<div>
			<div class="jsdwrh-label"><?php echo esc_html__( 'All guest reviews', 'jsdw-review-hub' ); ?></div>
			<h2 id="<?php echo esc_attr( $uid ); ?>-title"><?php echo esc_html( $estate['display_name'] ); ?></h2>
			<?php if ( $count && null !== $avg ) : ?>
				<div class="jsdwrh-summary"><span aria-hidden="true">★</span> <b><?php echo esc_html( \JSDW\ReviewHub\Score::format( $avg ) ); ?></b> / 5 · <?php echo esc_html( (string) $count ); ?> <?php echo esc_html__( 'reviews', 'jsdw-review-hub' ); ?></div>
			<?php endif; ?>
		</div>
		<button type="button" class="jsdwrh-dismiss" data-jsdwrh-close aria-label="<?php echo esc_attr__( 'Close reviews', 'jsdw-review-hub' ); ?>">
			<svg width="18" height="18" viewBox="0 0 20 20" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 4L16 16M16 4L4 16"/></svg>
		</button>
	</div>
	<div class="jsdwrh-dialog-body">
		<form class="jsdwrh-tools" data-jsdwrh-dialog-tools method="get">
			<label class="screen-reader-text" for="<?php echo esc_attr( $uid ); ?>-q"><?php echo esc_html__( 'Search reviews', 'jsdw-review-hub' ); ?></label>
			<input type="search" id="<?php echo esc_attr( $uid ); ?>-q" name="q" placeholder="<?php echo esc_attr__( 'Search reviews', 'jsdw-review-hub' ); ?>">
			<label class="screen-reader-text" for="<?php echo esc_attr( $uid ); ?>-occ"><?php echo esc_html__( 'Occasion', 'jsdw-review-hub' ); ?></label>
			<select id="<?php echo esc_attr( $uid ); ?>-occ" name="occasion"><option value=""><?php echo esc_html__( 'All occasions', 'jsdw-review-hub' ); ?></option></select>
			<label class="screen-reader-text" for="<?php echo esc_attr( $uid ); ?>-src"><?php echo esc_html__( 'Source', 'jsdw-review-hub' ); ?></label>
			<select id="<?php echo esc_attr( $uid ); ?>-src" name="source"><option value=""><?php echo esc_html__( 'All sources', 'jsdw-review-hub' ); ?></option></select>
			<label class="screen-reader-text" for="<?php echo esc_attr( $uid ); ?>-rate"><?php echo esc_html__( 'Rating', 'jsdw-review-hub' ); ?></label>
			<select id="<?php echo esc_attr( $uid ); ?>-rate" name="rating"><option value=""><?php echo esc_html__( 'All ratings', 'jsdw-review-hub' ); ?></option>
				<?php for ( $i = 5; $i >= 1; $i-- ) : ?>
					<option value="<?php echo esc_attr( (string) $i ); ?>"><?php echo esc_html( (string) $i ); ?></option>
				<?php endfor; ?>
			</select>
			<label class="screen-reader-text" for="<?php echo esc_attr( $uid ); ?>-sort"><?php echo esc_html__( 'Sort', 'jsdw-review-hub' ); ?></label>
			<select id="<?php echo esc_attr( $uid ); ?>-sort" name="sort">
				<option value="newest"><?php echo esc_html__( 'Newest first', 'jsdw-review-hub' ); ?></option>
				<option value="oldest"><?php echo esc_html__( 'Oldest first', 'jsdw-review-hub' ); ?></option>
				<option value="highest"><?php echo esc_html__( 'Highest rated', 'jsdw-review-hub' ); ?></option>
				<option value="lowest"><?php echo esc_html__( 'Lowest rated', 'jsdw-review-hub' ); ?></option>
			</select>
			<button type="button" class="jsdwrh-link" data-jsdwrh-reset><?php echo esc_html__( 'Reset', 'jsdw-review-hub' ); ?></button>
		</form>
		<div class="jsdwrh-count" data-jsdwrh-count role="status"></div>
		<div class="jsdwrh-grid" data-jsdwrh-results></div>
		<div class="jsdwrh-more" data-jsdwrh-more></div>
	</div>
</dialog>
<dialog class="jsdwrh-root jsdwrh-detail" id="<?php echo esc_attr( $detail_id ); ?>" data-jsdwrh-detail aria-label="<?php echo esc_attr__( 'Full review', 'jsdw-review-hub' ); ?>">
	<div class="jsdwrh-detail-body" data-jsdwrh-detail-body></div>
	<form method="dialog"><button class="jsdwrh-primary"><?php echo esc_html__( 'Close review', 'jsdw-review-hub' ); ?></button></form>
</dialog>
<?php endif; ?>
