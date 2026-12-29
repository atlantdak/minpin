<?php
/**
 * The account of a visitor who is not signed in.
 *
 * @var string $account_url
 * @var bool   $is_failed the visitor has just tried a wrong name or password
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="minpin-customer__login">
	<?php if ( $is_failed ) : ?>
		<p class="minpin-customer__error" role="alert"><?php esc_html_e( 'Wrong username, email or password.', 'minpin' ); ?></p>
	<?php endif; ?>
	<p><?php esc_html_e( 'Log in to see your bookings.', 'minpin' ); ?></p>
	<?php wp_login_form( array( 'redirect' => $account_url ) ); ?>
	<p><a href="<?php echo esc_url( wp_lostpassword_url( $account_url ) ); ?>"><?php esc_html_e( 'Lost your password?', 'minpin' ); ?></a></p>
</div>
