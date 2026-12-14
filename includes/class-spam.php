<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;

/**
 * Honeypot + transient rate limit for quote submit.
 */
final class Spam {
	const GUEST_LIMIT = 10;
	const USER_LIMIT  = 30;
	const WINDOW      = 900; // 15 minutes.

	public static function register() {
		// No hooks — called from Quote_Orders::submit.
	}

	public static function honeypot( array $data ) {
		if ( ! empty( $data['fields']['website'] ) ) {
			return Quote_List::error( 'form', __( 'Could not submit the quote form.', 'wcpt-request-a-quote' ) );
		}
		return true;
	}

	/**
	 * Count a completed (new) quote request against the rate limit.
	 *
	 * @return true|\WP_Error
	 */
	public static function throttle() {
		if ( self::bypassed() ) {
			return true;
		}
		$key   = self::key();
		$limit = self::limit();
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return Quote_List::error(
				'form',
				__( 'You have sent several quote requests. Please wait a few minutes and try again.', 'wcpt-request-a-quote' ),
				429
			);
		}
		set_transient( $key, $count + 1, self::WINDOW );
		return true;
	}

	/**
	 * @deprecated Use honeypot() then throttle() after a new quote is confirmed.
	 */
	public static function guard( array $data ) {
		$honeypot = self::honeypot( $data );
		if ( is_wp_error( $honeypot ) ) {
			return $honeypot;
		}
		return self::throttle();
	}

	private static function bypassed() {
		if ( in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) ) {
			return true;
		}
		if ( current_user_can( 'manage_woocommerce' ) ) {
			return true;
		}
		return (bool) apply_filters( 'wcpt_raq_bypass_rate_limit', false );
	}

	private static function limit() {
		$default = is_user_logged_in() ? self::USER_LIMIT : self::GUEST_LIMIT;
		return max( 1, (int) apply_filters( 'wcpt_raq_rate_limit', $default ) );
	}

	private static function key() {
		if ( is_user_logged_in() ) {
			return 'wcpt_raq_rl_user_' . get_current_user_id();
		}
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '';
		$ip = filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : 'unknown';
		return 'wcpt_raq_rl_' . md5( $ip );
	}
}
