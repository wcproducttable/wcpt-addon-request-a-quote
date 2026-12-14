<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;

final class UI {
	private static $used = false;

	public static function register() {
		add_shortcode( 'wcpt_quote_list', array( self::class, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', static function () {
			$post = get_queried_object();
			if ( Settings::is_active() && (
				Settings::enabled( 'floating' ) || ( $post instanceof \WP_Post && has_shortcode( $post->post_content, 'wcpt_quote_list' ) ) ||
				( is_product() && Settings::enabled( 'single' ) ) ||
				( ( is_shop() || is_product_taxonomy() ) && Settings::enabled( 'archive' ) ) ||
				( is_cart() && Settings::enabled( 'copy_cart' ) ) ) ) {
				self::assets();
			}
		} );
		add_action( 'wp_footer', array( self::class, 'footer' ), 10 );
	}

	public static function has_table_controls( array $table ) {
		foreach ( $table as $key => $value ) {
			if ( ( 'type' === $key && ( in_array( $value, array( 'quote_button', 'quote_list', 'select_for_quote', 'add_selected_to_quote' ), true ) ||
				( 'request_quote_button' === $value && Product_Table::uses_native_provider() ) ) ) ||
				( is_array( $value ) && self::has_table_controls( $value ) ) ) {
				return true;
			}
		}
		return false;
	}

	public static function assets() {
		if ( self::$used || wp_doing_ajax() ) {
			return;
		}
		self::$used = true;
		wp_enqueue_style( 'wcpt-quote', plugins_url( 'assets/frontend/quote.css', FILE ), array(), VERSION . '.' . filemtime( DIR . '/assets/frontend/quote.css' ) );
		wp_enqueue_script( 'wcpt-quote', plugins_url( 'assets/frontend/quote.js', FILE ), array( 'jquery' ), VERSION . '.' . filemtime( DIR . '/assets/frontend/quote.js' ), true );
		wp_localize_script( 'wcpt-quote', 'wcptQuoteSettings', array(
			'url'          => \WC_AJAX::get_endpoint( 'wcpt_raq' ),
			'openExisting' => Settings::enabled( 'floating' ),
			'page'         => Settings::page_url(),
			'choose'       => Settings::text( 'choose_options' ),
			'bulkChoose'   => Settings::text( 'bulk_choose_options' ),
			'bulkAdded'    => Settings::text( 'bulk_added_toast' ),
			'cleared'      => Settings::text( 'cleared_toast' ),
			'clearConfirm' => Settings::text( 'clear_confirm' ),
			'error'        => __( 'Could not update your quote list. Please try again.', 'wcpt-request-a-quote' ),
			'addedText'    => __( 'Added to your quote list.', 'wcpt-request-a-quote' ),
			'addedNamed'   => Settings::text( 'added_toast' ),
			'itemOne'      => __( '%d item', 'wcpt-request-a-quote' ),
			'itemMany'     => __( '%d items', 'wcpt-request-a-quote' ),
			'each'         => Settings::text( 'price_each' ),
			'removed'      => Settings::text( 'removed_toast' ),
			'copied'       => Settings::text( 'copied_toast' ),
			'received'          => Settings::text( 'received_message' ),
			'receivedTitle'     => Settings::text( 'received_title' ),
			'receivedLead'      => Settings::text( 'received_lead' ),
			'receivedReference' => Settings::text( 'received_reference' ),
			'receivedItems'     => Settings::text( 'received_items' ),
		) );
	}

	public static function product_attributes( \WC_Product $product, $context ) {
		?>
		data-id="<?php echo esc_attr( $product->get_id() ); ?>" data-type="<?php echo esc_attr( $product->get_type() ); ?>"
		data-context="<?php echo esc_attr( $context ); ?>"
		data-attributes="<?php echo esc_attr( wp_json_encode( $product->is_type( 'variation' ) ? $product->get_variation_attributes() : new \stdClass() ) ); ?>"
		<?php
	}

	public static function button( \WC_Product $product, array $options ) {
		if ( ! Policy::eligible( $product ) ) {
			return;
		}
		self::assets();
		$text   = ! empty( $options['text'] ) ? $options['text'] : Settings::text( 'add_to_quote' );
		$adding = ! empty( $options['adding_text'] ) ? $options['adding_text'] : Settings::text( 'adding_to_quote' );
		$added  = ! empty( $options['added_text'] ) ? $options['added_text'] : Settings::text( 'added_to_quote' );
		?>
		<button type="button" class="<?php echo esc_attr( 'wcpt-raq-add ' . ( $options['class'] ?? '' ) ); ?>" data-wcpt-raq-add
			<?php self::product_attributes( $product, $options['context'] ?? '' ); ?>
			data-label="<?php echo esc_attr( $text ); ?>" data-adding-label="<?php echo esc_attr( $adding ); ?>" data-added-label="<?php echo esc_attr( $added ); ?>"
			data-wcpt-raq-state="default">
			<?php foreach ( array( 'default' => $options['icon'] ?? '', 'adding' => $options['adding_icon'] ?? 'loader', 'added' => $options['added_icon'] ?? 'check' ) as $status => $icon ) : ?>
				<?php if ( is_string( $icon ) && preg_match( '/^[a-z0-9-]+$/D', $icon ) && file_exists( WCPT_PLUGIN_PATH . 'assets/feather/' . $icon . '.svg' ) ) : ?>
					<span data-raq-icon="<?php echo esc_attr( $status ); ?>" aria-hidden="true"><?php wcpt_icon( $icon ); ?></span>
				<?php endif; ?>
			<?php endforeach; ?>
			<span data-wcpt-raq-label><?php echo esc_html( $text ); ?></span>
			<?php if ( 'single' !== ( $options['context'] ?? '' ) ) : ?>
				<span class="wcpt-raq-badge" data-wcpt-raq-badge hidden></span>
			<?php endif; ?>
		</button>
		<?php
	}

	public static function trigger( $label = '', $destination = '', $class = '', $hide_empty = false ) {
		self::assets();
		$url = Settings::page_url();
		$page = 'page' === $destination && $url;
		$tag = $page ? 'a' : 'button';
		?>
		<<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed tag above. ?> class="<?php echo esc_attr( 'wcpt-raq-trigger ' . $class ); ?>"
			<?php if ( $page ) : ?> href="<?php echo esc_url( $url ); ?>" data-wcpt-raq-page-trigger
			<?php else : ?> type="button" data-wcpt-raq-open aria-haspopup="dialog"<?php endif; ?>
			<?php if ( $hide_empty ) : ?> data-wcpt-raq-hide-empty hidden<?php endif; ?>>
			<?php echo esc_html( $label ?: __( 'Quote list', 'wcpt-request-a-quote' ) ); ?>
			<span class="wcpt-raq-badge" data-wcpt-raq-count hidden></span>
		</<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
		<?php
	}

	public static function footer() {
		if ( ! self::$used ) {
			return;
		}
		$post     = get_queried_object();
		$page_id  = absint( Settings::get( 'page' ) );
		$on_page  = ( $page_id && is_page( $page_id ) ) || ( $post instanceof \WP_Post && has_shortcode( $post->post_content, 'wcpt_quote_list' ) );
		$floating = ! $on_page && Settings::enabled( 'floating' );
		require DIR . '/templates/quote-drawer.php';
	}

	public static function shortcode() {
		self::assets();
		ob_start();
		require DIR . '/templates/quote-page.php';
		return ob_get_clean();
	}

	public static function fields() {
		$core = array(
			'name'    => array( 'label' => Settings::text( 'field_name' ), 'type' => 'text', 'required' => true, 'autocomplete' => 'name', 'limit' => 150 ),
			'email'   => array( 'label' => Settings::text( 'field_email' ), 'type' => 'email', 'required' => true, 'autocomplete' => 'email', 'limit' => 200 ),
			'phone'   => array( 'label' => Settings::text( 'field_phone' ), 'type' => 'tel', 'required' => false, 'autocomplete' => 'tel', 'limit' => 60 ),
			'company' => array( 'label' => Settings::text( 'field_company' ), 'type' => 'text', 'required' => false, 'autocomplete' => 'organization', 'limit' => 150 ),
			'message' => array( 'label' => Settings::text( 'field_message' ), 'type' => 'textarea', 'required' => false, 'autocomplete' => 'off', 'limit' => 3000 ),
		);
		$fields = (array) apply_filters( 'wcpt_raq_form_fields', $core );
		foreach ( $core as $key => $spec ) {
			if ( ! isset( $fields[ $key ] ) && ! $spec['required'] ) {
				continue;
			}
			$label = is_string( $fields[ $key ]['label'] ?? null ) ? $fields[ $key ]['label'] : $spec['label'];
			$core[ $key ]['label'] = $label;
			$core[ $key ]['required'] = $spec['required'] || ! empty( $fields[ $key ]['required'] );
		}
		foreach ( array_slice( array_diff_key( $fields, $core ), 0, 10, true ) as $key => $spec ) {
			if ( is_string( $key ) && preg_match( '/^extra_[a-z0-9_]{1,30}$/D', $key ) && is_array( $spec ) && is_string( $spec['label'] ?? null ) ) {
				$type = in_array( $spec['type'] ?? '', array( 'text', 'textarea', 'email', 'tel' ), true ) ? $spec['type'] : 'text';
				$core[ $key ] = array( 'type' => $type, 'label' => $spec['label'], 'required' => ! empty( $spec['required'] ), 'autocomplete' => 'off', 'limit' => 500 );
			}
		}
		return $core;
	}

	public static function validate_fields( $values ) {
		$clean = array();
		foreach ( self::fields() as $key => $spec ) {
			$raw = is_string( $values[ $key ] ?? null ) ? trim( $values[ $key ] ) : '';
			$value = 'textarea' === $spec['type'] ? sanitize_textarea_field( $raw ) : sanitize_text_field( $raw );
			if ( ( $spec['required'] && '' === $value ) || strlen( $value ) > 4 * $spec['limit'] ||
				( '' !== $value && 'email' === $spec['type'] && ! is_email( $value ) ) ) {
				return Quote_List::error( 'field', sprintf(
					/* translators: %s: field label. */
					__( 'Check the %s field and try again.', 'wcpt-request-a-quote' ), wp_strip_all_tags( $spec['label'] )
				) );
			}
			$clean[ $key ] = $value;
		}
		return $clean;
	}

	public static function state( array $state ) {
		$lines = array();
		$total = 0;
		$subtotal = Settings::enabled( 'subtotal' ) && ! empty( $state['items'] );
		foreach ( $state['items'] as $line ) {
			$product = wc_get_product( $line['id'] );
			$available = $product && Policy::eligible( $product );
			$price_visible = $available && ! Policy::hide( 'hide_price', $product ) && '' !== $product->get_price();
			$line_amount   = $price_visible ? wc_get_price_to_display( $product, array( 'qty' => $line['quantity'] ) ) : 0;
			$unit_amount   = $price_visible ? wc_get_price_to_display( $product, array( 'qty' => 1 ) ) : 0;
			$subtotal = $subtotal && $price_visible;
			if ( $subtotal ) {
				$total += $line_amount;
			}
			$lines[] = $line + array(
				'name'       => $available ? $product->get_name() : __( 'Unavailable product', 'wcpt-request-a-quote' ),
				'options'    => $available && $line['attributes'] ? wp_strip_all_tags( wc_get_formatted_variation( $line['attributes'], true, true ) ) : '',
				'url'        => $available ? $product->get_permalink() : '',
				'image'      => $available ? wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_thumbnail' ) : '',
				'available'  => $available,
				'parent_id'  => $available ? $product->get_parent_id() : 0,
				'max'        => $available && $product->is_sold_individually() ? 1 : Quote_List::MAX_QUANTITY,
				'unit_price' => $price_visible ? html_entity_decode( wp_strip_all_tags( wc_price( $unit_amount ) ), ENT_QUOTES, 'UTF-8' ) : '',
				'line_total' => $price_visible ? html_entity_decode( wp_strip_all_tags( wc_price( $line_amount ) ), ENT_QUOTES, 'UTF-8' ) : '',
			);
		}
		$prefill = array();
		if ( is_user_logged_in() ) {
			$customer = new \WC_Customer( get_current_user_id() );
			$prefill = array(
				'name'    => trim( $customer->get_billing_first_name() . ' ' . $customer->get_billing_last_name() ) ?: wp_get_current_user()->display_name,
				'email'   => $customer->get_billing_email() ?: $customer->get_email(),
				'phone'   => $customer->get_billing_phone(),
				'company' => $customer->get_billing_company(),
			);
		}
		return array(
			'items'    => $lines,
			'count'    => count( $lines ),
			'revision' => Quote_List::revision( $state ),
			'nonce'    => wp_create_nonce( 'wcpt_raq' ),
			'prefill'  => $prefill,
			'subtotal' => $subtotal ? html_entity_decode( wp_strip_all_tags( wc_price( $total ) ), ENT_QUOTES, 'UTF-8' ) : '',
		);
	}
}
