<?php
/**
 * The bookings of the signed-in customer.
 *
 * @var array $sections 'upcoming' and 'past': items, total, page, pages, prev_url, next_url
 */

defined( 'ABSPATH' ) || exit;

if ( 0 === $sections['upcoming']['total'] + $sections['past']['total'] ) {
	?>
	<p><?php esc_html_e( 'You have no bookings yet. If you have booked before, please contact us to link your bookings to this account.', 'minpin' ); ?></p>
	<?php
	return;
}

$minpin_texts = array(
	'upcoming' => array( __( 'Upcoming bookings', 'minpin' ), __( 'You have no upcoming bookings.', 'minpin' ) ),
	'past'     => array( __( 'Past and cancelled bookings', 'minpin' ), __( 'You have no past bookings.', 'minpin' ) ),
);
?>
<?php foreach ( $minpin_texts as $section_name => list( $section_title, $section_empty ) ) : ?>
	<?php $section = $sections[ $section_name ]; ?>
	<section aria-labelledby="minpin-bookings-<?php echo esc_attr( $section_name ); ?>">
		<h2 class="minpin-customer__title" id="minpin-bookings-<?php echo esc_attr( $section_name ); ?>"><?php echo esc_html( $section_title ); ?></h2>

		<?php if ( ! $section['items'] ) : ?>
			<p><?php echo esc_html( $section_empty ); ?></p>
		<?php endif; ?>

		<?php foreach ( $section['items'] as $item ) : ?>
			<article class="minpin-customer__item">
				<h3 class="minpin-customer__title">
					<?php
					/* translators: %d: booking number */
					echo esc_html( sprintf( __( 'Booking #%d', 'minpin' ), $item['id'] ) );
					?>
				</h3>
				<p><?php echo esc_html( $item['status'] ); ?>, <?php echo $item['total']; // phpcs:ignore WordPress.Security.EscapeOutput -- HTML of a price ?></p>
				<ul class="minpin-customer__visits">
					<?php foreach ( $item['visits'] as $visit ) : ?>
						<li><?php require __DIR__ . '/visit.php'; ?></li>
					<?php endforeach; ?>
				</ul>
				<ul class="minpin-customer__links">
					<?php /* translators: %d: booking number */ ?>
					<li><a href="<?php echo esc_url( $item['url'] ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'View booking #%d', 'minpin' ), $item['id'] ) ); ?>"><?php esc_html_e( 'View', 'minpin' ); ?></a></li>
					<?php if ( '' !== $item['cancel_url'] ) : ?>
						<?php /* translators: %d: booking number */ ?>
						<li><a href="<?php echo esc_url( $item['cancel_url'] ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Cancel booking #%d', 'minpin' ), $item['id'] ) ); ?>"><?php echo esc_html_x( 'Cancel', 'to cancel a booking', 'minpin' ); ?></a></li>
					<?php endif; ?>
				</ul>
			</article>
		<?php endforeach; ?>

		<?php if ( $section['pages'] > 1 ) : ?>
			<nav aria-label="<?php echo esc_attr( $section_title ); ?>">
				<ul class="minpin-customer__links">
					<?php if ( '' !== $section['prev_url'] ) : ?>
						<li><a href="<?php echo esc_url( $section['prev_url'] ); ?>"><?php esc_html_e( 'Previous', 'minpin' ); ?></a></li>
					<?php endif; ?>
					<li>
						<?php
						/* translators: 1: page number, 2: number of pages */
						echo esc_html( sprintf( __( 'Page %1$d of %2$d', 'minpin' ), $section['page'], $section['pages'] ) );
						?>
					</li>
					<?php if ( '' !== $section['next_url'] ) : ?>
						<li><a href="<?php echo esc_url( $section['next_url'] ); ?>"><?php esc_html_e( 'Next', 'minpin' ); ?></a></li>
					<?php endif; ?>
				</ul>
			</nav>
		<?php endif; ?>
	</section>
<?php endforeach; ?>
