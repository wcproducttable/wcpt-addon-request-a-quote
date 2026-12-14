<?php
/**
 * Run on a disposable Local/staging copy: wp eval-file path/to/tests/smoke.php
 * Run with WCPT_RAQ_HPOS=1 to exercise HPOS. On a legacy-only site the
 * script creates and removes uniquely named HPOS fixture tables.
 * The script removes its fixtures in finally. Email is intercepted by default.
 * WCPT_RAQ_MAILPIT=1 sends only uniquely tagged fixture messages to Local
 * Mailpit at 127.0.0.1:10149, with .invalid recipients.
 */

use WCPT\Quote\Counts;
use WCPT\Quote\Policy;
use WCPT\Quote\Product_Table;
use WCPT\Quote\Quote_List;
use WCPT\Quote\Quote_Orders;
use WCPT\Quote\Settings;
use WCPT\Quote\Spam;
use WCPT\Quote\Storefront;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

$assert = static function ( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
};
$assert( function_exists( 'wcpt_raq_get_quote' ) && 'local' === wp_get_environment_type(), 'Activate the addon on a Local test site first.' );

// Prior QA traffic can leave IP rate-limit transients that fail submit assertions.
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%_transient_wcpt_raq_rl_%' OR option_name LIKE '%_transient_timeout_wcpt_raq_rl_%'" );

$settings = apply_filters( 'wcpt_settings', array( Settings::KEY => array(
	'single' => 'yes', 'archive' => 'no', 'floating' => 'no', 'position' => 'left',
) ), 'edit' );
$quote_settings = $settings[ Settings::KEY ];
$assert( true === $quote_settings['single'] && false === $quote_settings['archive'] &&
	false === $quote_settings['floating'], 'Legacy settings did not hydrate as WCPT checkboxes.' );
$settings[ Settings::KEY ]['single'] = false;
$settings[ Settings::KEY ]['archive'] = true;
$saved = json_decode( stripslashes( apply_filters( 'wcpt_global_settings', addslashes( wp_json_encode( $settings ) ) ) ), true );
$assert( false === $saved[ Settings::KEY ]['single'] && true === $saved[ Settings::KEY ]['archive'] &&
	'left' === $saved[ Settings::KEY ]['position'], 'Saving checkboxes did not preserve both boolean values and the selected position.' );
ob_start();
Settings::panel();
$panel = ob_get_clean();
$assert(
	false !== strpos( $panel, 'class="wcpt-editor-light-heading wcpt-toggle-label"' ) &&
	false !== strpos( $panel, 'data-wcpt-anchor="request_a_quote"' ) &&
	false !== strpos( $panel, 'wcpt-model-key="enabled"' ) &&
	false !== strpos( $panel, 'wcpt-model-key="single"' ) &&
	false !== strpos( $panel, 'wcpt-model-key="hide_price"' ) &&
	false !== strpos( $panel, 'wcpt-model-key="hide_cart"' ) &&
	false !== strpos( $panel, 'wcpt-model-key="webhook_enabled"' ) &&
	false !== strpos( $panel, 'wcpt-model-key="webhook_url"' ) &&
	false === strpos( $panel, 'wcpt-raq-onboarding' ) &&
	false === strpos( $panel, 'When an item is already in the list' ) &&
	false === strpos( $panel, 'Hide floating button when the list is empty' ) &&
	false !== strpos( $panel, 'Show floating quote list button when products are in list' ) &&
	false !== strpos( $panel, 'Labels &amp; messages' ) &&
	false !== strpos( $panel, 'moves to Orders' ),
	'The global settings panel does not match the WCPT addon conventions.'
);
// Count only core boolean settings bound to wcpt-model-key (not category/stock/onboarding).
preg_match_all( '/<input[^>]+type="checkbox"[^>]*wcpt-model-key=/', $panel, $model_boxes );
$assert( 9 === count( $model_boxes[0] ), 'Expected nine core boolean settings checkboxes with wcpt-model-key.' );

$full = wcpt_get_settings_data();
$truncated = array(
	Settings::KEY => array( 'single' => true ),
	'version'     => $full['version'] ?? WCPT_VERSION,
);
$merged = json_decode( stripslashes( apply_filters( 'wcpt_global_settings', addslashes( wp_json_encode( $truncated ) ) ) ), true );
$assert(
	is_array( $merged ) &&
	! empty( $merged['archive_override'] ) &&
	isset( $merged[ Settings::KEY ]['single'] ) &&
	true === $merged[ Settings::KEY ]['single'],
	'Truncated global save must not wipe other WCPT settings keys.'
);

$hpos = '1' === getenv( 'WCPT_RAQ_HPOS' );
if ( $hpos ) {
	global $wpdb;
	$store = wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableDataStore::class );
	$table = $store::get_orders_table_name();
	if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
		$mapping = array();
		$test_prefix = 'raq_' . substr( wp_generate_uuid4(), 0, 8 ) . '_';
		foreach ( array_filter( array_map( 'trim', explode( ';', $store->get_database_schema() ) ) ) as $ddl ) {
			preg_match( '/^CREATE TABLE ([a-zA-Z0-9_]+)/', $ddl, $match );
			$assert( ! empty( $match[1] ), 'Unexpected HPOS schema definition.' );
			$test_table = $test_prefix . $match[1];
			$assert( false !== $wpdb->query( preg_replace( '/^CREATE TABLE \w+/', 'CREATE TABLE ' . $test_table, $ddl ) ), 'Could not create HPOS fixture table.' );
			$mapping[ $match[1] ] = $test_table;
		}
		$rewrite = static function ( $sql ) use ( $mapping ) {
			return preg_replace_callback( '/\b(?:' . implode( '|', array_keys( $mapping ) ) . ')\b/', static function ( $match ) use ( $mapping ) {
				return $mapping[ $match[0] ];
			}, $sql );
		};
		add_filter( 'query', $rewrite );
		register_shutdown_function( static function () use ( $wpdb, $mapping, $rewrite ) {
			remove_filter( 'query', $rewrite );
			foreach ( $mapping as $table ) {
				$wpdb->query( "DROP TABLE IF EXISTS `$table`" );
			}
		} );
	}
}
add_filter( 'pre_option_woocommerce_custom_orders_table_enabled', static function () use ( $hpos ) { return $hpos ? 'yes' : 'no'; } );
add_filter( 'pre_option_woocommerce_custom_orders_table_data_sync_enabled', static function () { return 'no'; } );
$suffix = substr( wp_generate_uuid4(), 0, 8 );
$email_address = 'buyer-' . $suffix . '@example.invalid';
$staff_address = 'staff-' . $suffix . '@example.invalid';
$mailpit = '1' === getenv( 'WCPT_RAQ_MAILPIT' );
$mail_tag = '[RAQ-' . $suffix . '] ';
$messages = array();
if ( $mailpit ) {
	add_filter( 'woocommerce_email_recipient_wcpt_raq_admin', static function () use ( $staff_address ) { return $staff_address; } );
	foreach ( array( 'admin', 'received', 'sent' ) as $kind ) {
		add_filter( 'woocommerce_email_subject_wcpt_raq_' . $kind, static function ( $subject ) use ( $mail_tag ) {
			return $mail_tag . $subject;
		} );
	}
	add_action( 'phpmailer_init', static function ( $mailer ) {
		$mailer->isSMTP();
		$mailer->Host = '127.0.0.1';
		$mailer->Port = 10149;
		$mailer->SMTPAuth = false;
		$mailer->SMTPSecure = '';
		$mailer->SMTPAutoTLS = false;
		$mailer->clearCCs();
		$mailer->clearBCCs();
	}, PHP_INT_MAX );
	WP_CLI::log( 'Local Mailpit fixture tag: ' . trim( $mail_tag ) );
}
add_filter( 'pre_wp_mail', static function ( $pre, $data ) use ( &$messages, $mailpit, $mail_tag, $email_address, $staff_address, $assert ) {
	$messages[] = $data;
	if ( $mailpit && 0 === strpos( $data['subject'], $mail_tag ) ) {
		$to = (array) $data['to'];
		$assert( count( $to ) === 1 && in_array( reset( $to ), array( $email_address, $staff_address ), true ), 'Unexpected quote fixture recipient.' );
		return null;
	}
	return true;
}, PHP_INT_MAX, 2 );
$user = wp_insert_user( array( 'user_login' => 'raq_test_' . $suffix, 'user_pass' => wp_generate_password(), 'user_email' => $email_address, 'role' => 'customer' ) );
$assert( ! is_wp_error( $user ), 'Could not create fixture customer.' );
$product = new WC_Product_Simple();
$parent = new WC_Product_Variable();
$variation = new WC_Product_Variation();
$order_id = 0;
$orders = array();
try {
	$product->set_name( 'RAQ integration fixture ' . $suffix );
	$product->set_status( 'publish' );
	$product->set_regular_price( '10' );
	$product->set_manage_stock( true );
	$product->set_stock_quantity( 10 );
	$product->save();
	$parent->set_name( 'RAQ variable fixture ' . $suffix );
	$parent->set_status( 'publish' );
	$attribute = new WC_Product_Attribute();
	$attribute->set_name( 'Finish' );
	$attribute->set_options( array( 'Matte', 'Gloss' ) );
	$attribute->set_variation( true );
	$parent->set_attributes( array( $attribute ) );
	$parent->save();
	$variation->set_parent_id( $parent->get_id() );
	$variation->set_status( 'publish' );
	$variation->set_attributes( array( 'finish' => '' ) );
	$variation->set_regular_price( '20' );
	$variation->save();
	\WC_Product_Variable::sync( $parent->get_id() );
	$quote_categories = array_filter( array_map( 'trim', explode( ',', (string) Settings::get( 'categories' ) ) ) );
	if ( $quote_categories ) {
		wp_set_object_terms( $product->get_id(), $quote_categories, 'product_cat' );
		wp_set_object_terms( $parent->get_id(), $quote_categories, 'product_cat' );
		$product = wc_get_product( $product->get_id() );
		$parent  = wc_get_product( $parent->get_id() );
		$variation = wc_get_product( $variation->get_id() );
	}

	wp_set_current_user( $user );
	$state = Quote_List::read();
	$input = array( 'id' => $product->get_id(), 'quantity' => 2, 'note' => 'Customer line note' );
	$added = Quote_List::mutate( 'add', $input, $state );
	$assert( ! is_wp_error( $added ) && count( $added['items'] ) === 1, 'Simple product add failed.' );
	$guest_line = Quote_List::line( array_replace( $input, array( 'quantity' => 1, 'note' => 'Guest note' ) ) );
	$guest_list = array( 'items' => array( $guest_line['key'] => $guest_line ), 'merge' => wp_generate_uuid4() );
	WC()->session->set( Quote_List::KEY, $guest_list );
	$added = Quote_List::read();
	$assert( 3 === (int) $added['items'][ $guest_line['key'] ]['quantity'] &&
		false !== strpos( $added['items'][ $guest_line['key'] ]['note'], 'Guest note' ), 'Guest list failed to merge into the account.' );
	WC()->session->set( Quote_List::KEY, $guest_list );
	$assert( Quote_List::revision( Quote_List::read() ) === Quote_List::revision( $added ), 'Replaying a guest session duplicated a merge.' );
	$assert( is_wp_error( Quote_List::line( array( 'id' => $variation->get_id(), 'attributes' => array( 'attribute_finish' => 'Wrong' ) ) ) ), 'Invalid wildcard variation choice accepted.' );
	$var_input = array( 'id' => $parent->get_id(), 'attributes' => array( 'attribute_finish' => 'Matte' ), 'quantity' => 1 );
	$both = Quote_List::mutate( 'add', $var_input, $added );
	$assert( ! is_wp_error( $both ) && count( $both['items'] ) === 2, 'Variable selection was not resolved.' );
	$gloss = Quote_List::line( array_replace( $var_input, array( 'attributes' => array( 'attribute_finish' => 'Gloss' ) ) ) );
	$assert( ! is_wp_error( $gloss ) && ! isset( $both['items'][ $gloss['key'] ] ), 'Different wildcard choices incorrectly merged.' );
	$removed = Quote_List::mutate( 'remove', array( 'key' => $guest_line['key'] ), $both );
	$assert( ! is_wp_error( $removed ) && count( $removed['items'] ) === 1 && ! isset( $removed['items'][ $guest_line['key'] ] ), 'Removing one line failed.' );
	$cleared = Quote_List::mutate( 'clear', array(), $removed );
	$assert( ! is_wp_error( $cleared ) && empty( Quote_List::read()['items'] ), 'Clear did not persist.' );
	$invalid_batch = array( 'items' => array( $input, array( 'id' => $parent->get_id() ) ) );
	$assert( is_wp_error( Quote_List::mutate( 'bulk_add', $invalid_batch, $cleared ) ) &&
		Quote_List::revision( Quote_List::read() ) === Quote_List::revision( $cleared ), 'Invalid bulk selection persisted a partial batch.' );
	$batch = array( 'items' => array( $input, $var_input ) );
	$both = Quote_List::mutate( 'bulk_add', $batch, $cleared );
	$assert( ! is_wp_error( $both ) && count( Quote_List::read()['items'] ) === 2, 'Bulk add did not persist both selections.' );
	$state = Quote_List::mutate( 'update', array( 'key' => $guest_line['key'], 'quantity' => 3, 'note' => 'Updated line note' ), $both );
	$assert( ! is_wp_error( $state ) && 3 === (int) $state['items'][ $guest_line['key'] ]['quantity'] &&
		'Updated line note' === $state['items'][ $guest_line['key'] ]['note'], 'List edit failed.' );

	$post_order = array(
		'request_id' => bin2hex( random_bytes( 16 ) ),
		'revision'   => Quote_List::revision( $state ),
		'fields'     => array( 'name' => 'Local Test', 'email' => $email_address, 'message' => 'Private note' ),
	);
	$events = array();
	add_action( 'wcpt_raq_quote_requested', static function ( $id ) use ( &$events, &$orders ) { $events[] = $id; $orders[] = $id; } );
	$bad = $post_order;
	$bad['fields']['email'] = 'bad email';
	$assert( is_wp_error( Quote_Orders::submit( $bad, $state ) ) && Quote_List::revision( $state ) === Quote_List::revision( Quote_List::read() ), 'Failed submission discarded the list.' );
	$receipt = Quote_Orders::submit( $post_order, $state );
	$assert( ! is_wp_error( $receipt ) && $receipt['receipt'] && empty( $receipt['items'] ), 'Quote submission did not clear the list.' );
	$details = $receipt['receipt_details'] ?? array();
	$assert( ! empty( $details['reference'] ) && ! empty( $details['rows'] ) &&
		'Local Test' === ( $details['rows'][0]['value'] ?? '' ), 'Submit receipt summary missing customer details.' );
	$order_id = $events[0];
	$order = wc_get_order( $order_id );
	$assert( $order->has_status( 'quote-requested' ) && ! $order->needs_payment() && $order->is_editable(), 'New quote state incorrect.' );
	$assert( 10 === (int) wc_get_product( $product->get_id() )->get_stock_quantity(), 'Unpriced request reduced stock.' );
	$assert( count( $messages ) === 2, 'Expected one staff email and one acknowledgement.' );
	$retry = Quote_Orders::submit( $post_order, Quote_List::read() );
	$assert( $retry['receipt'] === $receipt['receipt'] && count( $events ) === 1 && count( $messages ) === 2, 'Retry duplicated a quote or notification.' );

	$path = '/wcpt-quote/v1/quotes/';
	$assert( 403 === rest_do_request( $path . $order_id )->get_status(), 'Customer unexpectedly received quote REST access.' );
	$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0];
	wp_set_current_user( $admin );
	$response = rest_do_request( $path . $order_id );
	$assert( 200 === $response->get_status() && $response->get_data()['id'] === $order_id, 'Authorized REST read failed.' );
	$assert( false === strpos( wp_json_encode( $response->get_data() ), 'example.invalid' ) && ! isset( $response->get_data()['order_key'] ), 'Private data exposed via REST.' );
	$list = new WP_REST_Request( 'GET', '/wcpt-quote/v1/quotes' );
	$list->set_query_params( array( 'status' => 'quote-requested', 'per_page' => 50 ) );
	$assert( in_array( $order_id, array_column( rest_do_request( $list )->get_data(), 'id' ), true ), 'REST index did not return fixture quote.' );

	foreach ( $order->get_items() as $item ) {
		$item->set_subtotal( '30' );
		$item->set_total( '30' );
		$item->save();
	}
	$order->calculate_totals( false );
	Quote_Orders::send( $order );
	$order = wc_get_order( $order_id );
	$assert( $order->has_status( 'quote-sent' ) && $order->needs_payment() && count( $messages ) === 3, 'Offer email or payment eligibility failed.' );
	$assert( false !== strpos( $messages[2]['message'], 'order-pay' ) && false !== strpos( $messages[2]['message'], 'Pay quote' ), 'Offer mail has no pay link.' );

	wp_set_current_user( $user );
	$retry = Quote_Orders::submit( $post_order, Quote_List::read() );
	$assert( $retry['receipt'] === $receipt['receipt'], 'Retry after order key rotation failed.' );
	$order->update_meta_data( Quote_Orders::EXPIRY, time() - 10 );
	$order->save();
	$assert( ! $order->needs_payment() && 'quote-expired' === wcpt_raq_get_quote( $order_id )['effective_status'], 'Expired quote was payable.' );
	$order->delete_meta_data( Quote_Orders::EXPIRY );
	$order->save();
	$order->payment_complete( 'local-fixture' );
	$paid = wc_get_order( $order_id );
	$assert( $paid->is_paid() && 7 === (int) wc_get_product( $product->get_id() )->get_stock_quantity(), 'Normal WooCommerce payment and stock transition failed.' );
	$assert( ! Quote_Orders::is_quote( $paid ) && Quote_Orders::was_quote( $paid ), 'Paid quote did not graduate to a normal order.' );
	$excluded = apply_filters( 'woocommerce_analytics_excluded_order_statuses', array() );
	$assert( in_array( 'quote-requested', $excluded, true ) || in_array( 'wc-quote-requested', $excluded, true ), 'Quote statuses missing from analytics exclusions.' );
	Counts::invalidate();
	$counts = Counts::for_slugs( array( 'wc-quote-requested' ) );
	$assert( is_array( $counts ) && array_key_exists( 'wc-quote-requested', $counts ), 'Status count cache failed.' );
	$spam = Spam::guard( array( 'fields' => array( 'website' => 'http://bot.example' ) ) );
	$assert( is_wp_error( $spam ), 'Honeypot did not reject submission.' );
	$orders_q = apply_filters( 'woocommerce_my_account_my_orders_query', array( 'customer' => $user ) );
	$assert( ! empty( $orders_q['meta_query'] ), 'My Account orders query did not exclude quotes.' );
	$assert( ! empty( $orders_q['status'] ) && ! array_intersect( Quote_Orders::STATUSES, array_map( static function ( $status ) {
		return ( 0 === strpos( (string) $status, 'wc-' ) ) ? substr( (string) $status, 3 ) : (string) $status;
	}, (array) $orders_q['status'] ) ), 'My Account orders query still includes quote statuses.' );

	$button_template = wcpt_element_template_path( 'quote_button' );
	$markup = wcpt_parse_ctx_2( array( 'id' => 'smoke', 'type' => 'quote_button' ), $button_template, 'quote_button', $product );
	$assert( false !== strpos( $markup, 'data-wcpt-raq-add' ) && false !== strpos( $markup, 'wcpt-smoke' ), 'WCPT quote button rendering failed.' );
	$nav = wcpt_parse_ctx_2( array( 'type' => 'quote_list' ), wcpt_element_template_path( 'quote_list' ), 'quote_list' );
	$assert( false !== strpos( $nav, 'data-wcpt-raq-open' ) && false !== strpos( $nav, 'wcpt-button' ), 'WCPT navigation quote trigger rendering failed.' );
	$chooser = apply_filters( 'wcpt_add_column_cell_element_array', array( 'Request quote button (3rd party) [pro]' ) );
	$assert( in_array( 'Select for quote (addon)', $chooser, true ), 'WCPT cell chooser did not list bulk selection.' );
	if ( Product_Table::uses_native_provider() ) {
		$assert( in_array( 'Request quote button', $chooser, true ), 'WCPT chooser did not list the integrated button.' );
		$native = wcpt_parse_ctx_2( array( 'id' => 'native', 'type' => 'request_quote_button', 'label_text' => 'Saved label' ),
			wcpt_element_template_path( 'request_quote_button' ), 'request_quote_button', $product );
		$assert( false !== strpos( $native, 'data-wcpt-raq-add' ) && false !== strpos( $native, 'Saved label' ) &&
			false !== strpos( $native, 'wcpt-native' ), 'Existing WCPT button was not routed to the addon with its saved settings.' );
	} else {
		$assert( in_array( 'Quote button (addon)', $chooser, true ), 'WCPT chooser did not retain the separate addon element alongside YITH.' );
	}
	$select = wcpt_parse_ctx_2( array( 'type' => 'select_for_quote' ), wcpt_element_template_path( 'select_for_quote' ), 'select_for_quote', $product );
	$assert( false !== strpos( $select, 'data-wcpt-raq-select' ), 'WCPT bulk checkbox did not render.' );
	foreach ( array( 'wcpt_add_navgiation_header_element_array', 'wcpt_add_responsive_navigation_element_array' ) as $hook ) {
		$assert( in_array( 'Add selected to quote (addon)', apply_filters( $hook, array() ), true ), 'WCPT navigation chooser did not list bulk add.' );
	}
	$bulk = wcpt_parse_ctx_2( array( 'type' => 'add_selected_to_quote' ), wcpt_element_template_path( 'add_selected_to_quote' ), 'add_selected_to_quote' );
	$assert( false !== strpos( $bulk, 'data-wcpt-raq-bulk' ) && false !== strpos( $bulk, 'wcpt-button' ), 'WCPT bulk button did not render.' );
	$assert( ! Policy::hide( 'hide_cart', $product ) && Product_Table::loop_cache( true ), 'Default settings impacted purchases or Speed Boost.' );
	$assert( Product_Table::row_cache( true ), 'Product-less Speed Boost cache probe failed.' );
	$product->update_meta_data( '_wcpt_raq_hide_price', 'hide' );
	$product->update_meta_data( '_wcpt_raq_hide_cart', 'hide' );
	$product->save();
	$assert( Policy::has_overrides() && ! Product_Table::loop_cache( true ) && ! Product_Table::row_cache( true ), 'Hidden catalog markup could reach shared caching.' );
	$assert( ! Storefront::validate_add( true, $product->get_id() ), 'Quote-only product could be added to the cart.' );
	$product->delete_meta_data( '_wcpt_raq_hide_price' );
	$product->delete_meta_data( '_wcpt_raq_hide_cart' );
	$product->save();
	$assert( ! Policy::has_overrides(), 'Removing the last override did not restore Speed Boost eligibility.' );

	WP_CLI::success( ( $hpos ? 'HPOS' : 'Legacy' ) . ' quote lifecycle, WCPT elements, bulk and list actions, emails, stock, expiry and REST passed.' );
} finally {
	foreach ( array_unique( $orders ) as $id ) {
		$order = wc_get_order( $id );
		if ( $order ) {
			$order->delete( true );
		}
	}
	foreach ( array( $variation, $parent, $product ) as $fixture ) {
		if ( $fixture->get_id() ) {
			$fixture->delete( true );
		}
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( $user );
}
