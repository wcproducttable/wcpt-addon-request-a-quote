<?php
namespace WCPT\Quote;

defined('ABSPATH') || exit;
?>
<div class="wcpt-toggle-options" wcpt-model-key="request_a_quote" data-wcpt-anchor="request_a_quote">
	<div class="wcpt-editor-light-heading wcpt-toggle-label">
		<?php esc_html_e('Addon: Request a Quote', 'wcpt-request-a-quote'); ?> <?php wcpt_icon('chevron-down'); ?>
	</div>
	<div class="wcpt-editor-row-option">
		<label>
			<input type="checkbox" wcpt-model-key="enabled">
			<?php esc_html_e('Enable Request a Quote', 'wcpt-request-a-quote'); ?>
			<small><?php esc_html_e('Turn off to hide quote buttons and disable all quote facilities. Add the \'Request quote button\' to a table column. Manage new requests in WooCommerce → Quotes. Unpaid quotes stay under Quotes. When a customer pays, the record moves to Orders automatically.', 'wcpt-request-a-quote'); ?></small>
		</label>
	</div>
	<div class="wcpt-editor-row-option" wcpt-panel-condition="prop" wcpt-condition-prop="enabled"
		wcpt-condition-val="true">
		<?php
		$wcpt_raq_option_limit = 10000;
		$raq_saved_category_csv = (string) Settings::get('categories');
		if (wp_count_terms(array('taxonomy' => 'product_cat', 'hide_empty' => false)) < $wcpt_raq_option_limit):
			$wcpt_category_select = wp_dropdown_categories(
				array(
					'echo' => 0,
					'value_field' => 'slug',
					'taxonomy' => 'product_cat',
					'hierarchical' => 1,
					'name' => '',
					'id' => '',
					'class' => '',
					'selected' => -1,
					'show_option_none' => '',
				)
			);
			$wcpt_category_select = str_replace('<select ', '<select multiple ', $wcpt_category_select);
			?>
			<div class="wcpt-editor-row-option" data-wcpt-raq-category-picker>
				<label><?php esc_html_e('Product categories', 'wcpt-request-a-quote'); ?></label>
				<input type="hidden" wcpt-model-key="categories" value="<?php echo esc_attr($raq_saved_category_csv); ?>">
				<?php echo $wcpt_category_select; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core dropdown markup. ?>
				<small style="margin-top: .25em; display: block;">
					<?php esc_html_e('If none are selected, quote options apply to all products. Selected categories also include their subcategories.', 'wcpt-request-a-quote'); ?>
				</small>
			</div>
			<script>
				(function ($) {
					$(function () {
						var $row = $('[data-wcpt-raq-category-picker]');
						if (!$row.length) return;
						var $value = $row.find('[wcpt-model-key="categories"]');
						var $select = $row.find('select[multiple]');

						function slugsFromValue() {
							var raw = String($value.val() || '');
							return raw ? raw.split(',').map(function (s) { return s.trim(); }).filter(Boolean) : [];
						}
						function syncToSelect() {
							$select.val(slugsFromValue());
							if ($select.data('select2')) {
								$select.trigger('change.select2');
							}
						}
						function syncToValue() {
							var picked = $select.val();
							var slugs = Array.isArray(picked) ? picked : (picked ? [picked] : []);
							$value.val(slugs.join(',')).trigger('change');
						}
						$select.on('change', syncToValue);
						if ($.fn.select2) {
							$select.select2({
								multiple: true,
								closeOnSelect: false,
								width: '100%',
							});
						}
						setTimeout(syncToSelect, 0);
						$value.on('change', syncToSelect);
					});
				})(jQuery);
			</script>
		<?php else: ?>
			<div class="wcpt-editor-row-option">
				<input type="hidden" wcpt-model-key="categories" value="<?php echo esc_attr($raq_saved_category_csv); ?>">
				<small><?php esc_html_e('Too many product categories to list here. With none selected, quote options apply to all products.', 'wcpt-request-a-quote'); ?></small>
			</div>
		<?php endif; ?>
		<?php
		$raq_stock_options = function_exists('wc_get_product_stock_status_options')
			? wc_get_product_stock_status_options()
			: array(
				'instock' => __('In stock', 'woocommerce'),
				'outofstock' => __('Out of stock', 'woocommerce'),
				'onbackorder' => __('On backorder', 'woocommerce'),
			);
		$raq_saved_statuses = array_filter(explode(',', (string) Settings::get('stock_statuses')));
		?>
		<div class="wcpt-editor-row-option" data-wcpt-raq-stock-picker>
			<label><?php esc_html_e('Stock statuses', 'wcpt-request-a-quote'); ?></label>
			<input type="hidden" wcpt-model-key="stock_statuses" data-wcpt-raq-stock-value
				value="<?php echo esc_attr(implode(',', $raq_saved_statuses)); ?>">
			<div style="display: flex; flex-wrap: wrap; gap: 12px; margin-top: 4px;">
				<?php foreach ($raq_stock_options as $status_key => $status_label): ?>
					<label style="display: inline-flex; align-items: center; gap: 4px; font-weight: 400; margin: 0;">
						<input type="checkbox" value="<?php echo esc_attr($status_key); ?>" <?php checked(in_array($status_key, $raq_saved_statuses, true)); ?>>
						<span><?php echo esc_html($status_label); ?></span>
					</label>
				<?php endforeach; ?>
			</div>
			<small><?php esc_html_e('Quote buttons are offered only for products with a checked stock status.', 'wcpt-request-a-quote'); ?></small>
		</div>
		<script>
			(function ($) {
				$(function () {
					var $picker = $('[data-wcpt-raq-stock-picker]');
					if (!$picker.length) return;
					var $value = $picker.find('[data-wcpt-raq-stock-value]');
					var $boxes = $picker.find('input[type="checkbox"]');
					function syncFromValue() {
						var raw = String($value.val() || '');
						var list = raw ? raw.split(',').map(function (s) { return s.trim(); }).filter(Boolean) : [];
						$boxes.each(function () { this.checked = list.indexOf(String(this.value)) !== -1; });
					}
					$boxes.on('change', function () {
						var list = [];
						$boxes.filter(':checked').each(function () { list.push(String(this.value)); });
						$value.val(list.join(',')).trigger('change');
					});
					setTimeout(syncFromValue, 0);
				});
			})(jQuery);
		</script>
		<?php
		foreach (array(
			'single' => __('Show quote button on product pages', 'wcpt-request-a-quote'),
			'archive' => __('Show quote button on shop and category pages', 'wcpt-request-a-quote'),
			'copy_cart' => __('Allow shoppers to copy their cart to the quote list', 'wcpt-request-a-quote'),
		) as $key => $label):
			?>
			<div class="wcpt-editor-row-option">
				<label>
					<input type="checkbox" wcpt-model-key="<?php echo esc_attr($key); ?>">
					<?php echo esc_html($label); ?>
				</label>
			</div>
		<?php endforeach; ?>
		<div class="wcpt-editor-row-option">
			<label>
				<input type="checkbox" wcpt-model-key="floating">
				<?php esc_html_e('Show floating quote list button when products are in list', 'wcpt-request-a-quote'); ?>
			</label>
		</div>
		<div class="wcpt-editor-row-option">
			<label>
				<input type="checkbox" wcpt-model-key="subtotal">
				<?php esc_html_e('Show an estimated subtotal when prices are visible', 'wcpt-request-a-quote'); ?>
			</label>
		</div>
		<div class="wcpt-editor-row-option">
			<label>
				<input type="checkbox" wcpt-model-key="hide_price">
				<?php esc_html_e('Hide catalog prices', 'wcpt-request-a-quote'); ?>
				<small><?php esc_html_e('Applies to products that match the category and stock rules above.', 'wcpt-request-a-quote'); ?></small>
			</label>
		</div>
		<div class="wcpt-editor-row-option">
			<label>
				<input type="checkbox" wcpt-model-key="hide_cart">
				<?php esc_html_e('Hide and disable Add to cart', 'wcpt-request-a-quote'); ?>
				<small><?php esc_html_e('Applies to products that match the category and stock rules above.', 'wcpt-request-a-quote'); ?></small>
			</label>
		</div>
		<div class="wcpt-editor-row-option">
			<label><?php esc_html_e('Quote page', 'wcpt-request-a-quote'); ?>
				<?php echo str_replace('<select ', '<select wcpt-model-key="page" ', wp_dropdown_pages(array(
					'echo' => false,
					'name' => 'wcpt_raq_page',
					'show_option_none' => __('None — use the drawer', 'wcpt-request-a-quote'),
					'option_none_value' => '0',
				))); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core dropdown markup. ?>
			</label>
			<small><?php esc_html_e('The selected page must contain the shortcode [wcpt_quote_list].', 'wcpt-request-a-quote'); ?></small>
		</div>
		<div class="wcpt-editor-row-option">
			<label>
				<input type="checkbox" wcpt-model-key="webhook_enabled">
				<?php esc_html_e('Enable outbound webhook', 'wcpt-request-a-quote'); ?>
				<small><?php esc_html_e('Receives queued events: quote.requested, quote.sent, quote.status_changed, quote.graduated. Delivery is asynchronous and never blocks checkout or admin.', 'wcpt-request-a-quote'); ?></small>
			</label>
			<div class="wcpt-editor-row-option" wcpt-panel-condition="prop" wcpt-condition-prop="webhook_enabled"
				wcpt-condition-val="true">
				<label><?php esc_html_e('Webhook URL', 'wcpt-request-a-quote'); ?>
					<input type="url" wcpt-model-key="webhook_url" placeholder="https://example.com/hooks/quotes" class="widefat">
				</label>
			</div>
			<div class="wcpt-editor-row-option" wcpt-panel-condition="prop" wcpt-condition-prop="webhook_enabled"
				wcpt-condition-val="true">
				<label><?php esc_html_e('Webhook secret', 'wcpt-request-a-quote'); ?>
					<input type="text" wcpt-model-key="webhook_secret" autocomplete="off" class="widefat">
				</label>
				<small><?php esc_html_e('Sent as X-WCPT-RAQ-Signature (HMAC-SHA256 of the JSON body). Never logged.', 'wcpt-request-a-quote'); ?></small>
			</div>
		</div>
		<div class="wcpt-editor-row-option">
			<div class="wcpt-toggle-options wcpt-editor-row-option" wcpt-model-key="texts">
				<div class="wcpt-editor-light-heading wcpt-toggle-label">
					<?php esc_html_e('Labels & messages', 'wcpt-request-a-quote'); ?>
					<?php wcpt_icon('chevron-down'); ?>
				</div>
				<div class="wcpt-editor-row-option">
					<small><?php esc_html_e('Leave any field blank to use its default text.', 'wcpt-request-a-quote'); ?></small>
				</div>
				<?php
				$text_labels = array(
					'floating_label' => __('Floating quote list button', 'wcpt-request-a-quote'),
					'drawer_title' => __('Quote drawer title', 'wcpt-request-a-quote'),
					'add_to_quote' => __('Add to quote button', 'wcpt-request-a-quote'),
					'adding_to_quote' => __('Adding to quote button', 'wcpt-request-a-quote'),
					'added_to_quote' => __('Added to quote button', 'wcpt-request-a-quote'),
					'added_toast' => __('Added notification (placeholder: {product})', 'wcpt-request-a-quote'),
					'empty_list' => __('Empty quote list message', 'wcpt-request-a-quote'),
					'add_note' => __('Add item note toggle', 'wcpt-request-a-quote'),
					'note_placeholder' => __('Item note placeholder', 'wcpt-request-a-quote'),
					'clear_list' => __('Clear quote list link', 'wcpt-request-a-quote'),
					'clear_confirm' => __('Clear quote list confirmation popup', 'wcpt-request-a-quote'),
					'open_quote_page' => __('Open full quote page link', 'wcpt-request-a-quote'),
					'estimated_total' => __('Estimated total label', 'wcpt-request-a-quote'),
					'price_each' => __('Unit price format (placeholder: {price})', 'wcpt-request-a-quote'),
					'form_heading' => __('Quote form heading', 'wcpt-request-a-quote'),
					'form_subtitle' => __('Quote form subtitle', 'wcpt-request-a-quote'),
					'field_name' => __('Quote form: Name label', 'wcpt-request-a-quote'),
					'field_email' => __('Quote form: Email label', 'wcpt-request-a-quote'),
					'field_phone' => __('Quote form: Phone label', 'wcpt-request-a-quote'),
					'field_company' => __('Quote form: Company label', 'wcpt-request-a-quote'),
					'field_message' => __('Quote form: Message label', 'wcpt-request-a-quote'),
					'submit_button' => __('Submit quote button', 'wcpt-request-a-quote'),
					'received_title' => __('Quote received heading', 'wcpt-request-a-quote'),
					'received_lead' => __('Quote received message', 'wcpt-request-a-quote'),
					'received_reference' => __('Quote received: Reference label', 'wcpt-request-a-quote'),
					'received_items' => __('Quote received: Products label', 'wcpt-request-a-quote'),
					'received_message' => __('Quote received fallback (placeholder: {reference})', 'wcpt-request-a-quote'),
					'bulk_add_button' => __('Bulk add selected button', 'wcpt-request-a-quote'),
					'bulk_added_toast' => __('Bulk added notification', 'wcpt-request-a-quote'),
					'choose_options' => __('Choose variation options message', 'wcpt-request-a-quote'),
					'bulk_choose_options' => __('Bulk choose options message', 'wcpt-request-a-quote'),
					'cleared_toast' => __('Quote list cleared message', 'wcpt-request-a-quote'),
					'removed_toast' => __('Item removed message', 'wcpt-request-a-quote'),
					'copied_toast' => __('Cart copied message', 'wcpt-request-a-quote'),
				);
				$text_defaults = Settings::texts_schema();
				foreach ($text_labels as $text_key => $text_label):
					?>
					<div class="wcpt-editor-row-option">
						<label>
							<?php echo esc_html($text_label); ?>
							<input type="text" wcpt-model-key="<?php echo esc_attr($text_key); ?>"
								placeholder="<?php echo esc_attr($text_defaults[$text_key]); ?>">
						</label>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
	</div>
</div>