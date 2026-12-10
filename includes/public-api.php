<?php
use WCPT\Quote\Quote_List;
use WCPT\Quote\Quote_Orders;
use WCPT\Quote\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * Read the public integration representation of a quote.
 *
 * This helper is for trusted PHP callers. Apply your own capability/ownership
 * checks before exposing any result to a visitor.
 *
 * @since 1.0.0
 * @param int $id WooCommerce order ID.
 * @return array|WP_Error Redacted quote data or wcpt_raq_not_found.
 */
function wcpt_raq_get_quote( int $id ) {
	$order = $id > 0 ? wc_get_order( $id ) : false;
	if ( ! Quote_Orders::is_quote( $order ) ) {
		return Quote_List::error( 'not_found', __( 'Quote not found.', 'wcpt-request-a-quote' ), 404 );
	}
	return Rest::format( $order );
}
