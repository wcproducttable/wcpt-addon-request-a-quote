<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;
if ( '1' === ( $_GET['quote-declined'] ?? '' ) ) {
	echo '<p role="status">' . esc_html__( 'Quote declined.', 'wcpt-request-a-quote' ) . '</p>';
}
require DIR . '/templates/list-form.php';
