<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;
?>
<div class="wcpt-raq-standalone" data-wcpt-raq-options>
	<?php if ( $product->is_type( 'variable' ) ) : ?>
		<?php foreach ( $product->get_variation_attributes() as $name => $values ) : ?>
			<div>
				<?php $field_id = wp_unique_id( 'wcpt-raq-option-' ); ?>
				<label for="<?php echo esc_attr( $field_id ); ?>"><?php echo esc_html( wc_attribute_label( $name, $product ) ); ?></label>
				<?php woocommerce_dropdown_variation_attribute_options( array( 'options' => $values, 'attribute' => $name, 'product' => $product, 'id' => $field_id ) ); ?>
			</div>
		<?php endforeach; ?>
	<?php endif; ?>
	<?php woocommerce_quantity_input( array( 'min_value' => 1, 'max_value' => $product->is_sold_individually() ? 1 : Quote_List::MAX_QUANTITY ), $product ); ?>
	<?php UI::button( $product, array( 'class' => 'button', 'context' => 'options' ) ); ?>
</div>
