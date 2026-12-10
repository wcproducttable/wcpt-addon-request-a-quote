<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;

final class Rest {
	const ROUTE = 'wcpt-quote/v1';

	public static function register() {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
		add_filter( 'rest_post_dispatch', array( self::class, 'no_cache' ), 10, 3 );
	}

	public static function routes() {
		$base = array( 'methods' => \WP_REST_Server::READABLE, 'permission_callback' => array( self::class, 'permission' ) );
		register_rest_route( self::ROUTE, '/quotes', $base + array(
			'callback' => array( self::class, 'index' ),
			'args'     => array(
				'page'     => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1, 'maximum' => 10000 ),
				'per_page' => array( 'type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => 50 ),
				'status'   => array( 'type' => 'string', 'enum' => array_map( static function ( $key ) {
					return substr( $key, 3 );
				}, array_keys( wc_get_order_statuses() ) ) ),
			),
		) );
		register_rest_route( self::ROUTE, '/quotes/(?P<id>[0-9]+)', $base + array(
			'callback' => static function ( $request ) {
				return rest_ensure_response( wcpt_raq_get_quote( (int) $request['id'] ) );
			},
		) );
	}

	public static function permission() {
		return current_user_can( Settings::READ_CAP ) ? true : Quote_List::error(
			'forbidden', __( 'You do not have permission to read quotes.', 'wcpt-request-a-quote' ), rest_authorization_required_code()
		);
	}

	public static function no_cache( $response, $server, $request ) {
		if ( 0 === strpos( $request->get_route(), '/' . self::ROUTE . '/' ) ) {
			$response->header( 'Cache-Control', 'private, no-store' );
		}
		return $response;
	}

	public static function index( $request ) {
		$args = array(
			'type'       => 'shop_order',
			'limit'      => $request['per_page'],
			'page'       => $request['page'],
			'orderby'    => 'ID',
			'order'      => 'DESC',
			'paginate'   => true,
		);
		if ( $request['status'] ) {
			$args['status'] = 'wc-' . $request['status'];
		}
		$results = Quote_Orders::query( $args );
		$response = new \WP_REST_Response( array_map( array( self::class, 'format' ), $results->orders ) );
		$response->header( 'X-WP-Total', (string) $results->total );
		$response->header( 'X-WP-TotalPages', (string) $results->max_num_pages );
		return $response;
	}

	public static function format( \WC_Order $order ) {
		$items = array();
		foreach ( $order->get_items() as $item ) {
			$items[] = array(
				'product_id'   => $item->get_product_id(),
				'variation_id' => $item->get_variation_id(),
				'quantity'     => $item->get_quantity(),
			);
		}
		$created = $order->get_date_created();
		$expiry  = (int) $order->get_meta( Quote_Orders::EXPIRY );
		return array(
			'id'               => $order->get_id(),
			'number'           => $order->get_order_number(),
			'status'           => $order->get_status(),
			'effective_status' => Quote_Orders::effective_status( $order ),
			'created_at'       => $created ? gmdate( DATE_ATOM, $created->getTimestamp() ) : null,
			'expires_at'       => $expiry ? gmdate( DATE_ATOM, $expiry ) : null,
			'currency'         => $order->get_currency(),
			'total'            => (string) $order->get_total(),
			'items'            => $items,
		);
	}
}
