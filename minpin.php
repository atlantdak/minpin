<?php
/*
 * Plugin Name: MinPin – Appointment & Time Slot Booking
 * Description: Online booking for salons, clinics, studios and other service businesses: a booking form, a team calendar, payments, reminders and analytics.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Author: Dmytro Kishkin
 * License: GPLv2 or later
 * Text Domain: minpin
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// This file has to stay readable for PHP 7: there it only says what is missing.
if ( ! defined( 'MinPin\VERSION' ) ) {

	define( 'MinPin\VERSION', '1.0.0' );
	define( 'MinPin\PLUGIN_FILE', __FILE__ );

	if ( PHP_VERSION_ID >= 80100 && function_exists( 'bcadd' ) && file_exists( __DIR__ . '/vendor/autoload.php' ) ) {

		require_once __DIR__ . '/vendor/autoload.php';

		$minpinPlugin = \MinPin\Plugin::instance();
		$minpinPlugin->boot();
		register_activation_hook( __FILE__, function ( $networkWide ) use ( $minpinPlugin ) {
			$minpinPlugin->activate( (bool) $networkWide );
		} );
		register_deactivation_hook( __FILE__, function ( $networkWide ) use ( $minpinPlugin ) {
			$minpinPlugin->deactivate( (bool) $networkWide );
		} );

	} else {

		$minpinShowProblem = function () {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}

			$problem = PHP_VERSION_ID < 80100
				/* translators: 1: required PHP version, 2: PHP version of the site. */
				? sprintf( __( 'MinPin Appointment is not running: it needs PHP %1$s or newer, and this site has %2$s. Ask your hosting provider to update PHP.', 'minpin' ), '8.1', PHP_VERSION )
				: ( ! function_exists( 'bcadd' )
				? __( 'MinPin Appointment is not running: it counts money with the PHP extension "bcmath", and this site does not have it. Ask your hosting provider to turn it on.', 'minpin' )
				: __( 'MinPin Appointment is not running: its "vendor" folder is missing. Install the plugin again from the complete archive.', 'minpin' ) );

			echo '<div class="notice notice-error"><p>' . esc_html( $problem ) . '</p></div>';
		};
		add_action( 'admin_notices', $minpinShowProblem );
		add_action( 'network_admin_notices', $minpinShowProblem );
	}
}
