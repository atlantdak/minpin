<?php
/**
 * One booking: the cancel page, the "received" page and the account. Your theme may have its own
 * minpin/customer/booking-details.php.
 *
 * Plain text, except $total and $paid, which are HTML.
 *
 * @var int    $id
 * @var string $status
 * @var string $created
 * @var string $total
 * @var string $paid
 * @var string $name
 * @var string $email
 * @var string $phone
 * @var string $cancel_reason '' = not cancelled, or not for the customer
 * @var array  $visits datetime, date, time, service, employee, location, clients, calendar
 * @var array  $extras text, url: lines of add-ons
 */

defined( 'ABSPATH' ) || exit;

$minpin_facts = array_filter(
	array(
		__( 'Status', 'minpin' )      => esc_html( $status ),
		__( 'Reason', 'minpin' )      => esc_html( $cancel_reason ),
		__( 'Booked on', 'minpin' )   => esc_html( $created ),
		__( 'Total price', 'minpin' ) => $total,
		__( 'Paid', 'minpin' )        => $paid,
		__( 'Name', 'minpin' )        => esc_html( $name ),
		__( 'Email', 'minpin' )       => esc_html( $email ),
		__( 'Phone', 'minpin' )       => esc_html( $phone ),
	),
	'strlen'
);
?>
<div class="minpin-customer__booking">
	<ul class="minpin-customer__visits">
		<?php foreach ( $visits as $minpin_visit ) : ?>
			<li>
				<?php require __DIR__ . '/visit.php'; ?>
				<?php if ( $minpin_visit['calendar'] ) : ?>
					<?php
					/* translators: 1: service, 2: date */
					$minpin_calendar_label = sprintf( __( 'Add to calendar: %1$s, %2$s', 'minpin' ), $minpin_visit['service'], $minpin_visit['date'] );
					?>
					<p aria-hidden="true"><?php esc_html_e( 'Add to calendar', 'minpin' ); ?></p>
					<ul class="minpin-customer__links" aria-label="<?php echo esc_attr( $minpin_calendar_label ); ?>">
						<li><a href="<?php echo esc_url( $minpin_visit['calendar']['google'] ); ?>" target="_blank" rel="noopener noreferrer">Google</a></li>
						<li><a href="<?php echo esc_url( $minpin_visit['calendar']['file'] ); ?>" rel="nofollow">Apple</a></li>
						<li><a href="<?php echo esc_url( $minpin_visit['calendar']['file'] ); ?>" rel="nofollow">Outlook</a></li>
						<li><a href="<?php echo esc_url( $minpin_visit['calendar']['yahoo'] ); ?>" target="_blank" rel="noopener noreferrer">Yahoo</a></li>
					</ul>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php if ( ! empty( $extras ) ) : ?>
		<ul class="minpin-customer__extras">
			<?php foreach ( $extras as $minpin_line ) : ?>
				<li>
					<?php if ( '' !== $minpin_line['url'] ) : ?>
						<a href="<?php echo esc_url( $minpin_line['url'] ); ?>" target="_blank" rel="nofollow noopener noreferrer"><?php echo esc_html( $minpin_line['text'] ); ?></a>
					<?php else : ?>
						<?php echo esc_html( $minpin_line['text'] ); ?>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<h2 class="minpin-customer__title">
		<?php
		/* translators: %d: booking number */
		echo esc_html( sprintf( __( 'Booking #%d', 'minpin' ), $id ) );
		?>
	</h2>
	<dl class="minpin-customer__facts">
		<?php foreach ( $minpin_facts as $minpin_label => $minpin_value ) : ?>
			<div>
				<dt><?php echo esc_html( $minpin_label ); ?></dt>
				<dd><?php echo wp_kses_post( $minpin_value ); ?></dd>
			</div>
		<?php endforeach; ?>
	</dl>
</div>
