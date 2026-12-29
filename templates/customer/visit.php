<?php
/**
 * One visit of a booking. Included by booking-details.php and account-bookings.php.
 *
 * @var array $minpin_visit plain text
 */

defined( 'ABSPATH' ) || exit;

$minpin_visit_facts = array_filter(
	array(
		__( 'Employee', 'minpin' ) => $minpin_visit['employee'],
		__( 'Location', 'minpin' ) => $minpin_visit['location'],
		__( 'Clients', 'minpin' )  => $minpin_visit['clients'] > 1 ? (string) $minpin_visit['clients'] : '',
	),
	'strlen'
);
?>
<p class="minpin-customer__service"><strong><?php echo esc_html( $minpin_visit['service'] ); ?></strong></p>
<p><time datetime="<?php echo esc_attr( $minpin_visit['datetime'] ); ?>"><?php echo esc_html( $minpin_visit['date'] . ', ' . $minpin_visit['time'] ); ?></time></p>
<?php if ( $minpin_visit_facts ) : ?>
	<dl class="minpin-customer__facts">
		<?php foreach ( $minpin_visit_facts as $minpin_label => $minpin_value ) : ?>
			<div>
				<dt><?php echo esc_html( $minpin_label ); ?></dt>
				<dd><?php echo esc_html( $minpin_value ); ?></dd>
			</div>
		<?php endforeach; ?>
	</dl>
<?php endif; ?>
