<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * Does what the site owner chose in the Consent log tab: keep everything
 * (the default), keep only the consent log, or delete everything.
 *
 * @package Lobbit_Cookie_Consent
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

wp_clear_scheduled_hook( 'custcc_daily_cleanup' );

$custcc_settings = get_option( 'custcc_settings', array() );
$custcc_settings = is_array( $custcc_settings ) ? $custcc_settings : array();

// Same reading as Custcc_Settings::on_delete(), which is not loaded here.
if ( isset( $custcc_settings['on_delete'] ) && in_array( $custcc_settings['on_delete'], array( 'keep_all', 'keep_log', 'delete_all' ), true ) ) {
	$custcc_on_delete = $custcc_settings['on_delete'];
} else {
	$custcc_on_delete = empty( $custcc_settings['keep_log'] ) ? 'keep_all' : 'keep_log';
}

if ( 'keep_all' === $custcc_on_delete ) {
	return;
}

if ( 'delete_all' === $custcc_on_delete ) {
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
delete_option( 'custcc_embeds' );
