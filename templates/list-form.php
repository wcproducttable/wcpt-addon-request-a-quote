<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;
?>
<section class="wcpt-raq-list" data-wcpt-raq-list>
	<noscript><p><?php esc_html_e( 'Enable JavaScript to manage and submit your quote list.', 'wcpt-request-a-quote' ); ?></p></noscript>
	<p data-raq-loading><?php esc_html_e( 'Loading your quote list…', 'wcpt-request-a-quote' ); ?></p>
	<p data-raq-empty tabindex="-1" hidden><?php esc_html_e( 'Your quote list is empty. Add products to get started.', 'wcpt-request-a-quote' ); ?></p>
	<p data-raq-receipt tabindex="-1" hidden></p>
	<p data-raq-message role="alert" hidden></p>
	<ul data-raq-items></ul>
	<template data-raq-line>
		<li class="wcpt-raq-line">
			<img width="56" height="56" alt="" loading="lazy" hidden>
			<div class="wcpt-raq-line-fields">
				<a data-raq-name></a>
				<small data-raq-options></small>
				<label><?php esc_html_e( 'Quantity', 'wcpt-request-a-quote' ); ?>
					<input type="number" step="any" min="0.000001" inputmode="decimal" data-raq-quantity required>
				</label>
				<details>
					<summary><?php esc_html_e( 'Item note', 'wcpt-request-a-quote' ); ?></summary>
					<textarea aria-label="<?php esc_attr_e( 'Item note', 'wcpt-request-a-quote' ); ?>" data-raq-note maxlength="500" rows="2"></textarea>
				</details>
				<button type="button" class="button" data-raq-remove><?php esc_html_e( 'Remove', 'wcpt-request-a-quote' ); ?></button>
			</div>
		</li>
	</template>
	<details data-raq-manage hidden>
		<summary><?php esc_html_e( 'Clear quote list', 'wcpt-request-a-quote' ); ?></summary>
		<p><?php esc_html_e( 'Remove every item and item note from this quote list?', 'wcpt-request-a-quote' ); ?></p>
		<button type="button" class="button" data-raq-clear><?php esc_html_e( 'Remove all items', 'wcpt-request-a-quote' ); ?></button>
		<button type="button" class="button" data-raq-cancel-clear><?php esc_html_e( 'Keep items', 'wcpt-request-a-quote' ); ?></button>
	</details>
	<p data-raq-subtotal hidden><?php esc_html_e( 'Estimated subtotal:', 'wcpt-request-a-quote' ); ?> <strong></strong></p>
	<form data-raq-form hidden>
		<?php foreach ( UI::fields() as $key => $field ) : ?>
			<label><?php echo esc_html( $field['label'] ); ?>
				<?php if ( 'textarea' === $field['type'] ) : ?>
					<textarea name="<?php echo esc_attr( $key ); ?>" maxlength="<?php echo esc_attr( $field['limit'] ); ?>" rows="3" <?php echo $field['required'] ? 'required' : ''; ?>></textarea>
				<?php else : ?>
					<input type="<?php echo esc_attr( $field['type'] ); ?>" name="<?php echo esc_attr( $key ); ?>" maxlength="<?php echo esc_attr( $field['limit'] ); ?>"
						autocomplete="<?php echo esc_attr( $field['autocomplete'] ); ?>" <?php echo $field['required'] ? 'required' : ''; ?>>
				<?php endif; ?>
			</label>
		<?php endforeach; ?>
		<label class="wcpt-raq-trap" aria-hidden="true"><?php esc_html_e( 'Leave blank', 'wcpt-request-a-quote' ); ?>
			<input name="website" type="text" autocomplete="off" tabindex="-1">
		</label>
		<button class="button alt" type="submit"><?php esc_html_e( 'Submit quote request', 'wcpt-request-a-quote' ); ?></button>
	</form>
</section>
