<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;
?>
<div class="wcpt-toggle-options" wcpt-model-key="request_a_quote" data-wcpt-anchor="request_a_quote">
	<div class="wcpt-editor-light-heading wcpt-toggle-label">
		<?php esc_html_e( 'Addon: Request a Quote', 'wcpt-request-a-quote' ); ?> <?php wcpt_icon( 'chevron-down' ); ?>
	</div>
	<div class="wcpt-editor-row-option">
		<p><?php esc_html_e( 'Add the Request quote button to a table column and the Quote list to its navigation. Manage new requests in WooCommerce → Orders → Quotes.', 'wcpt-request-a-quote' ); ?></p>
	</div>
	<?php
	$rules = array(
		'off'        => __( 'Disabled', 'wcpt-request-a-quote' ),
		'all'        => __( 'All products', 'wcpt-request-a-quote' ),
		'category'   => __( 'Selected categories', 'wcpt-request-a-quote' ),
		'outofstock' => __( 'Out-of-stock products', 'wcpt-request-a-quote' ),
		'guest'      => __( 'Guests only', 'wcpt-request-a-quote' ),
	);
	foreach ( array(
		'single'     => __( 'Show on WooCommerce product pages', 'wcpt-request-a-quote' ),
		'archive'    => __( 'Show on WooCommerce shop and category pages', 'wcpt-request-a-quote' ),
		'copy_cart'  => __( 'Allow shoppers to copy their cart to the quote list', 'wcpt-request-a-quote' ),
		'floating'   => __( 'Show floating quote list button', 'wcpt-request-a-quote' ),
		'hide_empty' => __( 'Hide floating button when the list is empty', 'wcpt-request-a-quote' ),
		'subtotal'   => __( 'Show an estimated subtotal when prices are visible', 'wcpt-request-a-quote' ),
	) as $key => $label ) :
		?>
		<div class="wcpt-editor-row-option">
			<label>
				<input type="checkbox" wcpt-model-key="<?php echo esc_attr( $key ); ?>">
				<?php echo esc_html( $label ); ?>
			</label>
		</div>
	<?php endforeach; ?>
	<?php foreach ( array(
		'position'   => array( __( 'Floating button position', 'wcpt-request-a-quote' ), array( 'left' => __( 'Left', 'wcpt-request-a-quote' ), 'right' => __( 'Right', 'wcpt-request-a-quote' ) ) ),
		'added'      => array( __( 'When an item is already in the list', 'wcpt-request-a-quote' ), array( 'open' => __( 'Open the quote list', 'wcpt-request-a-quote' ), 'increment' => __( 'Add the selected quantity again', 'wcpt-request-a-quote' ) ) ),
		'hide_price' => array( __( 'Hide catalog prices', 'wcpt-request-a-quote' ), $rules ),
		'hide_cart'  => array( __( 'Hide and disable Add to cart', 'wcpt-request-a-quote' ), $rules ),
	) as $key => list( $label, $choices ) ) :
		?>
		<div class="wcpt-editor-row-option">
			<label><?php echo esc_html( $label ); ?>
				<select wcpt-model-key="<?php echo esc_attr( $key ); ?>">
					<?php foreach ( $choices as $value => $text ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $text ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
		</div>
	<?php endforeach; ?>
	<div class="wcpt-editor-row-option">
		<label><?php esc_html_e( 'Selected product category IDs (comma-separated)', 'wcpt-request-a-quote' ); ?> <input type="text" wcpt-model-key="categories"></label>
	</div>
	<div class="wcpt-editor-row-option">
		<label><?php esc_html_e( 'Quote page', 'wcpt-request-a-quote' ); ?>
			<?php echo str_replace( '<select ', '<select wcpt-model-key="page" ', wp_dropdown_pages( array(
				'echo' => false, 'name' => 'wcpt_raq_page', 'show_option_none' => __( 'None — use the drawer', 'wcpt-request-a-quote' ), 'option_none_value' => '0',
			) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core dropdown markup. ?>
		</label>
		<small><?php esc_html_e( 'The selected page must contain [wcpt_quote_list].', 'wcpt-request-a-quote' ); ?></small>
	</div>
</div>
