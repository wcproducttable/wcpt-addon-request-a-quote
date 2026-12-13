<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;

final class Emails {
	public static function register() {
		add_filter( 'woocommerce_email_classes', array( self::class, 'add_emails' ) );
	}

	public static function add_emails( $emails ) {
		require_once DIR . '/includes/class-quote-email.php';
		foreach ( array( 'admin', 'received', 'sent', 'expiring', 'declined' ) as $type ) {
			$emails[ 'wcpt_raq_' . $type ] = new Quote_Email( $type );
		}
		return $emails;
	}

	public static function receipt( $order ) {
		self::deliver( 'admin', $order );
		self::deliver( 'received', $order );
	}

	public static function processing( $order ) {
		// WooCommerce's processing email listens to specific source statuses.
		$email = WC()->mailer()->get_emails()['WC_Email_Customer_Processing_Order'] ?? null;
		if ( $email ) {
			$email->trigger( $order->get_id(), $order );
		}
	}

	public static function deliver( $type, $order ) {
		try {
			$email = WC()->mailer()->get_emails()[ 'wcpt_raq_' . $type ] ?? null;
			if ( $email && $email->trigger( $order ) ) {
				return true;
			}
			if ( $email && ! $email->is_enabled() ) {
				return false;
			}
		} catch ( \Throwable $error ) {
			// A notification failure must not roll back a successfully persisted order.
		}
		$order->add_order_note( __( 'A quote email could not be sent. Verify email settings and use Order actions to resend it.', 'wcpt-request-a-quote' ) );
		wc_get_logger()->warning( 'A quote notification could not be sent.', array( 'source' => Quote_Orders::SOURCE, 'type' => $type, 'order_id' => $order->get_id() ) );
		return false;
	}
}
