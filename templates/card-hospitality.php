<?php
/**
 * Hospitality review card. Used only when a site opts into that presentation.
 *
 * @package JSDW_ReviewHub
 *
 * @var array  $card
 * @var bool   $home
 * @var bool   $link_properties
 * @var bool   $show_full
 * @var string $context
 * @var bool   $noscript_fallback Whether this card is already inside a noscript fallback.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$review_id     = (int) $card['id'];
$property_url  = ! empty( $card['property_url'] ) ? (string) $card['property_url'] : '';
$can_link      = ! empty( $link_properties ) && $property_url;
$property_view = ( 'rail' !== $context ) || ! empty( $home );
$body_text     = ! empty( $card['body'] ) ? (string) $card['body'] : (string) $card['excerpt'];
$needs_more    = (int) ( $card['body_length'] ?? strlen( $body_text ) ) > 280;
$noscript_fallback = ! empty( $noscript_fallback );
$clamp_body    = $needs_more && ! $noscript_fallback;
$image_url     = ! empty( $card['image_url'] ) ? (string) $card['image_url'] : '';
$neighborhood  = ! empty( $card['neighborhood'] ) ? (string) $card['neighborhood'] : '';
$source_label  = ! empty( $card['source_label'] ) ? (string) $card['source_label'] : '';
$rating_label  = null !== $card['rating'] ? sprintf( /* translators: %s rating */ __( '%s out of 5 stars', 'jsdw-review-hub' ), (string) $card['rating'] ) : '';
?>
<article class="jsdwrh-card jsdwrh-card--stay" id="review-<?php echo esc_attr( (string) $review_id ); ?>" data-review-id="<?php echo esc_attr( (string) $review_id ); ?>">
	<?php if ( $property_view && ( $image_url || ! empty( $card['estate_name'] ) ) ) : ?>
		<header class="jsdwrh-stay-head">
			<?php if ( $image_url ) : ?>
				<?php if ( $can_link ) : ?>
					<a class="jsdwrh-stay-photo" href="<?php echo esc_url( $property_url ); ?>">
						<img src="<?php echo esc_url( $image_url ); ?>" alt="" width="80" height="68" loading="lazy" decoding="async">
					</a>
				<?php else : ?>
					<span class="jsdwrh-stay-photo">
						<img src="<?php echo esc_url( $image_url ); ?>" alt="" width="80" height="68" loading="lazy" decoding="async">
					</span>
				<?php endif; ?>
			<?php endif; ?>
			<div class="jsdwrh-stay-place">
				<?php if ( ! empty( $card['estate_name'] ) ) : ?>
					<?php if ( $can_link ) : ?>
						<a class="jsdwrh-stay-name" href="<?php echo esc_url( $property_url ); ?>"><?php echo esc_html( $card['estate_name'] ); ?></a>
					<?php else : ?>
						<span class="jsdwrh-stay-name"><?php echo esc_html( $card['estate_name'] ); ?></span>
					<?php endif; ?>
				<?php endif; ?>
				<?php if ( $neighborhood ) : ?>
					<span class="jsdwrh-stay-hood"><?php echo esc_html( $neighborhood ); ?></span>
				<?php endif; ?>
			</div>
		</header>
	<?php endif; ?>

	<div class="jsdwrh-stay-rating">
		<?php echo \JSDW\ReviewHub\Frontend\Renderer::stars( $card['rating'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<?php if ( $source_label ) : ?>
			<span class="jsdwrh-source"><?php echo esc_html( $source_label ); ?></span>
		<?php endif; ?>
	</div>

	<?php if ( ! empty( $card['title'] ) ) : ?>
		<h3 class="jsdwrh-stay-title"><?php echo esc_html( $card['title'] ); ?></h3>
	<?php endif; ?>

	<div class="jsdwrh-stay-body<?php echo $clamp_body ? ' is-clamped' : ''; ?>">
		<p><?php echo esc_html( $body_text ); ?></p>
	</div>
	<?php if ( $clamp_body ) : ?>
		<button type="button" class="jsdwrh-link jsdwrh-read-more" data-jsdwrh-read="<?php echo esc_attr( (string) $review_id ); ?>"><?php echo esc_html__( 'Read more', 'jsdw-review-hub' ); ?></button>
		<noscript>
			<p class="jsdwrh-stay-full"><?php echo esc_html( $body_text ); ?></p>
		</noscript>
	<?php endif; ?>

	<footer class="jsdwrh-stay-foot">
		<div class="jsdwrh-person">
			<span class="jsdwrh-avatar" aria-hidden="true"><?php echo esc_html( $card['initials'] ); ?></span>
			<div>
				<b><?php echo esc_html( $card['display_name'] ); ?></b>
				<?php if ( ! empty( $card['date_label'] ) ) : ?>
					<br><time datetime="<?php echo esc_attr( (string) $card['review_date'] ); ?>"><?php echo esc_html( $card['date_label'] ); ?></time>
				<?php endif; ?>
			</div>
		</div>
		<?php if ( $can_link ) : ?>
			<a class="jsdwrh-stay-view" href="<?php echo esc_url( $property_url ); ?>"><?php echo esc_html__( 'View property', 'jsdw-review-hub' ); ?> <span aria-hidden="true">&rarr;</span></a>
		<?php endif; ?>
	</footer>
	<?php if ( $rating_label ) : ?>
		<span class="screen-reader-text"><?php echo esc_html( $rating_label ); ?></span>
	<?php endif; ?>
</article>
