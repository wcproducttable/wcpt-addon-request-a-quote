<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;

if ( $plain ) {
	echo wp_strip_all_tags( $email->get_heading() ) . "\n\n";
	echo sprintf( __( 'Quote #%s', 'wcpt-request-a-quote' ), $order->get_order_number() ) . "\n\n";
	if ( $message || $expiry ) {
		echo $message . "\n" . ( $expiry ? sprintf( __( 'Valid through %s', 'wcpt-request-a-quote' ), $expiry ) . "\n" : '' ) . "\n";
	}
	foreach ( $order->get_items() as $item ) {
		echo $item->get_name() . ' × ' . $item->get_quantity();
		if ( 'sent' === $kind ) {
			echo ' — ' . html_entity_decode( wp_strip_all_tags( $order->get_formatted_line_subtotal( $item ) ), ENT_QUOTES, 'UTF-8' );
		}
		echo "\n";
	}
	if ( 'sent' === $kind ) {
		foreach ( $order->get_order_item_totals() as $total ) {
			echo wp_strip_all_tags( $total['label'] ) . ' ' . html_entity_decode( wp_strip_all_tags( $total['value'] ), ENT_QUOTES, 'UTF-8' ) . "\n";
		}
	}
	foreach ( $links as $label => $url ) {
		echo "\n" . $label . ': ' . esc_url_raw( $url ) . "\n";
	}
	return;
}

do_action( 'woocommerce_email_header', $email->get_heading(), $email );
?>
<p><?php printf( esc_html__( 'Quote #%s', 'wcpt-request-a-quote' ), esc_html( $order->get_order_number() ) ); ?></p>
<?php if ( $message ) : ?><p><?php echo nl2br( esc_html( $message ) ); ?></p><?php endif; ?>
<?php if ( $expiry ) : ?><p><?php printf( esc_html__( 'Valid through %s', 'wcpt-request-a-quote' ), esc_html( $expiry ) ); ?></p><?php endif; ?>
<?php if ( 'sent' === $kind ) : ?>
	<?php do_action( 'woocommerce_email_order_details', $order, false, false, $email ); ?>
<?php else : ?>
	<ul>
		<?php foreach ( $order->get_items() as $item ) : ?>
			<li><?php echo esc_html( $item->get_name() . ' × ' . $item->get_quantity() ); ?></li>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>
<?php foreach ( $links as $label => $url ) : ?>
	<p><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a></p>
<?php endforeach; ?>
<?php do_action( 'woocommerce_email_footer', $email ); ?>
