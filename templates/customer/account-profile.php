<?php
/**
 * @var string $name
 * @var string $email
 * @var string $phone
 * @var int    $total number of bookings
 * @var string $bookings_url
 */

defined( 'ABSPATH' ) || exit;
?>
<dl class="minpin-customer__facts">
	<div>
		<dt><?php esc_html_e( 'Name', 'minpin' ); ?></dt>
		<dd><?php echo esc_html( $name ); ?></dd>
	</div>
	<?php if ( '' !== $email ) : ?>
		<div>
			<dt><?php esc_html_e( 'Email', 'minpin' ); ?></dt>
			<dd><?php echo esc_html( $email ); ?></dd>
		</div>
	<?php endif; ?>
	<?php if ( '' !== $phone ) : ?>
		<div>
			<dt><?php esc_html_e( 'Phone', 'minpin' ); ?></dt>
			<dd><?php echo esc_html( $phone ); ?></dd>
		</div>
	<?php endif; ?>
	<div>
		<dt><?php esc_html_e( 'Bookings', 'minpin' ); ?></dt>
		<dd><a href="<?php echo esc_url( $bookings_url ); ?>"><?php echo esc_html( number_format_i18n( $total ) ); ?></a></dd>
	</div>
</dl>
