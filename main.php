<?php
/**
 * Plugin Name: WCPT Addon: Request a Quote
 * Plugin URI: https://pro.wcproducttable.com/downloads/addon-request-a-quote/
 * Description: Let shoppers build a quote list and request pricing. Review requests, set prices, and email quotes from WooCommerce Orders.
 * Version: 1.0.0
 * Author: WP Titan Labs
 * Author URI: https://wcproducttable.com/
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: wc-product-table-pro
 * WC tested up to: 11.4.1
 * Text Domain: wcpt-request-a-quote
 *
 * @package WCPT\Quote
 */

namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.0.0';
const MIN_WCPT = '5.8.2';
const FILE = __FILE__;
const DIR = __DIR__;

require_once DIR . '/includes/class-settings.php';

register_activation_hook( FILE, array( Settings::class, 'activate' ) );
register_deactivation_hook( FILE, array( Settings::class, 'deactivate' ) );

add_action( 'before_woocommerce_init', static function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', FILE, true );
	}
} );

add_action( 'plugins_loaded', static function () {
	if ( ! class_exists( 'WooCommerce' ) || ! defined( 'WCPT_PRO' ) || ! defined( 'WCPT_VERSION' ) || version_compare( WCPT_VERSION, MIN_WCPT, '<' ) ) {
		add_action( 'admin_notices', static function () {
			if ( current_user_can( 'activate_plugins' ) ) {
				printf( '<div class="notice notice-warning"><p>%s</p></div>', esc_html( sprintf(
					/* translators: %s: minimum Product Table PRO version. */
					__( 'Request a Quote requires WooCommerce and WooCommerce Product Table PRO %s or newer.', 'wcpt-request-a-quote' ),
					MIN_WCPT
				) ) );
			}
		} );
		return;
	}

	add_filter( 'wcpt_addons', static function ( $addons ) {
		$addons[] = array(
			'name'    => 'Request a Quote',
			'slug'    => 'wcpt-addon-request-a-quote',
			'item_id' => 49574,
			'path'    => trailingslashit( DIR ),
			'version' => VERSION,
		);
		return $addons;
	} );

	if ( get_option( 'wcpt_raq_version' ) !== VERSION ) {
		update_option( 'wcpt_raq_version', VERSION, false );
		require_once DIR . '/includes/class-cron.php';
		require_once DIR . '/includes/class-account.php';
		Cron::activate();
		Account::add_endpoint();
		flush_rewrite_rules( false );
	}

	Settings::register();
	foreach ( array(
		'class-policy'        => Policy::class,
		'class-quote-list'    => Quote_List::class,
		'class-wcpt'          => Product_Table::class,
		'class-storefront'    => Storefront::class,
		'class-ui'            => UI::class,
		'class-counts'        => Counts::class,
		'class-spam'          => Spam::class,
		'class-cron'          => Cron::class,
		'class-quote-orders'  => Quote_Orders::class,
		'class-emails'        => Emails::class,
		'class-account'       => Account::class,
		'class-webhooks'      => Webhooks::class,
		'class-rest'          => Rest::class,
	) as $file => $class ) {
		require_once DIR . '/includes/' . $file . '.php';
		$class::register();
	}
	require_once DIR . '/includes/public-api.php';
}, 5 );
