<?php
/**
 * Plugin settings: defaults, reading and sanitizing.
 *
 * @package Lobbit_Cookie_Consent
 */

defined( 'ABSPATH' ) || exit;

/**
 * All the settings live in one option, plus one option for the policy version.
 */
final class Custcc_Settings {

	const OPTION        = 'custcc_settings';
	const POLICY_OPTION = 'custcc_policy';
	const GROUP         = 'custcc';

	/**
	 * Space above and below the policy pages, in px: desktop, then phones.
	 */
	const PAGE_SPACES = array( 'page_space_top', 'page_space_bot', 'page_space_top_m', 'page_space_bot_m' );

	/**
	 * Texts the site owner can change. An empty value means "use the
	 * translated default", so the banner follows the site language until
	 * somebody writes a custom text.
	 */
	const TEXT_KEYS = array( 'title', 'message', 'btn_accept', 'btn_reject', 'btn_customize', 'btn_save', 'policy_label', 'privacy_label', 'preferences_label' );

	const POSITIONS = array( 'bottom-right', 'bottom-left', 'bottom-center' );
	const IP_MODES  = array( 'truncated', 'hash', 'none' );

	/**
	 * What the plugin leaves behind when it is deleted from the Plugins
	 * screen: everything, only the consent log, or nothing.
	 */
	const ON_DELETE = array( 'keep_all', 'keep_log', 'delete_all' );

	/**
	 * How the visitor reopens the panel. One of the two is always on: the
	 * choice must be as easy to withdraw as it was to give.
	 */
	const RECALLS        = array( 'icon', 'footer' );
	const ICON_POSITIONS = array( 'bottom-left', 'bottom-right' );
	const GOOGLE_MODES   = array( 'basic', 'advanced' );

	/**
	 * Categories the visitor can refuse.
	 */
	const OPTIONAL_CATEGORIES = array( 'statistics', 'marketing' );

	/**
	 * Default values.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		$defaults = array(
			'enabled'          => true,
			'position'         => 'bottom-right',
			'policy_page_id'   => 0,
			'privacy_page_id'  => 0,
			'color_bg'         => '#14181f',
			'color_text'       => '#f5f6f8',
			'color_button'     => '#f5f6f8',
			'color_button_txt' => '#14181f',
			'consent_days'     => 180,
			'retention_months' => 24,
			'ip_mode'          => 'truncated',
			'on_delete'        => 'keep_all',
			'recall'           => 'icon',
			'icon_position'    => 'bottom-left',
			'icon_offset'      => 0,
			'icon_offset_mob'  => 0,
			'icon_auto'        => true,
			'page_space_top'   => 0,
			'page_space_bot'   => 0,
			'page_space_top_m' => 0,
			'page_space_bot_m' => 0,
			'ga4_id'           => '',
			'gtm_id'           => '',
			'pixel_id'         => '',
			'google_mode'      => 'basic',
			'ga4_signals'      => false,
			'ads_personalized' => false,
			'block_embeds'     => true,
		);

		foreach ( self::OPTIONAL_CATEGORIES as $category ) {
			$defaults[ 'scripts_' . $category ] = '';
			$defaults[ 'clear_' . $category ]   = '';
		}

		foreach ( self::TEXT_KEYS as $key ) {
			$defaults[ $key ] = '';
		}

		return $defaults;
	}

	/**
	 * All the settings, merged with the defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );

		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting name.
	 * @return mixed
	 */
	public static function get( string $key ) {
		$all = self::all();

		return $all[ $key ] ?? null;
	}

	/**
	 * What happens to the data when the plugin is deleted. Sites saved
	 * before 1.7 had a "keep the log" box instead: ticked, it still means
	 * the log only; unticked was never a choice, so it becomes "keep all".
	 *
	 * @return string One of ON_DELETE.
	 */
	public static function on_delete(): string {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();

		if ( isset( $saved['on_delete'] ) && in_array( $saved['on_delete'], self::ON_DELETE, true ) ) {
			return $saved['on_delete'];
		}

		return empty( $saved['keep_log'] ) ? 'keep_all' : 'keep_log';
	}

	/**
	 * The ID of a page of the plugin for the current request: on the front
	 * end of a multilingual site the translation in the language shown,
	 * otherwise the page saved in the settings.
	 *
	 * @param string $key "policy_page_id" or "privacy_page_id".
	 * @return int 0 when no page is set.
	 */
	public static function page_id( string $key ): int {
		return self::localized_page( absint( self::get( $key ) ), $key );
	}

	/**
	 * The translation of a page for the current request. WPML and Polylang
	 * both answer the "wpml_object_id" filter; other systems can use the
	 * "custcc_page_id" filter. In the admin, and when there is no
	 * translation, the page itself is returned.
	 *
	 * @param int    $page_id The page saved on the site.
	 * @param string $key     What the page is: "policy_page_id" or "privacy_page_id".
	 * @return int
	 */
	public static function localized_page( int $page_id, string $key ): int {
		if ( ! $page_id || is_admin() ) {
			return $page_id;
		}

		// The translation in the current language, the page itself when there is none.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the filter of WPML and Polylang, answered by both.
		$localized = absint( apply_filters( 'wpml_object_id', $page_id, 'page', true ) );

		if ( ! $localized ) {
			$localized = $page_id;
		}

		/**
		 * Filters the ID of a page of the plugin for the current request,
		 * for multilingual systems that do not answer "wpml_object_id".
		 *
		 * @param int    $localized The page for the current request.
		 * @param string $key       "policy_page_id" or "privacy_page_id".
		 * @param int    $page_id   The page saved in the settings.
		 */
		return absint( apply_filters( 'custcc_page_id', $localized, $key, $page_id ) );
	}

	/**
	 * Address of a published page of the plugin: the translation for the
	 * current request when it is published, otherwise the page saved in
	 * the settings.
	 *
	 * @param string $key "policy_page_id" or "privacy_page_id".
	 * @return string Empty when no published page is set.
	 */
	public static function page_url( string $key ): string {
		$saved = absint( self::get( $key ) );

		foreach ( array_unique( array( self::localized_page( $saved, $key ), $saved ) ) as $page_id ) {
			if ( $page_id && 'publish' === get_post_status( $page_id ) ) {
				return (string) get_permalink( $page_id );
			}
		}

		return '';
	}

	/**
	 * Translated default texts.
	 *
	 * @return array<string, string>
	 */
	public static function default_texts(): array {
		// The message names only the categories the banner offers.
		$in_use   = self::categories_in_use();
		$messages = array(
			'statistics,marketing' => __( 'We use technical cookies to make the site work. With your consent we also use statistics and marketing cookies. You can accept, reject or choose by category.', 'lobbit-cookie-consent' ),
			'statistics'           => __( 'We use technical cookies to make the site work. With your consent we also use statistics cookies. You can accept, reject or choose by category.', 'lobbit-cookie-consent' ),
			'marketing'            => __( 'We use technical cookies to make the site work. With your consent we also use marketing cookies. You can accept, reject or choose by category.', 'lobbit-cookie-consent' ),
			''                     => __( 'We use only technical cookies, needed to make the site work.', 'lobbit-cookie-consent' ),
		);
		$optional = implode( ',', array_intersect( self::OPTIONAL_CATEGORIES, array_keys( $in_use ) ) );

		return array(
			'title'             => __( 'Cookies on this site', 'lobbit-cookie-consent' ),
			'message'           => $messages[ $optional ] ?? $messages['statistics,marketing'],
			'btn_accept'        => __( 'Accept all', 'lobbit-cookie-consent' ),
			'btn_reject'        => __( 'Reject', 'lobbit-cookie-consent' ),
			'btn_customize'     => __( 'Customize', 'lobbit-cookie-consent' ),
			'btn_save'          => __( 'Save choices', 'lobbit-cookie-consent' ),
			'policy_label'      => __( 'Cookie Policy', 'lobbit-cookie-consent' ),
			'privacy_label'     => __( 'Privacy Policy', 'lobbit-cookie-consent' ),
			'preferences_label' => __( 'Cookie preferences', 'lobbit-cookie-consent' ),
		);
	}

	/**
	 * A banner text: the custom one when set, otherwise the translated default.
	 *
	 * @param string $key One of TEXT_KEYS.
	 * @return string
	 */
	public static function text( string $key ): string {
		$custom = (string) self::get( $key );
		$value  = $custom;

		if ( '' === $value ) {
			$defaults = self::default_texts();
			$value    = $defaults[ $key ] ?? '';
		}

		/**
		 * Filters a text of the banner before it is printed, for multilingual
		 * systems that keep their own translation of the custom texts. WPML
		 * and Polylang do not need it: they translate the option itself,
		 * through wpml-config.xml.
		 *
		 * @param string $value  The text: the custom one when set, otherwise the translated default.
		 * @param string $key    One of Custcc_Settings::TEXT_KEYS.
		 * @param string $custom The custom text saved in the settings, empty when the default is used.
		 */
		return (string) apply_filters( 'custcc_text', $value, $key, $custom );
	}

	/**
	 * The consent categories. "necessary" is always on and cannot be refused.
	 *
	 * @return array<string, array{label: string, description: string, required: bool}>
	 */
	public static function categories(): array {
		return array(
			'necessary'  => array(
				'label'       => __( 'Necessary', 'lobbit-cookie-consent' ),
				'description' => __( 'Needed for the site to work and to remember this choice. Always active.', 'lobbit-cookie-consent' ),
				'required'    => true,
			),
			'statistics' => array(
				'label'       => __( 'Statistics', 'lobbit-cookie-consent' ),
				'description' => __( 'Help us understand how the site is used, for example which pages are visited.', 'lobbit-cookie-consent' ),
				'required'    => false,
			),
			'marketing'  => array(
				'label'       => __( 'Marketing', 'lobbit-cookie-consent' ),
				'description' => __( 'Used to show advertising and to measure its results.', 'lobbit-cookie-consent' ),
				'required'    => false,
			),
		);
	}

	/**
	 * Category slugs.
	 *
	 * @return string[]
	 */
	public static function category_slugs(): array {
		return array_keys( self::categories() );
	}

	/**
	 * Why each optional category is on the site: the integrations, scripts
	 * and listed cookies that use it. A category with no reason is not used.
	 *
	 * Google Tag Manager counts for both: the plugin cannot see which tags
	 * the container holds.
	 *
	 * @return array<string, string[]> Category slug => readable reasons.
	 */
	public static function category_reasons(): array {
		$settings = self::all();
		$reasons  = array_fill_keys( self::OPTIONAL_CATEGORIES, array() );

		if ( Custcc_Integrations::is_ga4_id( (string) $settings['ga4_id'] ) ) {
			$reasons['statistics'][] = 'Google Analytics 4';
		}

		if ( Custcc_Integrations::is_gtm_id( (string) $settings['gtm_id'] ) ) {
			$reasons['statistics'][] = 'Google Tag Manager';
			$reasons['marketing'][]  = 'Google Tag Manager';
		}

		if ( Custcc_Integrations::is_pixel_id( (string) $settings['pixel_id'] ) ) {
			$reasons['marketing'][] = 'Meta Pixel';
		}

		foreach ( self::OPTIONAL_CATEGORIES as $category ) {
			if ( '' !== trim( (string) $settings[ 'scripts_' . $category ] ) ) {
				$reasons[ $category ][] = __( 'custom scripts', 'lobbit-cookie-consent' );
			}
		}

		foreach ( Custcc_Cookies::published_rows() as $row ) {
			if ( isset( $reasons[ $row['category'] ] ) && ! in_array( $row['name'], $reasons[ $row['category'] ], true ) ) {
				$reasons[ $row['category'] ][] = $row['name'];
			}
		}

		// Videos and other content kept blocked in the pages: the banner has
		// to offer their category, or the visitor could never see them.
		if ( ! empty( $settings['block_embeds'] ) ) {
			$services = Custcc_Catalog::services();

			foreach ( Custcc_Embeds::seen() as $service => $category ) {
				$label = (string) ( $services[ $service ]['label'] ?? $service );

				if ( isset( $reasons[ $category ] ) && ! in_array( $label, $reasons[ $category ], true ) ) {
					$reasons[ $category ][] = $label;
				}
			}
		}

		/** This filter is documented in includes/class-custcc-integrations.php */
		$handles = apply_filters( 'custcc_blocked_handles', array() );

		foreach ( is_array( $handles ) ? $handles : array() as $handle => $category ) {
			if ( isset( $reasons[ $category ] ) ) {
				$reasons[ $category ][] = (string) $handle;
			}
		}

		return $reasons;
	}

	/**
	 * The categories shown in the banner: "necessary" and the optional ones
	 * the site really uses. Offering a choice about cookies that are not
	 * there would only confuse the visitor.
	 *
	 * @return array<string, array{label: string, description: string, required: bool}>
	 */
	public static function categories_in_use(): array {
		$reasons = self::category_reasons();
		$in_use  = array();

		foreach ( self::categories() as $slug => $category ) {
			if ( $category['required'] || ! empty( $reasons[ $slug ] ) ) {
				$in_use[] = $slug;
			}
		}

		/**
		 * Filters the categories shown in the banner, for example to add one
		 * used only by scripts written in the theme with the
		 * data-custcc-category attribute.
		 *
		 * @param string[] $in_use Category slugs, "necessary" included.
		 */
		$in_use = (array) apply_filters( 'custcc_categories_in_use', $in_use );

		return array_filter(
			self::categories(),
			static function ( array $category, string $slug ) use ( $in_use ): bool {
				return $category['required'] || in_array( $slug, $in_use, true );
			},
			ARRAY_FILTER_USE_BOTH
		);
	}

	/**
	 * The page chosen in the Banner tab when it was written by hand, not
	 * generated by the plugin: then the guided setup of that policy is off.
	 *
	 * @param string $key "policy_page_id" or "privacy_page_id".
	 * @return WP_Post|null
	 */
	public static function hand_made_page( string $key ): ?WP_Post {
		$page_id = (int) self::get( $key );
		$page    = $page_id ? get_post( $page_id ) : null;

		if ( ! $page instanceof WP_Post || 'trash' === $page->post_status ) {
			return null;
		}

		$generated = 'policy_page_id' === $key ? Custcc_Policy::is_generated_page( $page_id ) : Custcc_Privacy_Page::is_generated_page( $page_id );

		return $generated ? null : $page;
	}

	/**
	 * Policy version and the date it was published.
	 *
	 * @return array{version: int, date: string}
	 */
	public static function policy(): array {
		$policy = get_option( self::POLICY_OPTION, array() );

		return array(
			'version' => max( 1, (int) ( $policy['version'] ?? 1 ) ),
			'date'    => (string) ( $policy['date'] ?? gmdate( 'Y-m-d' ) ),
		);
	}

	/**
	 * Policy version as stored in the cookie and in the log.
	 *
	 * @return string
	 */
	public static function policy_version(): string {
		$policy = self::policy();

		return (string) $policy['version'];
	}

	/**
	 * Raises the policy version: every visitor is asked again.
	 *
	 * @return int The new version.
	 */
	public static function bump_policy_version(): int {
		$policy  = self::policy();
		$version = $policy['version'] + 1;
		$stored  = get_option( self::POLICY_OPTION, array() );

		// The option also holds the list of the cookies the version stands for.
		update_option(
			self::POLICY_OPTION,
			array_merge(
				is_array( $stored ) ? $stored : array(),
				array(
					'version' => $version,
					'date'    => gmdate( 'Y-m-d' ),
				)
			)
		);

		Custcc_Cookies::record_version( $version );

		return $version;
	}

	/**
	 * Sanitize callback for register_setting(). Each settings tab sends only
	 * its own fields (the hidden "_tab" field says which), so the other
	 * values are kept as they are.
	 *
	 * WordPress can pass the value through this callback more than once
	 * while saving. The second time it is the array returned here, without
	 * "_tab": it is then checked as a whole, and comes out unchanged.
	 *
	 * @param mixed $input Raw form values.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $input ): array {
		$saved = get_option( self::OPTION, array() );
		$clean = is_array( $saved ) ? $saved : array();
		$input = is_array( $input ) ? $input : array();
		$tab   = sanitize_key( $input['_tab'] ?? '' );
		$whole = '' === $tab;

		// The old "keep the log" box becomes the choice it meant.
		$clean['on_delete'] = self::on_delete();

		if ( $whole ) {
			$input = array_merge( self::defaults(), $clean, $input );
		}

		if ( $whole || 'banner' === $tab ) {
			$defaults = self::defaults();

			$clean['enabled']        = ! empty( $input['enabled'] );
			$clean['position']       = in_array( $input['position'] ?? '', self::POSITIONS, true ) ? $input['position'] : $defaults['position'];
			$clean['policy_page_id'] = absint( $input['policy_page_id'] ?? 0 );

			$clean['privacy_page_id'] = absint( $input['privacy_page_id'] ?? 0 );
			$clean['consent_days']    = min( 395, max( 1, absint( $input['consent_days'] ?? $defaults['consent_days'] ) ) );

			foreach ( array( 'color_bg', 'color_text', 'color_button', 'color_button_txt' ) as $key ) {
				$color         = sanitize_hex_color( $input[ $key ] ?? '' );
				$clean[ $key ] = $color ? $color : $defaults[ $key ];
			}

			foreach ( self::TEXT_KEYS as $key ) {
				$value         = (string) ( $input[ $key ] ?? '' );
				$clean[ $key ] = 'message' === $key ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
			}

			$clean['recall']        = in_array( $input['recall'] ?? '', self::RECALLS, true ) ? $input['recall'] : $defaults['recall'];
			$clean['icon_position'] = in_array( $input['icon_position'] ?? '', self::ICON_POSITIONS, true ) ? $input['icon_position'] : $defaults['icon_position'];
			$clean['icon_offset']   = min( 500, absint( $input['icon_offset'] ?? 0 ) );
			$clean['icon_auto']     = ! empty( $input['icon_auto'] );

			$clean['icon_offset_mob'] = min( 500, absint( $input['icon_offset_mob'] ?? 0 ) );

			if ( ! empty( $input['bump_version'] ) ) {
				self::bump_policy_version();
			}
		}

		if ( $whole || 'integrations' === $tab ) {
			$ids = array(
				'ga4_id'   => array( 'is_ga4_id', __( 'Google Analytics 4: the measurement ID looks like G-XXXXXXXXXX. It was not saved.', 'lobbit-cookie-consent' ) ),
				'gtm_id'   => array( 'is_gtm_id', __( 'Google Tag Manager: the container ID looks like GTM-XXXXXXX. It was not saved.', 'lobbit-cookie-consent' ) ),
				'pixel_id' => array( 'is_pixel_id', __( 'Meta Pixel: the pixel ID is a number. It was not saved.', 'lobbit-cookie-consent' ) ),
			);

			foreach ( $ids as $key => $rule ) {
				$value = strtoupper( trim( sanitize_text_field( (string) ( $input[ $key ] ?? '' ) ) ) );

				if ( '' !== $value && ! call_user_func( array( 'Custcc_Integrations', $rule[0] ), $value ) ) {
					$value = '';

					if ( function_exists( 'add_settings_error' ) ) {
						add_settings_error( self::OPTION, 'custcc_' . $key, $rule[1] );
					}
				}

				$clean[ $key ] = $value;
			}

			$clean['google_mode']      = in_array( $input['google_mode'] ?? '', self::GOOGLE_MODES, true ) ? $input['google_mode'] : 'basic';
			$clean['ga4_signals']      = ! empty( $input['ga4_signals'] );
			$clean['ads_personalized'] = ! empty( $input['ads_personalized'] );
			$clean['block_embeds']     = ! empty( $input['block_embeds'] );

			foreach ( self::OPTIONAL_CATEGORIES as $category ) {
				$clean[ 'clear_' . $category ] = self::sanitize_cookie_names( (string) ( $input[ 'clear_' . $category ] ?? '' ) );

				// Raw HTML and JavaScript: only for users WordPress already
				// trusts with them. For everybody else the saved value stays.
				if ( current_user_can( 'unfiltered_html' ) && isset( $input[ 'scripts_' . $category ] ) ) {
					$clean[ 'scripts_' . $category ] = trim( (string) $input[ 'scripts_' . $category ] );
				}
			}
		}

		if ( $whole || 'pages' === $tab ) {
			foreach ( self::PAGE_SPACES as $key ) {
				$clean[ $key ] = min( 300, absint( $input[ $key ] ?? 0 ) );
			}
		}

		if ( $whole || 'log' === $tab ) {
			$clean['retention_months'] = min( 120, max( 1, absint( $input['retention_months'] ?? 24 ) ) );
			$clean['ip_mode']          = in_array( $input['ip_mode'] ?? '', self::IP_MODES, true ) ? $input['ip_mode'] : 'truncated';
			$clean['on_delete']        = in_array( $input['on_delete'] ?? '', self::ON_DELETE, true ) ? $input['on_delete'] : self::on_delete();
		}

		unset( $clean['_tab'], $clean['bump_version'], $clean['keep_log'] );

		return $clean;
	}

	/**
	 * Color pairs of the banner that must be easy to tell apart (WCAG 2.2,
	 * 1.4.3 and 1.4.11): foreground, background, minimum ratio.
	 *
	 * @return array<string, array{0: string, 1: string, 2: float}>
	 */
	public static function contrast_pairs(): array {
		return array(
			'text'   => array( 'color_text', 'color_bg', 4.5 ),
			'button' => array( 'color_button_txt', 'color_button', 4.5 ),
			'edge'   => array( 'color_button', 'color_bg', 3.0 ),
		);
	}

	/**
	 * Contrast ratio of two colors, from 1 (same color) to 21 (black on white).
	 *
	 * @param string $first  Hex color.
	 * @param string $second Hex color.
	 * @return float
	 */
	public static function contrast( string $first, string $second ): float {
		$lighter = self::luminance( $first );
		$darker  = self::luminance( $second );

		if ( $darker > $lighter ) {
			list( $lighter, $darker ) = array( $darker, $lighter );
		}

		return ( $lighter + 0.05 ) / ( $darker + 0.05 );
	}

	/**
	 * Relative luminance of a hex color, as defined by WCAG.
	 *
	 * @param string $hex Color as #rgb or #rrggbb.
	 * @return float
	 */
	private static function luminance( string $hex ): float {
		$hex = ltrim( $hex, '#' );

		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		if ( 1 !== preg_match( '/^[0-9a-fA-F]{6}$/', $hex ) ) {
			return 0.0;
		}

		$channels = array();

		foreach ( str_split( $hex, 2 ) as $part ) {
			$value      = hexdec( $part ) / 255;
			$channels[] = $value <= 0.04045 ? $value / 12.92 : pow( ( $value + 0.055 ) / 1.055, 2.4 );
		}

		return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
	}

	/**
	 * The pairs of the saved colors below their minimum ratio.
	 *
	 * @return array<string, float> Pair key => ratio.
	 */
	public static function low_contrast(): array {
		$settings = self::all();
		$low      = array();

		foreach ( self::contrast_pairs() as $key => $pair ) {
			$ratio = self::contrast( (string) $settings[ $pair[0] ], (string) $settings[ $pair[1] ] );

			if ( $ratio < $pair[2] ) {
				$low[ $key ] = $ratio;
			}
		}

		return $low;
	}

	/**
	 * Cookie names typed in the settings, one per line. A trailing * matches
	 * every name starting with the text before it.
	 *
	 * @param string $raw Names separated by new lines, spaces or commas.
	 * @return string Valid names, one per line.
	 */
	public static function sanitize_cookie_names( string $raw ): string {
		$names = preg_split( '/[\s,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY );
		$names = array_filter(
			is_array( $names ) ? $names : array(),
			static function ( string $name ): bool {
				return 1 === preg_match( '/^[A-Za-z0-9_.\-]{1,64}\*?$/', $name );
			}
		);

		return implode( "\n", array_values( array_unique( $names ) ) );
	}
}
