<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;

if ( ! $product instanceof \WC_Product || ! Policy::eligible( $product ) ) {
	return;
}

UI::assets();

$text        = ! empty( $text ) ? $text : __( 'Add to quote', 'wcpt-request-a-quote' );
$adding_text = ! empty( $adding_text ) ? $adding_text : $text;
$added_text  = ! empty( $added_text ) ? $added_text : $text;
$icon        = ! empty( $icon ) && 'none' !== $icon ? $icon : '';
$element_id  = ! empty( $id ) ? $id : 'raq';
$href        = Settings::page_url() ?: '#';
$extra_class = ! empty( $html_class ) ? $html_class : '';

$label = array(
	array(
		'id'       => $element_id . '-label',
		'style'    => array(),
		'elements' => array(),
		'type'     => 'row',
	),
);

if ( is_string( $icon ) && preg_match( '/^[a-z0-9-]+$/D', $icon ) && file_exists( WCPT_PLUGIN_PATH . 'assets/feather/' . $icon . '.svg' ) ) {
	$label[0]['elements'][] = array(
		'name'  => $icon,
		'style' => array(),
		'type'  => 'icon',
		'id'    => $element_id . '-label-icon',
	);
}

$label[0]['elements'][] = array(
	'text'  => $text,
	'style' => array(),
	'type'  => 'text',
	'id'    => $element_id . '-label-text',
);
?>
<a class="<?php echo esc_attr( trim( 'wcpt-button wcpt-noselect wcpt-button-quote wcpt-raq-add ' . $extra_class . ' no-prefetch no-prerender' ) ); ?>"
	data-wcpt-link-code="quote"
	href="<?php echo esc_url( $href ); ?>"
	target="_self"
	rel="nofollow"
	data-wcpt-raq-add
	<?php UI::product_attributes( $product, 'table' ); ?>
	data-label="<?php echo esc_attr( $text ); ?>"
	data-adding-label="<?php echo esc_attr( $adding_text ); ?>"
	data-added-label="<?php echo esc_attr( $added_text ); ?>"
	data-wcpt-raq-state="default">
	<span class="wcpt-button-label"><?php echo wcpt_parse_2( $label ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered by WCPT element parser. ?></span>
	<i class="wcpt-cart-badge-number" data-wcpt-raq-badge hidden></i>
	<i class="wcpt-cart-badge-refresh" data-wcpt-raq-spinner hidden aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-loader"><line x1="12" y1="2" x2="12" y2="6"></line><line x1="12" y1="18" x2="12" y2="22"></line><line x1="4.93" y1="4.93" x2="7.76" y2="7.76"></line><line x1="16.24" y1="16.24" x2="19.07" y2="19.07"></line><line x1="2" y1="12" x2="6" y2="12"></line><line x1="18" y1="12" x2="22" y2="12"></line><line x1="4.93" y1="19.07" x2="7.76" y2="16.24"></line><line x1="16.24" y1="7.76" x2="19.07" y2="4.93"></line></svg></i>
</a>
