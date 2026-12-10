<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;
if ( ! $product instanceof \WC_Product || ! Policy::eligible( $product ) ) {
	return;
}
UI::assets();
?>
<input type="checkbox" class="<?php echo esc_attr( 'wcpt-raq-select ' . $html_class ); ?>" data-wcpt-raq-select
	<?php UI::product_attributes( $product, 'table' ); ?>
	aria-label="<?php printf( esc_attr__( 'Select %s for quote', 'wcpt-request-a-quote' ), esc_attr( $product->get_name() ) ); ?>">
