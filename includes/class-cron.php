<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;

/**
 * Batched expiry, reminders, and paid-quote graduation repair.
 */
final class Cron {
	const BATCH = 50;
	const HOOK_EXPIRE   = 'wcpt_raq_expire_quotes';
	const HOOK_REMIND   = 'wcpt_raq_remind_quotes';
	const HOOK_GRADUATE = 'wcpt_raq_graduate_batch';
	const REMIND_META   = '_wcpt_raq_expiry_reminded';

	public static function register() {
		add_action( self::HOOK_EXPIRE, array( self::class, 'expire_batch' ) );
		add_action( self::HOOK_REMIND, array( self::class, 'remind_batch' ) );
		add_action( self::HOOK_GRADUATE, array( self::class, 'graduate_batch' ) );
		add_action( 'admin_notices', array( self::class, 'repair_notice' ) );
		add_action( 'admin_post_wcpt_raq_graduate_repair', array( self::class, 'start_repair' ) );
	}

	public static function activate() {
		if ( ! wp_next_scheduled( self::HOOK_EXPIRE ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK_EXPIRE );
		}
		if ( ! wp_next_scheduled( self::HOOK_REMIND ) ) {
			wp_schedule_event( time() + ( 2 * HOUR_IN_SECONDS ), 'daily', self::HOOK_REMIND );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::HOOK_EXPIRE );
		wp_clear_scheduled_hook( self::HOOK_REMIND );
		wp_clear_scheduled_hook( self::HOOK_GRADUATE );
	}

	private static function follow_up( $hook ) {
		if ( ! wp_next_scheduled( $hook ) ) {
			wp_schedule_single_event( time() + 30, $hook );
		}
	}

	public static function expire_batch() {
		$now = time();
		$ids = Quote_Orders::query(
			array(
				'limit'      => self::BATCH,
				'return'     => 'ids',
				'status'     => array( 'quote-sent', 'quote-accepted' ),
				'meta_query' => array(
					array(
						'key'     => Quote_Orders::EXPIRY,
						'value'   => $now,
						'compare' => '<',
						'type'    => 'NUMERIC',
					),
					array(
						'key'     => Quote_Orders::EXPIRY,
						'value'   => 0,
						'compare' => '>',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
		if ( ! is_array( $ids ) ) {
			$ids = array();
		}
		$changed = 0;
		foreach ( $ids as $id ) {
			$order = wc_get_order( $id );
			if ( ! Quote_Orders::is_quote( $order ) || $order->get_date_paid() ) {
				continue;
			}
			if ( ! $order->has_status( array( 'quote-sent', 'quote-accepted' ) ) ) {
				continue;
			}
			if ( ! Quote_Orders::expired( $order ) ) {
				continue;
			}
			$order->update_status( 'quote-expired', __( 'Quote expired automatically.', 'wcpt-request-a-quote' ) );
			++$changed;
		}
		if ( $changed ) {
			do_action( 'wcpt_raq_quotes_expired' );
			Counts::invalidate();
		}
		if ( count( $ids ) >= self::BATCH ) {
			self::follow_up( self::HOOK_EXPIRE );
		}
	}

	public static function remind_batch() {
		$now   = time();
		$until = $now + ( 2 * DAY_IN_SECONDS );
		$ids   = Quote_Orders::query(
			array(
				'limit'      => self::BATCH,
				'return'     => 'ids',
				'status'     => array( 'quote-sent', 'quote-accepted' ),
				'meta_query' => array(
					'relation' => 'AND',
					array(
						'key'     => Quote_Orders::EXPIRY,
						'value'   => array( $now + 1, $until ),
						'compare' => 'BETWEEN',
						'type'    => 'NUMERIC',
					),
					array(
						'key'     => self::REMIND_META,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		if ( ! is_array( $ids ) ) {
			$ids = array();
		}
		foreach ( $ids as $id ) {
			$order = wc_get_order( $id );
			if ( ! Quote_Orders::is_quote( $order ) || $order->get_date_paid() || Quote_Orders::expired( $order ) ) {
				continue;
			}
			if ( ! $order->has_status( array( 'quote-sent', 'quote-accepted' ) ) ) {
				continue;
			}
			if ( $order->get_meta( self::REMIND_META ) ) {
				continue;
			}
			$order->update_meta_data( self::REMIND_META, 'yes' );
			$order->save_meta_data();
			Emails::deliver( 'expiring', $order );
		}
		if ( count( $ids ) >= self::BATCH ) {
			self::follow_up( self::HOOK_REMIND );
		}
	}

	public static function graduate_batch() {
		$ids = Quote_Orders::query(
			array(
				'limit'  => self::BATCH,
				'return' => 'ids',
				'status' => array( 'processing', 'completed' ),
			)
		);
		if ( ! is_array( $ids ) ) {
			$ids = array();
		}
		$done = 0;
		foreach ( $ids as $id ) {
			$order = wc_get_order( $id );
			if ( Quote_Orders::graduate( $order ) ) {
				++$done;
			}
		}
		if ( count( $ids ) >= self::BATCH ) {
			self::follow_up( self::HOOK_GRADUATE );
		} elseif ( $done || ! self::paid_quotes_remain() ) {
			delete_transient( 'wcpt_raq_repair_needed' );
		}
	}

	public static function paid_quotes_remain() {
		$result = Quote_Orders::query(
			array(
				'limit'    => 1,
				'return'   => 'ids',
				'paginate' => true,
				'status'   => array( 'processing', 'completed' ),
			)
		);
		return is_object( $result ) && ! empty( $result->total );
	}

	public static function repair_notice() {
		if ( ! current_user_can( 'edit_shop_orders' ) || ! Quote_Orders::is_quotes_admin_list() ) {
			return;
		}
		if ( ! get_transient( 'wcpt_raq_repair_needed' ) && ! self::paid_quotes_remain() ) {
			return;
		}
		set_transient( 'wcpt_raq_repair_needed', 1, DAY_IN_SECONDS );
		$url = wp_nonce_url(
			admin_url( 'admin-post.php?action=wcpt_raq_graduate_repair' ),
			'wcpt_raq_graduate_repair'
		);
		printf(
			'<div class="notice notice-info"><p>%s <a class="button button-secondary" href="%s">%s</a></p></div>',
			esc_html__( 'Some paid quotes are still marked as quotes. Move them to Orders in small batches.', 'wcpt-request-a-quote' ),
			esc_url( $url ),
			esc_html__( 'Graduate paid quotes', 'wcpt-request-a-quote' )
		);
	}

	public static function start_repair() {
		if ( ! current_user_can( 'edit_shop_orders' ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'wcpt_raq_graduate_repair' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'wcpt-request-a-quote' ), '', array( 'response' => 403 ) );
		}
		self::follow_up( self::HOOK_GRADUATE );
		self::graduate_batch();
		wp_safe_redirect( add_query_arg( 'wcpt_raq_repair', '1', Quote_Orders::quotes_list_url() ) );
		exit;
	}
}
