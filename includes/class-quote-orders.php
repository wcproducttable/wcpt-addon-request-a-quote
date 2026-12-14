<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;

final class Quote_Orders {
	const SOURCE = 'wcpt-quote';
	const MARKER = '_wcpt_raq_is_quote';
	const WAS_QUOTE = '_wcpt_raq_was_quote';
	const EXPIRY = '_wcpt_raq_expiry';
	const OFFER = '_wcpt_raq_offer';
	const MESSAGE = '_wcpt_raq_message';
	const NEEDS_ATTENTION = '_wcpt_raq_needs_attention';
	const STAFF_NOTE = '_wcpt_raq_staff_note';
	const ITEM_COUNT = '_wcpt_raq_item_count';
	const STATUSES = array( 'quote-requested', 'quote-sent', 'quote-accepted', 'quote-rejected', 'quote-expired' );

	/** Statuses a quote can reach through the quote / payment lifecycle. */
	const QUOTE_ADMIN_STATUSES = array(
		'quote-requested',
		'quote-sent',
		'quote-accepted',
		'quote-rejected',
		'quote-expired',
		'pending',
		'failed',
		'processing',
		'completed',
		'cancelled',
		'refunded',
	);

	const ATTRIBUTION_SOURCE_TYPE = 'wcpt_quote';

	public static function register() {
		add_action( 'init', array( self::class, 'register_statuses' ) );
		add_filter( 'wc_order_statuses', array( self::class, 'wc_statuses' ) );
		add_filter( 'wc_order_is_editable', array( self::class, 'editable' ), 10, 2 );
		add_filter( 'woocommerce_valid_order_statuses_for_payment', array( self::class, 'payable_statuses' ), 100, 2 );
		add_filter( 'woocommerce_valid_order_statuses_for_payment_complete', array( self::class, 'complete_statuses' ), 10, 2 );
		add_action( 'woocommerce_order_status_changed', array( self::class, 'changed' ), 10, 4 );
		add_action( 'add_meta_boxes', array( self::class, 'add_box' ), 10, 2 );
		add_action( 'woocommerce_process_shop_order_meta', array( self::class, 'save_box' ), 45 );
		add_filter( 'woocommerce_order_actions', array( self::class, 'order_actions' ), 10, 2 );
		add_action( 'woocommerce_order_action_wcpt_raq_send', array( self::class, 'send' ) );
		add_action( 'woocommerce_order_action_wcpt_raq_revise', array( self::class, 'revise' ) );
		add_action( 'woocommerce_order_action_wcpt_raq_receipt', array( self::class, 'resend_receipt' ) );
		add_filter( 'views_edit-shop_order', array( self::class, 'orders_view' ) );
		add_filter( 'views_woocommerce_page_wc-orders', array( self::class, 'orders_view' ) );
		add_filter( 'woocommerce_before_shop_order_list_table_view_links', array( self::class, 'before_hpos_view_links' ) );
		add_filter( 'woocommerce_shop_order_list_table_order_count', array( self::class, 'orders_list_count' ), 10, 2 );
		add_filter( 'wp_count_posts', array( self::class, 'legacy_orders_count' ), 10, 2 );
		add_filter( 'bulk_actions-edit-shop_order', array( self::class, 'bulk_actions' ) );
		add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( self::class, 'bulk_actions' ) );
		add_action( 'pre_get_posts', array( self::class, 'legacy_orders_view' ) );
		add_filter( 'woocommerce_shop_order_list_table_prepare_items_query_args', array( self::class, 'hpos_orders_view' ) );
		add_action( 'template_redirect', array( self::class, 'respond' ), 5 );
		add_action( 'template_redirect', array( self::class, 'expire_pay_view' ), 6 );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( self::class, 'account_actions' ), 10, 2 );
		add_action( 'admin_menu', array( self::class, 'admin_menu' ), 59 );
		add_action( 'admin_menu', array( self::class, 'reorder_quotes_menu' ), 1000 );
		add_action( 'admin_menu', array( self::class, 'sync_quotes_menu_badge' ), 1001 );
		add_action( 'admin_init', array( self::class, 'redirect_quotes_menu' ) );
		add_action( 'current_screen', array( self::class, 'relabel_shop_order' ) );
		add_filter( 'admin_body_class', array( self::class, 'admin_body_class' ) );
		add_filter( 'admin_title', array( self::class, 'admin_title' ), 20 );
		add_filter( 'submenu_file', array( self::class, 'submenu_file' ) );
		add_filter( 'wc_order_attribution_origin_label', array( self::class, 'origin_label' ), 10, 4 );
		add_filter( 'woocommerce_analytics_excluded_order_statuses', array( self::class, 'analytics_excluded_statuses' ) );
		add_filter( 'woocommerce_shop_order_list_table_columns', array( self::class, 'list_columns' ) );
		add_action( 'woocommerce_shop_order_list_table_custom_column', array( self::class, 'render_list_column' ), 10, 2 );
		add_filter( 'manage_edit-shop_order_columns', array( self::class, 'list_columns' ) );
		add_action( 'manage_shop_order_posts_custom_column', array( self::class, 'render_legacy_list_column' ), 10, 2 );
		add_action( 'admin_post_wcpt_raq_box_send', array( self::class, 'box_send' ) );
		add_action( 'admin_post_wcpt_raq_box_revise', array( self::class, 'box_revise' ) );
	}

	public static function is_quotes_admin_list() {
		return self::is_quotes_list_request();
	}

	public static function analytics_excluded_statuses( $statuses ) {
		$statuses = (array) $statuses;
		foreach ( self::STATUSES as $status ) {
			$statuses[] = $status;
			$statuses[] = 'wc-' . $status;
		}
		return array_values( array_unique( $statuses ) );
	}

	public static function quotes_list_url() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
			return add_query_arg(
				array(
					'page'        => 'wc-orders',
					'wcpt_quotes' => '1',
				),
				admin_url( 'admin.php' )
			);
		}
		return add_query_arg(
			array(
				'post_type'   => 'shop_order',
				'wcpt_quotes' => '1',
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * WooCommerce admin submenu badge (matches Orders processing count markup).
	 *
	 * @param int $count Pending / attention count.
	 */
	private static function menu_badge_html( $count ) {
		$count = max( 0, (int) $count );
		if ( $count < 1 ) {
			return '';
		}
		return sprintf(
			' <span class="menu-counter count-%1$d"><span class="processing-count">%2$s</span></span>',
			$count,
			number_format_i18n( $count )
		);
	}

	public static function admin_menu() {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		$label = __( 'Quotes', 'wcpt-request-a-quote' );
		add_submenu_page(
			'woocommerce',
			$label,
			$label . self::menu_badge_html( self::requested_count() ),
			'edit_shop_orders',
			'wcpt-raq-quotes',
			'__return_null'
		);
	}

	/**
	 * Re-apply badge after submenu reorder so it always uses WooCommerce menu-counter styles.
	 */
	public static function sync_quotes_menu_badge() {
		global $submenu;
		if ( empty( $submenu['woocommerce'] ) || ! is_array( $submenu['woocommerce'] ) ) {
			return;
		}
		$label = __( 'Quotes', 'wcpt-request-a-quote' );
		foreach ( $submenu['woocommerce'] as $key => $item ) {
			if ( 'wcpt-raq-quotes' !== ( $item[2] ?? '' ) ) {
				continue;
			}
			$submenu['woocommerce'][ $key ][0] = $label . self::menu_badge_html( self::requested_count() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			break;
		}
	}

	public static function reorder_quotes_menu() {
		global $submenu;
		if ( empty( $submenu['woocommerce'] ) || ! is_array( $submenu['woocommerce'] ) ) {
			return;
		}
		$quotes = null;
		$orders_index = null;
		foreach ( $submenu['woocommerce'] as $index => $item ) {
			$slug = $item[2] ?? '';
			if ( 'wcpt-raq-quotes' === $slug ) {
				$quotes = $item;
				unset( $submenu['woocommerce'][ $index ] );
			} elseif ( null === $orders_index && ( 'wc-orders' === $slug || 'edit.php?post_type=shop_order' === $slug ) ) {
				$orders_index = $index;
			}
		}
		if ( null === $quotes ) {
			return;
		}
		$submenu['woocommerce'] = array_values( $submenu['woocommerce'] );
		if ( null === $orders_index ) {
			$submenu['woocommerce'][] = $quotes;
			return;
		}
		// Re-find Orders after reindexing.
		$insert_at = null;
		foreach ( $submenu['woocommerce'] as $index => $item ) {
			$slug = $item[2] ?? '';
			if ( 'wc-orders' === $slug || 'edit.php?post_type=shop_order' === $slug ) {
				$insert_at = $index + 1;
				break;
			}
		}
		if ( null === $insert_at ) {
			$submenu['woocommerce'][] = $quotes;
			return;
		}
		array_splice( $submenu['woocommerce'], $insert_at, 0, array( $quotes ) );
	}

	public static function redirect_quotes_menu() {
		if ( empty( $_GET['page'] ) || 'wcpt-raq-quotes' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		wp_safe_redirect( self::quotes_list_url() );
		exit;
	}

	private static function requested_count() {
		$attention = Counts::needs_attention();
		return $attention > 0 ? $attention : Counts::requested();
	}

	private static function is_quotes_list_request() {
		return is_admin() && ! empty( $_REQUEST['wcpt_quotes'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	private static function current_admin_order() {
		if ( ! is_admin() ) {
			return null;
		}
		$id = absint( $_GET['id'] ?? $_GET['post'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $id ) {
			return null;
		}
		$order = wc_get_order( $id );
		return $order instanceof \WC_Order ? $order : null;
	}

	private static function is_quote_edit_request() {
		$order = self::current_admin_order();
		return self::is_quote( $order );
	}

	public static function admin_body_class( $classes ) {
		if ( self::is_quotes_list_request() ) {
			$classes .= ' wcpt-raq-quotes-list';
		}
		if ( self::is_quote_edit_request() ) {
			$classes .= ' wcpt-raq-quote-edit';
		}
		return $classes;
	}

	public static function relabel_shop_order() {
		if ( empty( $GLOBALS['wp_post_types']['shop_order']->labels ) ) {
			return;
		}
		$labels = $GLOBALS['wp_post_types']['shop_order']->labels;
		if ( self::is_quotes_list_request() ) {
			$labels->name         = __( 'Quotes', 'wcpt-request-a-quote' );
			$labels->menu_name    = __( 'Quotes', 'wcpt-request-a-quote' );
			$labels->search_items = __( 'Search quotes', 'wcpt-request-a-quote' );
			$labels->not_found    = __( 'No quotes found', 'wcpt-request-a-quote' );
		}
		if ( self::is_quote_edit_request() ) {
			$labels->singular_name = __( 'Quote', 'wcpt-request-a-quote' );
			$labels->edit_item     = __( 'Edit quote', 'wcpt-request-a-quote' );
		}
	}

	public static function admin_title( $admin_title ) {
		if ( self::is_quotes_list_request() ) {
			return sprintf(
				/* translators: %s: site name */
				__( 'Quotes &lsaquo; %s &#8212; WordPress', 'wcpt-request-a-quote' ),
				get_bloginfo( 'name' )
			);
		}
		if ( self::is_quote_edit_request() ) {
			$order = self::current_admin_order();
			return sprintf(
				/* translators: 1: quote number 2: site name */
				__( 'Quote #%1$s &lsaquo; %2$s &#8212; WordPress', 'wcpt-request-a-quote' ),
				$order ? $order->get_order_number() : '',
				get_bloginfo( 'name' )
			);
		}
		return $admin_title;
	}

	public static function submenu_file( $submenu_file ) {
		if ( self::is_quotes_list_request() || ( isset( $_GET['page'] ) && 'wcpt-raq-quotes' === $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return 'wcpt-raq-quotes';
		}
		return $submenu_file;
	}

	public static function origin_label( $label, $source_type, $source, $formatted_source ) {
		if ( self::ATTRIBUTION_SOURCE_TYPE === $source_type ) {
			return __( 'Request a Quote', 'wcpt-request-a-quote' );
		}
		return $label;
	}

	private static function stamp_attribution( \WC_Order $order ) {
		$prefix = (string) apply_filters( 'wc_order_attribution_tracking_field_prefix', 'wc_order_attribution_' );
		$prefix = trim( $prefix, '_' ) . '_';
		$order->update_meta_data( '_' . $prefix . 'source_type', self::ATTRIBUTION_SOURCE_TYPE );
		$order->update_meta_data( '_' . $prefix . 'utm_source', 'request-a-quote' );
	}

	private static function labels() {
		return array_combine( self::STATUSES, array(
			_x( 'Quote requested', 'order status', 'wcpt-request-a-quote' ),
			_x( 'Quote sent', 'order status', 'wcpt-request-a-quote' ),
			_x( 'Quote accepted', 'order status', 'wcpt-request-a-quote' ),
			_x( 'Quote declined', 'order status', 'wcpt-request-a-quote' ),
			_x( 'Quote expired', 'order status', 'wcpt-request-a-quote' ),
		) );
	}

	public static function register_statuses() {
		foreach ( self::labels() as $status => $label ) {
			$count = $label . ' <span class="count">(%s)</span>';
			register_post_status( 'wc-' . $status, array(
				'label'                     => $label,
				'label_count'               => array( 'singular' => $count, 'plural' => $count, 'context' => null, 'domain' => null ),
				'public'                    => false,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
			) );
		}
	}

	public static function wc_statuses( $statuses ) {
		foreach ( self::labels() as $status => $label ) {
			$statuses[ 'wc-' . $status ] = $label;
		}

		if ( ! is_admin() ) {
			return $statuses;
		}

		if ( self::is_quote_edit_request() || self::is_quotes_list_request() ) {
			return self::quote_admin_statuses( $statuses );
		}

		if ( self::is_shop_order_admin_screen() ) {
			foreach ( self::STATUSES as $status ) {
				unset( $statuses[ 'wc-' . $status ] );
			}
		}

		return $statuses;
	}

	private static function quote_admin_statuses( array $statuses ) {
		$filtered = array();
		foreach ( self::QUOTE_ADMIN_STATUSES as $status ) {
			$key = 'wc-' . $status;
			if ( isset( $statuses[ $key ] ) ) {
				$filtered[ $key ] = $statuses[ $key ];
			}
		}
		$order = self::current_admin_order();
		if ( $order ) {
			$key = 'wc-' . $order->get_status( 'edit' );
			if ( isset( $statuses[ $key ] ) ) {
				$filtered[ $key ] = $statuses[ $key ];
			}
		}
		return $filtered;
	}

	private static function is_shop_order_admin_screen() {
		if ( self::current_admin_order() ) {
			return true;
		}
		if ( isset( $_GET['page'] ) && 'wc-orders' === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}
		global $pagenow;
		if ( 'edit.php' === $pagenow && isset( $_GET['post_type'] ) && 'shop_order' === $_GET['post_type'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}
		if ( in_array( $pagenow, array( 'post.php', 'post-new.php' ), true ) ) {
			$post_id = absint( $_GET['post'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( $post_id && 'shop_order' === get_post_type( $post_id ) ) {
				return true;
			}
			if ( 'post-new.php' === $pagenow && isset( $_GET['post_type'] ) && 'shop_order' === $_GET['post_type'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				return true;
			}
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && in_array( $screen->id, array( 'shop_order', 'edit-shop_order', 'woocommerce_page_wc-orders' ), true );
	}

	public static function bulk_actions( $actions ) {
		if ( ! self::is_quotes_list_request() ) {
			return $actions;
		}
		unset( $actions['mark_processing'], $actions['mark_on-hold'], $actions['mark_completed'], $actions['mark_cancelled'] );
		$mark = array();
		foreach ( self::labels() as $status => $label ) {
			/* translators: %s: quote status label */
			$mark[ 'mark_' . $status ] = sprintf( __( 'Change status to %s', 'wcpt-request-a-quote' ), $label );
		}
		$trash = array();
		if ( isset( $actions['trash'] ) ) {
			$trash['trash'] = $actions['trash'];
			unset( $actions['trash'] );
		}
		return array_merge( $mark, $trash, $actions );
	}

	public static function is_quote( $order ) {
		return $order instanceof \WC_Order && 'yes' === $order->get_meta( self::MARKER );
	}

	public static function was_quote( $order ) {
		return $order instanceof \WC_Order && 'yes' === $order->get_meta( self::WAS_QUOTE );
	}

	/**
	 * Clear quote marker so the record lives under Orders. Idempotent.
	 *
	 * @param \WC_Order|false $order Order.
	 * @return bool Whether graduation ran.
	 */
	public static function graduate( $order ) {
		if ( ! self::is_quote( $order ) ) {
			return false;
		}
		if ( ! $order->has_status( array( 'processing', 'completed' ) ) && ! $order->is_paid() ) {
			return false;
		}
		$order->update_meta_data( self::WAS_QUOTE, 'yes' );
		$order->delete_meta_data( self::MARKER );
		$order->delete_meta_data( self::NEEDS_ATTENTION );
		$order->save();
		do_action( 'wcpt_raq_quote_graduated', $order->get_id() );
		Counts::invalidate();
		return true;
	}

	private static function active( \WC_Order $order ) {
		return $order->has_status( array( 'quote-sent', 'quote-accepted' ) );
	}

	public static function expired( \WC_Order $order ) {
		$expires = (int) $order->get_meta( self::EXPIRY );
		return $expires && $expires < time();
	}

	public static function effective_status( \WC_Order $order ) {
		return self::active( $order ) && ! $order->get_date_paid() && self::expired( $order ) ? 'quote-expired' : $order->get_status();
	}

	public static function editable( $editable, $order ) {
		return self::is_quote( $order ) && ! $order->get_date_paid() && $order->has_status( array( 'quote-requested', 'quote-rejected', 'quote-expired' ) ) ? true : $editable;
	}

	public static function payable_statuses( $statuses, $order ) {
		if ( ! self::is_quote( $order ) ) {
			return $statuses;
		}
		if ( $order->get_date_paid() || ! $order->get_meta( self::OFFER ) || self::expired( $order ) ) {
			return array();
		}
		return array( 'quote-sent', 'quote-accepted', 'pending', 'failed' );
	}

	public static function complete_statuses( $statuses, $order ) {
		// Gateway callbacks can arrive after the offer deadline. Expiry gates the start of payment.
		return self::is_quote( $order ) && $order->get_meta( self::OFFER ) ? array_merge( $statuses, array( 'quote-sent', 'quote-accepted' ) ) : $statuses;
	}

	public static function changed( $id, $from, $to, $order ) {
		if ( ! self::is_quote( $order ) ) {
			return;
		}
		do_action( 'wcpt_raq_quote_status_changed', $id, $from, $to );
		if ( in_array( $from, array( 'quote-sent', 'quote-accepted' ), true ) && 'processing' === $to ) {
			Emails::processing( $order );
		}
		if ( in_array( $to, array( 'processing', 'completed' ), true ) ) {
			self::graduate( $order );
		}
		Counts::invalidate();
	}

	public static function submit( array $data, array $state ) {
		$honeypot = Spam::honeypot( $data );
		if ( is_wp_error( $honeypot ) ) {
			return $honeypot;
		}
		$request_id = $data['request_id'] ?? '';
		if ( ! is_string( $request_id ) || ! preg_match( '/^[a-f0-9]{32}$/D', $request_id ) ) {
			return Quote_List::error( 'request_id', __( 'Invalid quote request reference. Reload and try again.', 'wcpt-request-a-quote' ) );
		}
		// Index both HPOS and legacy stores with the native unique order key.
		$order_key = 'wc_order_' . hash_hmac( 'sha256', Quote_List::customer() . ':' . $request_id, wp_salt( 'auth' ) );
		$existing = wc_get_order_id_by_order_key( $order_key );
		if ( ! $existing ) {
			$existing = self::find_request( $order_key );
		}
		if ( $existing ) {
			$order = wc_get_order( $existing );
			if ( self::is_quote( $order ) && 'yes' === $order->get_meta( '_wcpt_raq_committed' ) ) {
				return self::receipt( $order, $state );
			}
			return Quote_List::error( 'incomplete', __( 'This request could not be completed. Please contact the shop before submitting again.', 'wcpt-request-a-quote' ), 409 );
		}
		if ( empty( $state['items'] ) || ( $data['revision'] ?? '' ) !== Quote_List::revision( $state ) ) {
			return Quote_List::error( 'stale', __( 'Review your current quote list before submitting.', 'wcpt-request-a-quote' ), 409 );
		}
		$throttled = Spam::throttle();
		if ( is_wp_error( $throttled ) ) {
			return $throttled;
		}
		$fields = $data['fields'] ?? array();
		if ( ! is_array( $fields ) || ! empty( $fields['website'] ) ) {
			return Quote_List::error( 'form', __( 'Could not submit the quote form.', 'wcpt-request-a-quote' ) );
		}
		$fields = UI::validate_fields( $fields );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		$order = new \WC_Order();
		try {
			$name = preg_split( '/\s+/u', $fields['name'], 2 );
			$order->set_props( array(
				'status'             => 'quote-requested',
				'customer_id'        => get_current_user_id(),
				'created_via'        => self::SOURCE,
				'currency'           => get_woocommerce_currency(),
				'prices_include_tax' => wc_prices_include_tax(),
				'billing_first_name' => $name[0],
				'billing_last_name'  => $name[1] ?? '',
				'billing_email'      => $fields['email'],
				'billing_phone'      => $fields['phone'] ?? '',
				'billing_company'    => $fields['company'] ?? '',
				'customer_note'      => $fields['message'] ?? '',
				'order_key'          => $order_key,
			) );
			foreach ( $state['items'] as $input ) {
				$line = Quote_List::line( $input );
				if ( is_wp_error( $line ) ) {
					return $line;
				}
				$product = wc_get_product( $line['id'] );
				$item = new \WC_Order_Item_Product();
				$item->set_product( $product );
				$item->set_quantity( $line['quantity'] );
				$item->set_variation( $line['attributes'] );
				// A request is unpriced, particularly when catalog prices are hidden.
				$item->set_subtotal( 0 );
				$item->set_total( 0 );
				if ( '' !== $line['note'] ) {
					$item->add_meta_data( 'Quote item note', $line['note'], true );
				}
				$order->add_item( $item );
			}
			$order->update_meta_data( self::MARKER, 'yes' );
			$order->update_meta_data( self::NEEDS_ATTENTION, 'yes' );
			$order->update_meta_data( self::ITEM_COUNT, count( $state['items'] ) );
			$order->update_meta_data( '_wcpt_raq_request_key', $order_key );
			$order->update_meta_data( '_wcpt_raq_list_revision', Quote_List::revision( $state ) );
			$order->update_meta_data( '_wcpt_raq_extra_fields', array_filter( $fields, static function ( $key ) {
				return 0 === strpos( $key, 'extra_' );
			}, ARRAY_FILTER_USE_KEY ) );
			self::stamp_attribution( $order );
			$order->set_total( 0 );
			if ( ! $order->save() ) {
				throw new \RuntimeException( 'WooCommerce did not save the quote.' );
			}
			$order->update_meta_data( '_wcpt_raq_committed', 'yes' );
			$order->save_meta_data();
			$stored = wc_get_order( $order->get_id() );
			if ( ! self::is_quote( $stored ) || 'yes' !== $stored->get_meta( '_wcpt_raq_committed' ) ||
				count( $stored->get_items() ) !== count( $state['items'] ) ) {
				throw new \RuntimeException( 'WooCommerce did not persist the complete quote.' );
			}
		} catch ( \Exception $error ) {
			if ( $order->get_id() ) {
				$order->delete( true );
			}
			wc_get_logger()->error( 'Could not persist a quote request.', array( 'source' => self::SOURCE ) );
			return Quote_List::error( 'order', __( 'The quote could not be saved. Your list has been kept.', 'wcpt-request-a-quote' ), 500 );
		}
		$receipt = self::receipt( $order, $state );
		Emails::receipt( $order );
		do_action( 'wcpt_raq_quote_requested', $order->get_id() );
		return $receipt;
	}

	private static function find_request( $key ) {
		$ids = self::query( array( 'limit' => 1, 'return' => 'ids' ), array( 'key' => '_wcpt_raq_request_key', 'value' => $key ) );
		return $ids[0] ?? 0;
	}

	public static function query( array $args, array $meta = array( 'key' => self::MARKER, 'value' => 'yes' ) ) {
		if ( \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
			$args['meta_query'][] = $meta;
			return wc_get_orders( $args );
		}
		// WooCommerce's legacy store accepts extension query args, not meta_query.
		$args['wcpt_raq_meta'] = $meta;
		$legacy = static function ( $wp_args, $wc_args ) {
			if ( isset( $wc_args['wcpt_raq_meta'] ) ) {
				$wp_args['meta_query'][] = $wc_args['wcpt_raq_meta'];
			}
			return $wp_args;
		};
		add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', $legacy, 10, 2 );
		try {
			return wc_get_orders( $args );
		} finally {
			remove_filter( 'woocommerce_order_data_store_cpt_get_orders_query', $legacy );
		}
	}

	/**
	 * Customer-facing summary after submit (no HTML — rendered in JS).
	 *
	 * @param \WC_Order $order Quote order.
	 * @return array{reference:string,item_count:int,rows:array<int,array{label:string,value:string}>}
	 */
	public static function receipt_details( $order ) {
		$item_count = (int) $order->get_meta( self::ITEM_COUNT );
		if ( $item_count < 1 ) {
			$item_count = count( $order->get_items() );
		}
		$values = array(
			'name'    => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
			'email'   => (string) $order->get_billing_email(),
			'phone'   => (string) $order->get_billing_phone(),
			'company' => (string) $order->get_billing_company(),
			'message' => (string) $order->get_customer_note(),
		);
		$extra = $order->get_meta( '_wcpt_raq_extra_fields' );
		if ( is_array( $extra ) ) {
			foreach ( $extra as $key => $raw ) {
				if ( is_string( $key ) && is_string( $raw ) ) {
					$values[ $key ] = $raw;
				}
			}
		}
		$rows = array();
		foreach ( UI::fields() as $key => $spec ) {
			$value = $values[ $key ] ?? '';
			if ( '' === $value ) {
				continue;
			}
			$rows[] = array(
				'label' => wp_strip_all_tags( (string) $spec['label'] ),
				'value' => $value,
			);
		}
		return array(
			'reference'  => (string) $order->get_order_number(),
			'item_count' => max( 1, $item_count ),
			'rows'       => $rows,
		);
	}

	private static function receipt( $order, array $state ) {
		if ( $order->get_meta( '_wcpt_raq_list_revision' ) === Quote_List::revision( $state ) ) {
			$cleared = array_replace( $state, array( 'items' => array(), 'revision_key' => wp_generate_uuid4() ) );
			if ( Quote_List::save( $cleared ) ) {
				$state = $cleared;
			}
		}
		$state['receipt']         = $order->get_order_number();
		$state['receipt_details'] = self::receipt_details( $order );
		return $state;
	}

	public static function add_box( $type, $object ) {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'shop_order', wc_get_page_screen_id( 'shop-order' ) ), true ) ) {
			return;
		}
		$order = $object instanceof \WP_Post ? wc_get_order( $object->ID ) : $object;
		if ( self::is_quote( $order ) ) {
			add_meta_box( 'wcpt-raq-quote', __( 'Quote details', 'wcpt-request-a-quote' ), array( self::class, 'box' ), $screen->id, 'side' );
		}
	}

	public static function box( $object ) {
		$order = $object instanceof \WC_Order ? $object : wc_get_order( $object->ID );
		if ( ! self::is_quote( $order ) ) {
			esc_html_e( 'This is not a quote request.', 'wcpt-request-a-quote' );
			return;
		}
		if ( 'quote-expired' === self::effective_status( $order ) ) {
			echo '<p>' . esc_html__( 'This quote has expired.', 'wcpt-request-a-quote' ) . '</p>';
		}
		wp_nonce_field( 'wcpt_raq_quote_box_' . $order->get_id(), 'wcpt_raq_quote_nonce' );
		$expiry = (int) $order->get_meta( self::EXPIRY );
		$attention = 'yes' === $order->get_meta( self::NEEDS_ATTENTION );
		?>
		<p>
			<label>
				<input type="checkbox" name="wcpt_raq_needs_attention" value="1" <?php checked( $attention ); ?>>
				<?php esc_html_e( 'Needs attention', 'wcpt-request-a-quote' ); ?>
			</label>
		</p>
		<p><label for="wcpt-raq-staff-note"><?php esc_html_e( 'Internal staff note', 'wcpt-request-a-quote' ); ?></label>
			<textarea id="wcpt-raq-staff-note" name="wcpt_raq_staff_note" maxlength="2000" rows="2" class="widefat"><?php echo esc_textarea( $order->get_meta( self::STAFF_NOTE ) ); ?></textarea></p>
		<p><label for="wcpt-raq-expiry"><?php esc_html_e( 'Valid through (store time)', 'wcpt-request-a-quote' ); ?></label>
			<input id="wcpt-raq-expiry" name="wcpt_raq_expiry" type="date" value="<?php echo esc_attr( $expiry ? wp_date( 'Y-m-d', $expiry ) : '' ); ?>" <?php disabled( self::active( $order ) || $order->get_date_paid() ); ?>></p>
		<p><label for="wcpt-raq-message"><?php esc_html_e( 'Message included in offer email', 'wcpt-request-a-quote' ); ?></label>
			<textarea id="wcpt-raq-message" name="wcpt_raq_message" maxlength="3000" rows="3" class="widefat" <?php disabled( self::active( $order ) || $order->get_date_paid() ); ?>><?php echo esc_textarea( $order->get_meta( self::MESSAGE ) ); ?></textarea></p>
		<p class="wcpt-raq-box-actions">
			<?php if ( ! $order->get_date_paid() && $order->has_status( self::STATUSES ) ) : ?>
				<?php if ( self::active( $order ) ) : ?>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wcpt_raq_box_revise&order_id=' . $order->get_id() ), 'wcpt_raq_box_revise_' . $order->get_id() ) ); ?>"><?php esc_html_e( 'Return to editing', 'wcpt-request-a-quote' ); ?></a>
				<?php else : ?>
					<a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wcpt_raq_box_send&order_id=' . $order->get_id() ), 'wcpt_raq_box_send_' . $order->get_id() ) ); ?>"><?php esc_html_e( 'Send quote to customer', 'wcpt-request-a-quote' ); ?></a>
				<?php endif; ?>
			<?php endif; ?>
			<?php if ( $order->get_meta( self::OFFER ) ) : ?>
				<a class="button" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( self::print_url( $order ) ); ?>"><?php esc_html_e( 'Print / Save as PDF', 'wcpt-request-a-quote' ); ?></a>
			<?php endif; ?>
		</p>
		<p class="description"><?php esc_html_e( 'Edit item prices, shipping and taxes, then send the quote. Payment moves a paid quote to Orders automatically.', 'wcpt-request-a-quote' ); ?></p>
		<?php
		foreach ( (array) $order->get_meta( '_wcpt_raq_extra_fields' ) as $key => $value ) {
			if ( '' !== $value ) {
				$fields = UI::fields();
				printf( '<p><strong>%s:</strong> %s</p>', esc_html( $fields[ $key ]['label'] ?? $key ), esc_html( $value ) );
			}
		}
	}

	public static function save_box( $id ) {
		$order = wc_get_order( $id );
		$nonce = sanitize_text_field( wp_unslash( $_POST['wcpt_raq_quote_nonce'] ?? '' ) );
		if ( ! self::is_quote( $order ) || ! current_user_can( 'edit_shop_order', $id ) || ! wp_verify_nonce( $nonce, 'wcpt_raq_quote_box_' . $id ) ) {
			return;
		}
		$order->update_meta_data( self::NEEDS_ATTENTION, empty( $_POST['wcpt_raq_needs_attention'] ) ? '' : 'yes' );
		$order->update_meta_data( self::STAFF_NOTE, wp_html_excerpt( sanitize_textarea_field( wp_unslash( $_POST['wcpt_raq_staff_note'] ?? '' ) ), 2000 ) );
		if ( ! self::active( $order ) && ! $order->get_date_paid() ) {
			$raw = sanitize_text_field( wp_unslash( $_POST['wcpt_raq_expiry'] ?? '' ) );
			$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $raw, wp_timezone() );
			if ( '' !== $raw && ( ! $date || $date->format( 'Y-m-d' ) !== $raw ) ) {
				\WC_Admin_Meta_Boxes::add_error( __( 'Enter a valid quote expiry date.', 'wcpt-request-a-quote' ) );
				return;
			}
			$order->update_meta_data( self::EXPIRY, $date ? $date->setTime( 23, 59, 59 )->getTimestamp() : 0 );
			$order->update_meta_data( self::MESSAGE, wp_html_excerpt( sanitize_textarea_field( wp_unslash( $_POST['wcpt_raq_message'] ?? '' ) ), 3000 ) );
		}
		$order->update_meta_data( self::ITEM_COUNT, $order->get_item_count() );
		$order->save_meta_data();
		Counts::invalidate();
	}

	public static function box_send() {
		$id = absint( $_GET['order_id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $id || ! current_user_can( 'edit_shop_order', $id ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'wcpt_raq_box_send_' . $id ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'wcpt-request-a-quote' ), '', array( 'response' => 403 ) );
		}
		$order = wc_get_order( $id );
		if ( $order ) {
			self::send( $order );
		}
		wp_safe_redirect( $order ? $order->get_edit_order_url() : self::quotes_list_url() );
		exit;
	}

	public static function box_revise() {
		$id = absint( $_GET['order_id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $id || ! current_user_can( 'edit_shop_order', $id ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'wcpt_raq_box_revise_' . $id ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'wcpt-request-a-quote' ), '', array( 'response' => 403 ) );
		}
		$order = wc_get_order( $id );
		if ( $order ) {
			self::revise( $order );
		}
		wp_safe_redirect( $order ? $order->get_edit_order_url() : self::quotes_list_url() );
		exit;
	}

	public static function order_actions( $actions, $order ) {
		if ( self::is_quote( $order ) ) {
			$actions['wcpt_raq_receipt'] = __( 'Resend quote request notifications', 'wcpt-request-a-quote' );
			if ( ! $order->get_date_paid() && $order->has_status( self::STATUSES ) ) {
				$actions['wcpt_raq_send'] = __( 'Send quote to customer', 'wcpt-request-a-quote' );
				if ( self::active( $order ) ) {
					$actions['wcpt_raq_revise'] = __( 'Return quote to editing', 'wcpt-request-a-quote' );
				}
			}
		}
		return $actions;
	}

	public static function send( $order ) {
		$id = $order->get_id();
		if ( ! current_user_can( 'edit_shop_order', $id ) ) {
			return;
		}
		$result = Quote_List::with_lock( 'order:' . $id, static function () use ( $id ) {
			$order = wc_get_order( $id );
			if ( ! self::is_quote( $order ) || ! $order->has_status( self::STATUSES ) || $order->get_date_paid() ||
				$order->get_total() <= 0 || ! $order->get_item_count() || self::expired( $order ) || ! is_email( $order->get_billing_email() ) ) {
				return Quote_List::error( 'send', __( 'To send a quote, add priced items, a valid billing email and an expiry date in the future (or leave it blank). The quote must be unpaid.', 'wcpt-request-a-quote' ) );
			}
			if ( ! self::active( $order ) || ! $order->get_meta( self::OFFER ) ) {
				$order->update_meta_data( self::OFFER, wp_generate_uuid4() );
				// A revised offer gets a new order key, invalidating earlier pay links.
				$order->set_order_key( wc_generate_order_key() );
				$order->set_status( 'quote-sent' );
			}
			$order->delete_meta_data( self::NEEDS_ATTENTION );
			$order->delete_meta_data( Cron::REMIND_META );
			$order->update_meta_data( self::ITEM_COUNT, $order->get_item_count() );
			$order->save();
			$sent = Emails::deliver( 'sent', $order );
			if ( $sent ) {
				do_action( 'wcpt_raq_quote_sent', $id );
			}
			Counts::invalidate();
			return $sent ? true : Quote_List::error( 'email', __( 'The offer was saved but could not be emailed. Check the email configuration and resend it.', 'wcpt-request-a-quote' ) );
		} );
		if ( is_wp_error( $result ) ) {
			\WC_Admin_Meta_Boxes::add_error( $result->get_error_message() );
		}
	}

	public static function revise( $order ) {
		$id = $order->get_id();
		if ( current_user_can( 'edit_shop_order', $id ) ) {
			Quote_List::with_lock( 'order:' . $id, static function () use ( $id ) {
				$order = wc_get_order( $id );
				if ( self::is_quote( $order ) && self::active( $order ) && ! $order->get_date_paid() ) {
					$order->delete_meta_data( self::OFFER );
					$order->update_meta_data( self::NEEDS_ATTENTION, 'yes' );
					$order->update_status( 'quote-requested', __( 'Offer withdrawn for editing.', 'wcpt-request-a-quote' ) );
				}
			} );
		}
	}

	public static function resend_receipt( $order ) {
		if ( self::is_quote( $order ) && current_user_can( 'edit_shop_order', $order->get_id() ) ) {
			Emails::receipt( $order );
		}
	}

	public static function before_hpos_view_links( $views ) {
		if ( self::is_quotes_list_request() ) {
			return self::quote_status_views();
		}
		return $views;
	}

	public static function orders_view( $views ) {
		if ( self::is_quotes_list_request() ) {
			return self::quote_status_views();
		}
		foreach ( self::STATUSES as $status ) {
			unset( $views[ 'wc-' . $status ] );
		}
		unset( $views['wcpt-quotes'] );
		return $views;
	}

	public static function orders_list_count( $count, $status ) {
		if ( self::is_quotes_list_request() ) {
			return $count;
		}
		$subtract = 0;
		foreach ( (array) $status as $slug ) {
			$counts    = self::quote_status_counts( array( $slug ) );
			$subtract += $counts[ $slug ] ?? 0;
		}
		return max( 0, (int) $count - $subtract );
	}

	public static function legacy_orders_count( $counts, $type ) {
		if ( 'shop_order' !== $type || self::is_quotes_list_request() || ! is_admin() ) {
			return $counts;
		}
		global $pagenow;
		if ( 'edit.php' !== $pagenow ) {
			return $counts;
		}
		foreach ( get_object_vars( $counts ) as $slug => $total ) {
			if ( ! $total ) {
				continue;
			}
			$quote_counts   = self::quote_status_counts( array( $slug ) );
			$counts->{$slug} = max( 0, (int) $total - ( $quote_counts[ $slug ] ?? 0 ) );
		}
		return $counts;
	}

	private static function quote_status_arg() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
			return 'status';
		}
		return 'post_status';
	}

	private static function current_quote_status_view() {
		$status_arg = self::quote_status_arg();
		$current    = '';
		if ( ! empty( $_GET[ $status_arg ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$current = sanitize_text_field( wp_unslash( $_GET[ $status_arg ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		} elseif ( ! empty( $_GET['status'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$current = sanitize_text_field( wp_unslash( $_GET['status'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		} elseif ( ! empty( $_GET['post_status'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$current = sanitize_text_field( wp_unslash( $_GET['post_status'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		return ( '' === $current || 'all' === $current ) ? 'all' : $current;
	}

	private static function quote_visible_statuses() {
		$statuses = wc_get_order_statuses();
		$visible  = array();
		foreach ( self::QUOTE_ADMIN_STATUSES as $status ) {
			$key = 'wc-' . $status;
			if ( isset( $statuses[ $key ] ) ) {
				$visible[ $key ] = $statuses[ $key ];
			}
		}
		$trash = get_post_status_object( 'trash' );
		if ( $trash ) {
			$visible['trash'] = $trash->label;
		}
		return $visible;
	}

	private static function quote_status_counts( array $slugs ) {
		return Counts::for_slugs( $slugs );
	}

	public static function list_columns( $columns ) {
		if ( ! self::is_quotes_list_request() ) {
			return $columns;
		}
		$extra = array(
			'wcpt_raq_expires' => __( 'Expires', 'wcpt-request-a-quote' ),
			'wcpt_raq_items'   => __( 'Items', 'wcpt-request-a-quote' ),
			'wcpt_raq_note'    => __( 'Customer note', 'wcpt-request-a-quote' ),
		);
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'order_status' === $key || 'status' === $key ) {
				$new = array_merge( $new, $extra );
			}
		}
		if ( ! isset( $new['wcpt_raq_expires'] ) ) {
			$new = array_merge( $new, $extra );
		}
		return $new;
	}

	public static function render_list_column( $column, $order ) {
		self::render_quote_column( $column, $order );
	}

	public static function render_legacy_list_column( $column, $post_id ) {
		if ( ! self::is_quotes_list_request() ) {
			return;
		}
		self::render_quote_column( $column, wc_get_order( $post_id ) );
	}

	private static function render_quote_column( $column, $order ) {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		if ( 'wcpt_raq_expires' === $column ) {
			$expiry = (int) $order->get_meta( self::EXPIRY );
			echo $expiry ? esc_html( wp_date( get_option( 'date_format' ), $expiry ) ) : '&mdash;';
			if ( 'yes' === $order->get_meta( self::NEEDS_ATTENTION ) ) {
				echo ' <span class="awaiting-mod" title="' . esc_attr__( 'Needs attention', 'wcpt-request-a-quote' ) . '">!</span>';
			}
			return;
		}
		if ( 'wcpt_raq_items' === $column ) {
			$count = (int) $order->get_meta( self::ITEM_COUNT );
			echo esc_html( (string) ( $count > 0 ? $count : $order->get_item_count() ) );
			return;
		}
		if ( 'wcpt_raq_note' === $column ) {
			$note = $order->get_customer_note();
			echo $note ? esc_html( wp_html_excerpt( $note, 48, '…' ) ) : '&mdash;';
		}
	}

	public static function print_signature( \WC_Order $order ) {
		return hash_hmac( 'sha256', $order->get_id() . ':print:' . (string) $order->get_meta( self::OFFER ), wp_salt( 'auth' ) );
	}

	public static function print_url( \WC_Order $order ) {
		return add_query_arg(
			array(
				'wcpt_raq_print' => $order->get_id(),
				'token'         => self::print_signature( $order ),
			),
			home_url( '/' )
		);
	}

	public static function can_print( $order, $token ) {
		if ( ! self::is_quote( $order ) ) {
			return false;
		}
		if ( is_user_logged_in() && (int) $order->get_customer_id() === get_current_user_id() ) {
			return true;
		}
		return $order->get_meta( self::OFFER ) && is_string( $token ) && hash_equals( self::print_signature( $order ), $token );
	}

	private static function format_status_view_link( $url, $name, $count, $current ) {
		return sprintf(
			'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
			esc_url( $url ),
			$current ? ' class="current" aria-current="page"' : '',
			esc_html( $name ),
			number_format_i18n( $count )
		);
	}

	private static function quote_status_views() {
		$base       = self::quotes_list_url();
		$status_arg = self::quote_status_arg();
		$current    = self::current_quote_status_view();
		$statuses   = self::quote_visible_statuses();
		$counts     = self::quote_status_counts( array_keys( $statuses ) );

		$all_count = 0;
		foreach ( $counts as $slug => $count ) {
			$object = get_post_status_object( $slug );
			if ( $object && ! empty( $object->show_in_admin_all_list ) && 'auto-draft' !== $slug ) {
				$all_count += $count;
			}
		}

		$views = array(
			'all' => self::format_status_view_link(
				add_query_arg( $status_arg, 'all', $base ),
				__( 'All', 'woocommerce' ),
				$all_count,
				'all' === $current
			),
		);

		foreach ( $statuses as $slug => $label ) {
			$count = $counts[ $slug ] ?? 0;
			if ( $count < 1 ) {
				continue;
			}
			$views[ $slug ] = self::format_status_view_link(
				add_query_arg( $status_arg, $slug, $base ),
				$label,
				$count,
				$slug === $current
			);
		}

		return $views;
	}

	private static function meta_query( array $query ) {
		$query[] = array( 'key' => self::MARKER, 'value' => 'yes' );
		return $query;
	}

	private static function exclude_quotes_meta_query( array $query ) {
		$exclude = array(
			'relation' => 'OR',
			array(
				'key'     => self::MARKER,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => self::MARKER,
				'value'   => 'yes',
				'compare' => '!=',
			),
		);
		if ( empty( $query ) ) {
			return array( $exclude );
		}
		return array(
			'relation' => 'AND',
			$query,
			$exclude,
		);
	}

	public static function legacy_orders_view( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || 'shop_order' !== $query->get( 'post_type' ) ) {
			return;
		}
		if ( self::is_quotes_list_request() ) {
			$query->set( 'meta_query', self::meta_query( (array) $query->get( 'meta_query' ) ) );
			return;
		}
		$query->set( 'meta_query', self::exclude_quotes_meta_query( (array) $query->get( 'meta_query' ) ) );
	}

	public static function hpos_orders_view( $args ) {
		if ( self::is_quotes_list_request() ) {
			$args['meta_query'] = self::meta_query( $args['meta_query'] ?? array() );
		} else {
			$args['meta_query'] = self::exclude_quotes_meta_query( $args['meta_query'] ?? array() );
		}
		return $args;
	}

	private static function signature( $order, $action ) {
		return hash_hmac( 'sha256', $order->get_id() . ':' . $order->get_meta( self::OFFER ) . ':' . $action, wp_salt( 'auth' ) );
	}

	public static function response_url( $order, $action ) {
		return add_query_arg( array(
			'wcpt_quote' => $order->get_id(),
			'response'   => $action,
			'token'      => self::signature( $order, $action ),
		), Settings::page_url() ?: home_url( '/' ) );
	}

	public static function account_actions( $actions, $order ) {
		if ( self::is_quote( $order ) && self::active( $order ) && ! self::expired( $order ) ) {
			$actions['wcpt-decline'] = array( 'url' => self::response_url( $order, 'decline' ), 'name' => __( 'Decline quote', 'wcpt-request-a-quote' ) );
		}
		return $actions;
	}

	public static function expire_pay_view() {
		if ( ! is_wc_endpoint_url( 'order-pay' ) || ! is_string( $_GET['key'] ?? null ) ) {
			return;
		}
		$id    = absint( get_query_var( 'order-pay' ) );
		$order = wc_get_order( $id );
		$key   = wp_unslash( $_GET['key'] );
		if ( self::is_quote( $order ) && self::expired( $order ) && hash_equals( $order->get_order_key(), $key ) &&
			( ! $order->get_customer_id() || get_current_user_id() === $order->get_customer_id() ) ) {
			wc_add_notice( __( 'This quote has expired. Contact the shop for an updated offer.', 'wcpt-request-a-quote' ), 'error' );
		}
	}

	public static function respond() {
		if ( empty( $_GET['wcpt_quote'] ) ) {
			return;
		}
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
		$id     = absint( $_GET['wcpt_quote'] );
		$action = sanitize_key( wp_unslash( $_GET['response'] ?? '' ) );
		$token  = sanitize_text_field( wp_unslash( $_GET['token'] ?? '' ) );
		$order  = wc_get_order( $id );
		$valid_link = static function ( $order ) use ( $action, $token ) {
			return self::is_quote( $order ) && in_array( $action, array( 'accept', 'decline' ), true ) && $order->get_meta( self::OFFER ) &&
				hash_equals( self::signature( $order, $action ), $token );
		};
		$authorized = static function ( $order ) use ( $valid_link ) {
			return $valid_link( $order ) &&
				( ! $order->get_customer_id() || get_current_user_id() === $order->get_customer_id() );
		};
		$post = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' );
		if ( ! $post && ! is_user_logged_in() && $valid_link( $order ) && $order->get_customer_id() ) {
			wp_safe_redirect( wp_login_url( self::response_url( $order, $action ) ) );
			exit;
		}
		if ( ! $authorized( $order ) ) {
			wp_die( esc_html__( 'This link is invalid or you are not signed into the account that requested the quote.', 'wcpt-request-a-quote' ), '', array( 'response' => 403 ) );
		}
		$nonce_action = 'wcpt_raq_response_' . $token;
		if ( $post && ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), $nonce_action ) ) {
			wp_die( esc_html__( 'Could not verify the confirmation. Reopen the link and try again.', 'wcpt-request-a-quote' ), '', array( 'response' => 403 ) );
		}
		$label = 'accept' === $action ? __( 'Accept quote', 'wcpt-request-a-quote' ) : __( 'Decline quote', 'wcpt-request-a-quote' );
		if ( $post || self::expired( $order ) ) {
			$result = Quote_List::with_lock( 'order:' . $id, static function () use ( $id, $action, $post, $authorized ) {
				$order = wc_get_order( $id );
				if ( ! $authorized( $order ) || ! self::active( $order ) || $order->get_date_paid() ) {
					return Quote_List::error( 'inactive', __( 'This quote is no longer open.', 'wcpt-request-a-quote' ), 409 );
				}
				if ( self::expired( $order ) ) {
					$order->update_status( 'quote-expired' );
					return Quote_List::error( 'expired', __( 'This quote has expired. Contact the shop for an updated offer.', 'wcpt-request-a-quote' ), 410 );
				}
				if ( $post ) {
					$order->update_status( 'accept' === $action ? 'quote-accepted' : 'quote-rejected' );
				}
				return $order;
			} );
			if ( is_wp_error( $result ) ) {
				wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => $result->get_error_data()['status'] ) );
			}
			if ( 'accept' === $action ) {
				wp_safe_redirect( $result->get_checkout_payment_url(), 303 );
				exit;
			}
			Emails::deliver( 'declined', $result );
			wp_safe_redirect( add_query_arg( 'quote-declined', '1', Settings::page_url() ?: home_url( '/' ) ), 303 );
			exit;
		}
		if ( ! self::active( $order ) || $order->get_date_paid() ) {
			wp_die( esc_html__( 'This quote is no longer open.', 'wcpt-request-a-quote' ), '', array( 'response' => 409 ) );
		}
		ob_start();
		?>
		<form method="post">
			<p><?php echo esc_html( $label ); ?> #<?php echo esc_html( $order->get_order_number() ); ?>?</p>
			<?php wp_nonce_field( $nonce_action, '_wpnonce', false ); ?>
			<button type="submit"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
		wp_die( ob_get_clean(), esc_html( $label ), array( 'response' => 200 ) );
	}
}
