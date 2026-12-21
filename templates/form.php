<?php
/**
 * Direct review form.
 *
 * @package JSDW_ReviewHub
 * @var array|null $estate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<form class="jsdwrh-root jsdwrh-form" method="post" action="<?php echo esc_url( rest_url( 'jsdwrh/v1/submit' ) ); ?>" data-jsdwrh-form>
	<h2><?php echo esc_html__( 'Share your stay', 'jsdw-review-hub' ); ?></h2>
	<p><?php echo esc_html__( 'Reviews are moderated before publication. A verified stay badge is not assigned automatically.', 'jsdw-review-hub' ); ?></p>
	<input type="hidden" name="estate_id" value="<?php echo $estate ? esc_attr( (string) (int) $estate['id'] ) : '0'; ?>">
	<p class="jsdwrh-hp" aria-hidden="true">
		<label><?php echo esc_html__( 'Company', 'jsdw-review-hub' ); ?> <input type="text" name="company" tabindex="-1" autocomplete="off"></label>
	</p>
	<p>
		<label for="jsdwrh-form-name"><?php echo esc_html__( 'Display name', 'jsdw-review-hub' ); ?></label>
		<input id="jsdwrh-form-name" name="display_name" required maxlength="80">
	</p>
	<p>
		<label for="jsdwrh-form-rating"><?php echo esc_html__( 'Rating', 'jsdw-review-hub' ); ?></label>
		<select id="jsdwrh-form-rating" name="rating" required>
			<option value=""><?php echo esc_html__( 'Select a rating', 'jsdw-review-hub' ); ?></option>
			<?php for ( $i = 5; $i >= 1; $i-- ) : ?>
				<option value="<?php echo esc_attr( (string) $i ); ?>"><?php echo esc_html( (string) $i ); ?></option>
			<?php endfor; ?>
		</select>
	</p>
	<p>
		<label for="jsdwrh-form-title"><?php echo esc_html__( 'Title', 'jsdw-review-hub' ); ?></label>
		<input id="jsdwrh-form-title" name="title" maxlength="120">
	</p>
	<p>
		<label for="jsdwrh-form-body"><?php echo esc_html__( 'Review', 'jsdw-review-hub' ); ?></label>
		<textarea id="jsdwrh-form-body" name="body" required rows="5" maxlength="4000"></textarea>
	</p>
	<p>
		<label><input type="checkbox" name="consent" value="1" required> <?php echo esc_html__( 'I consent to publication of this review with my display name.', 'jsdw-review-hub' ); ?></label>
	</p>
	<p><button type="submit" class="jsdwrh-primary"><?php echo esc_html__( 'Submit review', 'jsdw-review-hub' ); ?></button></p>
	<div class="jsdwrh-form-status" data-jsdwrh-form-status role="status"></div>
</form>
