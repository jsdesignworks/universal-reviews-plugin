<?php
/**
 * Testimonials directory.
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
$pills_enabled   = ! empty( $pills_enabled );
$link_properties = ! empty( $link_properties );
$summary_text    = \JSDW\ReviewHub\Frontend\SchemaMarkup::collection_description( is_array( $summary ) ? $summary : array(), $selected );
?>
<section class="jsdwrh-root jsdwrh-directory" id="<?php echo esc_attr( $uid ); ?>" data-jsdwrh-directory data-presentation="classic" data-limit="<?php echo esc_attr( (string) ( isset( $per_page ) ? (int) $per_page : 6 ) ); ?>" data-next="<?php echo esc_attr( $result['next'] ); ?>" data-total="<?php echo esc_attr( (string) (int) $result['total'] ); ?>" data-property="<?php echo $selected ? esc_attr( $selected['public_slug'] ) : ''; ?>" data-link-properties="<?php echo $link_properties ? '1' : '0'; ?>">
	<div class="jsdwrh-directory-intro">
		<div class="jsdwrh-label"><?php echo esc_html__( 'Testimonials', 'jsdw-review-hub' ); ?></div>
		<h1 class="jsdwrh-heading"><?php echo esc_html( sprintf( /* translators: %d count */ _n( '%d guest review', '%d guest reviews', $all_count, 'jsdw-review-hub' ), $all_count ) ); ?></h1>
		<p><?php echo esc_html( $summary_text ); ?></p>
		<p><?php echo esc_html__( 'Select a property to explore guest stays and events.', 'jsdw-review-hub' ); ?></p>
	</div>
	<?php if ( ! empty( $featured_review ) ) : ?>
		<section class="jsdwrh-featured-review" aria-labelledby="<?php echo esc_attr( $uid ); ?>-featured">
			<h2 id="<?php echo esc_attr( $uid ); ?>-featured"><?php echo esc_html__( 'Selected review', 'jsdw-review-hub' ); ?></h2>
			<?php
			$card    = $featured_review;
			$home    = false;
			$show_full = true;
			$context = 'directory';
			include JSDWRH_PATH . 'templates/card.php';
			?>
		</section>
	<?php endif; ?>
	<form class="jsdwrh-directory-form" method="get" action="<?php echo esc_url( $action ); ?>">
		<?php if ( $filter_enabled && $pills_enabled ) : ?>
		<div class="jsdwrh-estates" role="group" aria-label="<?php echo esc_attr__( 'Filter reviews by property', 'jsdw-review-hub' ); ?>">
			<button type="submit" name="jsdwrh_property" value="" class="jsdwrh-estate-btn" aria-pressed="<?php echo $selected ? 'false' : 'true'; ?>" aria-controls="<?php echo esc_attr( $uid ); ?>-results">
				<b><?php echo esc_html__( 'All', 'jsdw-review-hub' ); ?></b> <span>(<?php echo esc_html( (string) $all_count ); ?>)</span>
			</button>
			<?php foreach ( $estates as $estate ) : ?>
				<button type="submit" name="jsdwrh_property" value="<?php echo esc_attr( $estate['public_slug'] ); ?>" class="jsdwrh-estate-btn" aria-pressed="<?php echo ( $selected && (int) $selected['id'] === (int) $estate['id'] ) ? 'true' : 'false'; ?>" aria-controls="<?php echo esc_attr( $uid ); ?>-results">
					<b><?php echo esc_html( \JSDW\ReviewHub\Frontend\Renderer::button_label( $estate ) ); ?></b> <span>(<?php echo esc_html( (string) $counts[ (int) $estate['id'] ] ); ?>)</span>
				</button>
			<?php endforeach; ?>
		</div>
		<?php endif; ?>
		<div class="jsdwrh-tools">
			<?php if ( $filter_enabled && ! $pills_enabled ) : ?>
				<label class="jsdwrh-field" for="<?php echo esc_attr( $uid ); ?>-property">
					<span class="screen-reader-text"><?php echo esc_html__( 'Property', 'jsdw-review-hub' ); ?></span>
					<select id="<?php echo esc_attr( $uid ); ?>-property" name="jsdwrh_property">
						<option value=""><?php echo esc_html( sprintf( /* translators: %d count */ __( 'All properties (%d)', 'jsdw-review-hub' ), $all_count ) ); ?></option>
						<?php foreach ( $estates as $estate ) : ?>
							<option value="<?php echo esc_attr( $estate['public_slug'] ); ?>" <?php selected( $selected ? $selected['public_slug'] : '', $estate['public_slug'] ); ?>>
								<?php echo esc_html( \JSDW\ReviewHub\Frontend\Renderer::button_label( $estate ) . ' (' . (string) $counts[ (int) $estate['id'] ] . ')' ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</label>
			<?php endif; ?>
			<label class="jsdwrh-field jsdwrh-field-search" for="<?php echo esc_attr( $uid ); ?>-q">
				<span class="screen-reader-text"><?php echo esc_html__( 'Search reviews', 'jsdw-review-hub' ); ?></span>
				<input type="search" id="<?php echo esc_attr( $uid ); ?>-q" name="q" value="<?php echo isset( $_GET['q'] ) ? esc_attr( sanitize_text_field( wp_unslash( $_GET['q'] ) ) ) : ''; ?>" placeholder="<?php echo esc_attr__( 'Search reviews', 'jsdw-review-hub' ); ?>">
			</label>
			<?php if ( $selected ) : ?>
				<?php $units = \JSDW\ReviewHub\Persistence\Repository::units_for_estate( (int) $selected['id'] ); ?>
				<?php if ( $units ) : ?>
					<label class="jsdwrh-field" for="<?php echo esc_attr( $uid ); ?>-unit">
						<span class="screen-reader-text"><?php echo esc_html__( 'Unit', 'jsdw-review-hub' ); ?></span>
						<select id="<?php echo esc_attr( $uid ); ?>-unit" name="unit">
							<option value=""><?php echo esc_html__( 'All units', 'jsdw-review-hub' ); ?></option>
							<?php foreach ( $units as $unit ) : ?>
								<option value="<?php echo esc_attr( (string) (int) $unit['id'] ); ?>" <?php selected( isset( $_GET['unit'] ) ? (int) $_GET['unit'] : 0, (int) $unit['id'] ); ?>><?php echo esc_html( $unit['display_name'] ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
				<?php endif; ?>
			<?php endif; ?>
			<label class="jsdwrh-field" for="<?php echo esc_attr( $uid ); ?>-occ">
				<span class="screen-reader-text"><?php echo esc_html__( 'Occasion', 'jsdw-review-hub' ); ?></span>
				<select id="<?php echo esc_attr( $uid ); ?>-occ" name="occasion">
					<option value=""><?php echo esc_html__( 'All occasions', 'jsdw-review-hub' ); ?></option>
					<?php
					$occasion_now = isset( $_GET['occasion'] ) ? sanitize_text_field( wp_unslash( $_GET['occasion'] ) ) : '';
					foreach ( \JSDW\ReviewHub\Persistence\Repository::occasions() as $occasion ) :
						?>
						<option value="<?php echo esc_attr( $occasion ); ?>" <?php selected( $occasion_now, $occasion ); ?>><?php echo esc_html( $occasion ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label class="jsdwrh-field" for="<?php echo esc_attr( $uid ); ?>-src">
				<span class="screen-reader-text"><?php echo esc_html__( 'Source', 'jsdw-review-hub' ); ?></span>
				<select id="<?php echo esc_attr( $uid ); ?>-src" name="source">
					<option value=""><?php echo esc_html__( 'All sources', 'jsdw-review-hub' ); ?></option>
					<?php foreach ( array( 'google' => 'Google', 'airbnb' => 'Airbnb', 'vrbo' => 'Vrbo', 'direct' => 'Direct', 'unknown' => 'Unknown' ) as $key => $label ) : ?>
						<?php if ( \JSDW\ReviewHub\Frontend\Display::hide_unknown_source() && 'unknown' === $key ) { continue; } ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : '', $key ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label class="jsdwrh-field" for="<?php echo esc_attr( $uid ); ?>-rate">
				<span class="screen-reader-text"><?php echo esc_html__( 'Rating', 'jsdw-review-hub' ); ?></span>
				<select id="<?php echo esc_attr( $uid ); ?>-rate" name="rating">
					<option value=""><?php echo esc_html__( 'All ratings', 'jsdw-review-hub' ); ?></option>
					<?php for ( $i = 5; $i >= 1; $i-- ) : ?>
						<option value="<?php echo esc_attr( (string) $i ); ?>" <?php selected( isset( $_GET['rating'] ) ? (int) $_GET['rating'] : 0, $i ); ?>><?php echo esc_html( (string) $i ); ?></option>
					<?php endfor; ?>
				</select>
			</label>
			<label class="jsdwrh-field" for="<?php echo esc_attr( $uid ); ?>-sort">
				<span class="screen-reader-text"><?php echo esc_html__( 'Sort', 'jsdw-review-hub' ); ?></span>
				<select id="<?php echo esc_attr( $uid ); ?>-sort" name="sort">
					<option value="direct" <?php selected( $sort, 'direct' ); ?>><?php echo esc_html__( 'Direct first, then newest', 'jsdw-review-hub' ); ?></option>
					<option value="newest" <?php selected( $sort, 'newest' ); ?>><?php echo esc_html__( 'Newest first', 'jsdw-review-hub' ); ?></option>
					<option value="oldest" <?php selected( $sort, 'oldest' ); ?>><?php echo esc_html__( 'Oldest first', 'jsdw-review-hub' ); ?></option>
					<option value="highest" <?php selected( $sort, 'highest' ); ?>><?php echo esc_html__( 'Highest rated', 'jsdw-review-hub' ); ?></option>
					<option value="lowest" <?php selected( $sort, 'lowest' ); ?>><?php echo esc_html__( 'Lowest rated', 'jsdw-review-hub' ); ?></option>
				</select>
			</label>
			<button type="submit" class="jsdwrh-primary"><?php echo esc_html__( 'Apply filters', 'jsdw-review-hub' ); ?></button>
			<a class="jsdwrh-link jsdwrh-reset" href="<?php echo esc_url( $action ); ?>"><?php echo esc_html__( 'Reset', 'jsdw-review-hub' ); ?></a>
		</div>
	</form>
	<div class="jsdwrh-count" data-jsdwrh-count aria-live="polite" role="status">
		<?php
		echo esc_html(
			sprintf(
				/* translators: 1: shown 2: total */
				__( 'Showing %1$d of %2$d reviews', 'jsdw-review-hub' ),
				count( $cards ),
				(int) $result['total']
			)
		);
		if ( $selected ) {
			echo ' ' . esc_html( sprintf( /* translators: %s property */ __( 'for %s', 'jsdw-review-hub' ), $selected['display_name'] ) );
		}
		?>
	</div>
	<div class="jsdwrh-grid" id="<?php echo esc_attr( $uid ); ?>-results" data-jsdwrh-results>
		<?php if ( ! $cards ) : ?>
			<div class="jsdwrh-empty"><?php echo esc_html__( 'No reviews match these filters. Try another search or select Reset.', 'jsdw-review-hub' ); ?></div>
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
	</div>
</section>
