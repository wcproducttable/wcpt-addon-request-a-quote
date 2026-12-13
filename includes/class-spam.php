<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;

/**
 * Honeypot + transient IP rate limit for quote submit.
 */
final class Spam {
	const LIMIT  = 5;
	const WINDOW = 900; // 15 minutes.

	public static function register() {
		// No hooks — called from Quote_Orders::submit.
	}

	public static function guard( array $data ) {
		if ( ! empty( $data['fields']['website'] ) ) {
			return Quote_List::error( 'form', __( 'Could not submit the quote form.', 'wcpt-request-a-quote' ) );
		}
		$ip = self::ip();
		if ( '' === $ip ) {
			return true;
		}
		$key   = 'wcpt_raq_rl_' . md5( $ip );
		$count = (int) get_transient( $key );
		if ( $count >= self::LIMIT ) {
			return Quote_List::error( 'form', __( 'Could not submit the quote form.', 'wcpt-request-a-quote' ), 429 );
		}
		set_transient( $key, $count + 1, self::WINDOW );
		return true;
	}

	private static function ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '';
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}
}
