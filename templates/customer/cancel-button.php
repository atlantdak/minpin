<?php
/**
 * The button of the cancel page. A form, not a link: programs that open links in advance must not cancel.
 *
 * @var string $action
 * @var array  $reasons     value, label
 * @var int    $note_length
 */

defined( 'ABSPATH' ) || exit;
?>
<form method="post" action="<?php echo esc_url( $action ); ?>" class="minpin-customer__cancel">
	<p>
		<label for="minpin-cancel-reason"><?php esc_html_e( 'Why are you cancelling? (optional)', 'minpin' ); ?></label>
		<select id="minpin-cancel-reason" name="reason">
			<option value=""><?php esc_html_e( 'Not specified', 'minpin' ); ?></option>
			<?php foreach ( $reasons as $minpin_reason ) : ?>
				<option value="<?php echo esc_attr( $minpin_reason['value'] ); ?>"><?php echo esc_html( $minpin_reason['label'] ); ?></option>
			<?php endforeach; ?>
		</select>
	</p>
	<p>
		<label for="minpin-cancel-note"><?php esc_html_e( 'In your own words (optional)', 'minpin' ); ?></label>
		<textarea id="minpin-cancel-note" name="note" rows="2" maxlength="<?php echo esc_attr( (string) $note_length ); ?>"></textarea>
	</p>
	<p><button type="submit" class="button wp-element-button"><?php esc_html_e( 'Cancel booking', 'minpin' ); ?></button></p>
</form>
