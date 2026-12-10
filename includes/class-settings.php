<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;

final class Settings {
	const KEY = 'request_a_quote';
	const READ_CAP = 'read_wcpt_quotes';

	public static function register() {
		add_filter( 'wcpt_settings', array( self::class, 'defaults' ) );
		add_filter( 'wcpt_global_settings', array( self::class, 'sanitize_saved' ) );
		add_action( 'wcpt_settings_panel_end', array( self::class, 'panel' ) );
	}

	public static function activate() {
		foreach ( array( 'administrator', 'shop_manager' ) as $role ) {
			$role_object = get_role( $role );
			if ( $role_object ) {
				$role_object->add_cap( self::READ_CAP );
			}
		}
		$page_id = absint( get_option( 'wcpt_raq_page' ) );
		if ( $page_id && get_post( $page_id ) ) {
			return;
		}
		$existing = get_page_by_path( 'request-a-quote' );
		if ( $existing && has_shortcode( $existing->post_content, 'wcpt_quote_list' ) ) {
			update_option( 'wcpt_raq_page', $existing->ID, false );
			return;
		}
		$page_id = wp_insert_post( array(
			'post_type'    => 'page',
			'post_title'   => __( 'Request a Quote', 'wcpt-request-a-quote' ),
			'post_content' => '[wcpt_quote_list]',
			'post_status'  => 'publish',
		), true );
		if ( ! is_wp_error( $page_id ) ) {
			update_option( 'wcpt_raq_page', $page_id, false );
		}
	}

	private static function schema() {
		return array(
			'single'     => false,
			'archive'    => false,
			'copy_cart'  => false,
			'floating'   => true,
			'position'   => 'right',
			'hide_empty' => true,
			'added'      => 'open',
			'subtotal'   => false,
			'hide_price' => 'off',
			'hide_cart'  => 'off',
			'categories' => '',
			'page'       => (string) absint( get_option( 'wcpt_raq_page' ) ),
		);
	}

	private static function clean( $values ) {
		$defaults = self::schema();
		$values   = array_intersect_key( (array) $values, $defaults ) + $defaults;
		foreach ( $defaults as $key => $default ) {
			if ( is_bool( $default ) ) {
				// WCPT binds checkboxes to booleans. Existing dropdowns saved 'yes' or 'no'.
				$values[ $key ] = in_array( $values[ $key ], array( true, 'yes' ), true );
			}
		}
		foreach ( array(
			'position'   => array( 'left', 'right' ),
			'added'      => array( 'open', 'increment' ),
			'hide_price' => array( 'off', 'all', 'category', 'outofstock', 'guest' ),
			'hide_cart'  => array( 'off', 'all', 'category', 'outofstock', 'guest' ),
		) as $key => $allowed ) {
			if ( ! in_array( $values[ $key ], $allowed, true ) ) {
				$values[ $key ] = $defaults[ $key ];
			}
		}
		$values['page']       = is_scalar( $values['page'] ) ? (string) absint( $values['page'] ) : $defaults['page'];
		$values['categories'] = is_string( $values['categories'] ) ? implode( ',', wp_parse_id_list( $values['categories'] ) ) : '';
		return $values;
	}

	public static function defaults( $settings ) {
		$settings = (array) $settings;
		$settings[ self::KEY ] = self::clean( $settings[ self::KEY ] ?? array() );
		return $settings;
	}

	public static function sanitize_saved( $raw ) {
		$settings = json_decode( stripslashes( $raw ), true );
		if ( ! is_array( $settings ) || ! isset( $settings[ self::KEY ] ) ) {
			return $raw;
		}
		$settings[ self::KEY ] = self::clean( $settings[ self::KEY ] );
		return addslashes( wp_json_encode( $settings ) );
	}

	public static function get( $key ) {
		static $settings;
		if ( null === $settings ) {
			$data = wcpt_get_settings_data();
			$settings = self::clean( $data[ self::KEY ] ?? array() );
		}
		return $settings[ $key ];
	}

	public static function enabled( $key ) {
		return true === self::get( $key );
	}

	public static function page_url() {
		$id = absint( self::get( 'page' ) );
		return $id && 'publish' === get_post_status( $id ) ? get_permalink( $id ) : '';
	}

	public static function panel() {
		require DIR . '/partials/global-settings.php';
	}
}
