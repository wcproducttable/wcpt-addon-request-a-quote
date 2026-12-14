<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;

final class Policy {
	private static $overrides;

	public static function register() {
		add_action( 'woocommerce_product_options_general_product_data', array( self::class, 'product_fields' ) );
		add_action( 'woocommerce_admin_process_product_object', array( self::class, 'save_product_fields' ) );
		add_action( 'added_post_meta', array( self::class, 'track_override' ), 10, 4 );
		add_action( 'updated_post_meta', array( self::class, 'track_override' ), 10, 4 );
		add_action( 'deleted_post_meta', array( self::class, 'track_override' ), 10, 4 );
	}

	public static function has_overrides() {
		if ( null === self::$overrides ) {
			self::$overrides = (bool) get_option( 'wcpt_raq_catalog_overrides', false );
		}
		return self::$overrides;
	}

	public static function track_override( $meta_id, $product_id, $key, $value ) {
		$keys = array( '_wcpt_raq_hide_price', '_wcpt_raq_hide_cart' );
		if ( ! in_array( $key, $keys, true ) ) {
			return;
		}
		if ( 'hide' === $value && 'deleted_post_meta' !== current_filter() ) {
			if ( ! self::has_overrides() ) {
				update_option( 'wcpt_raq_catalog_overrides', 'yes', false );
				self::$overrides = true;
			}
			return;
		}
		if ( ! self::has_overrides() ) {
			return;
		}
		$remaining = get_posts( array(
			'post_type'        => 'product',
			'post_status'      => get_post_stati(),
			'fields'           => 'ids',
			'numberposts'      => 1,
			'meta_query'       => array( array( 'key' => $keys, 'compare_key' => 'IN', 'value' => 'hide' ) ),
			'suppress_filters' => true,
		) );
		if ( ! $remaining ) {
			delete_option( 'wcpt_raq_catalog_overrides' );
			self::$overrides = false;
		}
	}

	public static function eligible( \WC_Product $product ) {
		if ( ! Settings::is_active() ) {
			return false;
		}
		static $results = array();
		$id = $product->get_id();
		if ( isset( $results[ $id ] ) ) {
			return $results[ $id ];
		}
		$allowed_statuses = array_filter( explode( ',', (string) Settings::get( 'stock_statuses' ) ) );
		$parent = $product->is_type( 'variation' ) ? wc_get_product( $product->get_parent_id() ) : $product;
		// Includes simple products sold as grouped children (same type rules, per-request cache above).
		$valid  = $parent && $product->is_type( array( 'simple', 'variation', 'variable' ) ) &&
			'publish' === $product->get_status() && 'publish' === $parent->get_status() &&
			! get_post_field( 'post_password', $parent->get_id(), 'raw' ) &&
			in_array( $product->get_stock_status(), $allowed_statuses, true );
		$category_ids = self::category_ids();
		$in_category  = ! $category_ids || (bool) array_intersect( $category_ids, $parent ? $parent->get_category_ids() : array() );
		return $results[ $id ] = $valid && $in_category && (bool) apply_filters( 'wcpt_raq_product_eligible', true, $product );
	}

	public static function hide( $key, \WC_Product $product ) {
		if ( ! Settings::is_active() || ! in_array( $key, array( 'hide_price', 'hide_cart' ), true ) ) {
			return false;
		}
		$parent = $product->is_type( 'variation' ) ? wc_get_product( $product->get_parent_id() ) : $product;
		if ( ! $parent ) {
			return false;
		}
		$override = $parent->get_meta( '_wcpt_raq_' . $key );
		if ( 'hide' === $override ) {
			return true;
		}
		if ( 'show' === $override ) {
			return false;
		}
		return Settings::enabled( $key ) && self::eligible( $product );
	}

	private static function category_ids() {
		static $ids;
		if ( null === $ids ) {
			$raw    = Settings::get( 'categories' );
			$slugs  = is_array( $raw ) ? $raw : array_filter( array_map( 'trim', explode( ',', (string) $raw ) ) );
			$ids    = array();
			foreach ( $slugs as $slug ) {
				if ( ctype_digit( (string) $slug ) ) {
					$term_id = (int) $slug;
				} else {
					$term = get_term_by( 'slug', $slug, 'product_cat' );
					$term_id = ( $term && ! is_wp_error( $term ) ) ? (int) $term->term_id : 0;
				}
				if ( $term_id > 0 ) {
					$ids[] = $term_id;
				}
			}
			$ids = array_values( array_unique( wp_parse_id_list( $ids ) ) );
			foreach ( $ids as $id ) {
				$children = get_term_children( $id, 'product_cat' );
				if ( ! is_wp_error( $children ) ) {
					$ids = array_merge( $ids, $children );
				}
			}
			$ids = array_values( array_unique( wp_parse_id_list( $ids ) ) );
		}
		return $ids;
	}

	private static function field_labels() {
		return array(
			'hide_price' => __( 'Quote catalog price', 'wcpt-request-a-quote' ),
			'hide_cart'  => __( 'Quote catalog Add to cart', 'wcpt-request-a-quote' ),
		);
	}

	public static function product_fields() {
		foreach ( self::field_labels() as $key => $label ) {
			woocommerce_wp_select( array(
				'id'      => '_wcpt_raq_' . $key,
				'label'   => $label,
				'options' => array(
					''     => __( 'Use global setting', 'wcpt-request-a-quote' ),
					'hide' => __( 'Hide', 'wcpt-request-a-quote' ),
					'show' => __( 'Show', 'wcpt-request-a-quote' ),
				),
			) );
		}
	}

	public static function save_product_fields( $product ) {
		// WooCommerce calls this only from its authorized, nonce-checked product save.
		foreach ( self::field_labels() as $key => $label ) {
			$field = '_wcpt_raq_' . $key;
			$value = isset( $_POST[ $field ] ) ? wc_clean( wp_unslash( $_POST[ $field ] ) ) : null;
			if ( in_array( $value, array( '', 'show', 'hide' ), true ) ) {
				$product->update_meta_data( $field, $value );
			}
		}
	}
}
