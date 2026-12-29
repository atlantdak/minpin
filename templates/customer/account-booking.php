<?php
/**
 * @var string $details    HTML of booking-details.php; '' = not found
 * @var string $cancel_url '' = the customer cannot cancel the booking
 * @var string $bookings_url
 */

defined( 'ABSPATH' ) || exit;
?>
<p><a href="<?php echo esc_url( $bookings_url ); ?>"><?php esc_html_e( 'All bookings', 'minpin' ); ?></a></p>
<?php if ( '' === $details ) : ?>
	<p><?php esc_html_e( 'Booking not found.', 'minpin' ); ?></p>
<?php else : ?>
	<?php echo $details; // phpcs:ignore WordPress.Security.EscapeOutput -- rendered by booking-details.php ?>
	<?php if ( '' !== $cancel_url ) : ?>
		<p><a class="button wp-element-button" href="<?php echo esc_url( $cancel_url ); ?>"><?php esc_html_e( 'Cancel booking', 'minpin' ); ?></a></p>
	<?php endif; ?>
<?php endif; ?>
