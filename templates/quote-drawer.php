<?php
namespace WCPT\Quote;

defined( 'ABSPATH' ) || exit;
if ( $floating ) {
	$hide_empty = Settings::enabled( 'hide_empty' );
	?>
	<span role="button" tabindex="0"
		class="<?php echo esc_attr( 'wcpt-raq-trigger wcpt-raq-floating wcpt-raq-floating--' . Settings::get( 'position' ) ); ?>"
		data-wcpt-raq-open aria-haspopup="dialog"
		<?php if ( $hide_empty ) : ?> data-wcpt-raq-hide-empty hidden<?php endif; ?>>
		<?php wcpt_icon( 'file-text' ); ?>
		<span><?php echo esc_html( Settings::text( 'floating_label' ) ); ?></span>
		<span class="wcpt-raq-badge" data-wcpt-raq-count hidden></span>
	</span>
	<?php
}
$in_drawer = true;
?>
<div class="wcpt-raq-feedback">
	<div class="wcpt-raq-toast" data-wcpt-raq-toast role="status" aria-live="polite" hidden><?php wcpt_icon( 'file-text' ); ?><span data-wcpt-raq-toast-text></span><?php wcpt_icon( 'arrow-up-right' ); ?></div>
	<div class="wcpt-raq-toast wcpt-raq-toast--error" data-wcpt-raq-error role="alert" hidden></div>
</div>
<dialog class="wcpt-raq-drawer" data-wcpt-raq-drawer aria-labelledby="wcpt-raq-drawer-title">
	<span role="button" tabindex="0" class="wcpt-raq-close" data-wcpt-raq-close aria-label="<?php esc_attr_e( 'Close', 'wcpt-request-a-quote' ); ?>"><?php wcpt_icon( 'x' ); ?></span>
	<div class="wcpt-raq-drawer-panel">
		<div class="wcpt-raq-drawer-header">
			<span class="wcpt-raq-header-icon" aria-hidden="true"><?php wcpt_icon( 'file-text' ); ?></span>
			<div class="wcpt-raq-header-text">
				<h2 id="wcpt-raq-drawer-title"><?php echo esc_html( Settings::text( 'drawer_title' ) ); ?></h2>
				<p class="wcpt-raq-header-meta" data-raq-summary-count hidden></p>
			</div>
		</div>
		<?php require DIR . '/templates/list-form.php'; ?>
	</div>
</dialog>
