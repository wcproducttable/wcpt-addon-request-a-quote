<?php
namespace WCPT\Quote;

defined('ABSPATH') || exit;
?>
<div class="wcpt-toggle-options" wcpt-model-key="request_a_quote" data-wcpt-anchor="request_a_quote">
	<div class="wcpt-editor-light-heading wcpt-toggle-label">
		<?php esc_html_e('Addon: Request a Quote', 'wcpt-request-a-quote'); ?> <?php wcpt_icon('chevron-down'); ?>
	</div>
	<div class="wcpt-editor-row-option">
		<p>
			<?php esc_html_e('Add the Request quote button to a table column and the Quote list to its navigation. Manage new requests in WooCommerce → Quotes. Unpaid quotes stay under Quotes; when a customer pays, the record moves to Orders automatically.', 'wcpt-request-a-quote'); ?>
		</p>
	</div>
	<?php
	$user_id = get_current_user_id();
	$dismissed = $user_id && get_user_meta( $user_id, 'wcpt_raq_onboarding_dismissed', true );
	if ( ! $dismissed ) :
		$page_ok = absint( Settings::get( 'page' ) ) > 0;
		$checks = array(
			$page_ok ? __( 'Quote page is set', 'wcpt-request-a-quote' ) : __( 'Choose a Quote page below (with [wcpt_quote_list])', 'wcpt-request-a-quote' ),
			__( 'Add Request quote / Quote list elements in your product table', 'wcpt-request-a-quote' ),
			__( 'Send a test request, then open WooCommerce → Quotes', 'wcpt-request-a-quote' ),
		);
		?>
		<div class="wcpt-editor-row-option wcpt-raq-onboarding">
			<label class="wcpt-editor-options-heading"><?php esc_html_e( 'Setup checklist', 'wcpt-request-a-quote' ); ?></label>
			<ul style="margin: 6px 0 8px 1.2em; list-style: disc;">
				<?php foreach ( $checks as $check ) : ?>
					<li><?php echo esc_html( $check ); ?></li>
				<?php endforeach; ?>
			</ul>
			<label>
				<input type="checkbox" name="wcpt_raq_dismiss_onboarding" value="1" onchange="if(this.checked){fetch('<?php echo esc_url( admin_url( 'admin-ajax.php?action=wcpt_raq_dismiss_onboarding' ) ); ?>',{credentials:'same-origin'}); this.closest('.wcpt-raq-onboarding').hidden=true;}">
				<?php esc_html_e( 'Hide this checklist', 'wcpt-request-a-quote' ); ?>
			</label>
		</div>
	<?php endif; ?>
	<?php
	$rules = array(
		'off' => __('Disabled', 'wcpt-request-a-quote'),
		'all' => __('All products', 'wcpt-request-a-quote'),
		'category' => __('Selected categories', 'wcpt-request-a-quote'),
		'outofstock' => __('Out-of-stock products', 'wcpt-request-a-quote'),
		'guest' => __('Guests only', 'wcpt-request-a-quote'),
	);
	foreach (array(
		'single' => __('Show on WooCommerce product pages', 'wcpt-request-a-quote'),
		'archive' => __('Show on WooCommerce shop and category pages', 'wcpt-request-a-quote'),
		'copy_cart' => __('Allow shoppers to copy their cart to the quote list', 'wcpt-request-a-quote'),
		'floating' => __('Show floating quote list button', 'wcpt-request-a-quote'),
		'hide_empty' => __('Hide floating button when the list is empty', 'wcpt-request-a-quote'),
		'subtotal' => __('Show an estimated subtotal when prices are visible', 'wcpt-request-a-quote'),
	) as $key => $label):
		?>
		<div class="wcpt-editor-row-option">
			<label>
				<input type="checkbox" wcpt-model-key="<?php echo esc_attr($key); ?>">
				<?php echo esc_html($label); ?>
			</label>
		</div>
	<?php endforeach; ?>
	<?php foreach (array(
		'position' => array(__('Floating button position', 'wcpt-request-a-quote'), array('left' => __('Left', 'wcpt-request-a-quote'), 'right' => __('Right', 'wcpt-request-a-quote'))),
		'added' => array(__('When an item is already in the list', 'wcpt-request-a-quote'), array('open' => __('Open the quote list', 'wcpt-request-a-quote'), 'increment' => __('Add the selected quantity again', 'wcpt-request-a-quote'))),
		'hide_price' => array(__('Hide catalog prices', 'wcpt-request-a-quote'), $rules),
		'hide_cart' => array(__('Hide and disable Add to cart', 'wcpt-request-a-quote'), $rules),
	) as $key => list($label, $choices)):
		?>
		<div class="wcpt-editor-row-option">
			<label><?php echo esc_html($label); ?>
				<select wcpt-model-key="<?php echo esc_attr($key); ?>">
					<?php foreach ($choices as $value => $text): ?>
						<option value="<?php echo esc_attr($value); ?>"><?php echo esc_html($text); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
		</div>
	<?php endforeach; ?>
	<?php
	$raq_categories = get_terms(array(
		'taxonomy' => 'product_cat',
		'hide_empty' => false,
		'orderby' => 'name',
		'order' => 'ASC',
	));
	if (is_wp_error($raq_categories)) {
		$raq_categories = array();
	}
	$raq_cat_by_parent = array();
	foreach ($raq_categories as $raq_term) {
		$raq_cat_by_parent[(int) $raq_term->parent][] = $raq_term;
	}
	$raq_flat_cats = array();
	$raq_walk_cats = static function ($parent_id, $depth) use (&$raq_walk_cats, &$raq_flat_cats, $raq_cat_by_parent) {
		if (empty($raq_cat_by_parent[$parent_id])) {
			return;
		}
		foreach ($raq_cat_by_parent[$parent_id] as $term) {
			$raq_flat_cats[] = array('term' => $term, 'depth' => $depth);
			$raq_walk_cats((int) $term->term_id, $depth + 1);
		}
	};
	$raq_walk_cats(0, 0);
	$raq_saved_ids = wp_parse_id_list(Settings::get('categories'));
	?>
	<div class="wcpt-editor-row-option wcpt-raq-cat-picker" data-wcpt-raq-cat-picker>
		<label>
			<?php esc_html_e('Selected product categories', 'wcpt-request-a-quote'); ?>
			<span class="wcpt-raq-cat-picker__meta" data-wcpt-raq-cat-meta></span>
		</label>
		<input type="hidden" wcpt-model-key="categories" data-wcpt-raq-cat-value
			value="<?php echo esc_attr(implode(',', $raq_saved_ids)); ?>">
		<div class="wcpt-raq-cat-picker__controls">
			<input type="search" class="wcpt-raq-cat-picker__search" data-wcpt-raq-cat-search
				placeholder="<?php esc_attr_e('Type to filter categories…', 'wcpt-request-a-quote'); ?>" autocomplete="off">
			<button type="button" class="button-link wcpt-raq-cat-picker__clear" data-wcpt-raq-cat-clear
				hidden><?php esc_html_e('Clear', 'wcpt-request-a-quote'); ?></button>
		</div>
		<div class="wcpt-raq-cat-picker__list" data-wcpt-raq-cat-list>
			<?php if (empty($raq_flat_cats)): ?>
				<p class="wcpt-raq-cat-picker__empty">
					<?php esc_html_e('No product categories found.', 'wcpt-request-a-quote'); ?></p>
			<?php else: ?>
				<?php foreach ($raq_flat_cats as $item):
					$term = $item['term'];
					$depth = $item['depth'];
					$checked = in_array((int) $term->term_id, $raq_saved_ids, true);
					?>
					<label class="wcpt-raq-cat-picker__item" data-wcpt-raq-cat-item
						data-search="<?php echo esc_attr(strtolower($term->name . ' ' . $term->slug . ' ' . $term->term_id)); ?>"
						style="padding-left: <?php echo (int) (8 + $depth * 18); ?>px;">
						<input type="checkbox" value="<?php echo (int) $term->term_id; ?>" <?php checked($checked); ?>>
						<span><?php echo esc_html($term->name); ?></span>
						<span class="wcpt-raq-cat-picker__count">(<?php echo (int) $term->count; ?>)</span>
					</label>
				<?php endforeach; ?>
				<p class="wcpt-raq-cat-picker__empty" data-wcpt-raq-cat-no-match hidden>
					<?php esc_html_e('No matching categories.', 'wcpt-request-a-quote'); ?></p>
			<?php endif; ?>
		</div>
	</div>
	<style>
		.wcpt-raq-cat-picker__controls {
			display: flex;
			align-items: center;
			gap: 8px;
			margin: 6px 0;
			max-width: 420px;
		}

		.wcpt-raq-cat-picker__search {
			flex: 1;
		}

		.wcpt-raq-cat-picker__meta {
			font-weight: 400;
			opacity: 0.7;
			margin-left: 6px;
			font-size: 12px;
		}

		.wcpt-raq-cat-picker__list {
			max-width: 420px;
			max-height: 220px;
			overflow-y: auto;
			border: 1px solid #dcdcde;
			border-radius: 4px;
			background: #fff;
			padding: 4px 0;
		}

		.wcpt-raq-cat-picker__item {
			display: flex !important;
			align-items: center;
			gap: 6px;
			padding: 5px 8px;
			margin: 0 !important;
			cursor: pointer;
			font-weight: 400 !important;
		}

		.wcpt-raq-cat-picker__item:hover {
			background: #f6f7f7;
		}

		.wcpt-raq-cat-picker__item[hidden] {
			display: none !important;
		}

		.wcpt-raq-cat-picker__count {
			opacity: 0.55;
			font-size: 12px;
		}

		.wcpt-raq-cat-picker__empty {
			margin: 8px 10px;
			opacity: 0.65;
			font-size: 12px;
		}
	</style>
	<script>
		(function ($) {
			$(function () {
				var $picker = $('[data-wcpt-raq-cat-picker]');
				if (!$picker.length) return;
				var $value = $picker.find('[data-wcpt-raq-cat-value]');
				var $search = $picker.find('[data-wcpt-raq-cat-search]');
				var $clear = $picker.find('[data-wcpt-raq-cat-clear]');
				var $meta = $picker.find('[data-wcpt-raq-cat-meta]');
				var $items = $picker.find('[data-wcpt-raq-cat-item]');
				var $noMatch = $picker.find('[data-wcpt-raq-cat-no-match]');

				function updateMeta(ids) {
					$meta.text(ids.length ? '(' + ids.length + ' selected)' : '');
					$clear.prop('hidden', !ids.length);
				}

				function syncFromValue() {
					var raw = String($value.val() || '');
					var ids = raw ? raw.split(',').map(function (s) { return s.trim(); }).filter(Boolean) : [];
					var set = {};
					ids.forEach(function (id) { set[id] = true; });
					$items.find('input[type="checkbox"]').each(function () {
						this.checked = !!set[String(this.value)];
					});
					updateMeta(ids);
				}

				function syncToValue() {
					var ids = [];
					$items.find('input[type="checkbox"]:checked').each(function () {
						ids.push(String(this.value));
					});
					$value.val(ids.join(',')).trigger('change');
					updateMeta(ids);
				}

				$items.on('change', 'input[type="checkbox"]', syncToValue);
				$clear.on('click', function () {
					$items.find('input[type="checkbox"]').prop('checked', false);
					syncToValue();
				});
				$search.on('input', function () {
					var q = String($(this).val() || '').trim().toLowerCase();
					var visible = 0;
					$items.each(function () {
						var hay = $(this).attr('data-search') || '';
						var show = !q || hay.indexOf(q) !== -1;
						this.hidden = !show;
						if (show) visible++;
					});
					$noMatch.prop('hidden', visible > 0);
				});

				// Sync after dominator_ui populates initial values.
				setTimeout(syncFromValue, 0);
				$value.on('wcpt_raq_sync', syncFromValue);
			});
		})(jQuery);
	</script>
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
		<label><?php esc_html_e('Allow quote option for stock statuses', 'wcpt-request-a-quote'); ?></label>
		<input type="hidden" wcpt-model-key="stock_statuses" data-wcpt-raq-stock-value value="<?php echo esc_attr(implode(',', $raq_saved_statuses)); ?>">
		<div style="display: flex; flex-wrap: wrap; gap: 12px; margin-top: 4px;">
			<?php foreach ($raq_stock_options as $status_key => $status_label): ?>
				<label style="display: inline-flex; align-items: center; gap: 4px; font-weight: 400; margin: 0;">
					<input type="checkbox" value="<?php echo esc_attr($status_key); ?>" <?php checked(in_array($status_key, $raq_saved_statuses, true)); ?>>
					<span><?php echo esc_html($status_label); ?></span>
				</label>
			<?php endforeach; ?>
		</div>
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
		<label><?php esc_html_e( 'Webhook URL (optional)', 'wcpt-request-a-quote' ); ?>
			<input type="url" wcpt-model-key="webhook_url" placeholder="https://example.com/hooks/quotes" class="widefat">
		</label>
		<small><?php esc_html_e( 'Receives queued events: quote.requested, quote.sent, quote.status_changed, quote.graduated. Delivery is asynchronous and never blocks checkout or admin.', 'wcpt-request-a-quote' ); ?></small>
	</div>
	<div class="wcpt-editor-row-option">
		<label><?php esc_html_e( 'Webhook secret (optional)', 'wcpt-request-a-quote' ); ?>
			<input type="text" wcpt-model-key="webhook_secret" autocomplete="off" class="widefat">
		</label>
		<small><?php esc_html_e( 'Sent as X-WCPT-RAQ-Signature (HMAC-SHA256 of the JSON body). Never logged.', 'wcpt-request-a-quote' ); ?></small>
	</div>
	<div class="wcpt-editor-row-option" wcpt-model-key="texts">
		<label class="wcpt-editor-options-heading">
			<?php esc_html_e('Labels & messages', 'wcpt-request-a-quote'); ?>
			<small><?php esc_html_e('Leave any field blank to use its default text.', 'wcpt-request-a-quote'); ?></small>
		</label>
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
			'submit_button' => __('Submit quote button', 'wcpt-request-a-quote'),
			'received_message' => __('Quote submitted message (placeholder: {reference})', 'wcpt-request-a-quote'),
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