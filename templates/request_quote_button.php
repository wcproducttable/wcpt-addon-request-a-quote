<?php
defined( 'ABSPATH' ) || exit;

// Keep saved WCPT element settings and style IDs when using the built-in provider.
$text = ! empty( $label_text ) ? $label_text : __( 'Request quote', 'wcpt-request-a-quote' );
$added_text = $added_label_text ?? '';
$icon = $label_icon ?? '';
require __DIR__ . '/quote_button.php';
