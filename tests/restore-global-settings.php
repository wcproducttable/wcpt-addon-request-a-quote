<?php
/**
 * Rebuild wcpt_settings after a truncated save wiped archive / addon keys.
 * Run: wp eval-file wp-content/plugins/wcpt-addon-request-a-quote/tests/restore-global-settings.php
 */

use WCPT\Quote\Settings;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

if ( 'local' !== wp_get_environment_type() ) {
	WP_CLI::error( 'Run only on a Local/staging copy.' );
}

$stamp = gmdate( 'Y-m-d-His' );
$live  = (string) get_option( 'wcpt_settings', '' );
update_option( 'wcpt_settings_before_restore_' . $stamp, $live, false );
WP_CLI::log( 'Backed up current option to wcpt_settings_before_restore_' . $stamp . ' (' . strlen( $live ) . ' bytes).' );

global $wcpt_settings;
$wcpt_settings = null;
$data          = wcpt_get_settings_data( 'edit' );
unset( $data['ctx'] );

// Request a Quote — values from post-restore QA / demo site (conversation).
$data[ Settings::KEY ] = array_merge(
	(array) ( $data[ Settings::KEY ] ?? array() ),
	array(
		'single'          => true,
		'archive'         => true,
		'copy_cart'       => true,
		'floating'        => true,
		'position'        => 'right',
		'hide_empty'      => true,
		'added'           => 'increment',
		'subtotal'        => true,
		'hide_price'      => 'off',
		'hide_cart'       => 'off',
		'categories'      => '',
		'stock_statuses'  => 'instock,outofstock,onbackorder',
		'page'            => '13798',
		'webhook_enabled' => false,
		'webhook_url'     => '',
		'webhook_secret'  => '',
	)
);
$data = apply_filters( 'wcpt_settings', $data, 'edit' );

$category_rules = array(
	array(
		'category' => array( 'auto-parts' ),
		'table_id' => '12267',
	),
	array(
		'category' => array( 'food', 'pizza' ),
		'table_id' => '8013',
	),
	array(
		'category' => array( 'cleanser', 'mask', 'moisturizer', 'serum', 'sunscreen' ),
		'table_id' => '13017',
	),
	array(
		'category' => array( 'books' ),
		'table_id' => '11626',
	),
	array(
		'category' => array( 'course' ),
		'table_id' => '7673',
	),
	array(
		'category' => array( 'property' ),
		'table_id' => '4920',
	),
	array(
		'category' => array( 'movie' ),
		'table_id' => '4917',
	),
	array(
		'category' => array( 'tires' ),
		'table_id' => '13731',
	),
	array(
		'category' => array( 'phone', 'variable' ),
		'table_id' => '12351',
	),
	array(
		'category' => array( 'demo', 'category-a', 'category-b', 'category-c' ),
		'table_id' => '8013',
	),
);

$tag_rules = array(
	array(
		'tag'      => array(
			'dragons',
			'sorcery',
			'medieval-war',
			'political-intrigue',
			'forbidden-love',
			'family-curse',
			'haunted-estate',
			'monastery',
			'jungle-survival',
			'coded-letters',
			'secret-society',
			'small-town',
			'lost-heir',
		),
		'table_id' => '11626',
	),
	array(
		'tag'      => array(
			'ai-surveillance',
			'alien-relic',
			'galactic-empire',
			'mega-corp',
			'memory-trade',
			'rebellion',
		),
		'table_id' => '4917',
	),
	array(
		'tag'      => array( 'minimal', 'natural', 'eco-friendly' ),
		'table_id' => '13017',
	),
	array(
		'tag'      => array( 'budget', 'modern', 'retro', 'hand-made', 'soft', 'cute' ),
		'table_id' => '8013',
	),
);

$brand_rules = array(
	array(
		'brand'    => array(
			'fram',
			'bosch',
			'denso',
			'mahle',
			'mann-filter',
			'wix',
			'acdelco',
			'kn',
			'purolator',
			'hengst',
		),
		'table_id' => '12267',
	),
	array(
		'brand'    => array(
			'michelin',
			'goodyear',
			'bridgestone',
			'continental',
			'pirelli',
			'hankook',
			'bfgoodrich',
			'yokohama',
		),
		'table_id' => '13731',
	),
	array(
		'brand'    => array(
			'dermaluxe-lab',
			'aurelia-clinical',
			'nuvessa-pro',
			'pureglow-pro',
			'skinfoundry',
		),
		'table_id' => '13017',
	),
	array(
		'brand'    => array( 'sony', 'samsung', 'panasonic', 'philips' ),
		'table_id' => '8471',
	),
);

$ao = isset( $data['archive_override'] ) && is_array( $data['archive_override'] )
	? $data['archive_override']
	: array();

$ao['override_method'] = 'on';
$ao['default']         = '8323';
$ao['shop']            = '8323';
$ao['search']          = '8323';

if ( empty( $ao['category'] ) || ! is_array( $ao['category'] ) ) {
	$ao['category'] = array();
}
$ao['category']['default']     = 'default';
$ao['category']['other_rules'] = $category_rules;

$ao['tag'] = array(
	'default'     => 'default',
	'other_rules' => $tag_rules,
);

$ao['brand'] = array(
	'default'     => 'default',
	'other_rules' => $brand_rules,
);

$data['archive_override'] = $ao;
$data['timestamp']        = time();
if ( defined( 'WCPT_VERSION' ) ) {
	$data['version'] = WCPT_VERSION;
}

$encoded = addslashes( wp_json_encode( $data ) );
if ( false === $encoded || '' === $encoded ) {
	WP_CLI::error( 'Failed to encode settings.' );
}

$filtered = apply_filters( 'wcpt_global_settings', $encoded );
update_option( 'wcpt_settings', $filtered, 'no' );

$check = json_decode( stripslashes( (string) get_option( 'wcpt_settings' ) ), true );
$got   = $check['archive_override'] ?? array();

WP_CLI::success(
	sprintf(
		'Restored wcpt_settings (%d bytes, %d top-level keys). Archive: method=%s default=%s | category rules=%d | tag rules=%d | brand rules=%d | RAQ page=%s.',
		strlen( stripslashes( (string) get_option( 'wcpt_settings' ) ) ),
		is_array( $check ) ? count( $check ) : 0,
		$got['override_method'] ?? '?',
		$got['default'] ?? '?',
		count( $got['category']['other_rules'] ?? array() ),
		count( $got['tag']['other_rules'] ?? array() ),
		count( $got['brand']['other_rules'] ?? array() ),
		$check['request_a_quote']['page'] ?? '?'
	)
);