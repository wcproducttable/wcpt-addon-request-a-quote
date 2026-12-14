<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;

/**
 * Cached quote status / attention counts with stampede protection.
 */
final class Counts {
	const TTL = 60;

	public static function register() {
		add_action( 'wcpt_raq_quote_status_changed', array( self::class, 'invalidate' ) );
		add_action( 'wcpt_raq_quote_requested', array( self::class, 'invalidate' ) );
		add_action( 'wcpt_raq_quote_sent', array( self::class, 'invalidate' ) );
		add_action( 'wcpt_raq_quote_graduated', array( self::class, 'invalidate' ) );
		add_action( 'wcpt_raq_quotes_expired', array( self::class, 'invalidate' ) );
		add_action( 'woocommerce_trash_order', array( self::class, 'maybe_invalidate_order' ) );
		add_action( 'woocommerce_untrash_order', array( self::class, 'maybe_invalidate_order' ) );
		add_action( 'woocommerce_before_delete_order', array( self::class, 'maybe_invalidate_order' ), 10, 2 );
		add_action( 'wp_trash_post', array( self::class, 'maybe_invalidate_post' ) );
		add_action( 'untrashed_post', array( self::class, 'maybe_invalidate_post' ) );
		add_action( 'before_delete_post', array( self::class, 'maybe_invalidate_post' ) );
	}

	/**
	 * Trash / permanent delete do not always fire quote status-changed.
	 *
	 * @param int             $order_id Order ID.
	 * @param \WC_Order|null $order    Order when provided by WooCommerce.
	 */
	public static function maybe_invalidate_order( $order_id, $order = null ) {
		if ( ! $order instanceof \WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( Quote_Orders::is_quote( $order ) || Quote_Orders::was_quote( $order ) ) {
			self::invalidate();
		}
	}

	/**
	 * Legacy shop_order posts (non-HPOS).
	 *
	 * @param int $post_id Post ID.
	 */
	public static function maybe_invalidate_post( $post_id ) {
		if ( 'shop_order' !== get_post_type( $post_id ) ) {
			return;
		}
		self::maybe_invalidate_order( $post_id );
	}

	private static function cache_key() {
		return 'wcpt_raq_status_counts_' . get_current_blog_id();
	}

	private static function lock_key() {
		return 'wcpt_raq_counts_lock_' . get_current_blog_id();
	}

	public static function invalidate() {
		delete_transient( self::cache_key() );
	}

	/**
	 * @return array<string,int> Map of status slug (wc-processing|trash|…) => count.
	 */
	public static function all() {
		$key  = self::cache_key();
		$data = get_transient( $key );
		if ( is_array( $data ) ) {
			return $data;
		}

		$lock = self::lock_key();
		if ( get_transient( $lock ) ) {
			return is_array( $data ) ? $data : array();
		}
		set_transient( $lock, 1, 15 );

		try {
			$slugs = array_merge(
				array_map(
					static function ( $status ) {
						return 'wc-' . $status;
					},
					Quote_Orders::QUOTE_ADMIN_STATUSES
				),
				array( 'trash' )
			);
			$map = array();
			foreach ( $slugs as $slug ) {
				$status = 0 === strpos( $slug, 'wc-' ) ? substr( $slug, 3 ) : $slug;
				$result = Quote_Orders::query(
					array(
						'limit'    => 1,
						'return'   => 'ids',
						'paginate' => true,
						'status'   => array( $status ),
					)
				);
				$map[ $slug ] = is_object( $result ) && isset( $result->total ) ? (int) $result->total : 0;
			}
			// Prefer needs-attention meta among requested; fall back to all requested.
			$attention = Quote_Orders::query(
				array(
					'limit'      => 1,
					'return'     => 'ids',
					'paginate'   => true,
					'status'     => array( 'quote-requested' ),
					'meta_key'   => Quote_Orders::NEEDS_ATTENTION,
					'meta_value' => 'yes',
				)
			);
			$map['_needs_attention'] = is_object( $attention ) && isset( $attention->total )
				? (int) $attention->total
				: (int) ( $map['wc-quote-requested'] ?? 0 );

			set_transient( $key, $map, self::TTL );
			return $map;
		} finally {
			delete_transient( $lock );
		}
	}

	/**
	 * @param string[] $slugs
	 * @return array<string,int>
	 */
	public static function for_slugs( array $slugs ) {
		$all = self::all();
		$out = array();
		foreach ( $slugs as $slug ) {
			$out[ $slug ] = (int) ( $all[ $slug ] ?? 0 );
		}
		return $out;
	}

	public static function needs_attention() {
		$all = self::all();
		if ( isset( $all['_needs_attention'] ) ) {
			return (int) $all['_needs_attention'];
		}
		return (int) ( $all['wc-quote-requested'] ?? 0 );
	}

	public static function requested() {
		$all = self::all();
		return (int) ( $all['wc-quote-requested'] ?? 0 );
	}
}
