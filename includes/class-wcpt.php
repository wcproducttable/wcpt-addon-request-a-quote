<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;

final class Product_Table {
	const TEMPLATES = array( 'quote_button.php', 'quote_list.php', 'select_for_quote.php', 'add_selected_to_quote.php' );

	public static function uses_native_provider() {
		return ! function_exists( 'YITH_YWRAQ_Frontend' );
	}

	public static function register() {
		add_filter( 'wcpt_add_column_cell_element_array', static function ( $elements ) {
			if ( self::uses_native_provider() ) {
				foreach ( $elements as &$label ) {
					if ( 'Request quote button (3rd party) [pro]' === $label ) {
						$label = 'Request quote button';
					}
				}
				unset( $label );
			} else {
				$elements[] = 'Quote button (addon)';
			}
			$elements[] = 'Select for quote (addon)';
			return $elements;
		} );
		$add_nav = static function ( $elements ) {
			$elements[] = 'Quote list (addon)';
			$elements[] = 'Add selected to quote (addon)';
			return $elements;
		};
		add_filter( 'wcpt_has_request_quote_provider', static function ( $has_provider ) {
			return $has_provider || self::uses_native_provider();
		} );
		add_filter( 'wcpt_add_navgiation_header_element_array', $add_nav );
		add_filter( 'wcpt_add_responsive_navigation_element_array', $add_nav );
		add_filter( 'wcpt_partials_array', static function ( $partials ) {
			foreach ( self::TEMPLATES as $file ) {
				$location = in_array( $file, array( 'select_for_quote.php', 'add_selected_to_quote.php' ), true ) ? 'bulk-quote.php' : $file;
				$partials[] = array( 'name' => $file, 'location' => DIR . '/partials/' . $location );
			}
			return $partials;
		} );
		add_filter( 'wcpt_template', static function ( $path, $file ) {
			return in_array( $file, self::TEMPLATES, true ) || ( 'request_quote_button.php' === $file && self::uses_native_provider() ) ?
				DIR . '/templates/' . $file : $path;
		}, 10, 2 );
		add_filter( 'wcpt_element', array( self::class, 'element' ), 20 );
		add_action( 'wcpt_after_row_open', array( self::class, 'row_rules' ) );
		add_filter( 'wcpt_product_row_cache_enabled', array( self::class, 'row_cache' ), 20, 2 );
		add_filter( 'wcpt_can_use_product_loop_cache', array( self::class, 'loop_cache' ), PHP_INT_MAX );
		add_action( 'init', array( self::class, 'scope_fast_filters' ), 50 );
		add_action( 'wcpt_after_product_table_is_processed', static function () {
			$data = $GLOBALS['wcpt_table_data'] ?? array();
			if ( UI::has_table_controls( $data ) ) {
				UI::assets();
			}
		} );
	}

	public static function element( $element ) {
		global $product;
		if ( ! $product instanceof \WC_Product || ! is_array( $element ) || ! self::catalog_rules_active() ) {
			return $element;
		}
		$type = $element['type'] ?? '';
		if ( in_array( $type, array( 'price', 'total', 'wholesale_price', 'wholesale_sale_price', 'original_price', 'discount_table' ), true ) && Policy::hide( 'hide_price', $product ) ) {
			return false;
		}
		$add = in_array( $type, array( 'add_to_cart_button', 'checkbox' ), true ) ||
			( 'button' === $type && is_string( $element['link'] ?? null ) && 0 === strpos( $element['link'], 'cart' ) );
		return $add && Policy::hide( 'hide_cart', $product ) ? false : $element;
	}

	public static function row_rules() {
		global $product;
		if ( ! $product instanceof \WC_Product || ! self::catalog_rules_active() ) {
			return;
		}
		$price = Policy::hide( 'hide_price', $product );
		$cart  = Policy::hide( 'hide_cart', $product );
		if ( $price || $cart ) {
			UI::assets();
			printf( '<span hidden data-wcpt-raq-%s="%d" data-wcpt-raq-%s="%d"></span>', 'hide-price', (int) $price, 'hide-cart', (int) $cart );
		}
	}

	public static function row_cache( $enabled ) {
		// Product-specific overrides are applied before row HTML can be shared.
		return $enabled && ! self::catalog_rules_active();
	}

	public static function catalog_rules_active() {
		if ( ! Settings::is_active() ) {
			return false;
		}
		return Settings::enabled( 'hide_price' ) || Settings::enabled( 'hide_cart' ) ||
			Policy::has_overrides();
	}

	public static function loop_cache( $enabled ) {
		return $enabled && ! self::catalog_rules_active();
	}

	public static function scope_fast_filters() {
		if ( ! class_exists( 'WCPT_SBC_Fast_Filters' ) || ! self::catalog_rules_active() ) {
			return;
		}
		// This Speed Boost version uses one prebuilt catalog body per table, not a quote rule or user variant.
		foreach ( array(
			array( 'wcpt_query_args', 'maybe_expand_query', 20 ),
			array( 'wcpt_pre_variation_products', 'mark_variation_expand', 20 ),
			array( 'wcpt_variation_query_args', 'expand_variation_query', 1000 ),
			array( 'wcpt_product_loop_cache_get', 'get_cached_body', 5 ),
			array( 'wcpt_product_loop_cache_set', 'set_cached_body', 5 ),
		) as list( $hook, $callback, $priority ) ) {
			remove_filter( $hook, array( 'WCPT_SBC_Fast_Filters', $callback ), $priority );
		}
	}
}
