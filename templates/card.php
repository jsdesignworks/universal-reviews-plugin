<?php
/**
 * Shared public review card.
 *
 * @package JSDW_ReviewHub
 *
 * @var array  $card
 * @var bool   $home
 * @var bool   $link_properties
 * @var string $reviews_url
 * @var bool   $show_full
 * @var string $context rail|directory
 * @var bool   $noscript_fallback Whether this card is already inside a noscript fallback.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$review_id   = (int) $card['id'];
$property_url = ! empty( $card['property_url'] ) ? (string) $card['property_url'] : '';
$can_link    = ! empty( $link_properties ) && $property_url;
$body_text   = ! empty( $show_full ) ? ( $card['body'] ? $card['body'] : $card['excerpt'] ) : ( $card['body'] ? $card['body'] : $card['excerpt'] );
$review_url  = ! empty( $card['review_url'] ) ? (string) $card['review_url'] : \JSDW\ReviewHub\Frontend\Display::review_url( $review_id );
$noscript_fallback = ! empty( $noscript_fallback );
if ( \JSDW\ReviewHub\Frontend\Display::is_hospitality() ) {
	include JSDWRH_PATH . 'templates/card-hospitality.php';
	return;
}
?>
<article class="jsdwrh-card" id="review-<?php echo esc_attr( (string) $review_id ); ?>" itemscope itemtype="https://schema.org/Review">
	<meta itemprop="url" content="<?php echo esc_url( $review_url ); ?>">
	<?php if ( 'directory' === $context ) : ?>
		<div class="jsdwrh-row">
			<?php echo \JSDW\ReviewHub\Frontend\Renderer::stars( $card['rating'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span class="jsdwrh-source" itemprop="publisher" itemscope itemtype="https://schema.org/Organization"><span itemprop="name"><?php echo esc_html( $card['source_label'] ); ?></span></span>
		</div>
		<div class="jsdwrh-tag">
			<?php if ( $can_link ) : ?>
				<a class="jsdwrh-estate-link" href="<?php echo esc_url( $property_url ); ?>" itemprop="itemReviewed" itemscope itemtype="https://schema.org/LodgingBusiness"><span itemprop="name"><?php echo esc_html( $card['estate_name'] ); ?></span></a>
			<?php else : ?>
				<span itemprop="itemReviewed" itemscope itemtype="https://schema.org/LodgingBusiness"><span itemprop="name"><?php echo esc_html( $card['estate_name'] ); ?></span></span>
			<?php endif; ?>
			<?php echo $card['occasion'] ? ' · ' . esc_html( $card['occasion'] ) : ''; ?>
		</div>
	<?php else : ?>
		<div class="jsdwrh-person">
			<span class="jsdwrh-avatar" aria-hidden="true"><?php echo esc_html( $card['initials'] ); ?></span>
			<div itemprop="author" itemscope itemtype="https://schema.org/Person">
				<b itemprop="name"><?php echo esc_html( $card['display_name'] ); ?></b>
				<?php if ( $card['date_label'] ) : ?><br><time datetime="<?php echo esc_attr( (string) $card['review_date'] ); ?>"><?php echo esc_html( $card['date_label'] ); ?></time><?php endif; ?>
			</div>
			<span class="jsdwrh-source" itemprop="publisher" itemscope itemtype="https://schema.org/Organization"><span itemprop="name"><?php echo esc_html( $card['source_label'] ); ?></span></span>
		</div>
		<?php echo \JSDW\ReviewHub\Frontend\Renderer::stars( $card['rating'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<?php if ( ! empty( $home ) && ! empty( $card['estate_name'] ) ) : ?>
			<?php if ( $can_link ) : ?>
				<a class="jsdwrh-estate jsdwrh-estate-link" href="<?php echo esc_url( $property_url ); ?>" itemprop="itemReviewed" itemscope itemtype="https://schema.org/LodgingBusiness"><span itemprop="name"><?php echo esc_html( $card['estate_name'] ); ?></span></a>
			<?php else : ?>
				<div class="jsdwrh-estate" itemprop="itemReviewed" itemscope itemtype="https://schema.org/LodgingBusiness"><span itemprop="name"><?php echo esc_html( $card['estate_name'] ); ?></span></div>
			<?php endif; ?>
		<?php elseif ( ! empty( $card['estate_name'] ) ) : ?>
			<meta itemprop="itemReviewed" content="<?php echo esc_attr( $card['estate_name'] ); ?>">
		<?php endif; ?>
	<?php endif; ?>

	<?php if ( isset( $card['rating'] ) && null !== $card['rating'] ) : ?>
		<div class="screen-reader-text" itemprop="reviewRating" itemscope itemtype="https://schema.org/Rating">
			<span><?php echo esc_html( sprintf( /* translators: %s rating */ __( '%s out of 5', 'jsdw-review-hub' ), (string) $card['rating'] ) ); ?></span>
			<meta itemprop="ratingValue" content="<?php echo esc_attr( (string) $card['rating'] ); ?>">
			<meta itemprop="bestRating" content="5">
			<meta itemprop="worstRating" content="1">
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $card['title'] ) ) : ?>
		<h3 itemprop="name">
			<?php if ( $can_link && 'rail' === $context ) : ?>
				<a href="<?php echo esc_url( $property_url ); ?>"><?php echo esc_html( $card['title'] ); ?></a>
			<?php else : ?>
				<?php echo esc_html( $card['title'] ); ?>
			<?php endif; ?>
		</h3>
	<?php endif; ?>

	<p itemprop="reviewBody"><?php echo esc_html( $body_text ); ?></p>

	<?php if ( 'directory' === $context ) : ?>
		<div class="jsdwrh-person">
			<span class="jsdwrh-avatar" aria-hidden="true"><?php echo esc_html( $card['initials'] ); ?></span>
			<div itemprop="author" itemscope itemtype="https://schema.org/Person">
				<b itemprop="name"><?php echo esc_html( $card['display_name'] ); ?></b>
				<?php if ( $card['date_label'] ) : ?><br><time datetime="<?php echo esc_attr( (string) $card['review_date'] ); ?>"><?php echo esc_html( $card['date_label'] ); ?></time><?php endif; ?>
			</div>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $card['review_date'] ) ) : ?>
		<meta itemprop="datePublished" content="<?php echo esc_attr( (string) $card['review_date'] ); ?>">
	<?php endif; ?>

	<?php if ( 'rail' === $context ) : ?>
		<?php if ( ! empty( $home ) && $can_link ) : ?>
			<a class="jsdwrh-link" href="<?php echo esc_url( $property_url ); ?>"><?php echo esc_html( sprintf( /* translators: %s property name */ __( 'View %s', 'jsdw-review-hub' ), $card['estate_name'] ) ); ?></a>
		<?php elseif ( ! empty( $home ) && ! empty( $reviews_url ) ) : ?>
			<a class="jsdwrh-link" href="<?php echo esc_url( $review_url ); ?>"><?php echo esc_html__( 'Read more', 'jsdw-review-hub' ); ?></a>
		<?php elseif ( empty( $home ) ) : ?>
			<button type="button" class="jsdwrh-link" data-jsdwrh-read="<?php echo esc_attr( (string) $review_id ); ?>"><?php echo esc_html__( 'Read review', 'jsdw-review-hub' ); ?></button>
			<?php if ( empty( $noscript_fallback ) ) : ?>
			<noscript>
				<p><?php echo esc_html( $card['body'] ? $card['body'] : $card['excerpt'] ); ?></p>
			</noscript>
			<?php endif; ?>
		<?php endif; ?>
	<?php elseif ( $can_link ) : ?>
		<a class="jsdwrh-link" href="<?php echo esc_url( $property_url ); ?>"><?php echo esc_html( sprintf( /* translators: %s property name */ __( 'View %s', 'jsdw-review-hub' ), $card['estate_name'] ) ); ?></a>
	<?php endif; ?>
</article>
