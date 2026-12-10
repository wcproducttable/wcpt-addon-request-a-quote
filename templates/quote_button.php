<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;

if ( $product instanceof \WC_Product ) {
	UI::button( $product, array(
		'text'       => $text ?? '',
		'adding_text' => $adding_text ?? '',
		'added_text' => $added_text ?? '',
		'icon'       => $icon ?? '',
		'adding_icon' => $adding_icon ?? 'loader',
		'added_icon' => $added_icon ?? 'check',
		'class'      => 'wcpt-raq-table-button ' . $html_class,
		'context'    => 'table',
	) );
}
