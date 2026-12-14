<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;
?>
<section class="wcpt-raq-list" data-wcpt-raq-list>
	<noscript><p><?php esc_html_e( 'Enable JavaScript to manage and submit your quote list.', 'wcpt-request-a-quote' ); ?></p></noscript>
	<p data-raq-loading><?php esc_html_e( 'Loading your quote list…', 'wcpt-request-a-quote' ); ?></p>
	<p data-raq-empty tabindex="-1" hidden><?php echo esc_html( Settings::text( 'empty_list' ) ); ?></p>
	<div class="wcpt-raq-receipt" data-raq-receipt tabindex="-1" hidden role="status"></div>
	<p data-raq-message role="alert" hidden></p>
	<ul data-raq-items></ul>
	<template data-raq-line>
		<li class="wcpt-raq-line">
			<img width="56" height="56" alt="" loading="lazy" hidden>
			<div class="wcpt-raq-line-fields">
				<div class="wcpt-raq-line-top">
					<div class="wcpt-raq-line-info">
						<a class="wcpt-raq-line-name" data-raq-name target="_blank" rel="noopener noreferrer"></a>
						<small class="wcpt-raq-line-options" data-raq-options></small>
						<small class="wcpt-raq-line-unit-price" data-raq-unit-price hidden></small>
					</div>
					<div class="wcpt-raq-line-controls">
						<div class="wcpt-raq-qty-stepper">
							<span role="button" tabindex="0" class="wcpt-raq-step" data-raq-step="-1" aria-label="<?php esc_attr_e( 'Decrease quantity', 'wcpt-request-a-quote' ); ?>">−</span>
							<input type="number" step="any" min="0.000001" inputmode="decimal" data-raq-quantity aria-label="<?php esc_attr_e( 'Quantity', 'wcpt-request-a-quote' ); ?>" required>
							<span role="button" tabindex="0" class="wcpt-raq-step" data-raq-step="1" aria-label="<?php esc_attr_e( 'Increase quantity', 'wcpt-request-a-quote' ); ?>">+</span>
						</div>
						<strong class="wcpt-raq-line-total" data-raq-line-total hidden></strong>
						<span role="button" tabindex="0" class="wcpt-raq-remove" data-raq-remove aria-label="<?php esc_attr_e( 'Remove', 'wcpt-request-a-quote' ); ?>" title="<?php esc_attr_e( 'Remove', 'wcpt-request-a-quote' ); ?>"><?php wcpt_icon( 'trash-2' ); ?></span>
					</div>
				</div>
				<details class="wcpt-raq-note-toggle">
					<summary><?php wcpt_icon( 'edit' ); ?><span><?php echo esc_html( Settings::text( 'add_note' ) ); ?></span></summary>
					<textarea aria-label="<?php esc_attr_e( 'Item note', 'wcpt-request-a-quote' ); ?>" data-raq-note maxlength="500" rows="2" placeholder="<?php echo esc_attr( Settings::text( 'note_placeholder' ) ); ?>"></textarea>
				</details>
			</div>
		</li>
	</template>
	<div class="wcpt-raq-actions" data-raq-actions>
		<span class="wcpt-raq-manage" data-raq-manage hidden>
			<span role="button" tabindex="0" class="wcpt-raq-clear-toggle" data-raq-clear><?php wcpt_icon( 'refresh-cw' ); ?><span><?php echo esc_html( Settings::text( 'clear_list' ) ); ?></span></span>
		</span>
		<?php if ( ! empty( $in_drawer ) && Settings::page_url() ) : ?>
			<span class="wcpt-raq-actions-sep" aria-hidden="true">|</span>
			<a class="wcpt-raq-page-link" href="<?php echo esc_url( Settings::page_url() ); ?>"><?php wcpt_icon( 'external-link' ); ?><span><?php echo esc_html( Settings::text( 'open_quote_page' ) ); ?></span></a>
		<?php endif; ?>
	</div>
	<p class="wcpt-raq-subtotal" data-raq-subtotal hidden>
		<span class="wcpt-raq-subtotal-label"><?php wcpt_icon( 'tag' ); ?><span><?php echo esc_html( Settings::text( 'estimated_total' ) ); ?></span></span>
		<strong></strong>
	</p>
	<form class="wcpt-raq-form" data-raq-form hidden>
		<div class="wcpt-raq-form-head">
			<h3><?php echo esc_html( Settings::text( 'form_heading' ) ); ?></h3>
			<p><?php echo esc_html( Settings::text( 'form_subtitle' ) ); ?></p>
		</div>
		<div class="wcpt-raq-form-grid">
			<?php foreach ( UI::fields() as $key => $field ) : ?>
				<label class="wcpt-raq-field<?php echo 'textarea' === $field['type'] ? ' wcpt-raq-field--full' : ''; ?>">
					<span><?php echo esc_html( $field['label'] ); ?><?php echo $field['required'] ? ' *' : ''; ?></span>
					<?php if ( 'textarea' === $field['type'] ) : ?>
						<textarea name="<?php echo esc_attr( $key ); ?>" maxlength="<?php echo esc_attr( $field['limit'] ); ?>" rows="3" <?php echo $field['required'] ? 'required' : ''; ?>></textarea>
					<?php else : ?>
						<input type="<?php echo esc_attr( $field['type'] ); ?>" name="<?php echo esc_attr( $key ); ?>" maxlength="<?php echo esc_attr( $field['limit'] ); ?>"
							autocomplete="<?php echo esc_attr( $field['autocomplete'] ); ?>" <?php echo $field['required'] ? 'required' : ''; ?>>
					<?php endif; ?>
				</label>
			<?php endforeach; ?>
		</div>
		<label class="wcpt-raq-trap" aria-hidden="true"><?php esc_html_e( 'Leave blank', 'wcpt-request-a-quote' ); ?>
			<input name="website" type="text" autocomplete="off" tabindex="-1">
		</label>
		<button class="button alt wcpt-raq-submit" type="submit"><?php wcpt_icon( 'send' ); ?><span><?php echo esc_html( Settings::text( 'submit_button' ) ); ?></span></button>
	</form>
</section>
