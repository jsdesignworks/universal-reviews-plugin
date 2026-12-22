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
$sort   = isset( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : 'newest';
?>
<section class="jsdwrh-root jsdwrh-directory" id="<?php echo esc_attr( $uid ); ?>" data-jsdwrh-directory data-next="<?php echo esc_attr( $result['next'] ); ?>" data-total="<?php echo esc_attr( (string) (int) $result['total'] ); ?>" data-property="<?php echo $selected ? esc_attr( $selected['public_slug'] ) : ''; ?>">
	<div class="jsdwrh-directory-intro">
		<div class="jsdwrh-label"><?php echo esc_html__( 'Testimonials', 'jsdw-review-hub' ); ?></div>
		<h1 class="jsdwrh-heading"><?php echo esc_html( sprintf( /* translators: %d count */ _n( '%d guest review', '%d guest reviews', $all_count, 'jsdw-review-hub' ), $all_count ) ); ?></h1>
		<p><?php echo esc_html__( 'Select a property to explore guest stays and events.', 'jsdw-review-hub' ); ?></p>
	</div>
	<form class="jsdwrh-directory-form" method="get" action="<?php echo esc_url( $action ); ?>">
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
		<div class="jsdwrh-tools">
			<label class="screen-reader-text" for="<?php echo esc_attr( $uid ); ?>-q"><?php echo esc_html__( 'Search reviews', 'jsdw-review-hub' ); ?></label>
			<input type="search" id="<?php echo esc_attr( $uid ); ?>-q" name="q" value="<?php echo isset( $_GET['q'] ) ? esc_attr( sanitize_text_field( wp_unslash( $_GET['q'] ) ) ) : ''; ?>" placeholder="<?php echo esc_attr__( 'Search reviews', 'jsdw-review-hub' ); ?>">
			<?php if ( $selected ) : ?>
				<?php $units = \JSDW\ReviewHub\Persistence\Repository::units_for_estate( (int) $selected['id'] ); ?>
				<?php if ( $units ) : ?>
					<label class="screen-reader-text" for="<?php echo esc_attr( $uid ); ?>-unit"><?php echo esc_html__( 'Unit', 'jsdw-review-hub' ); ?></label>
					<select id="<?php echo esc_attr( $uid ); ?>-unit" name="unit">
						<option value=""><?php echo esc_html__( 'All units', 'jsdw-review-hub' ); ?></option>
						<?php foreach ( $units as $unit ) : ?>
							<option value="<?php echo esc_attr( (string) (int) $unit['id'] ); ?>" <?php selected( isset( $_GET['unit'] ) ? (int) $_GET['unit'] : 0, (int) $unit['id'] ); ?>><?php echo esc_html( $unit['display_name'] ); ?></option>
						<?php endforeach; ?>
					</select>
				<?php endif; ?>
			<?php endif; ?>
			<label class="screen-reader-text" for="<?php echo esc_attr( $uid ); ?>-occ"><?php echo esc_html__( 'Occasion', 'jsdw-review-hub' ); ?></label>
			<select id="<?php echo esc_attr( $uid ); ?>-occ" name="occasion">
				<option value=""><?php echo esc_html__( 'All occasions', 'jsdw-review-hub' ); ?></option>
				<?php
				$occasion_now = isset( $_GET['occasion'] ) ? sanitize_text_field( wp_unslash( $_GET['occasion'] ) ) : '';
				foreach ( \JSDW\ReviewHub\Persistence\Repository::occasions() as $occasion ) :
					?>
					<option value="<?php echo esc_attr( $occasion ); ?>" <?php selected( $occasion_now, $occasion ); ?>><?php echo esc_html( $occasion ); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="screen-reader-text" for="<?php echo esc_attr( $uid ); ?>-src"><?php echo esc_html__( 'Source', 'jsdw-review-hub' ); ?></label>
			<select id="<?php echo esc_attr( $uid ); ?>-src" name="source">
				<option value=""><?php echo esc_html__( 'All sources', 'jsdw-review-hub' ); ?></option>
				<?php foreach ( array( 'google' => 'Google', 'airbnb' => 'Airbnb', 'vrbo' => 'Vrbo', 'direct' => 'Direct', 'unknown' => 'Unknown' ) as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : '', $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="screen-reader-text" for="<?php echo esc_attr( $uid ); ?>-rate"><?php echo esc_html__( 'Rating', 'jsdw-review-hub' ); ?></label>
			<select id="<?php echo esc_attr( $uid ); ?>-rate" name="rating">
				<option value=""><?php echo esc_html__( 'All ratings', 'jsdw-review-hub' ); ?></option>
				<?php for ( $i = 5; $i >= 1; $i-- ) : ?>
					<option value="<?php echo esc_attr( (string) $i ); ?>" <?php selected( isset( $_GET['rating'] ) ? (int) $_GET['rating'] : 0, $i ); ?>><?php echo esc_html( (string) $i ); ?></option>
				<?php endfor; ?>
			</select>
			<label class="screen-reader-text" for="<?php echo esc_attr( $uid ); ?>-sort"><?php echo esc_html__( 'Sort', 'jsdw-review-hub' ); ?></label>
			<select id="<?php echo esc_attr( $uid ); ?>-sort" name="sort">
				<option value="newest" <?php selected( $sort, 'newest' ); ?>><?php echo esc_html__( 'Newest first', 'jsdw-review-hub' ); ?></option>
				<option value="oldest" <?php selected( $sort, 'oldest' ); ?>><?php echo esc_html__( 'Oldest first', 'jsdw-review-hub' ); ?></option>
				<option value="highest" <?php selected( $sort, 'highest' ); ?>><?php echo esc_html__( 'Highest rated', 'jsdw-review-hub' ); ?></option>
				<option value="lowest" <?php selected( $sort, 'lowest' ); ?>><?php echo esc_html__( 'Lowest rated', 'jsdw-review-hub' ); ?></option>
			</select>
			<button type="submit" class="jsdwrh-primary"><?php echo esc_html__( 'Apply filters', 'jsdw-review-hub' ); ?></button>
			<a class="jsdwrh-link" href="<?php echo esc_url( $action ); ?>"><?php echo esc_html__( 'Reset', 'jsdw-review-hub' ); ?></a>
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
				<article class="jsdwrh-card">
					<div class="jsdwrh-row">
						<?php echo \JSDW\ReviewHub\Frontend\Renderer::stars( $card['rating'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span class="jsdwrh-source"><?php echo esc_html( $card['source_label'] ); ?></span>
					</div>
					<div class="jsdwrh-tag"><?php echo esc_html( $card['estate_name'] ); ?><?php echo $card['occasion'] ? ' · ' . esc_html( $card['occasion'] ) : ''; ?></div>
					<?php if ( $card['title'] ) : ?><h3><?php echo esc_html( $card['title'] ); ?></h3><?php endif; ?>
					<p><?php echo esc_html( $card['body'] ? $card['body'] : $card['excerpt'] ); ?></p>
					<div class="jsdwrh-person">
						<span class="jsdwrh-avatar" aria-hidden="true"><?php echo esc_html( $card['initials'] ); ?></span>
						<div><b><?php echo esc_html( $card['display_name'] ); ?></b><?php if ( $card['date_label'] ) : ?><br><small><?php echo esc_html( $card['date_label'] ); ?></small><?php endif; ?></div>
					</div>
				</article>
			<?php endforeach; ?>
		<?php endif; ?>
	</div>
	<div class="jsdwrh-more" data-jsdwrh-more>
		<?php if ( $result['next'] ) : ?>
			<button type="button" class="jsdwrh-primary" data-jsdwrh-load><?php echo esc_html__( 'Load more reviews', 'jsdw-review-hub' ); ?></button>
		<?php endif; ?>
	</div>
</section>
