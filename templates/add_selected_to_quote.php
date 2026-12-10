<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;
UI::assets();
?>
<button type="button" class="<?php echo esc_attr( 'wcpt-button wcpt-raq-table-button ' . $html_class ); ?>" data-wcpt-raq-bulk disabled
	title="<?php esc_attr_e( 'Select products on this table page to add them to your quote list.', 'wcpt-request-a-quote' ); ?>">
	<?php esc_html_e( 'Add selected to quote', 'wcpt-request-a-quote' ); ?>
	<span class="wcpt-raq-badge" data-raq-selected hidden></span>
</button>
