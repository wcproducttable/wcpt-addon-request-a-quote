<?php defined( 'ABSPATH' ) || exit; ?>
<?php foreach ( array(
	'text'       => __( 'Add to quote label', 'wcpt-request-a-quote' ),
	'adding_text' => __( 'Adding label', 'wcpt-request-a-quote' ),
	'added_text' => __( 'Already added label', 'wcpt-request-a-quote' ),
) as $key => $label ) : ?>
	<div class="wcpt-editor-row-option">
		<label><?php echo esc_html( $label ); ?> <input type="text" wcpt-model-key="<?php echo esc_attr( $key ); ?>"></label>
	</div>
<?php endforeach; ?>
<?php foreach ( array(
	'icon'        => __( 'Button icon', 'wcpt-request-a-quote' ),
	'adding_icon' => __( 'Adding icon', 'wcpt-request-a-quote' ),
	'added_icon'  => __( 'Added icon', 'wcpt-request-a-quote' ),
) as $key => $label ) : ?>
	<div class="wcpt-editor-row-option">
		<label><?php echo esc_html( $label ); ?></label>
		<?php wcpt_print_icon_dopdown( $key ); ?>
	</div>
<?php endforeach; ?>
<div class="wcpt-editor-row-option">
	<label><?php esc_html_e( 'HTML class', 'wcpt-request-a-quote' ); ?> <input type="text" wcpt-model-key="html_class"></label>
</div>
