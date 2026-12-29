<?php
/**
 * One visit of a booking. Included by booking-details.php and account-bookings.php.
 *
 * @var array $visit plain text
 */

defined( 'ABSPATH' ) || exit;

$minpin_visit_facts = array_filter(
	array(
		__( 'Employee', 'minpin' ) => $visit['employee'],
		__( 'Location', 'minpin' ) => $visit['location'],
		__( 'Clients', 'minpin' )  => $visit['clients'] > 1 ? (string) $visit['clients'] : '',
	),
	'strlen'
);
?>
<p class="minpin-customer__service"><strong><?php echo esc_html( $visit['service'] ); ?></strong></p>
<p><time datetime="<?php echo esc_attr( $visit['datetime'] ); ?>"><?php echo esc_html( $visit['date'] . ', ' . $visit['time'] ); ?></time></p>
<?php if ( $minpin_visit_facts ) : ?>
	<dl class="minpin-customer__facts">
		<?php foreach ( $minpin_visit_facts as $label => $value ) : ?>
			<div>
				<dt><?php echo esc_html( $label ); ?></dt>
				<dd><?php echo esc_html( $value ); ?></dd>
			</div>
		<?php endforeach; ?>
	</dl>
<?php endif; ?>
