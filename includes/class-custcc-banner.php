<?php
/**
 * Front end: banner markup, assets and the "Cookie preferences" link.
 *
 * @package Lobbit_Cookie_Consent
 */

defined( 'ABSPATH' ) || exit;

/**
 * Prints the banner.
 *
 * The markup is the same for every visitor and is printed hidden: the script
 * reads the choice from the cookie and decides whether to show it. This keeps
 * the page safe to store in a full-page cache.
 *
 * Element IDs and classes use the neutral "custcc" prefix on purpose: recent
 * Chrome versions hide elements whose names look like a cookie banner.
 */
final class Custcc_Banner {

	const COOKIE_NAME = 'custcc_choice';
	const ANCHOR      = '#custcc-preferences';

	/**
	 * Cookies removed from the browser when a category is withdrawn. A
	 * trailing * matches every name starting with the text before it.
	 */
	const CLEAR_ON_WITHDRAW = array(
		'statistics' => array( '_ga', '_ga_*', '_gid', '_gat', '_gat_*' ),
		'marketing'  => array( '_fbp', '_fbc', '_gcl_*' ),
	);

	/**
	 * The plugin mark, a cookie with a bite, in one color: the menu entry
	 * and the floating icon draw the same path.
	 */
	const ICON_PATH = 'M10 1.5a8.5 8.5 0 1 0 8.44 7.5 3.2 3.2 0 0 1-3.9-2.56A3.2 3.2 0 0 1 11.1 2.5c0-.32.04-.63.12-.92A8.6 8.6 0 0 0 10 1.5ZM7 6.2a1.2 1.2 0 1 1 0 2.4 1.2 1.2 0 0 1 0-2.4Zm4.6 3.6a1.1 1.1 0 1 1 0 2.2 1.1 1.1 0 0 1 0-2.2Zm-5 2.4a1.3 1.3 0 1 1 0 2.6 1.3 1.3 0 0 1 0-2.6Zm6.6 1.7a1 1 0 1 1 0 2 1 1 0 0 1 0-2Z';

	/**
	 * Registers the hooks.
	 */
	public static function init(): void {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render' ), 20 );
		add_shortcode( 'custcc_preferences', array( __CLASS__, 'preferences_shortcode' ) );
	}

	/**
	 * True when the banner has to be on this page.
	 *
	 * @return bool
	 */
	public static function is_active(): bool {
		if ( is_admin() || ! Custcc_Settings::get( 'enabled' ) ) {
			return false;
		}

		// Not inside the Elementor editor preview or the Customizer preview.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of a URL flag.
		if ( isset( $_GET['elementor-preview'] ) || is_customize_preview() ) {
			return false;
		}

		/**
		 * Filters whether the banner is printed on the current page.
		 *
		 * @param bool $active True to print the banner.
		 */
		return (bool) apply_filters( 'custcc_banner_active', true );
	}

	/**
	 * Version of an asset file: the plugin version plus the time the file
	 * was written. The address changes whenever the file does, so browsers
	 * and page caches never keep an old style after an update.
	 *
	 * @param string $file Path inside the plugin folder.
	 * @return string
	 */
	public static function asset_version( string $file ): string {
		$time = file_exists( CUSTCC_DIR . $file ) ? (int) filemtime( CUSTCC_DIR . $file ) : 0;

		return $time ? CUSTCC_VERSION . '.' . $time : CUSTCC_VERSION;
	}

	/**
	 * Loads the style and the script.
	 */
	public static function enqueue(): void {
		if ( ! self::is_active() ) {
			return;
		}

		wp_enqueue_style( 'custcc-front', CUSTCC_URL . 'assets/css/front.css', array(), self::asset_version( 'assets/css/front.css' ) );
		wp_add_inline_style( 'custcc-front', self::color_css() );

		wp_enqueue_script(
			'custcc-front',
			CUSTCC_URL . 'assets/js/front.js',
			array(),
			self::asset_version( 'assets/js/front.js' ),
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);

		// After the banner script: it reads the choice through window.custcc.
		wp_enqueue_script(
			'custcc-integrations',
			CUSTCC_URL . 'assets/js/integrations.js',
			array( 'custcc-front' ),
			self::asset_version( 'assets/js/integrations.js' ),
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
	}

	/**
	 * Colors from the settings, as CSS custom properties.
	 *
	 * @return string
	 */
	private static function color_css(): string {
		$defaults = Custcc_Settings::defaults();
		$css      = '';

		$map = array(
			'color_bg'         => '--custcc-bg',
			'color_text'       => '--custcc-text',
			'color_button'     => '--custcc-button',
			'color_button_txt' => '--custcc-button-text',
		);

		foreach ( $map as $key => $property ) {
			$color = sanitize_hex_color( (string) Custcc_Settings::get( $key ) );
			$css  .= $property . ':' . ( $color ? $color : $defaults[ $key ] ) . ';';
		}

		// Extra distance of the floating icon from the bottom edge, on
		// desktop and on phones.
		$css .= '--custcc-fab-offset:' . absint( Custcc_Settings::get( 'icon_offset' ) ) . 'px;';
		$css .= '--custcc-fab-offset-mobile:' . absint( Custcc_Settings::get( 'icon_offset_mob' ) ) . 'px;';

		return '.custcc,.custcc-fab,.custcc-embed{' . $css . '}';
	}

	/**
	 * Values the script needs. Nothing here depends on the visitor.
	 *
	 * @return array<string, mixed>
	 */
	public static function config(): array {
		return array(
			'version'      => Custcc_Settings::policy_version(),
			'days'         => (int) Custcc_Settings::get( 'consent_days' ),
			'cookie'       => self::COOKIE_NAME,
			'path'         => COOKIEPATH ? COOKIEPATH : '/',
			'endpoint'     => esc_url_raw( rest_url( Custcc_Rest::REST_NAMESPACE . '/events' ) ),
			'categories'   => array_keys( Custcc_Settings::categories_in_use() ),
			'clear'        => Custcc_Integrations::clear_patterns(),
			'anchor'       => self::ANCHOR,
			'fabAuto'      => (bool) Custcc_Settings::get( 'icon_auto' ),
			'integrations' => Custcc_Integrations::config(),
		);
	}

	/**
	 * URL of the Cookie Policy page chosen in the settings, in the language
	 * of the current request on a multilingual site.
	 *
	 * @return string Empty when no published page is set.
	 */
	public static function policy_url(): string {
		return Custcc_Settings::page_url( 'policy_page_id' );
	}

	/**
	 * Prints the hidden banner and its configuration.
	 */
	public static function render(): void {
		if ( ! self::is_active() ) {
			return;
		}

		$position    = (string) Custcc_Settings::get( 'position' );
		$policy_url  = self::policy_url();
		$privacy_url = Custcc_Privacy_Page::url();
		?>
		<div id="custcc-root" class="custcc custcc--<?php echo esc_attr( $position ); ?>" role="dialog" aria-modal="false" aria-labelledby="custcc-title" aria-describedby="custcc-text" hidden>
			<button type="button" class="custcc-x" data-custcc-do="close" aria-label="<?php esc_attr_e( 'Close and reject optional cookies', 'lobbit-cookie-consent' ); ?>" data-label-reject="<?php esc_attr_e( 'Close and reject optional cookies', 'lobbit-cookie-consent' ); ?>" data-label-close="<?php esc_attr_e( 'Close without changing your choice', 'lobbit-cookie-consent' ); ?>">
				<svg aria-hidden="true" focusable="false" width="14" height="14" viewBox="0 0 14 14"><path d="M1 1l12 12M13 1L1 13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
			</button>
			<h2 id="custcc-title" class="custcc-title" tabindex="-1"><?php echo esc_html( Custcc_Settings::text( 'title' ) ); ?></h2>
			<p id="custcc-text" class="custcc-text">
				<?php echo esc_html( Custcc_Settings::text( 'message' ) ); ?>
				<?php if ( '' !== $policy_url ) : ?>
					<a class="custcc-link" href="<?php echo esc_url( $policy_url ); ?>"><?php echo esc_html( Custcc_Settings::text( 'policy_label' ) ); ?></a>
				<?php endif; ?>
				<?php if ( '' !== $privacy_url ) : ?>
					<a class="custcc-link custcc-link--privacy" href="<?php echo esc_url( $privacy_url ); ?>"><?php echo esc_html( Custcc_Settings::text( 'privacy_label' ) ); ?></a>
				<?php endif; ?>
			</p>
			<div id="custcc-options" class="custcc-options" hidden>
				<?php foreach ( Custcc_Settings::categories_in_use() as $slug => $category ) : ?>
					<div class="custcc-option">
						<label class="custcc-option-label">
							<input type="checkbox" class="custcc-check" value="<?php echo esc_attr( $slug ); ?>" aria-describedby="custcc-desc-<?php echo esc_attr( $slug ); ?>"<?php echo $category['required'] ? ' checked disabled' : ''; ?>>
							<span><?php echo esc_html( $category['label'] ); ?></span>
						</label>
						<p id="custcc-desc-<?php echo esc_attr( $slug ); ?>" class="custcc-option-text"><?php echo esc_html( $category['description'] ); ?></p>
					</div>
				<?php endforeach; ?>
				<button type="button" class="custcc-btn custcc-btn--wide" data-custcc-do="save"><?php echo esc_html( Custcc_Settings::text( 'btn_save' ) ); ?></button>
				<p class="custcc-ref" hidden><?php esc_html_e( 'Your consent ID:', 'lobbit-cookie-consent' ); ?> <code class="custcc-ref-value"></code></p>
			</div>
			<div class="custcc-actions">
				<button type="button" class="custcc-btn" data-custcc-do="reject"><?php echo esc_html( Custcc_Settings::text( 'btn_reject' ) ); ?></button>
				<button type="button" class="custcc-btn" data-custcc-do="accept"><?php echo esc_html( Custcc_Settings::text( 'btn_accept' ) ); ?></button>
				<button type="button" class="custcc-btn custcc-btn--ghost custcc-btn--wide" data-custcc-do="customize" aria-expanded="false" aria-controls="custcc-options"><?php echo esc_html( Custcc_Settings::text( 'btn_customize' ) ); ?></button>
			</div>
		</div>
		<?php
		self::render_recall();
		Custcc_Integrations::render_templates();

		// A JSON data block, not executable code: it stays valid under a strict CSP.
		printf(
			'<script type="application/json" id="custcc-config">%s</script>' . "\n",
			wp_json_encode( self::config(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with HTML-safe flags inside a data block.
		);
	}

	/**
	 * Prints the way back to the panel: the floating icon or the link at the
	 * end of the page. One of the two is always there.
	 *
	 * The icon is printed hidden: the script shows it once the visitor has
	 * made a choice, and hides it while the panel is open.
	 */
	private static function render_recall(): void {
		$label = Custcc_Settings::text( 'preferences_label' );

		if ( 'footer' === Custcc_Settings::get( 'recall' ) ) {
			printf(
				'<p class="custcc-recall"><a class="custcc-open" href="%s">%s</a></p>' . "\n",
				esc_attr( self::ANCHOR ),
				esc_html( $label )
			);

			return;
		}

		$position = (string) Custcc_Settings::get( 'icon_position' );
		$position = in_array( $position, Custcc_Settings::ICON_POSITIONS, true ) ? $position : 'bottom-left';
		?>
		<button type="button" id="custcc-fab" class="custcc-fab custcc-fab--<?php echo esc_attr( $position ); ?>" data-custcc-open aria-haspopup="dialog" aria-controls="custcc-root" aria-label="<?php echo esc_attr( $label ); ?>" title="<?php echo esc_attr( $label ); ?>" hidden>
			<svg aria-hidden="true" focusable="false" width="26" height="26" viewBox="0 0 20 20"><path fill="currentColor" fill-rule="evenodd" d="<?php echo esc_attr( self::ICON_PATH ); ?>"/></svg>
		</button>
		<?php
	}

	/**
	 * [custcc_preferences] prints the link that reopens the panel, so the
	 * visitor can change or withdraw the choice at any time.
	 *
	 * The same works for any link whose address ends with
	 * #custcc-preferences, for example a custom link in a menu.
	 *
	 * @param array|string $atts Shortcode attributes: label.
	 * @return string
	 */
	public static function preferences_shortcode( $atts ): string {
		if ( ! Custcc_Settings::get( 'enabled' ) ) {
			return '';
		}

		$atts  = shortcode_atts( array( 'label' => '' ), $atts, 'custcc_preferences' );
		$label = '' !== $atts['label'] ? $atts['label'] : Custcc_Settings::text( 'preferences_label' );

		return sprintf(
			'<a class="custcc-open" href="%s">%s</a>',
			esc_attr( self::ANCHOR ),
			esc_html( $label )
		);
	}
}
