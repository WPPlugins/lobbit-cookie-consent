<?php
/**
 * Admin page: the Cookies tab (scan and list) and the Cookie Policy tab
 * (controller, page, version).
 *
 * @package Lobbit_Cookie_Consent
 */

defined( 'ABSPATH' ) || exit;

/**
 * Everything here is for users who can manage_options.
 */
final class Custcc_Admin_Cookies {

	/**
	 * Registers the hooks.
	 */
	public static function init(): void {
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_custcc_scan', array( __CLASS__, 'handle_scan' ) );
		add_action( 'admin_post_custcc_cookie_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_custcc_cookie_action', array( __CLASS__, 'handle_action' ) );
		add_action( 'admin_post_custcc_policy_page', array( __CLASS__, 'handle_page' ) );
		add_action( 'admin_post_custcc_policy_publish', array( __CLASS__, 'handle_publish' ) );
	}

	/**
	 * Registers the option of the data controller.
	 */
	public static function register_settings(): void {
		register_setting(
			Custcc_Controller::GROUP,
			Custcc_Controller::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Custcc_Controller', 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Stops the request unless it comes from an administrator.
	 */
	private static function guard(): void {
		if ( ! current_user_can( Custcc_Admin::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'lobbit-cookie-consent' ), 403 );
		}
	}

	/**
	 * Goes back to a tab with a message.
	 *
	 * @param string               $tab  Tab slug.
	 * @param array<string, mixed> $args Extra query arguments.
	 */
	private static function back( string $tab, array $args = array() ): void {
		wp_safe_redirect( Custcc_Admin::url( array_merge( array( 'tab' => $tab ), $args ) ) );
		exit;
	}

	/**
	 * Runs the scan.
	 */
	public static function handle_scan(): void {
		self::guard();
		check_admin_referer( 'custcc_scan' );

		// The script of the page fills the field; without JavaScript the browser source is skipped.
		$browser = ! empty( $_POST['browser_seen'] ) && isset( $_POST['browser_cookies'] ) ? sanitize_textarea_field( wp_unslash( $_POST['browser_cookies'] ) ) : null;

		Custcc_Scanner::run( $browser );

		if ( ! empty( $_POST['custcc_path'] ) ) {
			self::back(
				'policy',
				array(
					'wizard'     => 1,
					'step'       => 2,
					'custcc_msg' => 'scanned',
				)
			);
		}

		self::back( 'cookies', array( 'custcc_msg' => 'scanned' ) );
	}

	/**
	 * Saves the edit form: a new cookie or a changed one.
	 */
	public static function handle_save(): void {
		self::guard();
		check_admin_referer( 'custcc_cookie_save' );

		$name  = isset( $_POST['cookie_name'] ) ? sanitize_text_field( wp_unslash( $_POST['cookie_name'] ) ) : '';
		$input = array();

		foreach ( Custcc_Cookies::CUSTOM_FIELDS as $field ) {
			// Cleaned field by field in Custcc_Cookies::sanitize_custom().
			$input[ $field ] = isset( $_POST[ $field ] ) ? wp_unslash( $_POST[ $field ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}

		$saved = Custcc_Cookies::save_row( $name, $input );

		self::back( 'cookies', array( 'custcc_msg' => $saved ? 'saved' : 'bad_name' ) );
	}

	/**
	 * Row actions: leave out, take back, reset to the catalog, delete.
	 */
	public static function handle_action(): void {
		self::guard();
		check_admin_referer( 'custcc_cookie_action' );

		$name = isset( $_GET['cookie'] ) ? sanitize_text_field( wp_unslash( $_GET['cookie'] ) ) : '';
		$do   = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';

		if ( 'ignore' === $do || 'restore' === $do ) {
			Custcc_Cookies::set_ignored( $name, 'ignore' === $do );
		} elseif ( 'reset' === $do ) {
			Custcc_Cookies::save_row( $name, array() );
		} elseif ( 'delete' === $do ) {
			Custcc_Cookies::delete( $name );
		}

		self::back( 'cookies', array( 'custcc_msg' => 'saved' ) );
	}

	/**
	 * Creates the Cookie Policy page or puts the generated text in the
	 * linked one.
	 */
	public static function handle_page(): void {
		self::guard();
		check_admin_referer( 'custcc_policy_page' );

		// A page written by hand in the Banner tab stays as it is.
		if ( Custcc_Settings::hand_made_page( 'policy_page_id' ) ) {
			self::back( 'policy' );
		}

		$result = Custcc_Policy::create_page( ! empty( $_POST['replace'] ) );

		self::back( 'policy', array( 'custcc_msg' => is_wp_error( $result ) ? 'page_error' : 'page_done' ) );
	}

	/**
	 * Publishes a new policy version: every visitor is asked again.
	 */
	public static function handle_publish(): void {
		self::guard();
		check_admin_referer( 'custcc_policy_publish' );

		Custcc_Settings::bump_policy_version();

		self::back( 'policy', array( 'custcc_msg' => 'published' ) );
	}

	/**
	 * Messages on top of the page.
	 *
	 * @param string $tab Current tab.
	 */
	public static function notices( string $tab ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only message code set by our own redirects.
		$code = isset( $_GET['custcc_msg'] ) ? sanitize_key( wp_unslash( $_GET['custcc_msg'] ) ) : '';

		$messages = array(
			'scanned'       => array( 'success', __( 'Scan finished.', 'lobbit-cookie-consent' ) ),
			'saved'         => array( 'success', __( 'List of the cookies updated.', 'lobbit-cookie-consent' ) ),
			'bad_name'      => array( 'error', __( 'Nothing was saved: a cookie name can hold letters, numbers, dashes, dots and underscores, with a * at the end to match every name with that beginning.', 'lobbit-cookie-consent' ) ),
			'page_done'     => array( 'success', __( 'The Cookie Policy page is ready and linked to the banner.', 'lobbit-cookie-consent' ) ),
			'page_error'    => array( 'error', __( 'The page was not created: fill in name, address and email of the data controller first.', 'lobbit-cookie-consent' ) ),
			'privacy_done'  => array( 'success', __( 'The Privacy Policy page is ready: it is the privacy page of WordPress and the banner links to it.', 'lobbit-cookie-consent' ) ),
			'privacy_error' => array( 'error', __( 'The page was not created: save the data controller and answer the questions first.', 'lobbit-cookie-consent' ) ),
			'published'     => array( 'success', __( 'New policy version published: every visitor is asked again.', 'lobbit-cookie-consent' ) ),
		);

		if ( isset( $messages[ $code ] ) ) {
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $messages[ $code ][0] ), esc_html( $messages[ $code ][1] ) );
		}

		if ( Custcc_Cookies::has_pending() && 'policy' !== $tab ) {
			printf(
				'<div class="notice notice-warning custcc-pending"><p>%s <a href="%s">%s</a></p></div>',
				esc_html__( 'The cookies of the site changed in a way that needs a new consent.', 'lobbit-cookie-consent' ),
				esc_url( Custcc_Admin::url( array( 'tab' => 'policy' ) ) . '#custcc-version' ),
				esc_html__( 'See the changes and publish the new version', 'lobbit-cookie-consent' )
			);
		}

		$unknown = Custcc_Cookies::count_unknown();

		if ( $unknown && in_array( $tab, array( 'cookies', 'policy' ), true ) ) {
			printf(
				'<div class="notice notice-warning custcc-unknown"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %d: number of cookies */
						__( 'Cookies waiting for a category: %d. Until they have one they are not in the Cookie Policy.', 'lobbit-cookie-consent' ),
						$unknown
					)
				)
			);
		}
	}

	/**
	 * Names of the sources.
	 *
	 * @return array<string, string>
	 */
	private static function source_labels(): array {
		return array(
			'plugin'  => __( 'Plugins and settings', 'lobbit-cookie-consent' ),
			'server'  => __( 'Server', 'lobbit-cookie-consent' ),
			'browser' => __( 'Browser', 'lobbit-cookie-consent' ),
		);
	}

	/**
	 * Names of the states of a row.
	 *
	 * @return array<string, string>
	 */
	private static function status_labels(): array {
		return array(
			'known'   => __( 'Recognized', 'lobbit-cookie-consent' ),
			'manual'  => __( 'Classified by hand', 'lobbit-cookie-consent' ),
			'unknown' => __( 'To classify', 'lobbit-cookie-consent' ),
			'ignored' => __( 'Left out', 'lobbit-cookie-consent' ),
		);
	}

	/**
	 * Address of a row action.
	 *
	 * @param string $action One of ignore, restore, reset, delete.
	 * @param string $name   Cookie name.
	 * @return string
	 */
	private static function action_url( string $action, string $name ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'custcc_cookie_action',
					'do'     => $action,
					'cookie' => rawurlencode( $name ),
				),
				admin_url( 'admin-post.php' )
			),
			'custcc_cookie_action'
		);
	}

	/**
	 * Cookies tab.
	 */
	public static function render_cookies_tab(): void {
		$data       = Custcc_Cookies::data();
		$rows       = Custcc_Cookies::all();
		$scan       = $data['scan'];
		$categories = Custcc_Settings::categories();
		$sources    = self::source_labels();
		$statuses   = self::status_labels();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which row the form shows.
		$editing = isset( $_GET['edit'] ) ? sanitize_text_field( wp_unslash( $_GET['edit'] ) ) : '';
		$editing = isset( $rows[ $editing ] ) ? $editing : '';
		?>
		<p><?php esc_html_e( 'The list of the cookies the site uses. It feeds the Cookie Policy page and tells the banner which cookies to delete when a visitor withdraws a category.', 'lobbit-cookie-consent' ); ?></p>

		<div class="custcc-card custcc-card--wide custcc-scan">
			<h2><?php esc_html_e( 'Scan', 'lobbit-cookie-consent' ); ?></h2>
			<p><?php esc_html_e( 'The scan looks in three places: the active plugins and the services connected in the Integrations tab; the answers of the server to a few pages of the site, read like a new visitor; the cookies this browser holds for the site right now.', 'lobbit-cookie-consent' ); ?></p>
			<p class="description"><?php esc_html_e( 'For the best result, first visit the site in this browser and accept all the cookies in the banner, then come back and scan. Cookies saved under the address of another company (embedded videos, for example) are not visible to the site: they are listed from the catalog when their service is found in the pages.', 'lobbit-cookie-consent' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="custcc-scan-form">
				<input type="hidden" name="action" value="custcc_scan">
				<input type="hidden" name="browser_seen" value="">
				<textarea name="browser_cookies" hidden></textarea>
				<?php wp_nonce_field( 'custcc_scan' ); ?>
				<?php submit_button( $scan ? __( 'Scan again', 'lobbit-cookie-consent' ) : __( 'Scan now', 'lobbit-cookie-consent' ), 'primary', 'submit', false ); ?>
			</form>
			<?php if ( $scan ) : ?>
				<p class="custcc-scan-result">
					<?php
					printf(
						/* translators: 1: date and time, 2: number of pages, 3-5: number of cookies */
						esc_html__( 'Last scan: %1$s. Pages read: %2$d. Cookies found: %3$d from plugins and settings, %4$d from the server, %5$d from the browser.', 'lobbit-cookie-consent' ),
						esc_html( (string) wp_date( get_option( 'date_format' ) . ' H:i', (int) ( $scan['time'] ?? 0 ) ) ),
						(int) ( $scan['pages'] ?? 0 ),
						(int) ( $scan['counts']['plugin'] ?? 0 ),
						(int) ( $scan['counts']['server'] ?? 0 ),
						(int) ( $scan['counts']['browser'] ?? 0 )
					);
					?>
				</p>
				<?php if ( ! empty( $scan['errors'] ) ) : ?>
					<div class="notice notice-warning inline">
						<p><?php esc_html_e( 'Some pages could not be read by the server, so their cookies may be missing:', 'lobbit-cookie-consent' ); ?></p>
						<ul class="ul-disc">
							<?php foreach ( (array) $scan['errors'] as $error ) : ?>
								<li><?php echo esc_html( (string) $error ); ?></li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		</div>

		<h2><?php esc_html_e( 'Cookies of the site', 'lobbit-cookie-consent' ); ?></h2>
		<table class="widefat striped custcc-cookies">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Name', 'lobbit-cookie-consent' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Provider', 'lobbit-cookie-consent' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Category', 'lobbit-cookie-consent' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Purpose', 'lobbit-cookie-consent' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Duration', 'lobbit-cookie-consent' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Found by', 'lobbit-cookie-consent' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'lobbit-cookie-consent' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( ! $rows ) : ?>
					<tr class="no-items"><td colspan="7"><?php esc_html_e( 'No cookies yet: run the scan.', 'lobbit-cookie-consent' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $name => $row ) : ?>
					<?php
					$status = $row['ignored'] ? 'ignored' : $row['status'];
					$found  = array();

					foreach ( $row['sources'] as $source ) {
						$found[] = $sources[ $source ];
					}

					if ( $row['manual'] ) {
						$found[] = __( 'Added by hand', 'lobbit-cookie-consent' );
					}

					$edit_url = Custcc_Admin::url(
						array(
							'tab'  => 'cookies',
							'edit' => rawurlencode( $name ),
						)
					) . '#custcc-cookie-form';
					?>
					<tr class="custcc-row custcc-row--<?php echo esc_attr( $status ); ?>" data-cookie="<?php echo esc_attr( $name ); ?>">
						<td>
							<strong><code><?php echo esc_html( $name ); ?></code></strong>
							<div class="row-actions visible">
								<a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( 'unknown' === $row['status'] ? __( 'Classify', 'lobbit-cookie-consent' ) : __( 'Edit', 'lobbit-cookie-consent' ) ); ?></a>
								<?php if ( $row['in_catalog'] && $row['edited'] ) : ?>
									| <a href="<?php echo esc_url( self::action_url( 'reset', $name ) ); ?>"><?php esc_html_e( 'Back to the catalog values', 'lobbit-cookie-consent' ); ?></a>
								<?php endif; ?>
								<?php if ( $row['ignored'] ) : ?>
									| <a href="<?php echo esc_url( self::action_url( 'restore', $name ) ); ?>"><?php esc_html_e( 'Take back in', 'lobbit-cookie-consent' ); ?></a>
								<?php else : ?>
									| <a href="<?php echo esc_url( self::action_url( 'ignore', $name ) ); ?>"><?php esc_html_e( 'Leave out', 'lobbit-cookie-consent' ); ?></a>
								<?php endif; ?>
								<?php if ( ! $row['sources'] ) : ?>
									| <a class="custcc-delete" href="<?php echo esc_url( self::action_url( 'delete', $name ) ); ?>"><?php esc_html_e( 'Delete', 'lobbit-cookie-consent' ); ?></a>
								<?php endif; ?>
							</div>
						</td>
						<td>
							<?php echo esc_html( $row['provider'] ); ?>
							<br><span class="description"><?php echo esc_html( 'third' === $row['party'] ? __( 'Third party', 'lobbit-cookie-consent' ) : __( 'First party', 'lobbit-cookie-consent' ) ); ?></span>
						</td>
						<td><?php echo '' === $row['category'] ? '&mdash;' : esc_html( $categories[ $row['category'] ]['label'] ?? $row['category'] ); ?></td>
						<td><?php echo '' === $row['purpose'] ? '&mdash;' : esc_html( $row['purpose'] ); ?></td>
						<td><?php echo '' === $row['duration'] ? '&mdash;' : esc_html( $row['duration'] ); ?></td>
						<td><?php echo $found ? esc_html( implode( ', ', $found ) ) : esc_html__( 'Not found by the last scan', 'lobbit-cookie-consent' ); ?></td>
						<td><span class="custcc-pill custcc-pill--<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $statuses[ $status ] ); ?></span></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description"><?php esc_html_e( 'A cookie left out stays in this list but not in the Cookie Policy: use it for the cookies of other sites on the same domain. A name ending with * stands for all the names with that beginning.', 'lobbit-cookie-consent' ); ?></p>

		<?php
		self::render_cookie_form( '' !== $editing ? $rows[ $editing ] : null );
	}

	/**
	 * The form that adds a cookie or changes one.
	 *
	 * @param array<string, mixed>|null $row The row to change, or null to add one.
	 */
	private static function render_cookie_form( ?array $row ): void {
		$categories = Custcc_Settings::categories();
		$own        = null === $row || Custcc_Catalog::SITE === $row['provider_key'];

		$value = static function ( string $key ) use ( $row ): string {
			return null === $row ? '' : (string) $row[ $key ];
		};
		?>
		<div class="custcc-card custcc-card--wide" id="custcc-cookie-form">
			<h2>
				<?php
				if ( null === $row ) {
					esc_html_e( 'Add a cookie by hand', 'lobbit-cookie-consent' );
				} else {
					/* translators: %s: cookie name */
					printf( esc_html__( 'Edit %s', 'lobbit-cookie-consent' ), '<code>' . esc_html( $row['name'] ) . '</code>' );
				}
				?>
			</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="custcc_cookie_save">
				<?php wp_nonce_field( 'custcc_cookie_save' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="custcc-cookie-name"><?php esc_html_e( 'Name', 'lobbit-cookie-consent' ); ?></label></th>
						<td>
							<input type="text" id="custcc-cookie-name" class="regular-text code" name="cookie_name" value="<?php echo esc_attr( $value( 'name' ) ); ?>" maxlength="65" required spellcheck="false" autocomplete="off"<?php echo null === $row ? '' : ' readonly'; ?>>
							<?php if ( null === $row ) : ?>
								<p class="description">
									<?php
									printf(
										/* translators: %s: example of a cookie name pattern */
										esc_html__( 'As it appears in the browser. %s matches every name with that beginning.', 'lobbit-cookie-consent' ),
										'<code>prefix_*</code>'
									);
									?>
								</p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="custcc-cookie-category"><?php esc_html_e( 'Category', 'lobbit-cookie-consent' ); ?></label></th>
						<td>
							<select id="custcc-cookie-category" name="category" required>
								<option value=""><?php esc_html_e( '— Choose —', 'lobbit-cookie-consent' ); ?></option>
								<?php foreach ( $categories as $slug => $category ) : ?>
									<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $value( 'category' ), $slug ); ?>><?php echo esc_html( $category['label'] ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Necessary means needed for the site to work or for something the visitor asked for. A cookie that measures or profiles the visitors is necessary only in the narrow cases allowed by the Garante guidelines: aggregate statistics only, IP address masked, no use by the provider for its own purposes. Google Analytics and similar services do not meet them as they come.', 'lobbit-cookie-consent' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="custcc-cookie-purpose"><?php esc_html_e( 'Purpose', 'lobbit-cookie-consent' ); ?></label></th>
						<td>
							<textarea id="custcc-cookie-purpose" class="large-text" rows="2" name="purpose"><?php echo esc_textarea( $value( 'purpose' ) ); ?></textarea>
							<p class="description"><?php esc_html_e( 'What it is for, in plain words: visitors read it in the Cookie Policy.', 'lobbit-cookie-consent' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="custcc-cookie-duration"><?php esc_html_e( 'Duration', 'lobbit-cookie-consent' ); ?></label></th>
						<td><input type="text" id="custcc-cookie-duration" class="regular-text" name="duration" value="<?php echo esc_attr( $value( 'duration' ) ); ?>" placeholder="<?php esc_attr_e( 'Session', 'lobbit-cookie-consent' ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="custcc-cookie-party"><?php esc_html_e( 'Type', 'lobbit-cookie-consent' ); ?></label></th>
						<td>
							<select id="custcc-cookie-party" name="party">
								<option value="first" <?php selected( 'third' !== $value( 'party' ) ); ?>><?php esc_html_e( 'First party', 'lobbit-cookie-consent' ); ?></option>
								<option value="third" <?php selected( 'third' === $value( 'party' ) ); ?>><?php esc_html_e( 'Third party', 'lobbit-cookie-consent' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'First party when it is saved under the address of this site, third party when under the address of another company.', 'lobbit-cookie-consent' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="custcc-cookie-provider"><?php esc_html_e( 'Provider', 'lobbit-cookie-consent' ); ?></label></th>
						<td>
							<input type="text" id="custcc-cookie-provider" class="regular-text" name="provider" value="<?php echo esc_attr( $own ? '' : $value( 'provider' ) ); ?>" placeholder="<?php echo esc_attr( Custcc_Cookies::site_name() ); ?>">
							<p class="description"><?php esc_html_e( 'The company behind the service that uses the cookie. Leave it empty when it is the site itself.', 'lobbit-cookie-consent' ); ?></p>
							<p>
								<label for="custcc-cookie-provider-url"><?php esc_html_e( 'Privacy policy of the provider', 'lobbit-cookie-consent' ); ?></label><br>
								<input type="url" id="custcc-cookie-provider-url" class="regular-text code" name="provider_url" value="<?php echo esc_attr( $own ? '' : $value( 'provider_url' ) ); ?>" placeholder="https://">
							</p>
							<label>
								<input type="checkbox" name="transfer" value="other" <?php checked( ! $own && 'none' !== $value( 'transfer' ) ); ?>>
								<?php esc_html_e( 'The provider can transfer the data outside the European Economic Area', 'lobbit-cookie-consent' ); ?>
							</label>
						</td>
					</tr>
				</table>
				<?php submit_button( null === $row ? __( 'Add the cookie', 'lobbit-cookie-consent' ) : __( 'Save the cookie', 'lobbit-cookie-consent' ), 'primary', 'submit', false ); ?>
				<?php if ( null !== $row ) : ?>
					<a class="button-link custcc-cancel" href="<?php echo esc_url( Custcc_Admin::url( array( 'tab' => 'cookies' ) ) ); ?>"><?php esc_html_e( 'Cancel', 'lobbit-cookie-consent' ); ?></a>
				<?php endif; ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Cookie Policy tab: the guided path until the page is made, then a
	 * summary with the page and the way back into the path.
	 */
	public static function render_policy_tab(): void {
		$page_id   = (int) Custcc_Settings::get( 'policy_page_id' );
		$page      = $page_id ? get_post( $page_id ) : null;
		$page      = $page instanceof WP_Post && 'trash' !== $page->post_status ? $page : null;
		$generated = null !== $page && Custcc_Policy::is_generated_page( $page_id );
		?>
		<div class="notice notice-info inline">
			<p><?php esc_html_e( 'The text is generated from the list of the cookies and from the data of the controller, following articles 12 and 13 GDPR and the cookie guidelines of the Italian Garante. It is a careful starting point, not legal advice: read it, and ask a lawyer when the site does more than the plugin can see.', 'lobbit-cookie-consent' ); ?></p>
		</div>

		<?php
		if ( null !== $page && ! $generated ) {
			self::render_hand_made_page( $page );
			self::render_policy_version();

			return;
		}

		if ( $generated && ! Custcc_Admin::wizard_requested() ) {
			self::render_policy_summary( $page );
		} else {
			self::render_policy_path( $page, $generated );
		}
		?>
		<p class="description">
			<?php
			printf(
				/* translators: 1: block name, 2 and 3: shortcodes */
				esc_html__( 'In any other page you can use the %1$s block, the shortcode %2$s for the whole policy or %3$s for the tables of the cookies alone.', 'lobbit-cookie-consent' ),
				'<strong>' . esc_html__( 'Cookie Policy', 'lobbit-cookie-consent' ) . '</strong>',
				'<code>[' . esc_html( Custcc_Policy::SHORTCODE ) . ']</code>',
				'<code>[' . esc_html( Custcc_Policy::TABLE_SHORTCODE ) . ']</code>'
			);
			?>
		</p>

		<?php
		Custcc_Admin::render_page_space_form();
		self::render_policy_version();
	}

	/**
	 * A page written by hand was chosen in the Banner tab: no guided setup,
	 * only why and how to get it back.
	 *
	 * @param WP_Post $page The page chosen in the Banner tab.
	 */
	private static function render_hand_made_page( WP_Post $page ): void {
		?>
		<div class="notice notice-error inline custcc-hand-made-page">
			<p>
				<strong>
					<?php
					printf(
						/* translators: %s: page title */
						esc_html__( 'The banner links to the page %s, written by hand: the guided setup of the Cookie Policy is off.', 'lobbit-cookie-consent' ),
						'<em>' . esc_html( get_the_title( $page ) ) . '</em>'
					);
					?>
				</strong>
			</p>
			<p><?php esc_html_e( 'This is strongly discouraged. Only the plugin knows which cookies the site really sets, the technical ones included, and keeps the policy in step with the list by itself; a page written by hand gets old at the first new plugin or service. Keep it only if you know exactly what you are doing.', 'lobbit-cookie-consent' ); ?></p>
			<p>
				<?php esc_html_e( 'If you want the plugin to generate the Cookie Policy, do not choose the page in the Banner tab: set the Cookie Policy page to "No link", save, and come back here.', 'lobbit-cookie-consent' ); ?>
				<a href="<?php echo esc_url( Custcc_Admin::url( array( 'tab' => 'banner' ) ) . '#custcc-policy-page' ); ?>"><?php esc_html_e( 'Open the Banner tab', 'lobbit-cookie-consent' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * The page made at the end of the path: view, edit, or go through the
	 * path again.
	 *
	 * @param WP_Post $page The Cookie Policy page.
	 */
	private static function render_policy_summary( WP_Post $page ): void {
		?>
		<div class="custcc-card custcc-card--wide" id="custcc-policy-page">
			<h2><?php esc_html_e( 'Cookie Policy page', 'lobbit-cookie-consent' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: %s: page title */
					esc_html__( 'The page %s shows the generated policy and is linked to the banner. It follows the list of the cookies by itself: there is nothing to update.', 'lobbit-cookie-consent' ),
					'<strong>' . esc_html( get_the_title( $page ) ) . '</strong>'
				);
				?>
			</p>
			<p>
				<a class="button" href="<?php echo esc_url( (string) get_permalink( $page ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View the page', 'lobbit-cookie-consent' ); ?></a>
				<a class="button" href="<?php echo esc_url( (string) get_edit_post_link( $page->ID ) ); ?>"><?php esc_html_e( 'Edit the page', 'lobbit-cookie-consent' ); ?></a>
				<a class="button custcc-wizard-again" href="<?php echo esc_url( Custcc_Admin::wizard_url( 'policy' ) ); ?>"><?php esc_html_e( 'Repeat the guided setup', 'lobbit-cookie-consent' ); ?></a>
			</p>
			<?php Custcc_Admin::page_title_note(); ?>
		</div>
		<?php
	}

	/**
	 * The guided path: data controller, cookies, page. Each step is its own
	 * request, so the forms of the controller and of the scan stay the
	 * ones of their tabs.
	 *
	 * @param WP_Post|null $page      The page linked to the banner, if any: only a generated one gets here.
	 * @param bool         $generated True when it already shows the generated policy.
	 */
	private static function render_policy_path( ?WP_Post $page, bool $generated ): void {
		$complete = Custcc_Controller::is_complete();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which step the page opens on.
		$step  = isset( $_GET['step'] ) ? min( 3, max( 1, absint( $_GET['step'] ) ) ) : 1;
		$steps = array(
			1 => __( 'Data controller', 'lobbit-cookie-consent' ),
			2 => __( 'Cookies of the site', 'lobbit-cookie-consent' ),
			3 => __( 'Page', 'lobbit-cookie-consent' ),
		);
		$url   = static function ( int $number ): string {
			return Custcc_Admin::url(
				array(
					'tab'    => 'policy',
					'wizard' => 1,
					'step'   => $number,
				)
			);
		};
		$back  = static function ( int $number ) use ( $url ): void {
			echo '<a class="button" href="' . esc_url( $url( $number ) ) . '">' . esc_html__( 'Back', 'lobbit-cookie-consent' ) . '</a>';
		};
		?>
		<?php if ( $generated ) : ?>
			<div class="notice notice-info inline custcc-wizard-repeat">
				<p>
					<?php esc_html_e( 'You are going through the guided setup again. At the end the generated text goes back into the same page; if it was changed by hand, WordPress keeps the old text in the revisions of the page.', 'lobbit-cookie-consent' ); ?>
					<a href="<?php echo esc_url( Custcc_Admin::url( array( 'tab' => 'policy' ) ) ); ?>"><?php esc_html_e( 'Cancel', 'lobbit-cookie-consent' ); ?></a>
				</p>
			</div>
		<?php endif; ?>

		<div class="custcc-wizard custcc-policy-path" data-step="<?php echo esc_attr( (string) $step ); ?>">
			<ol class="custcc-steps">
				<?php foreach ( $steps as $number => $label ) : ?>
					<li>
						<a href="<?php echo esc_url( $url( $number ) ); ?>"<?php echo $number === $step ? ' class="custcc-steps-current" aria-current="step"' : ''; ?>><?php echo esc_html( $label ); ?></a>
					</li>
				<?php endforeach; ?>
			</ol>

			<?php if ( 1 === $step ) : ?>
				<form method="post" action="options.php" class="custcc-step" id="custcc-policy-step-1">
					<h2><?php echo esc_html( '1. ' . $steps[1] ); ?></h2>
					<p><?php esc_html_e( 'Who answers for the personal data collected by the site. The same data is used by the Privacy Policy: check it and save.', 'lobbit-cookie-consent' ); ?></p>
					<?php settings_fields( Custcc_Controller::GROUP ); ?>
					<?php // After the save WordPress comes back to the address in the last of these fields: the next step. ?>
					<input type="hidden" name="_wp_http_referer" value="<?php echo esc_attr( $url( 2 ) ); ?>">
					<?php Custcc_Admin_Privacy::controller_fields(); ?>
					<p class="custcc-step-actions">
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Save and continue', 'lobbit-cookie-consent' ); ?></button>
					</p>
				</form>
			<?php elseif ( 2 === $step ) : ?>
				<?php
				$data       = Custcc_Cookies::data();
				$scan       = $data['scan'];
				$categories = Custcc_Settings::categories();
				$counts     = array_fill_keys( array_keys( $categories ), 0 );

				foreach ( Custcc_Cookies::published_rows() as $row ) {
					if ( isset( $counts[ $row['category'] ] ) ) {
						++$counts[ $row['category'] ];
					}
				}
				?>
				<div class="custcc-step" id="custcc-policy-step-2">
					<h2><?php echo esc_html( '2. ' . $steps[2] ); ?></h2>
					<p><?php esc_html_e( 'The policy lists the cookies the site uses. Scan the site to find them; for the best result, first visit the site in this browser and accept all the cookies in the banner.', 'lobbit-cookie-consent' ); ?></p>
					<?php if ( $scan ) : ?>
						<p>
							<?php
							printf(
								/* translators: %s: date and time */
								esc_html__( 'Last scan: %s.', 'lobbit-cookie-consent' ),
								esc_html( (string) wp_date( get_option( 'date_format' ) . ' H:i', (int) ( $scan['time'] ?? 0 ) ) )
							);
							?>
						</p>
						<ul class="ul-disc custcc-path-counts">
							<?php foreach ( $categories as $slug => $category ) : ?>
								<li>
									<?php
									printf(
										/* translators: 1: category name, 2: number of cookies */
										esc_html__( '%1$s: %2$d', 'lobbit-cookie-consent' ),
										esc_html( $category['label'] ),
										(int) $counts[ $slug ]
									);
									?>
								</li>
							<?php endforeach; ?>
						</ul>
						<p><a href="<?php echo esc_url( Custcc_Admin::url( array( 'tab' => 'cookies' ) ) ); ?>"><?php esc_html_e( 'Review or correct the list in the Cookies tab', 'lobbit-cookie-consent' ); ?></a></p>
					<?php else : ?>
						<p><em><?php esc_html_e( 'The site was never scanned.', 'lobbit-cookie-consent' ); ?></em></p>
					<?php endif; ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="custcc-scan-form" class="custcc-step-actions">
						<input type="hidden" name="action" value="custcc_scan">
						<input type="hidden" name="custcc_path" value="1">
						<input type="hidden" name="browser_seen" value="">
						<textarea name="browser_cookies" hidden></textarea>
						<?php wp_nonce_field( 'custcc_scan' ); ?>
						<?php $back( 1 ); ?>
						<?php submit_button( $scan ? __( 'Scan again', 'lobbit-cookie-consent' ) : __( 'Scan now', 'lobbit-cookie-consent' ), $scan ? 'secondary' : 'primary', 'submit', false ); ?>
						<?php if ( $scan ) : ?>
							<a class="button button-primary" href="<?php echo esc_url( $url( 3 ) ); ?>"><?php esc_html_e( 'Continue', 'lobbit-cookie-consent' ); ?></a>
						<?php endif; ?>
					</form>
				</div>
			<?php else : ?>
				<div class="custcc-step" id="custcc-policy-step-3">
					<h2><?php echo esc_html( '3. ' . $steps[3] ); ?></h2>
					<?php if ( $generated ) : ?>
						<p>
							<?php
							printf(
								/* translators: %s: page title */
								esc_html__( 'The generated text goes back into the page %s, at the same address, still linked to the banner.', 'lobbit-cookie-consent' ),
								'<strong>' . esc_html( get_the_title( $page ) ) . '</strong>'
							);
							?>
						</p>
					<?php else : ?>
						<p><?php esc_html_e( 'The plugin creates a published page called "Cookie Policy" with the generated text and links it to the banner.', 'lobbit-cookie-consent' ); ?></p>
					<?php endif; ?>
					<?php if ( ! $complete ) : ?>
						<p><em><?php esc_html_e( 'Save name, address and email of the data controller first.', 'lobbit-cookie-consent' ); ?></em> <a href="<?php echo esc_url( $url( 1 ) ); ?>"><?php esc_html_e( 'Go to step 1', 'lobbit-cookie-consent' ); ?></a></p>
					<?php endif; ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="custcc-page-form" class="custcc-step-actions">
						<input type="hidden" name="action" value="custcc_policy_page">
						<?php wp_nonce_field( 'custcc_policy_page' ); ?>
						<?php $back( 2 ); ?>
						<?php if ( $generated ) : ?>
							<?php submit_button( __( 'Update the Cookie Policy page', 'lobbit-cookie-consent' ), 'primary', 'replace', false, $complete ? array() : array( 'disabled' => 'disabled' ) ); ?>
						<?php else : ?>
							<?php submit_button( __( 'Create the Cookie Policy page', 'lobbit-cookie-consent' ), 'primary', 'create', false, $complete ? array() : array( 'disabled' => 'disabled' ) ); ?>
						<?php endif; ?>
					</form>
					<?php Custcc_Admin::page_title_note(); ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Version of the policy, changes waiting for a new consent and the
	 * published versions.
	 */
	private static function render_policy_version(): void {
		$policy     = Custcc_Settings::policy();
		$pending    = Custcc_Cookies::pending();
		$categories = Custcc_Settings::categories();
		?>
		<h2 id="custcc-version"><?php esc_html_e( 'Policy version', 'lobbit-cookie-consent' ); ?></h2>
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
		<?php if ( Custcc_Cookies::has_pending() ) : ?>
			<div class="custcc-card custcc-card--wide custcc-card--warning custcc-pending-box">
				<h3><?php esc_html_e( 'Changes that need a new consent', 'lobbit-cookie-consent' ); ?></h3>
				<p><?php esc_html_e( 'Since this version was published the site uses something the visitors were not asked about:', 'lobbit-cookie-consent' ); ?></p>
				<ul class="ul-disc">
					<?php foreach ( $pending['cookies'] as $cookie => $category ) : ?>
						<li>
							<?php
							printf(
								/* translators: 1: cookie name, 2: category name */
								esc_html__( 'cookie %1$s in the %2$s category', 'lobbit-cookie-consent' ),
								'<code>' . esc_html( (string) $cookie ) . '</code>',
								esc_html( $categories[ $category ]['label'] ?? $category )
							);
							?>
						</li>
					<?php endforeach; ?>
					<?php foreach ( $pending['providers'] as $provider ) : ?>
						<li>
							<?php
							/* translators: %s: company name */
							printf( esc_html__( 'new company involved: %s', 'lobbit-cookie-consent' ), '<strong>' . esc_html( $provider ) . '</strong>' );
							?>
						</li>
					<?php endforeach; ?>
				</ul>
				<p><?php esc_html_e( 'The Cookie Policy page already shows the new list. Publishing the new version makes the banner ask every visitor again; until then the choices already given stay valid, also for the new cookies of a category they accepted.', 'lobbit-cookie-consent' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="custcc-publish-form">
					<input type="hidden" name="action" value="custcc_policy_publish">
					<?php wp_nonce_field( 'custcc_policy_publish' ); ?>
					<?php
					submit_button(
						/* translators: %d: version number */
						sprintf( __( 'Publish version %d and ask for consent again', 'lobbit-cookie-consent' ), $policy['version'] + 1 ),
						'primary',
						'submit',
						false
					);
					?>
				</form>
			</div>
		<?php else : ?>
			<p><?php esc_html_e( 'Nothing changed in a way that needs a new consent. When a new optional cookie or a new company appears in the list, the plugin proposes a new version here; removed cookies and changes among the necessary ones only update the date shown in the policy.', 'lobbit-cookie-consent' ); ?></p>
		<?php endif; ?>

		<?php
		$history = Custcc_Cookies::history();

		if ( $history ) :
			?>
			<h3><?php esc_html_e( 'Published versions', 'lobbit-cookie-consent' ); ?></h3>
			<p class="description"><?php esc_html_e( 'A copy of the list each version was published with: together with the consent log it shows what the visitors were told when they chose.', 'lobbit-cookie-consent' ); ?></p>
			<?php foreach ( $history as $entry ) : ?>
				<details class="custcc-history">
					<summary>
						<?php
						printf(
							/* translators: 1: version number, 2: date, 3: number of cookies */
							esc_html__( 'Version %1$s, %2$s: %3$d cookies', 'lobbit-cookie-consent' ),
							esc_html( (string) ( $entry['version'] ?? '' ) ),
							esc_html( date_i18n( get_option( 'date_format' ), strtotime( (string) ( $entry['date'] ?? '' ) ) ) ),
							count( (array) ( $entry['cookies'] ?? array() ) )
						);
						?>
					</summary>
					<table class="widefat striped">
						<tbody>
							<?php foreach ( (array) ( $entry['cookies'] ?? array() ) as $cookie ) : ?>
								<tr>
									<td><code><?php echo esc_html( (string) ( $cookie['name'] ?? '' ) ); ?></code></td>
									<td><?php echo esc_html( $categories[ $cookie['category'] ?? '' ]['label'] ?? '' ); ?></td>
									<td><?php echo esc_html( (string) ( $cookie['provider'] ?? '' ) ); ?></td>
									<td><?php echo esc_html( (string) ( $cookie['purpose'] ?? '' ) ); ?></td>
									<td><?php echo esc_html( (string) ( $cookie['duration'] ?? '' ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</details>
			<?php endforeach; ?>
			<?php
		endif;
	}
}
