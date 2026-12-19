<?php
/**
 * Admin page: settings tabs and the consent log.
 *
 * @package Lobbit_Cookie_Consent
 */

defined( 'ABSPATH' ) || exit;

/**
 * Everything here is for users who can manage_options.
 */
final class Custcc_Admin {

	const PAGE         = 'custcc';
	const CAPABILITY   = 'manage_options';
	const CONFIRM_WORD = 'DELETE';

	/**
	 * Addresses shown in the About tab.
	 */
	const AUTHOR_URL  = 'https://antoniomorlino.com';
	const PLUGIN_URL  = 'https://antoniomorlino.com/lobbit-cookie-consent';
	const CONTACT_URL = 'https://antoniomorlino.com/#contatti';

	/**
	 * Registers the hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_post_custcc_export_log', array( __CLASS__, 'export_log' ) );
		add_action( 'admin_post_custcc_purge_log', array( __CLASS__, 'purge_log' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CUSTCC_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_plugins_warning' ) );
	}

	/**
	 * Tabs of the settings page.
	 *
	 * @return array<string, string>
	 */
	private static function tabs(): array {
		return array(
			'banner'       => __( 'Banner', 'lobbit-cookie-consent' ),
			'integrations' => __( 'Integrations', 'lobbit-cookie-consent' ),
			'cookies'      => __( 'Cookies', 'lobbit-cookie-consent' ),
			'controller'   => __( 'Controller', 'lobbit-cookie-consent' ),
			'policy'       => __( 'Cookie Policy', 'lobbit-cookie-consent' ),
			'privacy'      => __( 'Privacy Policy', 'lobbit-cookie-consent' ),
			'log'          => __( 'Consent log', 'lobbit-cookie-consent' ),
			'tools'        => __( 'Tools', 'lobbit-cookie-consent' ),
			'about'        => __( 'About', 'lobbit-cookie-consent' ),
		);
	}

	/**
	 * URL of the settings page.
	 *
	 * @param array<string, mixed> $args Extra query arguments.
	 * @return string
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Address of the first step of the guided setup of a policy.
	 *
	 * @param string $tab Tab slug: policy or privacy.
	 * @return string
	 */
	public static function wizard_url( string $tab ): string {
		return self::url(
			array(
				'tab'    => $tab,
				'wizard' => 1,
				'step'   => 1,
			)
		);
	}

	/**
	 * Space above and below the policy pages, shared by the Cookie Policy
	 * and the Privacy Policy tabs.
	 */
	public static function render_page_space_form(): void {
		$settings = Custcc_Settings::all();
		$fields   = array(
			'page_space_top'   => array( 'custcc-space-top', __( 'Above, on desktop', 'lobbit-cookie-consent' ) ),
			'page_space_bot'   => array( 'custcc-space-bottom', __( 'Below, on desktop', 'lobbit-cookie-consent' ) ),
			'page_space_top_m' => array( 'custcc-space-top-m', __( 'Above, on phones', 'lobbit-cookie-consent' ) ),
			'page_space_bot_m' => array( 'custcc-space-bottom-m', __( 'Below, on phones', 'lobbit-cookie-consent' ) ),
		);
		?>
		<div class="custcc-card custcc-card--wide" id="custcc-page-space">
			<h2><?php esc_html_e( 'Space around the policy pages', 'lobbit-cookie-consent' ); ?></h2>
			<p><?php esc_html_e( 'Extra space between the header of the site and the title of the policy, and between the end of the text and the footer, for themes that put the content right against them. It applies to both the Cookie Policy and the Privacy Policy page; 0 adds nothing.', 'lobbit-cookie-consent' ); ?></p>
			<form method="post" action="options.php" id="custcc-page-space-form">
				<?php settings_fields( Custcc_Settings::GROUP ); ?>
				<input type="hidden" name="<?php echo esc_attr( self::name( '_tab' ) ); ?>" value="pages">
				<p class="custcc-space-fields">
					<?php foreach ( $fields as $key => $field ) : ?>
						<span>
							<label for="<?php echo esc_attr( $field[0] ); ?>"><?php echo esc_html( $field[1] ); ?></label>
							<input type="number" id="<?php echo esc_attr( $field[0] ); ?>" class="small-text" min="0" max="300" name="<?php echo esc_attr( self::name( $key ) ); ?>" value="<?php echo esc_attr( (string) $settings[ $key ] ); ?>">
							px
						</span>
					<?php endforeach; ?>
				</p>
				<p class="description"><?php esc_html_e( 'Phones are the screens up to 767px wide. The space is inside the frame of the policy, so the theme cannot cancel it.', 'lobbit-cookie-consent' ); ?></p>
				<?php submit_button( __( 'Save the space', 'lobbit-cookie-consent' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Note under the page of a policy: the title above the text is printed
	 * by the plugin.
	 */
	public static function page_title_note(): void {
		?>
		<p class="description custcc-title-note"><?php esc_html_e( 'The plugin prints the title of the page itself, in line with the text, and hides the one the theme adds: it works also with themes that do not let the page title be turned off. To change the title, rename the page.', 'lobbit-cookie-consent' ); ?></p>
		<?php
	}

	/**
	 * True when the guided setup of a policy was asked for again, with the
	 * page already made.
	 *
	 * @return bool
	 */
	public static function wizard_requested(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which view of the tab is shown.
		return ! empty( $_GET['wizard'] );
	}

	/**
	 * A UTC date from the log, shown in the site time zone and format.
	 *
	 * @param string $utc MySQL datetime in UTC.
	 * @return string
	 */
	public static function local_date( string $utc ): string {
		// wp_date() also translates the month name, get_date_from_gmt() does not.
		return (string) wp_date( get_option( 'date_format' ) . ' H:i:s', (int) strtotime( $utc . ' UTC' ) );
	}

	/**
	 * Category slugs from the log as readable names.
	 *
	 * @param string $slugs Comma separated slugs.
	 * @return string
	 */
	public static function category_names( string $slugs ): string {
		$categories = Custcc_Settings::categories();
		$names      = array();

		foreach ( array_filter( explode( ',', $slugs ) ) as $slug ) {
			$names[] = $categories[ $slug ]['label'] ?? $slug;
		}

		return implode( ', ', $names );
	}

	/**
	 * Adds the menu entry.
	 */
	public static function menu(): void {
		// A cookie with a bite, in one color: WordPress paints it like the other menu icons.
		$icon = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" fill-rule="evenodd" d="' . Custcc_Banner::ICON_PATH . '"/></svg>';

		add_menu_page(
			__( 'Lobbit Cookie Consent', 'lobbit-cookie-consent' ),
			__( 'Cookie Consent', 'lobbit-cookie-consent' ),
			self::CAPABILITY,
			self::PAGE,
			array( __CLASS__, 'render_page' ),
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- data URI of the menu icon.
			'data:image/svg+xml;base64,' . base64_encode( $icon ),
			81
		);
	}

	/**
	 * "Settings" link in the plugins list.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public static function action_links( array $links ): array {
		array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( self::url() ), esc_html__( 'Settings', 'lobbit-cookie-consent' ) ) );

		return $links;
	}

	/**
	 * The choices for the data when the plugin is deleted: label and what
	 * it means.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function on_delete_choices(): array {
		return array(
			'keep_all'   => array(
				__( 'Keep everything', 'lobbit-cookie-consent' ),
				__( 'Settings, cookie list, policy answers and consent log stay in the database: installing the plugin again brings everything back.', 'lobbit-cookie-consent' ),
			),
			'keep_log'   => array(
				__( 'Keep only the consent log', 'lobbit-cookie-consent' ),
				__( 'The proof of the consents collected stays; settings, cookie list and policy answers are deleted.', 'lobbit-cookie-consent' ),
			),
			'delete_all' => array(
				__( 'Delete everything', 'lobbit-cookie-consent' ),
				__( 'Settings, cookie list, policy answers and consent log are deleted and cannot be recovered. The policy pages stay.', 'lobbit-cookie-consent' ),
			),
		);
	}

	/**
	 * On the Plugins screen, when deleting the plugin would delete data,
	 * asks before deactivating or deleting it.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function enqueue_plugins_warning( string $hook ): void {
		$on_delete = Custcc_Settings::on_delete();

		if ( 'plugins.php' !== $hook || 'keep_all' === $on_delete || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		if ( 'delete_all' === $on_delete ) {
			$message = __( 'Lobbit Cookie Consent is set to delete everything when it is deleted: settings, cookie list, policy answers and the consent log, which is the proof of the consents you collected. They cannot be recovered.', 'lobbit-cookie-consent' );
		} else {
			$message = __( 'Lobbit Cookie Consent is set to keep only the consent log when it is deleted: settings, cookie list and policy answers will be lost.', 'lobbit-cookie-consent' );
		}

		wp_enqueue_script( 'custcc-plugins', CUSTCC_URL . 'assets/js/plugins.js', array(), Custcc_Banner::asset_version( 'assets/js/plugins.js' ), true );
		wp_localize_script(
			'custcc-plugins',
			'custccPlugins',
			array(
				'plugin'     => plugin_basename( CUSTCC_FILE ),
				'deactivate' => $message . "\n\n" . __( 'Deactivating deletes nothing yet, the data goes when the plugin is deleted. To keep it, choose "Keep everything" in Cookie Consent > Consent log.', 'lobbit-cookie-consent' ) . "\n\n" . __( 'Deactivate anyway?', 'lobbit-cookie-consent' ),
				'delete'     => $message . "\n\n" . __( 'To keep it, cancel and choose "Keep everything" in Cookie Consent > Consent log.', 'lobbit-cookie-consent' ) . "\n\n" . __( 'Delete anyway?', 'lobbit-cookie-consent' ),
			)
		);
	}

	/**
	 * Registers the option with its sanitize callback.
	 */
	public static function register_settings(): void {
		register_setting(
			Custcc_Settings::GROUP,
			Custcc_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Custcc_Settings', 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Loads the admin style and the color picker, only on the plugin page.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function enqueue( string $hook ): void {
		if ( 'toplevel_page_' . self::PAGE !== $hook ) {
			return;
		}

		wp_enqueue_style( 'custcc-admin', CUSTCC_URL . 'assets/css/admin.css', array( 'wp-color-picker' ), Custcc_Banner::asset_version( 'assets/css/admin.css' ) );
		wp_enqueue_script( 'wp-color-picker' );
		wp_add_inline_script( 'wp-color-picker', 'jQuery( function ( $ ) { $( ".custcc-color" ).wpColorPicker( { change: function ( event, ui ) { event.target.value = ui.color.toString(); event.target.dispatchEvent( new Event( "custcc-color" ) ); }, clear: function () { document.dispatchEvent( new Event( "custcc-color" ) ); } } ); } );' );
		wp_enqueue_script( 'custcc-admin', CUSTCC_URL . 'assets/js/admin.js', array(), Custcc_Banner::asset_version( 'assets/js/admin.js' ), true );
	}

	/**
	 * Filters of the log list, read from the URL.
	 *
	 * @return array<string, string>
	 */
	private static function log_filters(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$filters = array(
			'search'    => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'action'    => isset( $_GET['log_action'] ) ? sanitize_key( wp_unslash( $_GET['log_action'] ) ) : '',
			'category'  => isset( $_GET['category'] ) ? sanitize_key( wp_unslash( $_GET['category'] ) ) : '',
			'date_from' => isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : '',
			'date_to'   => isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : '',
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return $filters;
	}

	/**
	 * Sends the filtered log as a CSV download.
	 */
	public static function export_log(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'lobbit-cookie-consent' ), 403 );
		}

		check_admin_referer( 'custcc_export_log' );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="consent-log-' . gmdate( 'Y-m-d' ) . '.csv"' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- output stream for the download.
		$stream = fopen( 'php://output', 'w' );
		Custcc_Consent_Log::write_csv( $stream, self::log_filters() );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- output stream for the download.
		fclose( $stream );
		exit;
	}

	/**
	 * Empties the log after the confirm word was typed.
	 */
	public static function purge_log(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'lobbit-cookie-consent' ), 403 );
		}

		check_admin_referer( 'custcc_purge_log' );

		$word = isset( $_POST['confirm_word'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['confirm_word'] ) ) ) : '';
		$args = array( 'tab' => 'log' );

		if ( self::CONFIRM_WORD === $word ) {
			$args['custcc_purged'] = Custcc_Consent_Log::purge_all();
		} else {
			$args['custcc_purge_error'] = 1;
		}

		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	/**
	 * Prints the settings page.
	 */
	public static function render_page(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$tabs = self::tabs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab selection.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'banner';
		$tab = isset( $tabs[ $tab ] ) ? $tab : 'banner';
		?>
		<div class="wrap custcc-admin">
			<h1 class="custcc-heading">
				<img src="<?php echo esc_url( CUSTCC_URL . 'assets/img/icon.png' ); ?>" alt="" width="40" height="40">
				<?php esc_html_e( 'Lobbit Cookie Consent', 'lobbit-cookie-consent' ); ?>
			</h1>
			<?php settings_errors(); ?>
			<?php Custcc_Admin_Cookies::notices( $tab ); ?>
			<?php self::cache_notice(); ?>
			<nav class="nav-tab-wrapper">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a class="nav-tab<?php echo $slug === $tab ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( self::url( array( 'tab' => $slug ) ) ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php
			if ( 'log' === $tab ) {
				self::render_log_tab();
			} elseif ( 'integrations' === $tab ) {
				self::render_integrations_tab();
			} elseif ( 'cookies' === $tab ) {
				Custcc_Admin_Cookies::render_cookies_tab();
			} elseif ( 'policy' === $tab ) {
				Custcc_Admin_Cookies::render_policy_tab();
			} elseif ( 'controller' === $tab ) {
				Custcc_Admin_Privacy::render_controller_tab();
			} elseif ( 'privacy' === $tab ) {
				Custcc_Admin_Privacy::render_privacy_tab();
			} elseif ( 'tools' === $tab ) {
				Custcc_Admin_Tools::render_tab();
			} elseif ( 'about' === $tab ) {
				self::render_about_tab();
			} else {
				self::render_banner_tab();
			}
			?>
		</div>
		<?php
	}

	/**
	 * Note after a save that cleared the page cache, only when a cache
	 * plugin was found.
	 */
	private static function cache_notice(): void {
		$cleared = Custcc_Page_Cache::take_cleared();

		if ( array() === $cleared ) {
			return;
		}

		printf(
			'<div class="notice notice-success is-dismissible custcc-cache-cleared"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %s: names of the cache plugins, such as "WP Super Cache" */
					__( 'Page cache cleared (%s): visitors see the change right away.', 'lobbit-cookie-consent' ),
					implode( ', ', $cleared )
				)
			)
		);
	}

	/**
	 * Field name inside the settings option.
	 *
	 * @param string $key Setting name.
	 * @return string
	 */
	private static function name( string $key ): string {
		return Custcc_Settings::OPTION . '[' . $key . ']';
	}

	/**
	 * Which categories the banner shows, and what uses each of them.
	 */
	private static function render_categories_in_use(): void {
		$reasons = Custcc_Settings::category_reasons();
		$in_use  = Custcc_Settings::categories_in_use();
		?>
		<ul class="custcc-categories-in-use">
			<?php foreach ( Custcc_Settings::categories() as $slug => $category ) : ?>
				<li>
					<strong><?php echo esc_html( $category['label'] ); ?></strong>:
					<?php
					if ( $category['required'] ) {
						esc_html_e( 'always shown.', 'lobbit-cookie-consent' );
					} elseif ( ! isset( $in_use[ $slug ] ) ) {
						esc_html_e( 'not shown, the site does not use it.', 'lobbit-cookie-consent' );
					} elseif ( empty( $reasons[ $slug ] ) ) {
						esc_html_e( 'shown, added with the custcc_categories_in_use filter.', 'lobbit-cookie-consent' );
					} else {
						printf(
							/* translators: %s: list of services, scripts or cookie names */
							esc_html__( 'shown, used by %s.', 'lobbit-cookie-consent' ),
							esc_html( implode( ', ', array_slice( $reasons[ $slug ], 0, 6 ) ) . ( count( $reasons[ $slug ] ) > 6 ? ', …' : '' ) )
						);
					}
					?>
				</li>
			<?php endforeach; ?>
		</ul>
		<p class="description"><?php esc_html_e( 'An optional category appears in the banner only when the site uses it: Google Analytics 4, Google Tag Manager or Meta Pixel in the Integrations tab, custom scripts of that category, or cookies of that category in the Cookies tab.', 'lobbit-cookie-consent' ); ?></p>
		<?php
	}

	/**
	 * Banner tab.
	 */
	private static function render_banner_tab(): void {
		$settings = Custcc_Settings::all();
		$defaults = Custcc_Settings::default_texts();
		$policy   = Custcc_Settings::policy();

		$positions = array(
			'bottom-right'  => __( 'Bottom right', 'lobbit-cookie-consent' ),
			'bottom-left'   => __( 'Bottom left', 'lobbit-cookie-consent' ),
			'bottom-center' => __( 'Bottom center', 'lobbit-cookie-consent' ),
		);

		$texts = array(
			'title'             => __( 'Title', 'lobbit-cookie-consent' ),
			'message'           => __( 'Message', 'lobbit-cookie-consent' ),
			'btn_accept'        => __( '"Accept all" button', 'lobbit-cookie-consent' ),
			'btn_reject'        => __( '"Reject" button', 'lobbit-cookie-consent' ),
			'btn_customize'     => __( '"Customize" button', 'lobbit-cookie-consent' ),
			'btn_save'          => __( '"Save choices" button', 'lobbit-cookie-consent' ),
			'policy_label'      => __( 'Cookie Policy link', 'lobbit-cookie-consent' ),
			'privacy_label'     => __( 'Privacy Policy link', 'lobbit-cookie-consent' ),
			'preferences_label' => __( '"Cookie preferences" link', 'lobbit-cookie-consent' ),
		);

		$colors = array(
			'color_bg'         => __( 'Background', 'lobbit-cookie-consent' ),
			'color_text'       => __( 'Text', 'lobbit-cookie-consent' ),
			'color_button'     => __( 'Buttons', 'lobbit-cookie-consent' ),
			'color_button_txt' => __( 'Button text', 'lobbit-cookie-consent' ),
		);
		?>
		<form method="post" action="options.php">
			<?php settings_fields( Custcc_Settings::GROUP ); ?>
			<input type="hidden" name="<?php echo esc_attr( self::name( '_tab' ) ); ?>" value="banner">

			<h2><?php esc_html_e( 'Display', 'lobbit-cookie-consent' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Banner', 'lobbit-cookie-consent' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( self::name( 'enabled' ) ); ?>" value="1" <?php checked( $settings['enabled'] ); ?>>
							<?php esc_html_e( 'Show the banner', 'lobbit-cookie-consent' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Turn it off only if the site uses technical cookies alone: they need no consent, so nothing is shown and nothing is logged.', 'lobbit-cookie-consent' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Categories in the banner', 'lobbit-cookie-consent' ); ?></th>
					<td>
						<?php self::render_categories_in_use(); ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="custcc-position"><?php esc_html_e( 'Position on desktop', 'lobbit-cookie-consent' ); ?></label></th>
					<td>
						<select id="custcc-position" name="<?php echo esc_attr( self::name( 'position' ) ); ?>">
							<?php foreach ( $positions as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['position'], $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'On phones the banner always takes the full width at the bottom.', 'lobbit-cookie-consent' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="custcc-policy-page"><?php esc_html_e( 'Cookie Policy page', 'lobbit-cookie-consent' ); ?></label></th>
					<td>
						<?php
						wp_dropdown_pages(
							array(
								'id'                => 'custcc-policy-page',
								'name'              => esc_attr( self::name( 'policy_page_id' ) ),
								'selected'          => (int) $settings['policy_page_id'],
								'show_option_none'  => esc_html__( '— No link —', 'lobbit-cookie-consent' ),
								'option_none_value' => 0,
							)
						);
						?>
						<p class="description"><?php esc_html_e( 'The banner links to this page. The Cookie Policy tab can create it for you: leave "No link" here and follow the guided setup there. A page written by hand turns the guided setup off, and it is strongly discouraged: only the plugin knows which cookies the site really sets, technical ones included.', 'lobbit-cookie-consent' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="custcc-privacy-page"><?php esc_html_e( 'Privacy Policy page', 'lobbit-cookie-consent' ); ?></label></th>
					<td>
						<?php
						wp_dropdown_pages(
							array(
								'id'                => 'custcc-privacy-page',
								'name'              => esc_attr( self::name( 'privacy_page_id' ) ),
								'selected'          => (int) $settings['privacy_page_id'],
								'show_option_none'  => esc_html__( '— No link —', 'lobbit-cookie-consent' ),
								'option_none_value' => 0,
							)
						);
						?>
						<p class="description"><?php esc_html_e( 'The banner links to this page too, next to the Cookie Policy. The Privacy Policy tab can create it for you: leave "No link" here and follow the guided setup there. A page written by hand turns the guided setup off.', 'lobbit-cookie-consent' ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Texts', 'lobbit-cookie-consent' ); ?></h2>
			<p><?php esc_html_e( 'Leave a field empty to use the default text, shown in the language of the site.', 'lobbit-cookie-consent' ); ?></p>
			<table class="form-table" role="presentation">
				<?php foreach ( $texts as $key => $label ) : ?>
					<tr>
						<th scope="row"><label for="custcc-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
						<td>
							<?php if ( 'message' === $key ) : ?>
								<textarea id="custcc-<?php echo esc_attr( $key ); ?>" class="large-text" rows="3" name="<?php echo esc_attr( self::name( $key ) ); ?>" placeholder="<?php echo esc_attr( $defaults[ $key ] ); ?>"><?php echo esc_textarea( $settings[ $key ] ); ?></textarea>
							<?php else : ?>
								<input type="text" id="custcc-<?php echo esc_attr( $key ); ?>" class="regular-text" name="<?php echo esc_attr( self::name( $key ) ); ?>" value="<?php echo esc_attr( $settings[ $key ] ); ?>" placeholder="<?php echo esc_attr( $defaults[ $key ] ); ?>">
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</table>

			<h2><?php esc_html_e( 'Colors', 'lobbit-cookie-consent' ); ?></h2>
			<p><?php esc_html_e( '"Accept all" and "Reject" always share the same colors and size: neither choice is pushed. Keep a strong contrast between text and background.', 'lobbit-cookie-consent' ); ?></p>
			<table class="form-table" role="presentation">
				<?php foreach ( $colors as $key => $label ) : ?>
					<tr>
						<th scope="row"><label for="custcc-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
						<td><input type="text" id="custcc-<?php echo esc_attr( $key ); ?>" class="custcc-color" name="<?php echo esc_attr( self::name( $key ) ); ?>" value="<?php echo esc_attr( $settings[ $key ] ); ?>" data-default-color="<?php echo esc_attr( Custcc_Settings::defaults()[ $key ] ); ?>"></td>
					</tr>
				<?php endforeach; ?>
			</table>
			<?php self::render_contrast(); ?>

			<h2><?php esc_html_e( 'Consent', 'lobbit-cookie-consent' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="custcc-consent-days"><?php esc_html_e( 'The choice lasts', 'lobbit-cookie-consent' ); ?></label></th>
					<td>
						<input type="number" id="custcc-consent-days" class="small-text" min="1" max="395" name="<?php echo esc_attr( self::name( 'consent_days' ) ); ?>" value="<?php echo esc_attr( (string) $settings['consent_days'] ); ?>">
						<?php esc_html_e( 'days', 'lobbit-cookie-consent' ); ?>
						<p class="description"><?php esc_html_e( 'After this time the banner asks again. The Italian Garante asks not to repeat the question before 6 months.', 'lobbit-cookie-consent' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Policy version', 'lobbit-cookie-consent' ); ?></th>
					<td>
						<p>
							<?php
							printf(
								/* translators: 1: version number, 2: date */
								esc_html__( 'Version %1$s, published on %2$s.', 'lobbit-cookie-consent' ),
								'<strong>' . esc_html( (string) $policy['version'] ) . '</strong>',
								esc_html( date_i18n( get_option( 'date_format' ), strtotime( $policy['date'] ) ) )
							);
							?>
						</p>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( self::name( 'bump_version' ) ); ?>" value="1">
							<?php esc_html_e( 'Raise the version when saving', 'lobbit-cookie-consent' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'A choice is valid only for the version it was given for. The plugin proposes a new version by itself when the cookies of the site change in a way that needs a new consent; raise it by hand only for other changes to the policy.', 'lobbit-cookie-consent' ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Way back to the preferences', 'lobbit-cookie-consent' ); ?></h2>
			<p><?php esc_html_e( 'Visitors must be able to change or withdraw their choice at any time, so one of the two is always on.', 'lobbit-cookie-consent' ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Shown as', 'lobbit-cookie-consent' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Shown as', 'lobbit-cookie-consent' ); ?></legend>
							<label>
								<input type="radio" name="<?php echo esc_attr( self::name( 'recall' ) ); ?>" value="icon" <?php checked( 'footer' !== $settings['recall'] ); ?>>
								<?php esc_html_e( 'Floating icon', 'lobbit-cookie-consent' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'A small round button with the cookie mark, in the colors of the banner. It appears after the visitor has made a choice and reopens the panel.', 'lobbit-cookie-consent' ); ?></p>
							<br>
							<label>
								<input type="radio" name="<?php echo esc_attr( self::name( 'recall' ) ); ?>" value="footer" <?php checked( 'footer' === $settings['recall'] ); ?>>
								<?php esc_html_e( 'Link in the footer', 'lobbit-cookie-consent' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'The plugin prints the "Cookie preferences" link at the end of every page.', 'lobbit-cookie-consent' ); ?></p>
						</fieldset>
					</td>
				</tr>
				<tr class="custcc-icon-row"<?php echo 'footer' === $settings['recall'] ? ' hidden' : ''; ?>>
					<th scope="row"><label for="custcc-icon-position"><?php esc_html_e( 'Icon position', 'lobbit-cookie-consent' ); ?></label></th>
					<td>
						<select id="custcc-icon-position" name="<?php echo esc_attr( self::name( 'icon_position' ) ); ?>">
							<option value="bottom-left" <?php selected( $settings['icon_position'], 'bottom-left' ); ?>><?php esc_html_e( 'Bottom left', 'lobbit-cookie-consent' ); ?></option>
							<option value="bottom-right" <?php selected( $settings['icon_position'], 'bottom-right' ); ?>><?php esc_html_e( 'Bottom right', 'lobbit-cookie-consent' ); ?></option>
						</select>
					</td>
				</tr>
				<tr class="custcc-icon-row"<?php echo 'footer' === $settings['recall'] ? ' hidden' : ''; ?>>
					<th scope="row"><?php esc_html_e( 'Icon distance from the bottom', 'lobbit-cookie-consent' ); ?></th>
					<td>
						<label for="custcc-icon-offset"><?php esc_html_e( 'On desktop', 'lobbit-cookie-consent' ); ?></label>
						<input type="number" id="custcc-icon-offset" class="small-text" min="0" max="500" name="<?php echo esc_attr( self::name( 'icon_offset' ) ); ?>" value="<?php echo esc_attr( (string) $settings['icon_offset'] ); ?>">
						px
						&nbsp;
						<label for="custcc-icon-offset-mob"><?php esc_html_e( 'On phones', 'lobbit-cookie-consent' ); ?></label>
						<input type="number" id="custcc-icon-offset-mob" class="small-text" min="0" max="500" name="<?php echo esc_attr( self::name( 'icon_offset_mob' ) ); ?>" value="<?php echo esc_attr( (string) $settings['icon_offset_mob'] ); ?>">
						px
						<p class="description"><?php esc_html_e( 'Extra space under the icon, for example to keep it above a chat button or a fixed bar. 0 leaves it in the corner. Phones are the screens up to 600px wide.', 'lobbit-cookie-consent' ); ?></p>
					</td>
				</tr>
				<tr class="custcc-icon-row"<?php echo 'footer' === $settings['recall'] ? ' hidden' : ''; ?>>
					<th scope="row"><?php esc_html_e( 'Other fixed elements', 'lobbit-cookie-consent' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( self::name( 'icon_auto' ) ); ?>" value="1" <?php checked( $settings['icon_auto'] ); ?>>
							<?php esc_html_e( 'Move the icon above the fixed elements it would cover', 'lobbit-cookie-consent' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'When a bar, a chat button or another element fixed to the screen is in the same spot, the icon goes right above it by itself. The distance set here is added before the check.', 'lobbit-cookie-consent' ); ?></p>
					</td>
				</tr>
			</table>
			<p><?php esc_html_e( 'In both cases you can also place the link by hand, in one of these ways:', 'lobbit-cookie-consent' ); ?></p>
			<ul class="ul-disc">
				<li>
					<?php
					printf(
						/* translators: %s: shortcode */
						esc_html__( 'the shortcode %s, in any text, widget or Elementor shortcode widget;', 'lobbit-cookie-consent' ),
						'<code>[custcc_preferences]</code>'
					);
					?>
				</li>
				<li>
					<?php
					printf(
						/* translators: %s: link address */
						esc_html__( 'a custom link with the address %s, in Appearance → Menus or in any button or link.', 'lobbit-cookie-consent' ),
						'<code>' . esc_html( Custcc_Banner::ANCHOR ) . '</code>'
					);
					?>
				</li>
			</ul>

			<?php submit_button(); ?>
		</form>
		<?php
	}

	/**
	 * Integrations tab.
	 */
	private static function render_integrations_tab(): void {
		$settings   = Custcc_Settings::all();
		$categories = Custcc_Settings::categories();
		$can_script = current_user_can( 'unfiltered_html' );

		$modes = array(
			'basic'    => array(
				__( 'Basic (recommended)', 'lobbit-cookie-consent' ),
				__( 'Nothing is downloaded from Google before consent.', 'lobbit-cookie-consent' ),
			),
			'advanced' => array(
				__( 'Advanced', 'lobbit-cookie-consent' ),
				__( 'The Google library is loaded on every page with everything denied. Without consent it sets no cookies, but it sends Google anonymous signals used to estimate the missing visits. Check with your lawyer before using it.', 'lobbit-cookie-consent' ),
			),
		);

		if ( '' !== $settings['ga4_id'] && '' !== $settings['gtm_id'] ) {
			printf(
				'<div class="notice notice-warning inline"><p>%s</p></div>',
				esc_html__( 'Google Analytics 4 and Google Tag Manager are both on. If the container also holds a GA4 tag, every visit is counted twice: keep only one of the two.', 'lobbit-cookie-consent' )
			);
		}
		?>
		<form method="post" action="options.php">
			<?php settings_fields( Custcc_Settings::GROUP ); ?>
			<input type="hidden" name="<?php echo esc_attr( self::name( '_tab' ) ); ?>" value="integrations">

			<p><?php esc_html_e( 'Each service is loaded only when the visitor allows its category. Leave an ID empty to keep the service off. The cookies of a connected service are added to the Cookies tab by themselves.', 'lobbit-cookie-consent' ); ?></p>

			<h2><?php esc_html_e( 'Google', 'lobbit-cookie-consent' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="custcc-ga4-id"><?php esc_html_e( 'Google Analytics 4', 'lobbit-cookie-consent' ); ?></label></th>
					<td>
						<input type="text" id="custcc-ga4-id" class="regular-text code" name="<?php echo esc_attr( self::name( 'ga4_id' ) ); ?>" value="<?php echo esc_attr( $settings['ga4_id'] ); ?>" placeholder="G-XXXXXXXXXX" autocomplete="off" spellcheck="false">
						<p class="description"><?php esc_html_e( 'Measurement ID. Category: Statistics. The Analytics cookies last 13 months instead of 2 years.', 'lobbit-cookie-consent' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="custcc-gtm-id"><?php esc_html_e( 'Google Tag Manager', 'lobbit-cookie-consent' ); ?></label></th>
					<td>
						<input type="text" id="custcc-gtm-id" class="regular-text code" name="<?php echo esc_attr( self::name( 'gtm_id' ) ); ?>" value="<?php echo esc_attr( $settings['gtm_id'] ); ?>" placeholder="GTM-XXXXXXX" autocomplete="off" spellcheck="false">
						<p class="description">
							<?php
							printf(
								/* translators: %s: name of a dataLayer event */
								esc_html__( 'Container ID. The container is loaded after the first consent, to Statistics or to Marketing; its tags receive the Consent Mode state and the %s event at every choice.', 'lobbit-cookie-consent' ),
								'<code>custcc_consent_update</code>'
							);
							?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Consent Mode v2', 'lobbit-cookie-consent' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Consent Mode v2', 'lobbit-cookie-consent' ); ?></legend>
							<?php foreach ( $modes as $value => $mode ) : ?>
								<label>
									<input type="radio" name="<?php echo esc_attr( self::name( 'google_mode' ) ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( $settings['google_mode'], $value ); ?>>
									<?php echo esc_html( $mode[0] ); ?>
								</label>
								<p class="description"><?php echo esc_html( $mode[1] ); ?></p>
								<br>
							<?php endforeach; ?>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Advertising features', 'lobbit-cookie-consent' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( self::name( 'ga4_signals' ) ); ?>" value="1" <?php checked( $settings['ga4_signals'] ); ?>>
							<?php esc_html_e( 'Google Signals', 'lobbit-cookie-consent' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Lets Analytics join the visits with the Google accounts of the visitors. Off by default.', 'lobbit-cookie-consent' ); ?></p>
						<br>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( self::name( 'ads_personalized' ) ); ?>" value="1" <?php checked( $settings['ads_personalized'] ); ?>>
							<?php esc_html_e( 'Personalized ads', 'lobbit-cookie-consent' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'With consent to Marketing, lets Google use the data for remarketing and ad personalization. Off by default: ads are measured but not personalized.', 'lobbit-cookie-consent' ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Meta', 'lobbit-cookie-consent' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="custcc-pixel-id"><?php esc_html_e( 'Meta Pixel', 'lobbit-cookie-consent' ); ?></label></th>
					<td>
						<input type="text" id="custcc-pixel-id" class="regular-text code" name="<?php echo esc_attr( self::name( 'pixel_id' ) ); ?>" value="<?php echo esc_attr( $settings['pixel_id'] ); ?>" placeholder="123456789012345" autocomplete="off" spellcheck="false" inputmode="numeric">
						<p class="description"><?php esc_html_e( 'Pixel ID. Category: Marketing. Loaded only after consent.', 'lobbit-cookie-consent' ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Videos and embedded content', 'lobbit-cookie-consent' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Automatic blocking', 'lobbit-cookie-consent' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( self::name( 'block_embeds' ) ); ?>" value="1" <?php checked( $settings['block_embeds'] ); ?>>
							<?php esc_html_e( 'Block the videos and the other embedded content of known services until consent', 'lobbit-cookie-consent' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'YouTube, Vimeo and the other services of the catalog embedded in the pages, in the widgets or with the embed blocks. In their place the visitor sees a box of the same size that explains which cookies they use, with a button to allow them; the content appears at once, without reloading the page. On by default: switch it off only if another tool already blocks these embeds.', 'lobbit-cookie-consent' ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Custom scripts', 'lobbit-cookie-consent' ); ?></h2>
			<p><?php esc_html_e( 'Paste here the code of any other service, with its script tags. It stays inert in the page and runs only after consent to its category.', 'lobbit-cookie-consent' ); ?></p>
			<?php if ( ! $can_script ) : ?>
				<p><em><?php esc_html_e( 'Your user cannot save unfiltered HTML, so the code can only be read here.', 'lobbit-cookie-consent' ); ?></em></p>
			<?php endif; ?>
			<table class="form-table" role="presentation">
				<?php foreach ( Custcc_Settings::OPTIONAL_CATEGORIES as $category ) : ?>
					<tr>
						<th scope="row">
							<label for="custcc-scripts-<?php echo esc_attr( $category ); ?>"><?php echo esc_html( $categories[ $category ]['label'] ); ?></label>
						</th>
						<td>
							<textarea id="custcc-scripts-<?php echo esc_attr( $category ); ?>" class="large-text code" rows="6" name="<?php echo esc_attr( self::name( 'scripts_' . $category ) ); ?>" spellcheck="false"<?php echo $can_script ? '' : ' readonly'; ?>><?php echo esc_textarea( $settings[ 'scripts_' . $category ] ); ?></textarea>
							<p>
								<label for="custcc-clear-<?php echo esc_attr( $category ); ?>"><?php esc_html_e( 'Cookies to delete when this category is withdrawn', 'lobbit-cookie-consent' ); ?></label>
							</p>
							<textarea id="custcc-clear-<?php echo esc_attr( $category ); ?>" class="regular-text code" rows="3" name="<?php echo esc_attr( self::name( 'clear_' . $category ) ); ?>" spellcheck="false"><?php echo esc_textarea( $settings[ 'clear_' . $category ] ); ?></textarea>
							<p class="description">
								<?php
								printf(
									/* translators: 1: example of a cookie name pattern, 2: list of cookie names */
									esc_html__( 'One name per line; %1$s matches every name with that beginning. Already included: %2$s, and the cookies of this category listed in the Cookies tab.', 'lobbit-cookie-consent' ),
									'<code>prefix_*</code>',
									'<code>' . esc_html( implode( ', ', Custcc_Banner::CLEAR_ON_WITHDRAW[ $category ] ) ) . '</code>'
								);
								?>
							</p>
						</td>
					</tr>
				<?php endforeach; ?>
			</table>

			<h2><?php esc_html_e( 'Scripts added by the theme or by other plugins', 'lobbit-cookie-consent' ); ?></h2>
			<p><?php esc_html_e( 'Any script can be kept blocked until consent: change its type and say which category it belongs to. The address goes in data-src instead of src.', 'lobbit-cookie-consent' ); ?></p>
			<pre class="custcc-code"><code>&lt;script type="text/plain" data-custcc-category="statistics" data-src="https://example.com/tracker.js"&gt;&lt;/script&gt;
&lt;script type="text/plain" data-custcc-category="marketing"&gt; /* inline code */ &lt;/script&gt;</code></pre>
			<p>
				<?php
				printf(
					/* translators: %s: name of a PHP filter */
					esc_html__( 'For scripts enqueued by WordPress, developers can use the %s filter with the script handle and its category.', 'lobbit-cookie-consent' ),
					'<code>custcc_blocked_handles</code>'
				);
				?>
			</p>

			<?php submit_button(); ?>
		</form>
		<?php
	}

	/**
	 * Versions of what the plugin runs on: the first thing asked in a
	 * support request.
	 *
	 * @return array<string, string>
	 */
	private static function environment(): array {
		$theme = wp_get_theme();

		return array(
			__( 'Site', 'lobbit-cookie-consent' )          => home_url( '/' ),
			'Lobbit Cookie Consent'                        => CUSTCC_VERSION,
			'WordPress'                                    => get_bloginfo( 'version' ),
			'PHP'                                          => PHP_VERSION,
			__( 'Theme', 'lobbit-cookie-consent' )         => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
			__( 'Site language', 'lobbit-cookie-consent' ) => get_locale(),
			__( 'Active plugins', 'lobbit-cookie-consent' ) => (string) count( (array) get_option( 'active_plugins', array() ) ),
		);
	}

	/**
	 * Address of the "Ask for support" button: the contact form of the
	 * developer's site, already filled in with the request type, a subject and
	 * a message that carries the environment lines. The data travels in the
	 * URL fragment, which the browser never sends to the server; the form
	 * reads it with JavaScript. Nothing leaves the site until the visitor
	 * presses Send on that form.
	 *
	 * The site and the message follow the language of the admin: Italian for
	 * an Italian dashboard, English otherwise. The two messages are written
	 * here and not translated with __(), because they address the form of the
	 * developer, which speaks only those two languages, and because sites
	 * installed from the zip have no translation files.
	 *
	 * @param string[] $lines Environment lines, as in the box.
	 */
	private static function support_url( array $lines ): string {
		$italian = 0 === strpos( get_user_locale(), 'it' );
		$details = implode( "\n", $lines );

		$fields = array(
			'type'    => 'assistenza',
			'from'    => 'lobbit-cookie-consent',
			// The name of the plugin, so the request says at once what it is about.
			'subject' => 'Lobbit Cookie Consent',
			'message' => $italian
				? "Ciao,\n\ni dati del mio sito sono questi:\n\n" . $details . "\n\nHo questo problema: "
				: "Hi,\n\nthese are the details of my site:\n\n" . $details . "\n\nThe problem: ",
		);

		return self::AUTHOR_URL . ( $italian ? '/' : '/en/' ) . '#contatti&' . http_build_query( $fields, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * About tab: the plugin, who makes it and where to ask for help.
	 */
	private static function render_about_tab(): void {
		$environment = self::environment();
		$lines       = array();

		foreach ( $environment as $label => $value ) {
			$lines[] = $label . ': ' . $value;
		}
		?>
		<div class="custcc-columns custcc-about">
			<div class="custcc-card">
				<h2><?php esc_html_e( 'The plugin', 'lobbit-cookie-consent' ); ?></h2>
				<p>
					<?php
					printf(
						/* translators: %s: version number */
						esc_html__( 'Lobbit Cookie Consent, version %s.', 'lobbit-cookie-consent' ),
						'<strong>' . esc_html( CUSTCC_VERSION ) . '</strong>'
					);
					?>
				</p>
				<p><?php esc_html_e( 'A small cookie banner with a consent log, the scan of the cookies of the site and the Cookie Policy page generated from them, built around the GDPR and the guidelines of the Italian Garante.', 'lobbit-cookie-consent' ); ?></p>
				<p><?php esc_html_e( 'The page of the plugin explains what it does, with pictures, and tells what is coming next.', 'lobbit-cookie-consent' ); ?></p>
				<p><a class="button button-primary" href="<?php echo esc_url( self::PLUGIN_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the page of the plugin', 'lobbit-cookie-consent' ); ?></a></p>
			</div>

			<div class="custcc-card">
				<h2><?php esc_html_e( 'The developer', 'lobbit-cookie-consent' ); ?></h2>
				<p><?php esc_html_e( 'Lobbit Cookie Consent is designed and developed by Antonio Morlino, web developer.', 'lobbit-cookie-consent' ); ?></p>
				<p><?php esc_html_e( 'On the site you find the other projects, the services and the contact form.', 'lobbit-cookie-consent' ); ?></p>
				<p>
					<a class="button" href="<?php echo esc_url( self::AUTHOR_URL ); ?>" target="_blank" rel="noopener">antoniomorlino.com</a>
					<a class="button" href="<?php echo esc_url( self::CONTACT_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Contacts', 'lobbit-cookie-consent' ); ?></a>
				</p>
			</div>

			<div class="custcc-card">
				<h2><?php esc_html_e( 'Support', 'lobbit-cookie-consent' ); ?></h2>
				<p><?php esc_html_e( 'Something does not work, or a cookie is missing from the catalog? Write through the contact form of the site and say what you did and what you expected.', 'lobbit-cookie-consent' ); ?></p>
				<p><label for="custcc-environment"><?php esc_html_e( 'These lines say which versions the site runs. The button opens the form with them already in the message: you only describe the problem. Nothing is sent until you press Send on the form.', 'lobbit-cookie-consent' ); ?></label></p>
				<textarea id="custcc-environment" class="large-text code" rows="<?php echo esc_attr( (string) count( $lines ) ); ?>" readonly><?php echo esc_textarea( implode( "\n", $lines ) ); ?></textarea>
				<p class="custcc-support-actions">
					<?php // esc_attr(), not esc_url(): esc_url() drops the encoded line breaks (%0A) of the message. The address is built in support_url() with a fixed https scheme and every value encoded. ?>
					<a class="button button-primary" href="<?php echo esc_attr( self::support_url( $lines ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Ask for support', 'lobbit-cookie-consent' ); ?></a>
					<button type="button" class="button" data-custcc-copy="custcc-environment" data-custcc-copied="<?php esc_attr_e( 'Copied', 'lobbit-cookie-consent' ); ?>"><?php esc_html_e( 'Copy', 'lobbit-cookie-consent' ); ?></button>
				</p>
				<p class="description"><?php esc_html_e( 'Support covers how the plugin works. It is not legal advice: for the texts of your policies ask a lawyer.', 'lobbit-cookie-consent' ); ?></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Warnings about colors that are hard to tell apart. Every warning is
	 * printed, the admin script shows the ones that apply while the colors
	 * are being picked.
	 */
	private static function render_contrast(): void {
		$low   = Custcc_Settings::low_contrast();
		$pairs = Custcc_Settings::contrast_pairs();
		$texts = array(
			'text'   => __( 'The text is hard to read on the background.', 'lobbit-cookie-consent' ),
			'button' => __( 'The text of the buttons is hard to read on the buttons.', 'lobbit-cookie-consent' ),
			'edge'   => __( 'The buttons and the checkboxes are hard to tell from the background.', 'lobbit-cookie-consent' ),
		);
		?>
		<div id="custcc-contrast" class="notice notice-warning inline" aria-live="polite"<?php echo array() === $low ? ' hidden' : ''; ?>>
			<p><strong><?php esc_html_e( 'Low contrast', 'lobbit-cookie-consent' ); ?></strong></p>
			<ul class="ul-disc">
				<?php foreach ( $pairs as $key => $pair ) : ?>
					<li data-custcc-pair="<?php echo esc_attr( $pair[0] . ',' . $pair[1] . ',' . $pair[2] ); ?>"<?php echo isset( $low[ $key ] ) ? '' : ' hidden'; ?>>
						<?php echo esc_html( $texts[ $key ] ); ?>
						<?php
						printf(
							/* translators: 1: contrast ratio found, 2: minimum ratio */
							esc_html__( 'Ratio %1$s, at least %2$s is needed.', 'lobbit-cookie-consent' ),
							'<span class="custcc-ratio">' . esc_html( number_format_i18n( floor( ( $low[ $key ] ?? 0 ) * 10 ) / 10, 1 ) ) . '</span>:1',
							esc_html( number_format_i18n( $pair[2], 1 ) ) . ':1'
						);
						?>
					</li>
				<?php endforeach; ?>
			</ul>
			<p><?php esc_html_e( 'Visitors with weak sight or a phone in the sun may not be able to read the banner, and a choice that cannot be read is not a free choice.', 'lobbit-cookie-consent' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Consent log tab: one event or the list.
	 */
	private static function render_log_tab(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only values set by our own redirects and links.
		$event_id = isset( $_GET['event'] ) ? absint( $_GET['event'] ) : 0;

		if ( isset( $_GET['custcc_purged'] ) ) {
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %d: number of deleted rows */
						__( 'Consent log emptied: %d events deleted.', 'lobbit-cookie-consent' ),
						absint( $_GET['custcc_purged'] )
					)
				)
			);
		}

		if ( isset( $_GET['custcc_purge_error'] ) ) {
			printf(
				'<div class="notice notice-error is-dismissible"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %s: confirm word */
						__( 'Nothing was deleted: type %s to confirm.', 'lobbit-cookie-consent' ),
						self::CONFIRM_WORD
					)
				)
			);
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( $event_id ) {
			self::render_event( $event_id );

			return;
		}

		self::render_log_list();
	}

	/**
	 * Detail of one event, with the history of the same visitor.
	 *
	 * @param int $event_id Log row ID.
	 */
	private static function render_event( int $event_id ): void {
		$event = Custcc_Consent_Log::get( $event_id );
		$back  = self::url( array( 'tab' => 'log' ) );

		printf( '<p><a href="%s">&larr; %s</a></p>', esc_url( $back ), esc_html__( 'Back to the consent log', 'lobbit-cookie-consent' ) );

		if ( null === $event ) {
			printf( '<div class="notice notice-warning"><p>%s</p></div>', esc_html__( 'Event not found.', 'lobbit-cookie-consent' ) );

			return;
		}

		$actions = Custcc_Consent_Log::action_labels();
		$sources = Custcc_Consent_Log::source_labels();

		$fields = array(
			__( 'Event ID', 'lobbit-cookie-consent' )   => $event['id'],
			__( 'Consent ID', 'lobbit-cookie-consent' ) => $event['consent_id'],
			__( 'Date', 'lobbit-cookie-consent' )       => self::local_date( $event['created_at'] ) . ' (' . $event['created_at'] . ' UTC)',
			__( 'Action', 'lobbit-cookie-consent' )     => $actions[ $event['action'] ] ?? $event['action'],
			__( 'Made from', 'lobbit-cookie-consent' )  => $sources[ $event['source'] ] ?? $event['source'],
			__( 'Categories', 'lobbit-cookie-consent' ) => self::category_names( $event['categories'] ),
			__( 'Policy version', 'lobbit-cookie-consent' ) => $event['policy_version'],
			__( 'Version seen by the browser', 'lobbit-cookie-consent' ) => $event['client_version'],
			__( 'IP', 'lobbit-cookie-consent' )         => $event['ip'],
			__( 'Browser', 'lobbit-cookie-consent' )    => $event['user_agent'],
			__( 'Page', 'lobbit-cookie-consent' )       => $event['page_url'],
		);
		?>
		<h2><?php esc_html_e( 'Consent event', 'lobbit-cookie-consent' ); ?></h2>
		<table class="widefat striped custcc-detail">
			<tbody>
				<?php foreach ( $fields as $label => $value ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( $label ); ?></th>
						<td><?php echo '' === (string) $value ? '&mdash;' : esc_html( (string) $value ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'History of this consent ID', 'lobbit-cookie-consent' ); ?></h2>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Date', 'lobbit-cookie-consent' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Action', 'lobbit-cookie-consent' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Categories', 'lobbit-cookie-consent' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Policy version', 'lobbit-cookie-consent' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( Custcc_Consent_Log::history( $event['consent_id'] ) as $row ) : ?>
					<tr<?php echo (int) $row['id'] === $event_id ? ' class="custcc-current"' : ''; ?>>
						<td>
							<a href="<?php echo esc_url( self::url( array( 'tab' => 'log', 'event' => (int) $row['id'] ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound ?>"><?php echo esc_html( self::local_date( $row['created_at'] ) ); ?></a>
						</td>
						<td><?php echo esc_html( $actions[ $row['action'] ] ?? $row['action'] ); ?></td>
						<td><?php echo esc_html( self::category_names( $row['categories'] ) ); ?></td>
						<td><?php echo esc_html( $row['policy_version'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Log list with filters, export, purge and the log settings.
	 */
	private static function render_log_list(): void {
		require_once CUSTCC_DIR . 'admin/class-custcc-log-table.php';

		$filters   = self::log_filters();
		$settings  = Custcc_Settings::all();
		$on_delete = Custcc_Settings::on_delete();
		$table     = new Custcc_Log_Table( $filters );
		$table->prepare_items();

		$export_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'     => 'custcc_export_log',
					's'          => $filters['search'],
					'log_action' => $filters['action'],
					'category'   => $filters['category'],
					'date_from'  => $filters['date_from'],
					'date_to'    => $filters['date_to'],
				),
				admin_url( 'admin-post.php' )
			),
			'custcc_export_log'
		);

		$ip_modes = array(
			'truncated' => __( 'Truncated (last part removed)', 'lobbit-cookie-consent' ),
			'hash'      => __( 'Hashed (cannot be read back)', 'lobbit-cookie-consent' ),
			'none'      => __( 'Not stored', 'lobbit-cookie-consent' ),
		);
		?>
		<form method="get" class="custcc-filters">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
			<input type="hidden" name="tab" value="log">
			<label>
				<span><?php esc_html_e( 'Search', 'lobbit-cookie-consent' ); ?></span>
				<input type="search" name="s" value="<?php echo esc_attr( $filters['search'] ); ?>" placeholder="<?php esc_attr_e( 'Consent ID, page, browser, IP', 'lobbit-cookie-consent' ); ?>">
			</label>
			<label>
				<span><?php esc_html_e( 'From', 'lobbit-cookie-consent' ); ?></span>
				<input type="date" name="date_from" value="<?php echo esc_attr( $filters['date_from'] ); ?>">
			</label>
			<label>
				<span><?php esc_html_e( 'To', 'lobbit-cookie-consent' ); ?></span>
				<input type="date" name="date_to" value="<?php echo esc_attr( $filters['date_to'] ); ?>">
			</label>
			<label>
				<span><?php esc_html_e( 'Action', 'lobbit-cookie-consent' ); ?></span>
				<select name="log_action">
					<option value=""><?php esc_html_e( 'All', 'lobbit-cookie-consent' ); ?></option>
					<?php foreach ( Custcc_Consent_Log::action_labels() as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $filters['action'], $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label>
				<span><?php esc_html_e( 'Category', 'lobbit-cookie-consent' ); ?></span>
				<select name="category">
					<option value=""><?php esc_html_e( 'All', 'lobbit-cookie-consent' ); ?></option>
					<?php foreach ( Custcc_Settings::categories() as $value => $category ) : ?>
						<?php if ( ! $category['required'] ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $filters['category'], $value ); ?>><?php echo esc_html( $category['label'] ); ?></option>
						<?php endif; ?>
					<?php endforeach; ?>
				</select>
			</label>
			<?php submit_button( __( 'Filter', 'lobbit-cookie-consent' ), 'secondary', '', false ); ?>
			<a class="button-link" href="<?php echo esc_url( self::url( array( 'tab' => 'log' ) ) ); ?>"><?php esc_html_e( 'Reset', 'lobbit-cookie-consent' ); ?></a>
			<a class="button custcc-export" href="<?php echo esc_url( $export_url ); ?>"><?php esc_html_e( 'Export CSV', 'lobbit-cookie-consent' ); ?></a>
		</form>

		<?php $table->display(); ?>

		<div class="custcc-columns">
			<div class="custcc-card">
				<h2><?php esc_html_e( 'Log settings', 'lobbit-cookie-consent' ); ?></h2>
				<form method="post" action="options.php">
					<?php settings_fields( Custcc_Settings::GROUP ); ?>
					<input type="hidden" name="<?php echo esc_attr( self::name( '_tab' ) ); ?>" value="log">
					<p>
						<label for="custcc-retention"><?php esc_html_e( 'Delete events older than', 'lobbit-cookie-consent' ); ?></label>
						<input type="number" id="custcc-retention" class="small-text" min="1" max="120" name="<?php echo esc_attr( self::name( 'retention_months' ) ); ?>" value="<?php echo esc_attr( (string) $settings['retention_months'] ); ?>">
						<?php esc_html_e( 'months', 'lobbit-cookie-consent' ); ?>
					</p>
					<p class="description"><?php esc_html_e( 'Checked once a day. Keep the events at least as long as the choice lasts: they are the proof of consent.', 'lobbit-cookie-consent' ); ?></p>
					<p>
						<label for="custcc-ip-mode"><?php esc_html_e( 'IP address', 'lobbit-cookie-consent' ); ?></label>
						<select id="custcc-ip-mode" name="<?php echo esc_attr( self::name( 'ip_mode' ) ); ?>">
							<?php foreach ( $ip_modes as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['ip_mode'], $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
					<fieldset class="custcc-on-delete">
						<legend><?php esc_html_e( 'When the plugin is deleted', 'lobbit-cookie-consent' ); ?></legend>
						<?php foreach ( self::on_delete_choices() as $value => $choice ) : ?>
							<p>
								<label>
									<input type="radio" name="<?php echo esc_attr( self::name( 'on_delete' ) ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( $on_delete, $value ); ?>>
									<strong><?php echo esc_html( $choice[0] ); ?></strong>
								</label>
								<br><span class="description"><?php echo esc_html( $choice[1] ); ?></span>
							</p>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'Deactivating the plugin never deletes anything: the data goes only when the plugin is deleted from the Plugins screen. To update it there is no need to delete it.', 'lobbit-cookie-consent' ); ?></p>
					</fieldset>
					<?php submit_button( __( 'Save log settings', 'lobbit-cookie-consent' ), 'primary', 'submit', false ); ?>
				</form>
			</div>

			<div class="custcc-card custcc-card--danger">
				<h2><?php esc_html_e( 'Empty the log', 'lobbit-cookie-consent' ); ?></h2>
				<p><?php esc_html_e( 'Deletes every event. It cannot be undone: the log is the proof of the consents you collected, export it first.', 'lobbit-cookie-consent' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="custcc_purge_log">
					<?php wp_nonce_field( 'custcc_purge_log' ); ?>
					<p>
						<label for="custcc-confirm">
							<?php
							printf(
								/* translators: %s: confirm word */
								esc_html__( 'Type %s to confirm', 'lobbit-cookie-consent' ),
								'<code>' . esc_html( self::CONFIRM_WORD ) . '</code>'
							);
							?>
						</label><br>
						<input type="text" id="custcc-confirm" name="confirm_word" autocomplete="off" required>
					</p>
					<?php submit_button( __( 'Empty the log', 'lobbit-cookie-consent' ), 'delete', 'submit', false ); ?>
				</form>
			</div>
		</div>
		<?php
	}
}
