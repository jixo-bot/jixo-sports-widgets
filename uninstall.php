<?php
/**
 * Uninstall routine for Jixo Sports Widgets.
 *
 * Removes plugin options, stored OAuth credentials, transients, and scheduled events
 * when the plugin is deleted from WordPress. Post content is intentionally left untouched
 * so uninstalling never corrupts existing editorial articles.
 *
 * @package JixoSportsWidgets
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$jixo_sw_options = array(
	'jixo_sw_settings',
	'jixo_sw_connection',
	'jixo_sw_db_version',
);

foreach ( $jixo_sw_options as $jixo_sw_option ) {
	delete_option( $jixo_sw_option );
	delete_site_option( $jixo_sw_option );
}

delete_transient( 'jixo_sw_catalog_cache' );
delete_transient( 'jixo_sw_sports_cache' );
delete_transient( 'jixo_sw_account_cache' );
delete_transient( 'jixo_sw_entitlements_cache' );
delete_transient( 'jixo_sw_usage_cache' );
delete_transient( 'jixo_sw_widgets_cache' );

global $wpdb;
if ( isset( $wpdb ) && $wpdb instanceof wpdb ) {
	$jixo_sw_like_pkce = $wpdb->esc_like( '_transient_jixo_sw_pkce_' ) . '%';
	$jixo_sw_like_tmo  = $wpdb->esc_like( '_transient_timeout_jixo_sw_pkce_' ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$jixo_sw_like_pkce,
			$jixo_sw_like_tmo
		)
	);
}

wp_clear_scheduled_hook( 'jixo_sw_daily_telemetry' );
