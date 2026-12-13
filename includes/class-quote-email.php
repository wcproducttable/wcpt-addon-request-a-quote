<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;

final class Quote_Email extends \WC_Email {
	private $kind;

	public function __construct( $kind ) {
		$this->kind = $kind;
		$this->id = 'wcpt_raq_' . $kind;
		$this->customer_email = 'admin' !== $kind;
		$this->title = $this->get_default_heading();
		$this->description = __( 'Sent by the Product Table Request a Quote addon.', 'wcpt-request-a-quote' );
		$this->placeholders = array( '{order_number}' => '' );
		parent::__construct();
		if ( ! $this->customer_email ) {
			$this->recipient = $this->get_option( 'recipient', get_option( 'admin_email' ) );
		}
	}

	public function get_default_heading() {
		$labels = array(
			'admin'    => __( 'New quote request', 'wcpt-request-a-quote' ),
			'received' => __( 'We received your quote request', 'wcpt-request-a-quote' ),
			'sent'     => __( 'Your quote is ready', 'wcpt-request-a-quote' ),
			'expiring' => __( 'Your quote expires soon', 'wcpt-request-a-quote' ),
			'declined' => __( 'Quote declined', 'wcpt-request-a-quote' ),
		);
		return $labels[ $this->kind ] ?? __( 'Quote update', 'wcpt-request-a-quote' );
	}

	public function get_default_subject() {
		return $this->get_default_heading() . ' #{order_number}';
	}

	public function trigger( \WC_Order $order ) {
		$this->setup_locale();
		try {
			$this->object = $order;
			$this->placeholders['{order_number}'] = $order->get_order_number();
			if ( $this->customer_email ) {
				$this->recipient = $order->get_billing_email();
			}
			return $this->is_enabled() && $this->get_recipient() &&
				$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		} finally {
			$this->restore_locale();
		}
	}

	private function links() {
		if ( 'admin' === $this->kind ) {
			return array( __( 'Review request in WooCommerce', 'wcpt-request-a-quote' ) => $this->object->get_edit_order_url() );
		}
		if ( in_array( $this->kind, array( 'sent', 'expiring' ), true ) ) {
			return array(
				__( 'Pay quote', 'wcpt-request-a-quote' )           => $this->object->get_checkout_payment_url(),
				__( 'Accept quote', 'wcpt-request-a-quote' )        => Quote_Orders::response_url( $this->object, 'accept' ),
				__( 'Decline quote', 'wcpt-request-a-quote' )       => Quote_Orders::response_url( $this->object, 'decline' ),
				__( 'Print / Save as PDF', 'wcpt-request-a-quote' ) => Quote_Orders::print_url( $this->object ),
			);
		}
		return array();
	}

	public function get_content_html() {
		ob_start();
		$this->content( false );
		return ob_get_clean();
	}

	public function get_content_plain() {
		ob_start();
		$this->content( true );
		return ob_get_clean();
	}

	private function content( $plain ) {
		$order = $this->object;
		$kind  = $this->kind;
		$links = $this->links();
		$message = in_array( $kind, array( 'sent', 'expiring' ), true ) ? $order->get_meta( Quote_Orders::MESSAGE ) : '';
		$through = (int) $order->get_meta( Quote_Orders::EXPIRY );
		$expiry = in_array( $kind, array( 'sent', 'expiring' ), true ) && $through ? wp_date( get_option( 'date_format' ), $through ) : '';
		$email = $this;
		require DIR . '/templates/quote-email.php';
	}
}
