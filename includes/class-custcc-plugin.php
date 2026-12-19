<?php
/**
 * Plugin bootstrap: hooks, activation, deactivation and the daily cleanup.
 *
 * @package Lobbit_Cookie_Consent
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin parts together.
 */
final class Custcc_Plugin {

	const CRON_HOOK = 'custcc_daily_cleanup';

	/**
	 * Registers the hooks. Called once from the main plugin file.
	 */
	public static function init(): void {
		add_action( 'plugins_loaded', array( __CLASS__, 'maybe_upgrade' ) );
		add_action( 'init', array( __CLASS__, 'maybe_list_cookies' ), 20 );
		add_action( self::CRON_HOOK, array( __CLASS__, 'cleanup' ) );

		Custcc_Rest::init();
		Custcc_Banner::init();
		Custcc_Integrations::init();
		Custcc_Embeds::init();
		Custcc_Embeds::init();
		Custcc_Scanner::init();
		Custcc_Policy::init();
		Custcc_Privacy_Page::init();
		Custcc_Page_Title::init();
		Custcc_Page_Cache::init();

		if ( is_admin() ) {
			Custcc_Admin::init();
			Custcc_Admin_Cookies::init();
			Custcc_Admin_Privacy::init();
			Custcc_Admin_Tools::init();
		}
	}

	/**
	 * Runs on activation: creates the log table and schedules the cleanup.
	 */
	public static function activate(): void {
		Custcc_Consent_Log::install();

		if ( false === get_option( Custcc_Settings::OPTION ) ) {
			add_option( Custcc_Settings::OPTION, array() );
		}

		if ( false === get_option( Custcc_Settings::POLICY_OPTION ) ) {
			add_option(
				Custcc_Settings::POLICY_OPTION,
				array(
					'version' => 1,
					'date'    => gmdate( 'Y-m-d' ),
				)
			);
		}

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Runs on deactivation: stops the cleanup. Data stays until uninstall.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Creates or updates the table when the plugin files were replaced
	 * without going through the activation hook (FTP upload, zip update).
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( 'custcc_db_version' ) !== CUSTCC_DB_VERSION ) {
			self::activate();
		}
	}

	/**
	 * After an install or an update, lists the cookies of the services
	 * already in use. On a site updated from an older version this is the
	 * list the current policy version stands for: the visitors who already
	 * chose are not asked again for services that were there before.
	 *
	 * It runs on init because the catalog holds translated texts.
	 */
	public static function maybe_list_cookies(): void {
		if ( get_option( 'custcc_version' ) === CUSTCC_VERSION ) {
			return;
		}

		update_option( 'custcc_version', CUSTCC_VERSION );
		Custcc_Scanner::sync_setup();
	}

	/**
	 * Daily job: deletes the log rows older than the retention period.
	 */
	public static function cleanup(): void {
		Custcc_Consent_Log::purge_older_than( (int) Custcc_Settings::get( 'retention_months' ) );
	}
}
