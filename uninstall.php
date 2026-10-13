<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * Removes the options and, unless the site owner chose to keep it, the
 * consent log table.
 *
 * @package Lobbit_Cookie_Consent
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$custcc_settings = get_option( 'custcc_settings', array() );
$custcc_keep_log = is_array( $custcc_settings ) && ! empty( $custcc_settings['keep_log'] );

if ( ! $custcc_keep_log ) {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own table.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'custcc_log' ) );
	delete_option( 'custcc_db_version' );
}

delete_option( 'custcc_settings' );
delete_option( 'custcc_policy' );
delete_option( 'custcc_policy_history' );
delete_option( 'custcc_cookies' );
delete_option( 'custcc_controller' );
delete_option( 'custcc_privacy' );
delete_option( 'custcc_version' );

wp_clear_scheduled_hook( 'custcc_daily_cleanup' );
