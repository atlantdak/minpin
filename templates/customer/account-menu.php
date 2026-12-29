<?php
/**
 * @var string $view 'account', 'bookings' or 'booking'
 * @var string $account_url
 * @var string $bookings_url
 * @var string $logout_url
 */

defined( 'ABSPATH' ) || exit;
?>
<nav aria-label="<?php esc_attr_e( 'Customer account', 'minpin' ); ?>">
	<ul class="minpin-customer__links">
		<li><a href="<?php echo esc_url( $account_url ); ?>"<?php echo 'account' === $view ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Account', 'minpin' ); ?></a></li>
		<li><a href="<?php echo esc_url( $bookings_url ); ?>"<?php echo 'bookings' === $view ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Bookings', 'minpin' ); ?></a></li>
		<li><a href="<?php echo esc_url( $logout_url ); ?>"><?php esc_html_e( 'Log out', 'minpin' ); ?></a></li>
	</ul>
</nav>
