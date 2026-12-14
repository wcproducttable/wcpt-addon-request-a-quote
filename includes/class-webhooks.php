<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;

/**
 * Queued outbound webhooks — never blocks the request path.
 */
final class Webhooks {
	const HOOK = 'wcpt_raq_deliver_webhook';
	const MAX_RETRIES = 2;

	public static function register() {
		add_action( 'wcpt_raq_quote_requested', array( self::class, 'on_requested' ) );
		add_action( 'wcpt_raq_quote_sent', array( self::class, 'on_sent' ) );
		add_action( 'wcpt_raq_quote_status_changed', array( self::class, 'on_status' ), 10, 3 );
		add_action( 'wcpt_raq_quote_graduated', array( self::class, 'on_graduated' ) );
		add_action( self::HOOK, array( self::class, 'deliver' ), 10, 3 );
	}

	private static function url() {
		if ( ! Settings::enabled( 'webhook_enabled' ) ) {
			return '';
		}
		return esc_url_raw( (string) Settings::get( 'webhook_url' ) );
	}

	private static function secret() {
		return (string) Settings::get( 'webhook_secret' );
	}

	private static function enqueue( $event, $order_id, $extra = array() ) {
		if ( ! self::url() ) {
			return;
		}
		$order_id = absint( $order_id );
		if ( ! $order_id ) {
			return;
		}
		wp_schedule_single_event( time() + 1, self::HOOK, array( $event, $order_id, $extra ) );
	}

	public static function on_requested( $order_id ) {
		self::enqueue( 'quote.requested', $order_id );
	}

	public static function on_sent( $order_id ) {
		self::enqueue( 'quote.sent', $order_id );
	}

	public static function on_status( $order_id, $from, $to ) {
		self::enqueue( 'quote.status_changed', $order_id, array( 'from' => $from, 'to' => $to ) );
	}

	public static function on_graduated( $order_id ) {
		self::enqueue( 'quote.graduated', $order_id );
	}

	public static function deliver( $event, $order_id, $extra = array() ) {
		$url = self::url();
		if ( ! $url ) {
			return;
		}
		$order_id = absint( $order_id );
		$payload  = array(
			'event'     => $event,
			'timestamp' => time(),
			'quote'     => null,
			'extra'     => is_array( $extra ) ? $extra : array(),
		);
		$quote = function_exists( 'wcpt_raq_get_quote' ) ? wcpt_raq_get_quote( $order_id ) : null;
		if ( is_wp_error( $quote ) ) {
			// Graduated quotes are no longer marked; build minimal payload from order.
			$order = wc_get_order( $order_id );
			if ( $order ) {
				$payload['quote'] = array(
					'id'     => $order->get_id(),
					'number' => $order->get_order_number(),
					'status' => $order->get_status(),
				);
			}
		} else {
			$payload['quote'] = $quote;
		}
		$body = wp_json_encode( $payload );
		$headers = array(
			'Content-Type' => 'application/json',
		);
		$secret = self::secret();
		if ( $secret ) {
			$headers['X-WCPT-RAQ-Signature'] = hash_hmac( 'sha256', $body, $secret );
		}
		$attempt = absint( $extra['_attempt'] ?? 0 );
		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 5,
				'headers' => $headers,
				'body'    => $body,
			)
		);
		$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$ok   = ! is_wp_error( $response ) && $code >= 200 && $code < 300;
		if ( $ok ) {
			return;
		}
		if ( $attempt < self::MAX_RETRIES ) {
			$extra['_attempt'] = $attempt + 1;
			wp_schedule_single_event( time() + 60, self::HOOK, array( $event, $order_id, $extra ) );
			return;
		}
		$order = wc_get_order( $order_id );
		if ( $order ) {
			$order->add_order_note(
				sprintf(
					/* translators: 1: event name 2: HTTP status */
					__( 'Quote webhook “%1$s” failed (HTTP %2$s).', 'wcpt-request-a-quote' ),
					$event,
					$code ?: 'error'
				)
			);
		}
		wc_get_logger()->warning(
			'Quote webhook delivery failed.',
			array(
				'source'   => Quote_Orders::SOURCE,
				'event'    => $event,
				'order_id' => $order_id,
				'code'     => $code,
			)
		);
	}
}
