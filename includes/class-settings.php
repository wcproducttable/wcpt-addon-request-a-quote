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
		if ( class_exists( Cron::class ) || file_exists( DIR . '/includes/class-cron.php' ) ) {
			require_once DIR . '/includes/class-cron.php';
			Cron::activate();
		}
		if ( class_exists( Account::class ) || file_exists( DIR . '/includes/class-account.php' ) ) {
			require_once DIR . '/includes/class-account.php';
			Account::add_endpoint();
		}
		flush_rewrite_rules( false );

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

	public static function deactivate() {
		if ( file_exists( DIR . '/includes/class-cron.php' ) ) {
			require_once DIR . '/includes/class-cron.php';
			Cron::deactivate();
		}
		flush_rewrite_rules( false );
	}

	public static function texts_schema() {
		return array(
			'floating_label'      => __( 'Quote list', 'wcpt-request-a-quote' ),
			'drawer_title'        => __( 'Your Quote List', 'wcpt-request-a-quote' ),
			'add_to_quote'        => __( 'Add to quote', 'wcpt-request-a-quote' ),
			'adding_to_quote'     => __( 'Adding to quote…', 'wcpt-request-a-quote' ),
			'added_to_quote'      => __( 'Added to quote', 'wcpt-request-a-quote' ),
			'added_toast'         => __( '“{product}” added to your quote list', 'wcpt-request-a-quote' ),
			'empty_list'          => __( 'Your quote list is empty. Add products to get started.', 'wcpt-request-a-quote' ),
			'add_note'            => __( 'Add a note', 'wcpt-request-a-quote' ),
			'note_placeholder'    => __( 'Optional note for this item…', 'wcpt-request-a-quote' ),
			'clear_list'          => __( 'Clear quote list', 'wcpt-request-a-quote' ),
			'clear_confirm'       => __( 'Remove every item and item note from this quote list?', 'wcpt-request-a-quote' ),
			'open_quote_page'     => __( 'Open full quote page', 'wcpt-request-a-quote' ),
			'estimated_total'     => __( 'Estimated total', 'wcpt-request-a-quote' ),
			'price_each'          => __( '{price} each', 'wcpt-request-a-quote' ),
			'form_heading'        => __( 'Request a Quote', 'wcpt-request-a-quote' ),
			'form_subtitle'       => __( "Share your details and we'll get back to you with a custom quote.", 'wcpt-request-a-quote' ),
			'field_name'          => __( 'Name', 'wcpt-request-a-quote' ),
			'field_email'         => __( 'Email', 'wcpt-request-a-quote' ),
			'field_phone'         => __( 'Phone', 'wcpt-request-a-quote' ),
			'field_company'       => __( 'Company', 'wcpt-request-a-quote' ),
			'field_message'       => __( 'Message', 'wcpt-request-a-quote' ),
			'submit_button'       => __( 'Request Quote', 'wcpt-request-a-quote' ),
			'received_message'    => __( 'Thank you! Your quote reference is #{reference}. We will be in touch shortly.', 'wcpt-request-a-quote' ),
			'received_title'      => __( 'Thank you!', 'wcpt-request-a-quote' ),
			'received_lead'       => __( 'We received your quote request and will be in touch shortly.', 'wcpt-request-a-quote' ),
			'received_reference'  => __( 'Reference', 'wcpt-request-a-quote' ),
			'received_items'      => __( 'Products in your quote', 'wcpt-request-a-quote' ),
			'bulk_add_button'     => __( 'Add selected to quote', 'wcpt-request-a-quote' ),
			'bulk_added_toast'    => __( 'The selected products are in your quote list', 'wcpt-request-a-quote' ),
			'choose_options'      => __( 'Choose all product options first.', 'wcpt-request-a-quote' ),
			'bulk_choose_options' => __( 'Choose all product options for the selected rows, then try again.', 'wcpt-request-a-quote' ),
			'cleared_toast'       => __( 'Your quote list was cleared', 'wcpt-request-a-quote' ),
			'removed_toast'       => __( 'Removed from your quote list', 'wcpt-request-a-quote' ),
			'copied_toast'        => __( 'Cart items copied to your quote list', 'wcpt-request-a-quote' ),
		);
	}

	private static function schema() {
		return array(
			'enabled'    => true,
			'single'     => false,
			'archive'    => false,
			'copy_cart'  => false,
			'floating'   => true,
			'position'   => 'right',
			'subtotal'   => false,
			'hide_price'     => false,
			'hide_cart'      => false,
			'categories'        => '',
			'stock_statuses'    => 'instock,outofstock,onbackorder',
			'page'              => (string) absint( get_option( 'wcpt_raq_page' ) ),
			'webhook_enabled'   => false,
			'webhook_url'       => '',
			'webhook_secret'    => '',
			'texts'      => array_fill_keys( array_keys( self::texts_schema() ), '' ),
		);
	}

	/**
	 * Category slugs for hide price / hide cart rules (matches WCPT archive override UI).
	 *
	 * @param mixed $raw Array of slugs from multiselect, or legacy comma-separated IDs/slugs.
	 * @return string[]
	 */
	private static function clean_category_slugs( $raw ) {
		$parts = array();
		if ( is_array( $raw ) ) {
			$parts = $raw;
		} elseif ( is_string( $raw ) && '' !== $raw ) {
			$parts = explode( ',', $raw );
		}
		$slugs = array();
		foreach ( $parts as $part ) {
			$part = trim( (string) $part );
			if ( '' === $part ) {
				continue;
			}
			if ( ctype_digit( $part ) ) {
				$term = get_term( (int) $part, 'product_cat' );
				if ( $term && ! is_wp_error( $term ) ) {
					$slugs[] = $term->slug;
				}
				continue;
			}
			$slug = sanitize_title( $part );
			if ( '' !== $slug ) {
				$slugs[] = $slug;
			}
		}
		return array_values( array_unique( $slugs ) );
	}

	private static function clean( $values ) {
		$defaults = self::schema();
		$values   = array_intersect_key( (array) $values, $defaults ) + $defaults;
		$legacy_rules = array( true, 'yes', 'all', 'category', 'outofstock', 'guest' );
		// Legacy hide_price / hide_cart were rule dropdowns (off/all/category/…).
		if ( ! is_bool( $values['hide_cart'] ) ) {
			$values['hide_cart'] = in_array( $values['hide_cart'], $legacy_rules, true );
		}
		if ( ! is_bool( $values['hide_price'] ) ) {
			$values['hide_price'] = in_array( $values['hide_price'], $legacy_rules, true );
		}
		foreach ( $defaults as $key => $default ) {
			if ( is_bool( $default ) ) {
				// WCPT binds checkboxes to booleans. Existing dropdowns saved 'yes' or 'no'.
				$values[ $key ] = in_array( $values[ $key ], array( true, 'yes' ), true );
			}
		}
		foreach ( array(
			'position' => array( 'left', 'right' ),
		) as $key => $allowed ) {
			if ( ! in_array( $values[ $key ], $allowed, true ) ) {
				$values[ $key ] = $defaults[ $key ];
			}
		}
		$values['page'] = is_scalar( $values['page'] ) ? (string) absint( $values['page'] ) : $defaults['page'];
		$values['categories'] = implode( ',', self::clean_category_slugs( $values['categories'] ?? '' ) );
		$webhook_url_raw            = $values['webhook_url'] ?? '';
		$webhook_secret_raw         = $values['webhook_secret'] ?? '';
		$values['webhook_url']      = is_string( $webhook_url_raw ) ? esc_url_raw( $webhook_url_raw ) : '';
		$values['webhook_secret']   = is_string( $webhook_secret_raw ) ? sanitize_text_field( $webhook_secret_raw ) : '';
		$values['webhook_enabled'] = in_array( $values['webhook_enabled'] ?? false, array( true, 'yes' ), true );
		if ( ! $values['webhook_enabled'] ) {
			$values['webhook_url']    = '';
			$values['webhook_secret'] = '';
		}
		$allowed_statuses     = array_keys( function_exists( 'wc_get_product_stock_status_options' ) ? wc_get_product_stock_status_options() : array( 'instock' => '', 'outofstock' => '', 'onbackorder' => '' ) );
		$raw_statuses         = is_array( $values['stock_statuses'] ?? null ) ? $values['stock_statuses'] : explode( ',', (string) ( $values['stock_statuses'] ?? '' ) );
		$clean_statuses       = array_values( array_unique( array_intersect( array_map( 'sanitize_key', $raw_statuses ), $allowed_statuses ) ) );
		$values['stock_statuses'] = implode( ',', $clean_statuses );
		$raw_texts            = is_array( $values['texts'] ?? null ) ? $values['texts'] : array();
		$clean_texts          = array();
		foreach ( array_keys( self::texts_schema() ) as $text_key ) {
			$clean_texts[ $text_key ] = is_string( $raw_texts[ $text_key ] ?? null ) ? sanitize_text_field( $raw_texts[ $text_key ] ) : '';
		}
		$values['texts'] = $clean_texts;
		return $values;
	}

	public static function defaults( $settings ) {
		$settings = (array) $settings;
		$raw_raq = (array) ( $settings[ self::KEY ] ?? array() );
		// Legacy installs saved only webhook_url (no enable flag).
		$legacy_webhook_url = isset( $raw_raq['webhook_url'] ) && is_string( $raw_raq['webhook_url'] )
			? trim( $raw_raq['webhook_url'] )
			: '';
		if ( ! array_key_exists( 'webhook_enabled', $raw_raq ) && '' !== $legacy_webhook_url ) {
			$raw_raq['webhook_enabled'] = true;
		}
		$settings[ self::KEY ] = self::clean( $raw_raq );
		return $settings;
	}

	/**
	 * If the browser posts a truncated global settings payload (e.g. editor model corruption),
	 * keep every non–request-a-quote key from the option already in the database.
	 *
	 * @param array<string, mixed> $incoming Decoded save payload.
	 * @return array<string, mixed>
	 */
	private static function preserve_wcpt_global_keys( array $incoming ) {
		$existing_raw = get_option( 'wcpt_settings', '' );
		if ( ! is_string( $existing_raw ) || '' === $existing_raw ) {
			return $incoming;
		}
		$existing = json_decode( stripslashes( $existing_raw ), true );
		if ( ! is_array( $existing ) ) {
			return $incoming;
		}
		unset( $existing['ctx'] );

		foreach ( array_keys( $existing ) as $key ) {
			if ( self::KEY === $key ) {
				continue;
			}
			if ( ! array_key_exists( $key, $incoming ) ) {
				$incoming[ $key ] = $existing[ $key ];
			}
		}

		$existing_json = wp_json_encode( $existing );
		$incoming_json = wp_json_encode( $incoming );
		if ( is_string( $existing_json ) && is_string( $incoming_json )
			&& strlen( $existing_json ) > 8000
			&& strlen( $incoming_json ) < (int) ( strlen( $existing_json ) * 0.35 )
		) {
			foreach ( $existing as $key => $value ) {
				if ( self::KEY !== $key ) {
					$incoming[ $key ] = $value;
				}
			}
		}

		return $incoming;
	}

	public static function sanitize_saved( $raw ) {
		$settings = json_decode( stripslashes( $raw ), true );
		if ( ! is_array( $settings ) || ! isset( $settings[ self::KEY ] ) ) {
			return $raw;
		}
		$settings = self::preserve_wcpt_global_keys( $settings );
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

	public static function is_active() {
		return self::enabled( 'enabled' );
	}

	public static function text( $key ) {
		$defaults = self::texts_schema();
		$texts    = self::get( 'texts' );
		if ( is_array( $texts ) && ! empty( $texts[ $key ] ) ) {
			return $texts[ $key ];
		}
		return $defaults[ $key ] ?? '';
	}

	public static function page_url() {
		$id = absint( self::get( 'page' ) );
		return $id && 'publish' === get_post_status( $id ) ? get_permalink( $id ) : '';
	}

	public static function panel() {
		require DIR . '/partials/global-settings.php';
	}
}
