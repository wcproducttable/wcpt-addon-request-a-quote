<?php defined( 'ABSPATH' ) || exit; ?>
<div class="wcpt-editor-row-option">
	<label><?php esc_html_e( 'Quote list label', 'wcpt-request-a-quote' ); ?> <input type="text" wcpt-model-key="text"></label>
</div>
<div class="wcpt-editor-row-option">
	<label><?php esc_html_e( 'Open', 'wcpt-request-a-quote' ); ?>
		<select wcpt-model-key="destination">
			<option value="drawer"><?php esc_html_e( 'Quote drawer', 'wcpt-request-a-quote' ); ?></option>
			<option value="page"><?php esc_html_e( 'Quote page', 'wcpt-request-a-quote' ); ?></option>
		</select>
	</label>
</div>
