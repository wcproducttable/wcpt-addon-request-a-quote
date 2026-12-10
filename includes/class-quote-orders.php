<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;

final class Quote_Orders {
	const SOURCE = 'wcpt-quote';
	const MARKER = '_wcpt_raq_is_quote';
	const EXPIRY = '_wcpt_raq_expiry';
	const OFFER = '_wcpt_raq_offer';
	const MESSAGE = '_wcpt_raq_message';
	const STATUSES = array( 'quote-requested', 'quote-sent', 'quote-accepted', 'quote-rejected', 'quote-expired' );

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
		add_action( 'pre_get_posts', array( self::class, 'legacy_orders_view' ) );
		add_filter( 'woocommerce_shop_order_list_table_prepare_items_query_args', array( self::class, 'hpos_orders_view' ) );
		add_action( 'template_redirect', array( self::class, 'respond' ), 5 );
		add_action( 'template_redirect', array( self::class, 'expire_pay_view' ), 6 );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( self::class, 'account_actions' ), 10, 2 );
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
		return $statuses;
	}

	public static function is_quote( $order ) {
		return $order instanceof \WC_Order && 'yes' === $order->get_meta( self::MARKER );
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
		if ( self::is_quote( $order ) ) {
			do_action( 'wcpt_raq_quote_status_changed', $id, $from, $to );
			if ( in_array( $from, array( 'quote-sent', 'quote-accepted' ), true ) && 'processing' === $to ) {
				Emails::processing( $order );
			}
		}
	}

	public static function submit( array $data, array $state ) {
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
			$order->update_meta_data( '_wcpt_raq_request_key', $order_key );
			$order->update_meta_data( '_wcpt_raq_list_revision', Quote_List::revision( $state ) );
			$order->update_meta_data( '_wcpt_raq_extra_fields', array_filter( $fields, static function ( $key ) {
				return 0 === strpos( $key, 'extra_' );
			}, ARRAY_FILTER_USE_KEY ) );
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

	private static function receipt( $order, array $state ) {
		if ( $order->get_meta( '_wcpt_raq_list_revision' ) === Quote_List::revision( $state ) ) {
			$cleared = array_replace( $state, array( 'items' => array(), 'revision_key' => wp_generate_uuid4() ) );
			if ( Quote_List::save( $cleared ) ) {
				$state = $cleared;
			}
		}
		$state['receipt'] = $order->get_order_number();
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
			esc_html_e( 'This order is not a quote request.', 'wcpt-request-a-quote' );
			return;
		}
		if ( 'quote-expired' === self::effective_status( $order ) ) {
			echo '<p>' . esc_html__( 'This quote has expired.', 'wcpt-request-a-quote' ) . '</p>';
		}
		wp_nonce_field( 'wcpt_raq_quote_box_' . $order->get_id(), 'wcpt_raq_quote_nonce' );
		$expiry = (int) $order->get_meta( self::EXPIRY );
		?>
		<p><label for="wcpt-raq-expiry"><?php esc_html_e( 'Valid through (store time)', 'wcpt-request-a-quote' ); ?></label>
			<input id="wcpt-raq-expiry" name="wcpt_raq_expiry" type="date" value="<?php echo esc_attr( $expiry ? wp_date( 'Y-m-d', $expiry ) : '' ); ?>"></p>
		<p><label for="wcpt-raq-message"><?php esc_html_e( 'Message included in offer email', 'wcpt-request-a-quote' ); ?></label>
			<textarea id="wcpt-raq-message" name="wcpt_raq_message" maxlength="3000" rows="3" class="widefat"><?php echo esc_textarea( $order->get_meta( self::MESSAGE ) ); ?></textarea></p>
		<p><?php esc_html_e( 'Edit item prices, shipping and taxes, then choose Send quote to customer from Order actions. To change an active offer, return it to editing first.', 'wcpt-request-a-quote' ); ?></p>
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
		if ( self::active( $order ) || $order->get_date_paid() ) {
			return;
		}
		$raw = sanitize_text_field( wp_unslash( $_POST['wcpt_raq_expiry'] ?? '' ) );
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $raw, wp_timezone() );
		if ( '' !== $raw && ( ! $date || $date->format( 'Y-m-d' ) !== $raw ) ) {
			\WC_Admin_Meta_Boxes::add_error( __( 'Enter a valid quote expiry date.', 'wcpt-request-a-quote' ) );
			return;
		}
		$order->update_meta_data( self::EXPIRY, $date ? $date->setTime( 23, 59, 59 )->getTimestamp() : 0 );
		$order->update_meta_data( self::MESSAGE, wp_html_excerpt( sanitize_textarea_field( wp_unslash( $_POST['wcpt_raq_message'] ?? '' ) ), 3000 ) );
		$order->save_meta_data();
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
				$order->save();
			}
			$sent = Emails::deliver( 'sent', $order );
			if ( $sent ) {
				do_action( 'wcpt_raq_quote_sent', $id );
			}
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

	public static function orders_view( $views ) {
		$active = ! empty( $_GET['wcpt_quotes'] );
		$base = 'edit-shop_order' === get_current_screen()->id ? 'edit.php?post_type=shop_order' : 'admin.php?page=wc-orders';
		$views['wcpt-quotes'] = sprintf( '<a href="%s"%s>%s</a>', esc_url( add_query_arg( 'wcpt_quotes', '1', admin_url( $base ) ) ),
			$active ? ' class="current" aria-current="page"' : '', esc_html__( 'Quotes', 'wcpt-request-a-quote' ) );
		return $views;
	}

	private static function meta_query( array $query ) {
		$query[] = array( 'key' => self::MARKER, 'value' => 'yes' );
		return $query;
	}

	public static function legacy_orders_view( $query ) {
		if ( is_admin() && $query->is_main_query() && 'shop_order' === $query->get( 'post_type' ) && ! empty( $_GET['wcpt_quotes'] ) ) {
			$query->set( 'meta_query', self::meta_query( (array) $query->get( 'meta_query' ) ) );
		}
	}

	public static function hpos_orders_view( $args ) {
		if ( ! empty( $_GET['wcpt_quotes'] ) ) {
			$args['meta_query'] = self::meta_query( $args['meta_query'] ?? array() );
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
