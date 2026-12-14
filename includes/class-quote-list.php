<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;

final class Quote_List {
	const KEY = 'wcpt_raq_list';
	const MAX_LINES = 100;
	const MAX_QUANTITY = 100000;

	public static function register() {
		add_action( 'wc_ajax_wcpt_raq', array( self::class, 'ajax' ) );
		add_action( 'woocommerce_guest_session_to_user_id', array( self::class, 'merge_guest_session' ) );
	}

	public static function merge_guest_session() {
		if ( WC()->session && WC()->session->get( self::KEY ) ) {
			self::read();
		}
	}

	/**
	 * Serialize writes for one customer, including duplicate submissions. Release
	 * automatically on connection loss; no persistent lock rows to clean up.
	 */
	public static function with_lock( $identity, callable $work ) {
		global $wpdb;
		$key = 'wcpt_raq_' . substr( hash( 'sha256', $wpdb->prefix . ':' . $identity ), 0, 48 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 3)', $key ) ) ) {
			return self::error( 'busy', __( 'The quote list is busy. Please try again.', 'wcpt-request-a-quote' ), 409 );
		}
		try {
			return $work();
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) );
		}
	}

	private static function session() {
		if ( ! WC()->session ) {
			WC()->initialize_session();
		}
		return WC()->session;
	}

	public static function customer() {
		$user = get_current_user_id();
		return $user ? 'user:' . $user : 'guest:' . self::session()->get_customer_id();
	}

	public static function read( $fresh = false ) {
		$user    = get_current_user_id();
		$session = self::session();
		if ( $fresh && $user ) {
			wp_cache_delete( $user, 'user_meta' );
		}
		$state = $user ? get_user_meta( $user, self::KEY, true ) : $session->get( self::KEY );
		if ( $fresh && ! $user && $session->has_session() ) {
			$stored = method_exists( $session, 'get_session_data_from_storage' ) ? $session->get_session_data_from_storage() : $session->get_session_data();
			$state = maybe_unserialize( $stored[ self::KEY ] ?? null );
		}
		$state   = is_array( $state ) ? $state : array( 'items' => array(), 'merge' => '' );
		// WooCommerce migrates the guest session on sign-in before a list is read.
		$guest = $user ? $session->get( self::KEY ) : null;
		if ( ! empty( $guest['items'] ) && ! empty( $guest['merge'] ) ) {
			$state = self::with_lock( self::customer(), static function () use ( $user, $guest, $session ) {
				wp_cache_delete( $user, 'user_meta' );
				$saved = get_user_meta( $user, self::KEY, true );
				$saved = is_array( $saved ) ? $saved : array( 'items' => array(), 'merged' => array() );
				if ( ! isset( $saved['merged'][ $guest['merge'] ] ) ) {
					foreach ( $guest['items'] as $key => $line ) {
						if ( isset( $saved['items'][ $key ] ) ) {
							$product = wc_get_product( $line['id'] );
							$max = $product && $product->is_sold_individually() ? 1 : self::MAX_QUANTITY;
							$line['quantity'] = min( $max, $line['quantity'] + $saved['items'][ $key ]['quantity'] );
							$line['note'] = self::note( implode( "\n", array_unique( array_filter( array( $saved['items'][ $key ]['note'], $line['note'] ) ) ) ) );
						} elseif ( count( $saved['items'] ) >= self::MAX_LINES ) {
							continue;
						}
						$saved['items'][ $key ] = $line;
					}
					$saved['merged'][ $guest['merge'] ] = true;
					$saved['merged'] = array_slice( $saved['merged'], -20, null, true );
					$saved['revision_key'] = wp_generate_uuid4();
					if ( ! update_user_meta( $user, self::KEY, $saved ) ) {
						return self::error( 'save_failed', __( 'Could not save your quote list.', 'wcpt-request-a-quote' ), 500 );
					}
				}
				$session->__unset( self::KEY );
				$session->save_data();
				return $saved;
			} );
		}
		return $state;
	}

	public static function save( array $state ) {
		$user = get_current_user_id();
		if ( $user ) {
			return $state === get_user_meta( $user, self::KEY, true ) || (bool) update_user_meta( $user, self::KEY, $state );
		}
		$session = self::session();
		if ( empty( $state['items'] ) && ! $session->has_session() ) {
			return true;
		}
		$state['merge'] = $state['merge'] ?: wp_generate_uuid4();
		$session->set( self::KEY, $state );
		$session->set_customer_session_cookie( true );
		$session->save_data();
		return true;
	}

	public static function error( $code, $message, $status = 400 ) {
		return new \WP_Error( 'wcpt_raq_' . $code, $message, array( 'status' => $status ) );
	}

	private static function note( $value ) {
		return is_string( $value ) ? wp_html_excerpt( sanitize_textarea_field( $value ), 500 ) : '';
	}

	public static function revision( array $state ) {
		return hash( 'sha256', wp_json_encode( array( $state['revision_key'] ?? '', $state['items'] ) ) );
	}

	public static function line( array $input ) {
		$id      = is_numeric( $input['id'] ?? null ) ? absint( $input['id'] ) : 0;
		$product = $id ? wc_get_product( $id ) : false;
		if ( $product && $product->is_type( 'variable' ) && ! empty( $input['attributes'] ) && is_array( $input['attributes'] ) ) {
			$attributes = array_filter( $input['attributes'], 'is_string' );
			$id = \WC_Data_Store::load( 'product' )->find_matching_product_variation( $product, wc_clean( $attributes ) );
			$product = $id ? wc_get_product( $id ) : $product;
		}
		if ( ! $product || ! Policy::eligible( $product ) ) {
			return self::error( 'product', __( 'This product is no longer available for a quote.', 'wcpt-request-a-quote' ) );
		}
		if ( $product->is_type( 'variable' ) ) {
			return self::error( 'options', __( 'Choose all product options before adding to your quote.', 'wcpt-request-a-quote' ) );
		}
		$attributes = array();
		if ( $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );
			$given  = is_array( $input['attributes'] ?? null ) ? $input['attributes'] : array();
			foreach ( $product->get_variation_attributes() as $key => $defined ) {
				$value = isset( $given[ $key ] ) && is_scalar( $given[ $key ] ) ? wc_clean( (string) $given[ $key ] ) : $defined;
				$choices = array();
				if ( '' === $defined ) {
					foreach ( $parent->get_variation_attributes() as $name => $values ) {
						if ( wc_variation_attribute_name( $name ) === $key ) {
							$choices = $values;
							break;
						}
					}
				}
				if ( '' === $value || ( '' !== $defined && $defined !== $value ) || ( '' === $defined && ! in_array( $value, $choices, true ) ) ) {
					return self::error( 'options', __( 'Choose all product options before adding to your quote.', 'wcpt-request-a-quote' ) );
				}
				$attributes[ $key ] = $value;
			}
			ksort( $attributes );
		}
		$quantity = $input['quantity'] ?? 1;
		if ( ! is_numeric( $quantity ) || ! is_finite( (float) $quantity ) || $quantity <= 0 || $quantity > self::MAX_QUANTITY ) {
			return self::error( 'quantity', __( 'Enter a valid quote quantity.', 'wcpt-request-a-quote' ) );
		}
		$quantity = wc_stock_amount( $quantity );
		if ( $quantity <= 0 || ( $product->is_sold_individually() && $quantity > 1 ) ) {
			return self::error( 'quantity', __( 'This product does not support that quantity.', 'wcpt-request-a-quote' ) );
		}
		return array(
			'key'        => (string) $id . ( $attributes ? '-' . substr( hash( 'sha256', wp_json_encode( $attributes ) ), 0, 24 ) : '' ),
			'id'         => $id,
			'attributes' => $attributes,
			'quantity'   => $quantity,
			'note'       => self::note( $input['note'] ?? '' ),
		);
	}

	private static function add( array &$items, array $input, $skip_existing = false ) {
		$line = self::line( $input );
		if ( is_wp_error( $line ) ) {
			return $line;
		}
		$key = $line['key'];
		if ( isset( $items[ $key ] ) ) {
			if ( $skip_existing ) {
				return true;
			}
			$line = self::line( array_replace( $items[ $key ], array( 'quantity' => $items[ $key ]['quantity'] + $line['quantity'] ) ) );
			if ( is_wp_error( $line ) ) {
				return $line;
			}
		} elseif ( count( $items ) >= self::MAX_LINES ) {
			return self::error( 'limit', __( 'Your quote list is full.', 'wcpt-request-a-quote' ) );
		}
		$items[ $key ] = $line;
		return true;
	}

	public static function mutate( $operation, array $input, array $state ) {
		$items = &$state['items'];
		$key   = is_string( $input['key'] ?? null ) ? $input['key'] : '';
		switch ( $operation ) {
			case 'add':
				$result = self::add( $items, $input );
				break;
			case 'bulk_add':
				$selected = $input['items'] ?? null;
				if ( ! is_array( $selected ) || ! $selected || count( $selected ) > self::MAX_LINES ) {
					return self::error( 'bulk_size', __( 'Select between 1 and 100 products to add at once.', 'wcpt-request-a-quote' ) );
				}
				foreach ( $selected as $selection ) {
					if ( ! is_array( $selection ) ) {
						return self::error( 'selection', __( 'One of the selected rows could not be added.', 'wcpt-request-a-quote' ) );
					}
					$result = self::add( $items, $selection, Settings::enabled( 'floating' ) );
					if ( is_wp_error( $result ) ) {
						return $result;
					}
				}
				break;
			case 'update':
				if ( ! isset( $items[ $key ] ) ) {
					return self::error( 'missing', __( 'This item is no longer in your quote list.', 'wcpt-request-a-quote' ), 409 );
				}
				$line = self::line( array_replace( $items[ $key ], array_intersect_key( $input, array( 'quantity' => true, 'note' => true ) ) ) );
				if ( is_wp_error( $line ) ) {
					return $line;
				}
				$items[ $key ] = $line;
				break;
			case 'remove':
				unset( $items[ $key ] );
				break;
			case 'clear':
				$items = array();
				break;
			case 'copy':
				if ( ! Settings::enabled( 'copy_cart' ) || ! WC()->cart ) {
					return self::error( 'cart', __( 'Copying cart items is unavailable.', 'wcpt-request-a-quote' ) );
				}
				$cart = WC()->cart->get_cart();
				if ( ! $cart ) {
					return self::error( 'empty_cart', __( 'Your shopping cart is empty.', 'wcpt-request-a-quote' ) );
				}
				foreach ( $cart as $item ) {
					$result = self::add( $items, array( 'id' => $item['variation_id'] ?: $item['product_id'], 'quantity' => $item['quantity'], 'attributes' => $item['variation'] ) );
					if ( is_wp_error( $result ) ) {
						return $result;
					}
				}
				break;
			default:
				return self::error( 'operation', __( 'Unknown quote list operation.', 'wcpt-request-a-quote' ) );
		}
		if ( isset( $result ) && is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! ( 'clear' === $operation && empty( $items ) && empty( $state['revision_key'] ) ) ) {
			$state['revision_key'] = wp_generate_uuid4();
			if ( ! self::save( $state ) ) {
				return self::error( 'save_failed', __( 'Could not save your quote list.', 'wcpt-request-a-quote' ), 500 );
			}
		}
		return $state;
	}

	public static function ajax() {
		nocache_headers();
		// A custom header prevents cross-origin form posts; a fresh nonce is obtained from the state request, never from cached markup.
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || '1' !== ( $_SERVER['HTTP_X_WCPT_QUOTE'] ?? '' ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid quote request.', 'wcpt-request-a-quote' ) ), 403 );
		}
		$body = file_get_contents( 'php://input', false, null, 0, 65537 );
		$data = is_string( $body ) && strlen( $body ) <= 65536 ? json_decode( $body, true ) : null;
		$op   = is_array( $data ) && is_string( $data['operation'] ?? null ) ? $data['operation'] : '';
		if ( ! Settings::is_active() ) {
			wp_send_json_error( array( 'message' => __( 'Request a Quote is currently disabled.', 'wcpt-request-a-quote' ) ), 403 );
		}
		if ( 'state' !== $op && ( ! is_string( $data['nonce'] ?? null ) || ! wp_verify_nonce( $data['nonce'], 'wcpt_raq' ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Please reload to refresh your quote list.', 'wcpt-request-a-quote' ) ), 403 );
		}
		if ( 'copy' === $op && ! WC()->cart ) {
			wc_load_cart();
		}
		$get_state = static function () use ( $op, $data ) {
			$state = self::read( 'state' !== $op );
			if ( 'state' === $op || is_wp_error( $state ) ) {
				return $state;
			}
			if ( 'submit' === $op ) {
				return Quote_Orders::submit( $data, $state );
			}
			if ( ( $data['revision'] ?? '' ) !== self::revision( $state ) ) {
				return self::error( 'stale', __( 'Your quote list changed. Please review it and try again.', 'wcpt-request-a-quote' ), 409 );
			}
			return self::mutate( $op, $data, $state );
		};
		$result = 'state' === $op ? $get_state() : self::with_lock( self::customer(), $get_state );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'code' => $result->get_error_code(), 'message' => $result->get_error_message() ), $result->get_error_data()['status'] ?? 400 );
		}
		$receipt = $result['receipt'] ?? null;
		$payload = array( 'receipt' => $receipt );
		if ( ! empty( $result['receipt_details'] ) && is_array( $result['receipt_details'] ) ) {
			$payload['receipt_details'] = $result['receipt_details'];
		}
		wp_send_json_success( array_merge( UI::state( $result ), $payload ) );
	}
}
