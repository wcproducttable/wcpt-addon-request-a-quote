<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;

if ( empty( $orders ) ) {
	echo '<p>' . esc_html__( 'You have no open quotes.', 'wcpt-request-a-quote' ) . '</p>';
	return;
}
?>
<table class="woocommerce-orders-table woocommerce-MyAccount-orders shop_table shop_table_responsive my_account_orders account-orders-table">
	<thead>
		<tr>
			<th><?php esc_html_e( 'Quote', 'wcpt-request-a-quote' ); ?></th>
			<th><?php esc_html_e( 'Date', 'woocommerce' ); ?></th>
			<th><?php esc_html_e( 'Status', 'woocommerce' ); ?></th>
			<th><?php esc_html_e( 'Total', 'woocommerce' ); ?></th>
			<th><?php esc_html_e( 'Actions', 'woocommerce' ); ?></th>
		</tr>
	</thead>
	<tbody>
		<?php foreach ( $orders as $order ) : ?>
			<tr>
				<td data-title="<?php esc_attr_e( 'Quote', 'wcpt-request-a-quote' ); ?>">
					#<?php echo esc_html( $order->get_order_number() ); ?>
					<?php if ( 'yes' === $order->get_meta( Quote_Orders::NEEDS_ATTENTION ) ) : ?>
						<span class="wcpt-raq-attention"><?php esc_html_e( 'Pending review', 'wcpt-request-a-quote' ); ?></span>
					<?php endif; ?>
				</td>
				<td data-title="<?php esc_attr_e( 'Date', 'woocommerce' ); ?>">
					<?php echo esc_html( wc_format_datetime( $order->get_date_created() ) ); ?>
				</td>
				<td data-title="<?php esc_attr_e( 'Status', 'woocommerce' ); ?>">
					<?php echo esc_html( wc_get_order_status_name( Quote_Orders::effective_status( $order ) ) ); ?>
				</td>
				<td data-title="<?php esc_attr_e( 'Total', 'woocommerce' ); ?>">
					<?php echo wp_kses_post( $order->get_formatted_order_total() ); ?>
				</td>
				<td data-title="<?php esc_attr_e( 'Actions', 'woocommerce' ); ?>">
					<?php
					$active = $order->has_status( array( 'quote-sent', 'quote-accepted' ) ) && ! Quote_Orders::expired( $order ) && ! $order->get_date_paid();
					if ( $active ) :
						?>
						<a class="woocommerce-button button" href="<?php echo esc_url( $order->get_checkout_payment_url() ); ?>"><?php esc_html_e( 'Pay', 'woocommerce' ); ?></a>
						<a class="woocommerce-button button" href="<?php echo esc_url( Quote_Orders::response_url( $order, 'accept' ) ); ?>"><?php esc_html_e( 'Accept', 'wcpt-request-a-quote' ); ?></a>
						<a class="woocommerce-button button" href="<?php echo esc_url( Quote_Orders::response_url( $order, 'decline' ) ); ?>"><?php esc_html_e( 'Decline', 'wcpt-request-a-quote' ); ?></a>
					<?php endif; ?>
					<?php if ( $order->get_meta( Quote_Orders::OFFER ) ) : ?>
						<a class="woocommerce-button button" href="<?php echo esc_url( Quote_Orders::print_url( $order ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Print', 'wcpt-request-a-quote' ); ?></a>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>
<?php if ( $total_pages > 1 ) : ?>
	<nav class="woocommerce-pagination">
		<?php
		echo wp_kses_post(
			paginate_links(
				array(
					'base'      => esc_url_raw( wc_get_endpoint_url( Account::ENDPOINT, '%#%' ) ),
					'format'    => '',
					'current'   => $page,
					'total'     => $total_pages,
					'prev_text' => '&larr;',
					'next_text' => '&rarr;',
				)
			)
		);
		?>
	</nav>
<?php endif; ?>
