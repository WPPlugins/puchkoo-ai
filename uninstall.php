<?php
/**
 * Removes the plugin's settings and data when it is deleted from the Plugins screen.
 * Nothing in your forms, booking plugins or shop is touched.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

foreach ( array( 'aiba_settings', 'aiba_log', 'aiba_last_error', 'aiba_version', 'aiba_safe_mode', 'aiba_theme_color' ) as $aiba_option_name ) {
	delete_option( $aiba_option_name );
}

// Short-lived data: what the assistant read from the website, caches, limits per visitor and chats in progress.
global $wpdb;
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time clean-up of this plugin's transients.
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_aiba_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_aiba_' ) . '%'
	)
);

foreach ( array( 'aiba_build_knowledge', 'aiba_theme_color_refresh' ) as $aiba_hook ) {
	wp_clear_scheduled_hook( $aiba_hook );
}
