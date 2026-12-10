<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;

final class Storefront {
	private static $rendered = array();

	public static function register() {
		add_action( 'template_redirect', array( self::class, 'cache_headers' ), 0 );
		add_filter( 'woocommerce_get_price_html', array( self::class, 'price' ), 90, 2 );
		add_filter( 'woocommerce_available_variation', array( self::class, 'variation_price' ), 90, 3 );
		add_filter( 'woocommerce_post_class', array( self::class, 'product_class' ), 10, 2 );
		add_filter( 'woocommerce_add_to_cart_validation', array( self::class, 'validate_add' ), 20, 4 );
		add_action( 'woocommerce_store_api_validate_add_to_cart', array( self::class, 'validate_store_add' ) );
		add_filter( 'woocommerce_loop_add_to_cart_link', array( self::class, 'loop_cart_link' ), 20, 2 );
		add_action( 'woocommerce_after_add_to_cart_button', array( self::class, 'single_in_form' ) );
		add_action( 'woocommerce_single_product_summary', array( self::class, 'single_fallback' ), 35 );
		add_action( 'woocommerce_after_shop_loop_item', array( self::class, 'loop_button' ), 15 );
		add_action( 'woocommerce_after_cart_table', array( self::class, 'copy_button' ) );
		add_filter( 'render_block_woocommerce/cart', array( self::class, 'cart_block' ) );
		foreach ( array( 'product-price', 'product-button', 'add-to-cart-form' ) as $block ) {
			add_filter( 'render_block_woocommerce/' . $block, array( self::class, 'catalog_block' ), 20, 3 );
		}
	}

	public static function cache_headers() {
		if ( 'guest' === Settings::get( 'hide_price' ) || 'guest' === Settings::get( 'hide_cart' ) ) {
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			nocache_headers();
		}
	}

	private static function catalog() {
		return doing_action( 'wcpt_before_product_table_is_processed' ) ||
			( ! is_admin() && ! is_cart() && ! is_checkout() && ! is_account_page() );
	}

	public static function price( $html, $product ) {
		return self::catalog() && Policy::hide( 'hide_price', $product ) ? '' : $html;
	}

	public static function variation_price( $data, $parent, $variation ) {
		if ( self::catalog() && ( Policy::hide( 'hide_price', $parent ) || Policy::hide( 'hide_price', $variation ) ) ) {
			$data['price_html'] = '';
		}
		return $data;
	}

	public static function product_class( $classes, $product ) {
		if ( self::catalog() && Policy::hide( 'hide_cart', $product ) ) {
			UI::assets();
			$classes[] = 'wcpt-raq-hide-cart';
		}
		return $classes;
	}

	public static function loop_cart_link( $html, $product ) {
		return self::catalog() && Policy::hide( 'hide_cart', $product ) ? '' : $html;
	}

	private static function cart_notice() {
		return __( 'This product is available by quote only.', 'wcpt-request-a-quote' );
	}

	private static function show_single( \WC_Product $product ) {
		return Settings::enabled( 'single' ) || ( Settings::enabled( 'archive' ) && $product->is_type( 'variable' ) );
	}

	public static function validate_add( $passed, $product_id, $quantity = 1, $variation_id = 0 ) {
		$product = wc_get_product( $variation_id ?: $product_id );
		if ( $passed && $product && Policy::hide( 'hide_cart', $product ) ) {
			wc_add_notice( self::cart_notice(), 'error' );
			return false;
		}
		return $passed;
	}

	public static function validate_store_add( $product ) {
		if ( Policy::hide( 'hide_cart', $product ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'wcpt_raq_quote_only', self::cart_notice(), 400 );
		}
	}

	public static function single_in_form() {
		global $product;
		if ( $product instanceof \WC_Product && self::show_single( $product ) && Policy::eligible( $product ) ) {
			self::$rendered[ $product->get_id() ] = true;
			UI::button( $product, array( 'class' => 'button', 'context' => 'single' ) );
		}
	}

	public static function single_fallback() {
		global $product;
		if ( $product instanceof \WC_Product && self::show_single( $product ) && empty( self::$rendered[ $product->get_id() ] ) ) {
			self::single_standalone( $product );
		}
	}

	private static function single_standalone( $product ) {
		if ( ! Policy::eligible( $product ) ) {
			return;
		}
		require DIR . '/templates/single-product-button.php';
	}

	public static function loop_button() {
		global $product;
		if ( Settings::enabled( 'archive' ) && $product instanceof \WC_Product ) {
			self::archive_button( $product );
		}
	}

	private static function archive_button( $product ) {
		if ( ! Policy::eligible( $product ) ) {
			return;
		}
		if ( $product->is_type( 'variable' ) ) {
			printf( '<a class="button wcpt-raq-options" href="%s">%s</a>', esc_url( $product->get_permalink() ), esc_html__( 'Choose options for quote', 'wcpt-request-a-quote' ) );
		} else {
			UI::button( $product, array( 'class' => 'button', 'context' => 'loop' ) );
		}
	}

	public static function copy_button() {
		if ( Settings::enabled( 'copy_cart' ) ) {
			UI::assets();
			echo '<button type="button" class="button wcpt-raq-copy" data-wcpt-raq-copy>' . esc_html__( 'Copy cart to quote list', 'wcpt-request-a-quote' ) . '</button>';
		}
	}

	public static function cart_block( $html ) {
		ob_start();
		self::copy_button();
		return $html . ob_get_clean();
	}

	public static function catalog_block( $html, $parsed, $block ) {
		if ( ! self::catalog() ) {
			return $html;
		}
		$product_id = absint( $block->context['postId'] ?? 0 );
		$product = $product_id ? wc_get_product( $product_id ) : false;
		if ( ! $product ) {
			return $html;
		}
		if ( 'woocommerce/product-price' === $parsed['blockName'] ) {
			return Policy::hide( 'hide_price', $product ) ? '' : $html;
		}
		$hide   = Policy::hide( 'hide_cart', $product );
		$single = 'woocommerce/add-to-cart-form' === $parsed['blockName'];
		ob_start();
		if ( $single && self::show_single( $product ) && ( $hide || false === strpos( $html, 'data-wcpt-raq-add' ) ) ) {
			self::single_standalone( $product );
		} elseif ( ! $single && Settings::enabled( 'archive' ) ) {
			self::archive_button( $product );
		}
		$quote = ob_get_clean();
		return ( $hide ? '' : $html ) . $quote;
	}
}
