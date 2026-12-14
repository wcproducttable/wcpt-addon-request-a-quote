<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;

/**
 * My Account → Quotes endpoint and Orders list exclusion.
 */
final class Account {
	const ENDPOINT = 'quotes';

	public static function register() {
		add_action( 'init', array( self::class, 'add_endpoint' ) );
		add_filter( 'woocommerce_get_query_vars', array( self::class, 'query_vars' ) );
		add_filter( 'woocommerce_account_menu_items', array( self::class, 'menu_items' ) );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( self::class, 'render' ) );
		add_filter( 'woocommerce_my_account_my_orders_query', array( self::class, 'exclude_quotes_from_orders' ) );
		add_action( 'template_redirect', array( self::class, 'print_view' ), 4 );
	}

	public static function add_endpoint() {
		add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );
	}

	public static function query_vars( $vars ) {
		$vars[ self::ENDPOINT ] = self::ENDPOINT;
		return $vars;
	}

	public static function menu_items( $items ) {
		$new = array();
		foreach ( $items as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'orders' === $key ) {
				$new[ self::ENDPOINT ] = __( 'Quotes', 'wcpt-request-a-quote' );
			}
		}
		if ( ! isset( $new[ self::ENDPOINT ] ) ) {
			$new[ self::ENDPOINT ] = __( 'Quotes', 'wcpt-request-a-quote' );
		}
		return $new;
	}

	public static function exclude_quotes_from_orders( $args ) {
		// Legacy CPT order queries often ignore meta_query with customer lookups.
		// Strip quote statuses so open quotes only appear under My Account → Quotes.
		$statuses = isset( $args['status'] ) ? (array) $args['status'] : array_keys( wc_get_order_statuses() );
		$args['status'] = array_values(
			array_filter(
				$statuses,
				static function ( $status ) {
					$slug = ( 0 === strpos( (string) $status, 'wc-' ) ) ? substr( (string) $status, 3 ) : (string) $status;
					return ! in_array( $slug, Quote_Orders::STATUSES, true );
				}
			)
		);

		$exclude = array(
			'relation' => 'OR',
			array(
				'key'     => Quote_Orders::MARKER,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => Quote_Orders::MARKER,
				'value'   => 'yes',
				'compare' => '!=',
			),
		);
		$existing = $args['meta_query'] ?? array();
		if ( empty( $existing ) ) {
			$args['meta_query'] = array( $exclude );
		} else {
			$args['meta_query'] = array(
				'relation' => 'AND',
				$existing,
				$exclude,
			);
		}
		return $args;
	}

	public static function render() {
		if ( ! is_user_logged_in() ) {
			return;
		}
		$page = absint( get_query_var( self::ENDPOINT ) );
		$page = $page > 0 ? $page : 1;
		$result = Quote_Orders::query(
			array(
				'customer_id' => get_current_user_id(),
				'limit'       => 10,
				'page'        => $page,
				'paginate'    => true,
				'orderby'     => 'date',
				'order'       => 'DESC',
				'return'      => 'objects',
			)
		);
		$orders = is_object( $result ) ? $result->orders : (array) $result;
		$total_pages = is_object( $result ) ? (int) $result->max_num_pages : 1;
		include DIR . '/templates/my-account-quotes.php';
	}

	public static function print_view() {
		if ( empty( $_GET['wcpt_raq_print'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$id    = absint( $_GET['wcpt_raq_print'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$token = sanitize_text_field( wp_unslash( $_GET['token'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order = wc_get_order( $id );
		if ( ! Quote_Orders::can_print( $order, $token ) ) {
			wp_die( esc_html__( 'This quote print link is invalid.', 'wcpt-request-a-quote' ), '', array( 'response' => 403 ) );
		}
		nocache_headers();
		include DIR . '/templates/quote-print.php';
		exit;
	}
}
