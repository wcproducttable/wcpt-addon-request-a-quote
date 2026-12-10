<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;
if ( $floating ) {
	UI::trigger( '', 'drawer', 'button wcpt-raq-floating wcpt-raq-floating--' . Settings::get( 'position' ), Settings::enabled( 'hide_empty' ) );
}
?>
<div class="wcpt-raq-feedback">
	<div class="wcpt-raq-toast" data-wcpt-raq-toast role="status" aria-live="polite"></div>
	<div class="wcpt-raq-toast wcpt-raq-toast--error" data-wcpt-raq-error role="alert"></div>
</div>
<dialog class="wcpt-raq-drawer" data-wcpt-raq-drawer aria-labelledby="wcpt-raq-drawer-title">
	<div class="wcpt-raq-drawer-header">
		<h2 id="wcpt-raq-drawer-title"><?php esc_html_e( 'Your quote list', 'wcpt-request-a-quote' ); ?></h2>
		<button type="button" class="button" data-wcpt-raq-close autofocus><?php esc_html_e( 'Close', 'wcpt-request-a-quote' ); ?></button>
	</div>
	<?php require DIR . '/templates/list-form.php'; ?>
	<?php if ( Settings::page_url() ) : ?>
		<a href="<?php echo esc_url( Settings::page_url() ); ?>"><?php esc_html_e( 'Open full quote page', 'wcpt-request-a-quote' ); ?></a>
	<?php endif; ?>
</dialog>
