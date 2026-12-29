<?php

/**
 * MinPin Appointment Uninstall
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once 'minpin.php';

/**
 * Remove what MinPin put on WordPress roles for the current site: its roles, and its
 * capabilities on `administrator` (CapabilityRegistry).
 */
function minpin_uninstall_site_roles(): void {
	if ( class_exists( \MinPin\Plugin::class ) ) { // Missing without PHP 8.1 or vendor/: then MinPin created no roles either.
		\MinPin\Plugin::instance()->capabilities()->removeAll();
	}
}

/**
 * Erase the site's data if its administrator asked for it (Settings > Developer); kept otherwise.
 *
 * @return bool Whether the site holds no MinPin data any more.
 */
function minpin_uninstall_site_data(): bool {
	if ( ! class_exists( \MinPin\Plugin::class ) ) {
		return false;
	}

	return ( new \MinPin\WordPress\Uninstall\SiteDataEraser( \MinPin\Plugin::instance()->schemaManager() ) )->eraseIfAsked();
}

if ( function_exists( 'set_time_limit' ) ) {
	// phpcs:ignore
	@set_time_limit( 0 );
}

$minpinNoDataLeft = true;

if ( is_multisite() ) {
	// Every site, not only after a network activation: roles live in each site's options.
	// Each site decides about its own data.
	$minpinSiteIds = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $minpinSiteIds as $minpinSiteId ) {
		switch_to_blog( $minpinSiteId );

		minpin_uninstall_site_roles();
		$minpinNoDataLeft = minpin_uninstall_site_data() && $minpinNoDataLeft;

		restore_current_blog();
	}
} else {
	minpin_uninstall_site_roles();
	$minpinNoDataLeft = minpin_uninstall_site_data();
}

// Users are shared by the whole network.
if ( $minpinNoDataLeft && class_exists( \MinPin\Plugin::class ) ) {
	\MinPin\WordPress\Uninstall\SiteDataEraser::eraseUserMeta();
}

// WordPress may ask for the schedules once more after it has deleted the files: load what answers now.
wp_get_schedules();

wp_cache_flush();
