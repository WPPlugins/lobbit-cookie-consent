<?php
/**
 * Looks for the cookies of the site in three places: the active plugins and
 * the services connected here, the answers of the server, the browser of
 * the administrator.
 *
 * @package Lobbit_Cookie_Consent
 */

defined( 'ABSPATH' ) || exit;

/**
 * No source sees everything. The server cannot see what JavaScript sets, the
 * browser hides the HttpOnly cookies and the ones of other domains, and the
 * list of the plugins only knows the services of the catalog. Together they
 * cover most sites; the rest is added by hand.
 */
final class Custcc_Scanner {

	const MAX_PAGES = 6;

	/**
	 * Registers the hooks.
	 */
	public static function init(): void {
		// A service connected or removed in the settings shows up at once.
		add_action( 'update_option_' . Custcc_Settings::OPTION, array( __CLASS__, 'sync_setup' ), 20, 0 );
		add_action( 'add_option_' . Custcc_Settings::OPTION, array( __CLASS__, 'sync_setup' ), 20, 0 );
	}

	/**
	 * Services in use according to the plugins and to the settings.
	 *
	 * @return string[] Service keys of the catalog.
	 */
	public static function active_services(): array {
		$services = array( 'custcc', 'wordpress' );
		$active   = (array) get_option( 'active_plugins', array() );

		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}

		foreach ( Custcc_Catalog::services() as $key => $service ) {
			if ( array_intersect( (array) ( $service['plugins'] ?? array() ), $active ) ) {
				$services[] = (string) $key;
			}
		}

		$connected = Custcc_Integrations::config();

		if ( isset( $connected['ga4'] ) ) {
			$services[] = 'ga';
		}

		if ( isset( $connected['gtm'] ) ) {
			$services[] = 'gtm';
		}

		if ( isset( $connected['pixel'] ) ) {
			$services[] = 'meta_pixel';
		}

		// Contact Form 7 with the reCAPTCHA keys set.
		$wpcf7 = get_option( 'wpcf7' );

		if ( is_array( $wpcf7 ) && ! empty( $wpcf7['recaptcha'] ) ) {
			$services[] = 'recaptcha';
		}

		/**
		 * Filters the services whose cookies are listed without being seen.
		 *
		 * @param string[] $services Service keys of the catalog.
		 */
		$services = apply_filters( 'custcc_active_services', array_values( array_unique( $services ) ) );

		return is_array( $services ) ? $services : array();
	}

	/**
	 * Cookies of a list of services.
	 *
	 * @param string[] $services Service keys.
	 * @return array<string, null> Cookie name => null (lifetime from the catalog).
	 */
	private static function cookies_of( array $services ): array {
		$names = array();

		foreach ( $services as $service ) {
			foreach ( Custcc_Catalog::service_cookies( (string) $service ) as $name ) {
				$names[ $name ] = null;
			}
		}

		return $names;
	}

	/**
	 * Pages asked to the server: a sample of the public site.
	 *
	 * @return string[]
	 */
	public static function sample_urls(): array {
		$urls = array( home_url( '/' ) );

		foreach ( array( 'post', 'page' ) as $type ) {
			$ids = get_posts(
				array(
					'post_type'      => $type,
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'has_password'   => false,
				)
			);

			if ( $ids ) {
				$urls[] = (string) get_permalink( $ids[0] );
			}
		}

		if ( function_exists( 'wc_get_page_permalink' ) ) {
			foreach ( array( 'shop', 'cart', 'checkout' ) as $page ) {
				$urls[] = (string) wc_get_page_permalink( $page );
			}
		}

		// The login page sets the test cookie of WordPress.
		$urls[] = wp_login_url();

		/**
		 * Filters the pages asked to the server during the scan.
		 *
		 * @param string[] $urls Addresses on this site.
		 */
		$urls = apply_filters( 'custcc_scan_urls', $urls );
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		$urls = array_filter(
			array_unique( array_filter( (array) $urls, 'is_string' ) ),
			static function ( string $url ) use ( $host ): bool {
				return '' !== $url && wp_parse_url( $url, PHP_URL_HOST ) === $host;
			}
		);

		return array_slice( array_values( $urls ), 0, self::MAX_PAGES );
	}

	/**
	 * Asks the sample pages like a new visitor and reads what comes back:
	 * the Set-Cookie headers and the addresses of the known services inside
	 * the page.
	 *
	 * @return array{cookies: array<string, int|null>, services: string[], pages: int, errors: string[]}
	 */
	public static function scan_server(): array {
		$cookies  = array();
		$services = array();
		$errors   = array();
		$pages    = 0;
		$catalog  = Custcc_Catalog::services();

		foreach ( self::sample_urls() as $url ) {
			$response = wp_remote_get(
				$url,
				array(
					'timeout'     => 8,
					'redirection' => 3,
					'cookies'     => array(),
					'user-agent'  => 'Mozilla/5.0 (compatible; CustomCookieConsent/' . CUSTCC_VERSION . '; cookie scan of this site)',
					// The site is asking itself: a local certificate is fine.
					'sslverify'   => false,
				)
			);

			if ( is_wp_error( $response ) ) {
				$errors[] = $url . ' — ' . $response->get_error_message();
				continue;
			}

			++$pages;

			foreach ( wp_remote_retrieve_cookies( $response ) as $cookie ) {
				$name = (string) $cookie->name;

				if ( '' === $name ) {
					continue;
				}

				$expires          = $cookie->expires;
				$cookies[ $name ] = is_numeric( $expires ) && (int) $expires > 0 ? max( 0, (int) $expires - time() ) : 0;
			}

			$body = (string) wp_remote_retrieve_body( $response );

			foreach ( $catalog as $key => $service ) {
				foreach ( (array) ( $service['signatures'] ?? array() ) as $signature ) {
					if ( false !== stripos( $body, (string) $signature ) ) {
						$services[] = (string) $key;
						break;
					}
				}
			}
		}

		return array(
			'cookies'  => $cookies,
			'services' => array_values( array_unique( $services ) ),
			'pages'    => $pages,
			'errors'   => $errors,
		);
	}

	/**
	 * Cookie names sent by the browser of the administrator.
	 *
	 * @param string $raw Names separated by new lines.
	 * @return array<string, null>
	 */
	public static function browser_names( string $raw ): array {
		$names = array();

		foreach ( preg_split( '/[\r\n]+/', $raw, -1, PREG_SPLIT_NO_EMPTY ) as $name ) {
			$name = trim( rawurldecode( $name ) );

			if ( Custcc_Cookies::is_name( $name ) && ! str_ends_with( $name, '*' ) ) {
				$names[ $name ] = null;
			}

			if ( count( $names ) >= 200 ) {
				break;
			}
		}

		return $names;
	}

	/**
	 * The whole scan.
	 *
	 * @param string|null $browser Cookie names seen by the browser, one per line; null when the browser sent nothing.
	 * @return array<string, mixed> Facts about the scan, as stored.
	 */
	public static function run( ?string $browser = null ): array {
		$server  = self::scan_server();
		$sources = array( 'plugin', 'server' );
		$found   = array(
			'plugin' => self::cookies_of( self::active_services() ),
			// Third-party cookies never reach this server: for the services
			// found inside the pages the catalog says which ones they set.
			'server' => $server['cookies'] + self::cookies_of( $server['services'] ),
		);

		if ( null !== $browser ) {
			$sources[]        = 'browser';
			$found['browser'] = self::browser_names( $browser );
		}

		$scan = array(
			'time'     => time(),
			'pages'    => $server['pages'],
			'errors'   => $server['errors'],
			'services' => $server['services'],
			'counts'   => array_map( 'count', $found ),
		);

		Custcc_Cookies::apply_scan( $found, $sources, $scan );

		return $scan;
	}

	/**
	 * Refreshes only what comes from the plugins and from the settings.
	 */
	public static function sync_setup(): void {
		Custcc_Cookies::apply_scan( array( 'plugin' => self::cookies_of( self::active_services() ) ), array( 'plugin' ) );
	}
}
