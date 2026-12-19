<?php
/**
 * Plugin Name:       Lobbit Cookie Consent
 * Plugin URI:        https://antoniomorlino.com/lobbit-cookie-consent
 * Description:       A small cookie banner with a consent log, built around the GDPR and the Italian Garante guidelines: equal Accept and Reject buttons, no cookie wall, choices stored with the policy version, cookie scan, generated Cookie Policy and Privacy Policy.
 * Version:           1.11
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Antonio Morlino
 * Author URI:        https://antoniomorlino.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lobbit-cookie-consent
 * Domain Path:       /languages
 *
 * @package Lobbit_Cookie_Consent
 */

defined( 'ABSPATH' ) || exit;

define( 'CUSTCC_VERSION', '1.11' );
define( 'CUSTCC_DB_VERSION', '1' );
define( 'CUSTCC_FILE', __FILE__ );
define( 'CUSTCC_DIR', plugin_dir_path( __FILE__ ) );
define( 'CUSTCC_URL', plugin_dir_url( __FILE__ ) );

require_once CUSTCC_DIR . 'includes/class-custcc-settings.php';
require_once CUSTCC_DIR . 'includes/class-custcc-consent-log.php';
require_once CUSTCC_DIR . 'includes/class-custcc-rest.php';
require_once CUSTCC_DIR . 'includes/class-custcc-integrations.php';
require_once CUSTCC_DIR . 'includes/class-custcc-banner.php';
require_once CUSTCC_DIR . 'includes/class-custcc-embeds.php';
require_once CUSTCC_DIR . 'includes/class-custcc-controller.php';
require_once CUSTCC_DIR . 'includes/class-custcc-catalog.php';
require_once CUSTCC_DIR . 'includes/class-custcc-cookies.php';
require_once CUSTCC_DIR . 'includes/class-custcc-scanner.php';
require_once CUSTCC_DIR . 'includes/class-custcc-policy.php';
require_once CUSTCC_DIR . 'includes/class-custcc-privacy.php';
require_once CUSTCC_DIR . 'includes/class-custcc-privacy-page.php';
require_once CUSTCC_DIR . 'includes/class-custcc-page-title.php';
require_once CUSTCC_DIR . 'includes/class-custcc-transfer.php';
require_once CUSTCC_DIR . 'includes/class-custcc-page-cache.php';
require_once CUSTCC_DIR . 'includes/class-custcc-plugin.php';

if ( is_admin() ) {
	require_once CUSTCC_DIR . 'admin/class-custcc-admin.php';
	require_once CUSTCC_DIR . 'admin/class-custcc-admin-cookies.php';
	require_once CUSTCC_DIR . 'admin/class-custcc-admin-privacy.php';
	require_once CUSTCC_DIR . 'admin/class-custcc-admin-tools.php';
}

register_activation_hook( __FILE__, array( 'Custcc_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Custcc_Plugin', 'deactivate' ) );

Custcc_Plugin::init();
