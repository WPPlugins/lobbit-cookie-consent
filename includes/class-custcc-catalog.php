<?php
/**
 * Catalog of the most common cookies: who sets them, why and for how long.
 *
 * @package Lobbit_Cookie_Consent
 */

defined( 'ABSPATH' ) || exit;

/**
 * Read-only data. The scanner matches what it finds against this catalog and
 * the Cookie Policy takes its texts from here.
 *
 * "Cookie" also covers the similar tools kept in the browser storage: the
 * rules on consent are the same.
 */
final class Custcc_Catalog {

	/**
	 * The provider key of the site itself.
	 */
	const SITE = 'site';

	/**
	 * Safeguards for the transfers outside the European Economic Area.
	 *
	 * "dpf" is used only for the providers whose own pages state the
	 * certification under the EU-U.S. Data Privacy Framework.
	 */
	const TRANSFERS = array( 'none', 'dpf', 'other' );

	const PARTIES = array( 'first', 'third' );

	/**
	 * Providers.
	 *
	 * @return array<string, array{name: string, country: string, url: string, transfer: string}>
	 */
	public static function providers(): array {
		$providers = array(
			self::SITE   => array(
				'name'     => '',
				'country'  => '',
				'url'      => '',
				'transfer' => 'none',
			),
			'google'     => array(
				'name'     => 'Google Ireland Limited',
				'country'  => __( 'Ireland', 'lobbit-cookie-consent' ),
				'url'      => 'https://policies.google.com/privacy',
				'transfer' => 'dpf',
			),
			'meta'       => array(
				'name'     => 'Meta Platforms Ireland Limited',
				'country'  => __( 'Ireland', 'lobbit-cookie-consent' ),
				'url'      => 'https://www.facebook.com/privacy/policy/',
				'transfer' => 'other',
			),
			'microsoft'  => array(
				'name'     => 'Microsoft Ireland Operations Limited',
				'country'  => __( 'Ireland', 'lobbit-cookie-consent' ),
				'url'      => 'https://www.microsoft.com/privacy/privacystatement',
				'transfer' => 'dpf',
			),
			'cloudflare' => array(
				'name'     => 'Cloudflare, Inc.',
				'country'  => __( 'United States', 'lobbit-cookie-consent' ),
				// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- link to the privacy policy of the provider, nothing is loaded from it.
				'url'      => 'https://www.cloudflare.com/privacypolicy/',
				'transfer' => 'dpf',
			),
			'vimeo'      => array(
				'name'     => 'Vimeo.com, Inc.',
				'country'  => __( 'United States', 'lobbit-cookie-consent' ),
				'url'      => 'https://vimeo.com/privacy',
				'transfer' => 'other',
			),
			'hotjar'     => array(
				'name'     => 'Hotjar Ltd (Contentsquare)',
				'country'  => __( 'Malta', 'lobbit-cookie-consent' ),
				'url'      => 'https://www.hotjar.com/legal/policies/privacy/',
				'transfer' => 'other',
			),
			'linkedin'   => array(
				'name'     => 'LinkedIn Ireland Unlimited Company',
				'country'  => __( 'Ireland', 'lobbit-cookie-consent' ),
				'url'      => 'https://www.linkedin.com/legal/privacy-policy',
				'transfer' => 'other',
			),
			'tiktok'     => array(
				'name'     => 'TikTok Technology Limited',
				'country'  => __( 'Ireland', 'lobbit-cookie-consent' ),
				'url'      => 'https://www.tiktok.com/legal/privacy-policy-eea',
				'transfer' => 'other',
			),
		);

		/**
		 * Filters the catalog of the providers.
		 *
		 * @param array<string, array<string, string>> $providers Key => name, country, url, transfer.
		 */
		$providers = apply_filters( 'custcc_catalog_providers', $providers );

		return is_array( $providers ) ? $providers : array();
	}

	/**
	 * Cookies, grouped by the service that sets them.
	 *
	 * Each cookie is: name (a trailing * matches every name with that
	 * beginning), category, party, purpose, duration.
	 *
	 * @return array<string, array{label: string, provider: string, cookies: array<int, string[]>}>
	 */
	public static function services(): array {
		$session = __( 'Session', 'lobbit-cookie-consent' );
		$storage = __( 'Until deleted (browser storage)', 'lobbit-cookie-consent' );
		/* translators: %d: number of days */
		$days = __( '%d days', 'lobbit-cookie-consent' );
		/* translators: %d: number of months */
		$months = __( '%d months', 'lobbit-cookie-consent' );
		$year   = __( '1 year', 'lobbit-cookie-consent' );
		$years  = __( '2 years', 'lobbit-cookie-consent' );
		$day    = __( '1 day', 'lobbit-cookie-consent' );

		// Analytics loaded by this plugin keeps its cookies for 13 months.
		$ga_time = '' !== (string) Custcc_Settings::get( 'ga4_id' ) && '' === (string) Custcc_Settings::get( 'gtm_id' ) ? sprintf( $months, 13 ) : $years;

		$ads_purpose   = __( 'Measures the results of the advertising campaigns and links the visits to the ads that were clicked.', 'lobbit-cookie-consent' );
		$video_purpose = __( 'Set by the embedded video player: remembers the player settings and measures how the videos are watched; it can be used to personalize advertising.', 'lobbit-cookie-consent' );

		$services = array(
			'custcc'      => array(
				'label'    => 'Lobbit Cookie Consent',
				'provider' => self::SITE,
				'cookies'  => array(
					array( 'custcc_choice', 'necessary', 'first', __( 'Remembers the choice made in the cookie banner.', 'lobbit-cookie-consent' ), sprintf( $days, (int) Custcc_Settings::get( 'consent_days' ) ) ),
				),
			),
			'wordpress'   => array(
				'label'    => 'WordPress',
				'provider' => self::SITE,
				'cookies'  => array(
					array( 'wordpress_logged_in_*', 'necessary', 'first', __( 'Keeps registered users logged in.', 'lobbit-cookie-consent' ), __( 'Session, or 14 days with "Remember me"', 'lobbit-cookie-consent' ) ),
					array( 'wordpress_sec_*', 'necessary', 'first', __( 'Protects the reserved area of logged-in users.', 'lobbit-cookie-consent' ), __( 'Session, or 14 days with "Remember me"', 'lobbit-cookie-consent' ) ),
					// The same cookie on a site without HTTPS has no "sec" in its name.
					array( 'wordpress_*', 'necessary', 'first', __( 'Protects the reserved area of logged-in users.', 'lobbit-cookie-consent' ), __( 'Session, or 14 days with "Remember me"', 'lobbit-cookie-consent' ) ),
					array( 'wordpress_test_cookie', 'necessary', 'first', __( 'Checks on the login page that the browser accepts cookies.', 'lobbit-cookie-consent' ), $session ),
					array( 'wp-settings-*', 'necessary', 'first', __( 'Remembers the interface preferences of logged-in users.', 'lobbit-cookie-consent' ), $year ),
					array( 'wp-postpass_*', 'necessary', 'first', __( 'Remembers the password typed to read a protected page.', 'lobbit-cookie-consent' ), sprintf( $days, 10 ) ),
					array( 'comment_author_*', 'necessary', 'first', __( 'Remembers name, email and website of who leaves a comment, only when they ask for it.', 'lobbit-cookie-consent' ), __( 'About 1 year', 'lobbit-cookie-consent' ) ),
					array( 'wp_lang', 'necessary', 'first', __( 'Remembers the language chosen on the login page.', 'lobbit-cookie-consent' ), $session ),
				),
			),
			'woocommerce' => array(
				'label'    => 'WooCommerce',
				'provider' => self::SITE,
				'plugins'  => array( 'woocommerce/woocommerce.php' ),
				'cookies'  => array(
					array( 'woocommerce_cart_hash', 'necessary', 'first', __( 'Lets the shop know when the cart changes.', 'lobbit-cookie-consent' ), $session ),
					array( 'woocommerce_items_in_cart', 'necessary', 'first', __( 'Lets the shop know when the cart changes.', 'lobbit-cookie-consent' ), $session ),
					array( 'wp_woocommerce_session_*', 'necessary', 'first', __( 'Links the visitor to the cart kept on the server.', 'lobbit-cookie-consent' ), sprintf( $days, 2 ) ),
					array( 'woocommerce_recently_viewed', 'necessary', 'first', __( 'Remembers the products seen, to show them in the "recently viewed" list.', 'lobbit-cookie-consent' ), $session ),
					array( 'store_notice*', 'necessary', 'first', __( 'Remembers that the shop notice was closed.', 'lobbit-cookie-consent' ), $session ),
					array( 'sbjs_*', 'statistics', 'first', __( 'Records where the visitor came from, to attribute the orders to their source.', 'lobbit-cookie-consent' ), __( 'From 30 minutes to 6 months', 'lobbit-cookie-consent' ) ),
				),
			),
			'elementor'   => array(
				'label'    => 'Elementor',
				'provider' => self::SITE,
				'plugins'  => array( 'elementor/elementor.php' ),
				'cookies'  => array(
					array( 'elementor', 'necessary', 'first', __( 'Remembers what the visitor did with the page elements, for example a closed pop-up.', 'lobbit-cookie-consent' ), $storage ),
				),
			),
			'wpml'        => array(
				'label'    => 'WPML',
				'provider' => self::SITE,
				'plugins'  => array( 'sitepress-multilingual-cms/sitepress.php' ),
				'cookies'  => array(
					array( 'wp-wpml_current_language', 'necessary', 'first', __( 'Remembers the language of the site chosen by the visitor.', 'lobbit-cookie-consent' ), $day ),
				),
			),
			'polylang'    => array(
				'label'    => 'Polylang',
				'provider' => self::SITE,
				'plugins'  => array( 'polylang/polylang.php', 'polylang-pro/polylang.php' ),
				'cookies'  => array(
					array( 'pll_language', 'necessary', 'first', __( 'Remembers the language of the site chosen by the visitor.', 'lobbit-cookie-consent' ), $year ),
				),
			),
			'wordfence'   => array(
				'label'    => 'Wordfence',
				'provider' => self::SITE,
				'plugins'  => array( 'wordfence/wordfence.php' ),
				'cookies'  => array(
					array( 'wfwaf-authcookie-*', 'necessary', 'first', __( 'Lets the firewall recognize logged-in users.', 'lobbit-cookie-consent' ), sprintf( $days, 1 ) ),
					array( 'wf_loginalerted_*', 'necessary', 'first', __( 'Remembers the devices an administrator already logged in from.', 'lobbit-cookie-consent' ), $year ),
				),
			),
			'ga'          => array(
				'label'      => 'Google Analytics',
				'provider'   => 'google',
				'plugins'    => array( 'google-site-kit/google-site-kit.php', 'google-analytics-for-wordpress/googleanalytics.php', 'ga-google-analytics/ga-google-analytics.php' ),
				'signatures' => array( 'google-analytics.com/', 'googletagmanager.com/gtag/js' ),
				'cookies'    => array(
					array( '_ga', 'statistics', 'first', __( 'Tells one visitor from another, to count the visits and see how the site is used.', 'lobbit-cookie-consent' ), $ga_time ),
					array( '_ga_*', 'statistics', 'first', __( 'Keeps the state of the visit for Google Analytics 4.', 'lobbit-cookie-consent' ), $ga_time ),
					array( '_gid', 'statistics', 'first', __( 'Tells one visitor from another, to count the visits and see how the site is used.', 'lobbit-cookie-consent' ), $day ),
					array( '_gat*', 'statistics', 'first', __( 'Limits the number of requests sent to Google Analytics.', 'lobbit-cookie-consent' ), __( '1 minute', 'lobbit-cookie-consent' ) ),
				),
			),
			'gtm'         => array(
				'label'      => 'Google Tag Manager',
				'provider'   => 'google',
				'plugins'    => array( 'duracelltomi-google-tag-manager/duracelltomi-google-tag-manager-for-wordpress.php' ),
				'signatures' => array( 'googletagmanager.com/gtm.js' ),
				// The container sets no cookie of its own: its tags do.
				'cookies'    => array(),
			),
			'google_ads'  => array(
				'label'      => 'Google Ads',
				'provider'   => 'google',
				'signatures' => array( 'googleadservices.com/', 'googlesyndication.com/' ),
				'cookies'    => array(
					array( '_gcl_*', 'marketing', 'first', $ads_purpose, sprintf( $months, 3 ) ),
					array( 'IDE', 'marketing', 'third', __( 'Used by Google to show and measure advertising across sites.', 'lobbit-cookie-consent' ), sprintf( $months, 13 ) ),
					array( 'test_cookie', 'marketing', 'third', __( 'Checks that the browser accepts cookies, for Google advertising.', 'lobbit-cookie-consent' ), __( '15 minutes', 'lobbit-cookie-consent' ) ),
				),
			),
			'meta_pixel'  => array(
				'label'      => 'Meta Pixel',
				'provider'   => 'meta',
				'plugins'    => array( 'facebook-for-woocommerce/facebook-for-woocommerce.php', 'official-facebook-pixel/facebook-for-wordpress.php', 'pixelyoursite/facebook-pixel-master.php' ),
				'signatures' => array( 'connect.facebook.net/' ),
				'cookies'    => array(
					array( '_fbp', 'marketing', 'first', __( 'Tells one visitor from another for Meta, to show advertising on Facebook and Instagram and measure its results.', 'lobbit-cookie-consent' ), sprintf( $months, 3 ) ),
					array( '_fbc', 'marketing', 'first', __( 'Keeps the identifier of the Meta ad that brought the visitor to the site.', 'lobbit-cookie-consent' ), sprintf( $months, 3 ) ),
				),
			),
			'youtube'     => array(
				'label'      => 'YouTube',
				'provider'   => 'google',
				'signatures' => array( 'youtube.com/embed', 'youtube-nocookie.com/embed', 'youtu.be/' ),
				'cookies'    => array(
					array( 'VISITOR_INFO1_LIVE', 'marketing', 'third', $video_purpose, sprintf( $months, 6 ) ),
					array( 'YSC', 'marketing', 'third', $video_purpose, $session ),
					array( 'VISITOR_PRIVACY_METADATA', 'marketing', 'third', __( 'Keeps the consent state of the visitor for YouTube.', 'lobbit-cookie-consent' ), sprintf( $months, 6 ) ),
				),
			),
			'vimeo'       => array(
				'label'      => 'Vimeo',
				'provider'   => 'vimeo',
				'signatures' => array( 'player.vimeo.com/' ),
				'cookies'    => array(
					array( 'vuid', 'statistics', 'third', __( 'Set by the embedded video player: measures how the videos are watched.', 'lobbit-cookie-consent' ), $years ),
				),
			),
			'recaptcha'   => array(
				'label'      => 'Google reCAPTCHA',
				'provider'   => 'google',
				// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- text searched in the scanned pages to recognise the service, nothing is loaded from it.
				'signatures' => array( 'google.com/recaptcha', 'recaptcha.net/recaptcha', 'gstatic.com/recaptcha' ),
				'cookies'    => array(
					array( '_GRECAPTCHA', 'necessary', 'third', __( 'Protects the forms from automated abuse by telling people from programs.', 'lobbit-cookie-consent' ), sprintf( $months, 6 ) ),
				),
			),
			'turnstile'   => array(
				'label'      => 'Cloudflare Turnstile',
				'provider'   => 'cloudflare',
				'plugins'    => array( 'simple-cloudflare-turnstile/simple-cloudflare-turnstile.php' ),
				// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- text searched in the scanned pages to recognise the service, nothing is loaded from it.
				'signatures' => array( 'challenges.cloudflare.com/turnstile' ),
				'cookies'    => array(
					array( 'cf_clearance', 'necessary', 'third', __( 'Protects the forms from automated abuse by telling people from programs.', 'lobbit-cookie-consent' ), __( 'Up to 1 year', 'lobbit-cookie-consent' ) ),
				),
			),
			'cloudflare'  => array(
				'label'    => 'Cloudflare',
				'provider' => 'cloudflare',
				'cookies'  => array(
					array( '__cf_bm', 'necessary', 'first', __( 'Tells people from automated programs, to protect the site.', 'lobbit-cookie-consent' ), __( '30 minutes', 'lobbit-cookie-consent' ) ),
					array( '_cfuvid', 'necessary', 'first', __( 'Tells apart visitors who share the same IP address, to apply the security rules.', 'lobbit-cookie-consent' ), $session ),
				),
			),
			'hotjar'      => array(
				'label'      => 'Hotjar',
				'provider'   => 'hotjar',
				'plugins'    => array( 'hotjar/hotjar.php' ),
				'signatures' => array( 'static.hotjar.com/' ),
				'cookies'    => array(
					array( '_hjSessionUser_*', 'statistics', 'first', __( 'Tells one visitor from another, to record how the pages are used (clicks, scrolling, heatmaps).', 'lobbit-cookie-consent' ), $year ),
					array( '_hjSession_*', 'statistics', 'first', __( 'Keeps the data of the current visit for the recordings and the heatmaps.', 'lobbit-cookie-consent' ), __( '30 minutes', 'lobbit-cookie-consent' ) ),
					array( '_hj*', 'statistics', 'first', __( 'Supports the recordings and the heatmaps of Hotjar.', 'lobbit-cookie-consent' ), __( 'Session or up to 1 year', 'lobbit-cookie-consent' ) ),
				),
			),
			'clarity'     => array(
				'label'      => 'Microsoft Clarity',
				'provider'   => 'microsoft',
				'plugins'    => array( 'microsoft-clarity/clarity.php' ),
				'signatures' => array( 'clarity.ms/' ),
				'cookies'    => array(
					array( '_clck', 'statistics', 'first', __( 'Tells one visitor from another, to record how the pages are used (clicks, scrolling, heatmaps).', 'lobbit-cookie-consent' ), $year ),
					array( '_clsk', 'statistics', 'first', __( 'Joins the pages seen in the same visit into one recording.', 'lobbit-cookie-consent' ), $day ),
					array( 'CLID', 'statistics', 'third', __( 'Recognizes the visitor across the sites that use Clarity.', 'lobbit-cookie-consent' ), $year ),
					array( 'MUID', 'marketing', 'third', __( 'Recognizes the browser across Microsoft services, also for advertising.', 'lobbit-cookie-consent' ), $year ),
				),
			),
			'linkedin'    => array(
				'label'      => 'LinkedIn Insight Tag',
				'provider'   => 'linkedin',
				'signatures' => array( 'snap.licdn.com/' ),
				'cookies'    => array(
					array( 'li_fat_id', 'marketing', 'first', $ads_purpose, sprintf( $days, 30 ) ),
					array( '_li_*', 'marketing', 'first', $ads_purpose, sprintf( $days, 30 ) ),
					array( 'bcookie', 'marketing', 'third', __( 'Recognizes the browser for LinkedIn, also for advertising.', 'lobbit-cookie-consent' ), $year ),
				),
			),
			'tiktok'      => array(
				'label'      => 'TikTok Pixel',
				'provider'   => 'tiktok',
				'signatures' => array( 'analytics.tiktok.com/' ),
				'cookies'    => array(
					array( '_ttp', 'marketing', 'first', $ads_purpose, sprintf( $months, 13 ) ),
					array( '_tt_enable_cookie', 'marketing', 'first', $ads_purpose, sprintf( $months, 13 ) ),
				),
			),
		);

		/**
		 * Filters the catalog of the services and their cookies.
		 *
		 * @param array<string, array<string, mixed>> $services Key => label, provider, plugins, signatures, cookies.
		 */
		$services = apply_filters( 'custcc_catalog', $services );

		return is_array( $services ) ? $services : array();
	}

	/**
	 * Every cookie of the catalog, by name.
	 *
	 * @return array<string, array{name: string, service: string, provider: string, category: string, party: string, purpose: string, duration: string}>
	 */
	public static function cookies(): array {
		$cookies = array();

		foreach ( self::services() as $key => $service ) {
			foreach ( (array) ( $service['cookies'] ?? array() ) as $cookie ) {
				$cookies[ (string) $cookie[0] ] = array(
					'name'     => (string) $cookie[0],
					'service'  => (string) $key,
					'provider' => (string) ( $service['provider'] ?? self::SITE ),
					'category' => (string) $cookie[1],
					'party'    => (string) $cookie[2],
					'purpose'  => (string) $cookie[3],
					'duration' => (string) $cookie[4],
				);
			}
		}

		return $cookies;
	}

	/**
	 * True when a cookie name fits a catalog name. A trailing * in the
	 * pattern matches every name with that beginning.
	 *
	 * @param string $pattern Catalog name.
	 * @param string $name    Cookie name.
	 * @return bool
	 */
	public static function fits( string $pattern, string $name ): bool {
		if ( str_ends_with( $pattern, '*' ) ) {
			return str_starts_with( $name, substr( $pattern, 0, -1 ) );
		}

		return $pattern === $name;
	}

	/**
	 * The name, among the given ones, that fits a cookie best: the exact
	 * one, otherwise the longest beginning.
	 *
	 * @param string   $name     Cookie name as seen in the browser.
	 * @param string[] $patterns Names to try.
	 * @return string Empty when nothing fits.
	 */
	public static function best_match( string $name, array $patterns ): string {
		$best = '';

		foreach ( $patterns as $pattern ) {
			$pattern = (string) $pattern;

			if ( $pattern === $name ) {
				return $pattern;
			}

			if ( self::fits( $pattern, $name ) && strlen( $pattern ) > strlen( $best ) ) {
				$best = $pattern;
			}
		}

		return $best;
	}

	/**
	 * Cookie names of one service.
	 *
	 * @param string $service Service key.
	 * @return string[]
	 */
	public static function service_cookies( string $service ): array {
		$services = self::services();

		return array_map(
			static function ( array $cookie ): string {
				return (string) $cookie[0];
			},
			(array) ( $services[ $service ]['cookies'] ?? array() )
		);
	}
}
