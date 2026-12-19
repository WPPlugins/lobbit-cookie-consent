<?php
/**
 * Page cache: clears the cache of the common cache plugins when an option
 * of the plugin is saved.
 *
 * @package Lobbit_Cookie_Consent
 */

defined( 'ABSPATH' ) || exit;

/**
 * The banner prints its configuration into the page: texts, colours, policy
 * version, integrations. A full-page cache keeps serving the old copy, so
 * after a save the visitors would still see the old texts and their choices
 * would still be compared with the old policy version.
 *
 * One save can write several options (the settings, then the list of the
 * cookies and the policy), so the cache is cleared once, after the last of
 * them: before the redirect back to the admin page, or at the end of the
 * request when there is no redirect.
 */
final class Custcc_Page_Cache {

	/**
	 * Options of the plugin. Each one changes what the pages print: the
	 * banner, the policies, or the markup and the assets after an update.
	 */
	const OPTIONS = array(
		Custcc_Settings::OPTION,
		Custcc_Settings::POLICY_OPTION,
		Custcc_Controller::OPTION,
		Custcc_Cookies::OPTION,
		Custcc_Cookies::HISTORY_OPTION,
		Custcc_Privacy::OPTION,
		'custcc_version',
		'custcc_db_version',
		Custcc_Embeds::OPTION,
	);

	/**
	 * Transient, one per user, with the names of the cache plugins cleared:
	 * the admin page reads it once for its notice.
	 */
	const NOTICE_TRANSIENT = 'custcc_cache_cleared_';

	/**
	 * True once a purge was asked for in this request.
	 *
	 * @var bool
	 */
	private static $scheduled = false;

	/**
	 * True once the purge ran in this request.
	 *
	 * @var bool
	 */
	private static $done = false;

	/**
	 * Registers the hooks.
	 */
	public static function init(): void {
		foreach ( self::OPTIONS as $option ) {
			add_action( 'add_option_' . $option, array( __CLASS__, 'schedule' ), 10, 0 );
			add_action( 'update_option_' . $option, array( __CLASS__, 'schedule' ), 10, 0 );
		}
	}

	/**
	 * Asks for a purge once the options of the request are written. The
	 * redirect comes first when there is one: the response then already
	 * carries the purge for the caches that work with headers, and the
	 * notice is ready for the page the browser goes back to.
	 */
	public static function schedule(): void {
		if ( self::$scheduled ) {
			return;
		}

		self::$scheduled = true;

		add_filter( 'wp_redirect', array( __CLASS__, 'purge_on_redirect' ), 10, 1 );
		// Before WordPress flushes the output buffers (priority 1).
		add_action( 'shutdown', array( __CLASS__, 'purge' ), 0 );
	}

	/**
	 * Runs the purge just before a redirect and leaves the address alone.
	 *
	 * @param string $location Address of the redirect.
	 * @return string
	 */
	public static function purge_on_redirect( $location ) {
		self::purge();

		return $location;
	}

	/**
	 * The purge of each cache plugin found on the site.
	 *
	 * @return array<string, callable> Cache plugin name => purge.
	 */
	public static function purgers(): array {
		$purgers = array();

		// LiteSpeed Cache registers this action only while it is active. On a
		// LiteSpeed server the purge goes out as a header of the response, or
		// waits in a queue for the next request when the headers already left.
		if ( has_action( 'litespeed_purge_all' ) ) {
			$purgers['LiteSpeed Cache'] = static function (): void {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the documented purge action of LiteSpeed Cache.
				do_action( 'litespeed_purge_all' );
			};
		}

		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			$purgers['WP Super Cache'] = static function (): void {
				// On a network only the cache of this site.
				wp_cache_clear_cache( is_multisite() ? get_current_blog_id() : 0 );
			};
		}

		if ( has_action( 'cache_enabler_clear_complete_cache' ) ) {
			$purgers['Cache Enabler'] = static function (): void {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the purge action of Cache Enabler.
				do_action( 'cache_enabler_clear_complete_cache' );
			};
		}

		if ( function_exists( 'w3tc_flush_all' ) ) {
			$purgers['W3 Total Cache'] = static function (): void {
				w3tc_flush_all();
			};
		}

		if ( function_exists( 'rocket_clean_domain' ) ) {
			$purgers['WP Rocket'] = static function (): void {
				rocket_clean_domain();
			};
		}

		if ( function_exists( 'wpfc_clear_all_cache' ) ) {
			$purgers['WP Fastest Cache'] = static function (): void {
				wpfc_clear_all_cache();
			};
		}

		// Breeze registers its action in the admin; Hummingbird only while its
		// page cache is on.
		if ( has_action( 'breeze_clear_all_cache' ) ) {
			$purgers['Breeze'] = static function (): void {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the purge action of Breeze.
				do_action( 'breeze_clear_all_cache' );
			};
		}

		if ( has_action( 'wphb_clear_page_cache' ) ) {
			$purgers['Hummingbird'] = static function (): void {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the purge action of Hummingbird.
				do_action( 'wphb_clear_page_cache' );
			};
		}

		// Many sites use WP-Optimize only for the database: its page cache
		// counts only when it is turned on.
		$wpo_cache = function_exists( 'WP_Optimize' ) && method_exists( WP_Optimize(), 'get_page_cache' ) ? WP_Optimize()->get_page_cache() : null;

		if ( is_object( $wpo_cache ) && method_exists( $wpo_cache, 'is_enabled' ) && method_exists( $wpo_cache, 'purge' ) && $wpo_cache->is_enabled() ) {
			$purgers['WP-Optimize'] = static function () use ( $wpo_cache ): void {
				$wpo_cache->purge();
			};
		}

		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			$purgers['SiteGround Speed Optimizer'] = static function (): void {
				// Without an address the whole site.
				sg_cachepress_purge_cache();
			};
		}

		if ( has_action( 'rt_nginx_helper_purge_all' ) ) {
			$purgers['Nginx Helper'] = static function (): void {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the purge action of Nginx Helper.
				do_action( 'rt_nginx_helper_purge_all' );
			};
		}

		// Caches of the hosting, through the must-use plugins of the host.
		$kinsta_cache = $GLOBALS['kinsta_cache'] ?? null;

		if ( is_object( $kinsta_cache ) && ! empty( $kinsta_cache->kinsta_cache_purge ) && method_exists( $kinsta_cache->kinsta_cache_purge, 'purge_complete_caches' ) ) {
			$purgers['Kinsta'] = static function () use ( $kinsta_cache ): void {
				$kinsta_cache->kinsta_cache_purge->purge_complete_caches();
			};
		}

		if ( class_exists( 'WpeCommon' ) && method_exists( 'WpeCommon', 'purge_varnish_cache' ) ) {
			$purgers['WP Engine'] = static function (): void {
				// The page cache; the object cache already holds the new options.
				WpeCommon::purge_varnish_cache();
			};
		}

		return $purgers;
	}

	/**
	 * Clears the page cache of the cache plugins found on the site, at most
	 * once per request.
	 *
	 * @return string[] Names of the cache plugins cleared.
	 */
	public static function purge(): array {
		if ( self::$done ) {
			return array();
		}

		self::$done = true;

		/**
		 * Filters whether the plugin clears the page cache when one of its
		 * options is saved. Return false to clear it in another way.
		 *
		 * @param bool $purge True to clear the cache of the cache plugins found.
		 */
		if ( ! apply_filters( 'custcc_purge_page_cache', true ) ) {
			return array();
		}

		$cleared = array();

		foreach ( self::purgers() as $name => $purger ) {
			$purger();
			$cleared[] = $name;
		}

		/**
		 * Fires when the plugin clears the page cache, once per request,
		 * after one of its options was saved. Hook here the purge of a cache
		 * the plugin does not know, such as the cache of the hosting or of a
		 * CDN. It does not fire when custcc_purge_page_cache returns false.
		 *
		 * @param string[] $cleared Names of the cache plugins already cleared by the plugin.
		 */
		do_action( 'custcc_page_cache_purge', $cleared );

		$user_id = get_current_user_id();

		if ( array() !== $cleared && $user_id && is_admin() ) {
			set_transient( self::NOTICE_TRANSIENT . $user_id, $cleared, MINUTE_IN_SECONDS );
		}

		return $cleared;
	}

	/**
	 * The cache plugins cleared by the last save of the current user, once:
	 * the transient is deleted when read.
	 *
	 * @return string[] Names of the cache plugins; empty when nothing was cleared.
	 */
	public static function take_cleared(): array {
		$key     = self::NOTICE_TRANSIENT . get_current_user_id();
		$cleared = get_transient( $key );

		if ( false === $cleared ) {
			return array();
		}

		delete_transient( $key );

		return is_array( $cleared ) ? array_values( array_filter( $cleared, 'is_string' ) ) : array();
	}
}
