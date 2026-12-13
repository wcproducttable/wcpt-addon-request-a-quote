<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;

/** @var \WC_Order $order */
$expiry = (int) $order->get_meta( Quote_Orders::EXPIRY );
$message = $order->get_meta( Quote_Orders::MESSAGE );
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo esc_html( sprintf( __( 'Quote #%s', 'wcpt-request-a-quote' ), $order->get_order_number() ) ); ?></title>
	<style>
		body { font-family: Georgia, "Times New Roman", serif; color: #1a1a1a; margin: 2rem; line-height: 1.45; }
		h1 { font-size: 1.75rem; margin: 0 0 .25rem; }
		.meta { color: #555; margin-bottom: 1.5rem; }
		table { width: 100%; border-collapse: collapse; margin: 1.5rem 0; }
		th, td { text-align: left; padding: .5rem .4rem; border-bottom: 1px solid #ddd; }
		th { font-size: .85rem; text-transform: uppercase; letter-spacing: .03em; }
		.totals { margin-top: 1rem; text-align: right; font-size: 1.1rem; }
		.message { background: #f6f6f6; padding: 1rem; margin: 1rem 0; }
		.actions { margin: 1.5rem 0; }
		.actions button { font: inherit; padding: .5rem 1rem; cursor: pointer; }
		@media print {
			.actions { display: none !important; }
			body { margin: 0; }
		}
	</style>
</head>
<body class="wcpt-raq-print">
	<div class="actions">
		<button type="button" onclick="window.print()"><?php esc_html_e( 'Print / Save as PDF', 'wcpt-request-a-quote' ); ?></button>
	</div>
	<header>
		<h1><?php echo esc_html( get_bloginfo( 'name' ) ); ?></h1>
		<p class="meta">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: quote number */
					__( 'Quote #%s', 'wcpt-request-a-quote' ),
					$order->get_order_number()
				)
			);
			?>
			· <?php echo esc_html( wc_format_datetime( $order->get_date_created() ) ); ?>
			<?php if ( $expiry ) : ?>
				· <?php echo esc_html( sprintf( __( 'Valid through %s', 'wcpt-request-a-quote' ), wp_date( get_option( 'date_format' ), $expiry ) ) ); ?>
			<?php endif; ?>
		</p>
		<p>
			<strong><?php echo esc_html( $order->get_formatted_billing_full_name() ); ?></strong><br>
			<?php echo esc_html( $order->get_billing_email() ); ?>
			<?php if ( $order->get_billing_phone() ) : ?><br><?php echo esc_html( $order->get_billing_phone() ); ?><?php endif; ?>
			<?php if ( $order->get_billing_company() ) : ?><br><?php echo esc_html( $order->get_billing_company() ); ?><?php endif; ?>
		</p>
	</header>
	<?php if ( $message ) : ?>
		<div class="message"><?php echo esc_html( $message ); ?></div>
	<?php endif; ?>
	<table>
		<thead>
			<tr>
				<th><?php esc_html_e( 'Item', 'woocommerce' ); ?></th>
				<th><?php esc_html_e( 'Qty', 'woocommerce' ); ?></th>
				<th><?php esc_html_e( 'Total', 'woocommerce' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $order->get_items() as $item ) : ?>
				<tr>
					<td><?php echo esc_html( $item->get_name() ); ?></td>
					<td><?php echo esc_html( (string) $item->get_quantity() ); ?></td>
					<td><?php echo wp_kses_post( $order->get_formatted_line_subtotal( $item ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<p class="totals"><strong><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></strong></p>
</body>
</html>
