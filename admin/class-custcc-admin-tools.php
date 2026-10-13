<?php
/**
 * Admin page: the Tools tab, with the export and the import of the
 * configuration.
 *
 * @package Lobbit_Cookie_Consent
 */

defined( 'ABSPATH' ) || exit;

/**
 * The import goes in two steps: the file is read and kept for a while, the
 * admin sees what would change and confirms the sections to write.
 */
final class Custcc_Admin_Tools {

	const TRANSIENT = 'custcc_import_';
	const LIFETIME  = 900;

	/**
	 * Registers the hooks.
	 */
	public static function init(): void {
		add_action( 'admin_post_custcc_export_settings', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_custcc_import_check', array( __CLASS__, 'handle_check' ) );
		add_action( 'admin_post_custcc_import_apply', array( __CLASS__, 'handle_apply' ) );
		add_action( 'admin_post_custcc_import_cancel', array( __CLASS__, 'handle_cancel' ) );
	}

	/**
	 * Key of the file kept for the current user.
	 *
	 * @return string
	 */
	private static function key(): string {
		return self::TRANSIENT . get_current_user_id();
	}

	/**
	 * Stops users who cannot manage the plugin and checks the nonce.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( string $action ): void {
		if ( ! current_user_can( Custcc_Admin::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'lobbit-cookie-consent' ), 403 );
		}

		check_admin_referer( $action );
	}

	/**
	 * Section slugs sent by a form.
	 *
	 * @return string[]
	 */
	private static function posted_sections(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard() by the caller.
		$raw = isset( $_POST['sections'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['sections'] ) ) : array();

		return array_values( array_intersect( array_keys( Custcc_Transfer::sections() ), $raw ) );
	}

	/**
	 * Back to the Tools tab.
	 *
	 * @param array<string, mixed> $args Extra query arguments.
	 */
	private static function back( array $args = array() ): void {
		wp_safe_redirect( Custcc_Admin::url( array_merge( array( 'tab' => 'tools' ), $args ) ) );
		exit;
	}

	/**
	 * Sends the chosen sections as a JSON download.
	 */
	public static function handle_export(): void {
		self::guard( 'custcc_export_settings' );

		$sections = self::posted_sections();

		if ( array() === $sections ) {
			self::back( array( 'custcc_msg' => 'export_empty' ) );
		}

		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$name = 'lobbit-cookie-consent-' . sanitize_file_name( $host ) . '-' . gmdate( 'Y-m-d' ) . '.json';

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );

		echo wp_json_encode( Custcc_Transfer::export( $sections ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}

	/**
	 * Reads the uploaded file and keeps it for the preview.
	 */
	public static function handle_check(): void {
		self::guard( 'custcc_import_check' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- nonce checked in guard(); the upload array is checked field by field below.
		$file = isset( $_FILES['custcc_file'] ) && is_array( $_FILES['custcc_file'] ) ? $_FILES['custcc_file'] : array();
		$tmp  = (string) ( $file['tmp_name'] ?? '' );

		if ( UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			self::back( array( 'custcc_msg' => 'import_nofile' ) );
		}

		if ( (int) ( $file['size'] ?? 0 ) > Custcc_Transfer::MAX_SIZE ) {
			self::back( array( 'custcc_msg' => 'import_custcc_too_big' ) );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading the uploaded temporary file.
		$parsed = Custcc_Transfer::parse( (string) file_get_contents( $tmp ) );

		if ( is_wp_error( $parsed ) ) {
			self::back( array( 'custcc_msg' => 'import_' . $parsed->get_error_code() ) );
		}

		set_transient( self::key(), $parsed, self::LIFETIME );

		self::back();
	}

	/**
	 * Writes the sections the admin confirmed.
	 */
	public static function handle_apply(): void {
		self::guard( 'custcc_import_apply' );

		$file = get_transient( self::key() );

		if ( ! is_array( $file ) ) {
			self::back( array( 'custcc_msg' => 'import_expired' ) );
		}

		$sections = self::posted_sections();

		if ( array() === $sections ) {
			self::back( array( 'custcc_msg' => 'import_none' ) );
		}

		$done = Custcc_Transfer::import( $file, $sections );
		delete_transient( self::key() );

		self::back(
			array(
				'custcc_msg'      => 'imported',
				'custcc_sections' => implode( ',', $done ),
			)
		);
	}

	/**
	 * Drops the file kept for the preview.
	 */
	public static function handle_cancel(): void {
		self::guard( 'custcc_import_cancel' );

		delete_transient( self::key() );

		self::back();
	}

	/**
	 * Messages of the tab.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function messages(): array {
		return array(
			'export_empty'             => array( 'error', __( 'Choose at least one part to export.', 'lobbit-cookie-consent' ) ),
			'import_nofile'            => array( 'error', __( 'No file was received: choose the JSON file exported from the plugin.', 'lobbit-cookie-consent' ) ),
			'import_custcc_too_big'    => array( 'error', __( 'The file is too big for an export of this plugin.', 'lobbit-cookie-consent' ) ),
			'import_custcc_not_export' => array( 'error', __( 'This is not an export file of Lobbit Cookie Consent.', 'lobbit-cookie-consent' ) ),
			'import_custcc_newer'      => array( 'error', __( 'The file comes from a newer version of the plugin: update the plugin on this site first.', 'lobbit-cookie-consent' ) ),
			'import_custcc_empty'      => array( 'error', __( 'The file holds nothing this plugin can import.', 'lobbit-cookie-consent' ) ),
			'import_expired'           => array( 'error', __( 'The file is no longer available: upload it again.', 'lobbit-cookie-consent' ) ),
			'import_none'              => array( 'error', __( 'Nothing was imported: choose at least one part.', 'lobbit-cookie-consent' ) ),
		);
	}

	/**
	 * Prints the tab.
	 */
	public static function render_tab(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only values set by our own redirects.
		$code = isset( $_GET['custcc_msg'] ) ? sanitize_key( wp_unslash( $_GET['custcc_msg'] ) ) : '';
		$done = isset( $_GET['custcc_sections'] ) ? array_intersect_key( Custcc_Transfer::sections(), array_flip( explode( ',', sanitize_text_field( wp_unslash( $_GET['custcc_sections'] ) ) ) ) ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$messages = self::messages();

		if ( isset( $messages[ $code ] ) ) {
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $messages[ $code ][0] ), esc_html( $messages[ $code ][1] ) );
		}

		if ( 'imported' === $code && array() !== $done ) {
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p><ul class="ul-disc"><li>%s</li></ul></div>',
				esc_html__( 'Import done. Written:', 'lobbit-cookie-consent' ),
				implode( '</li><li>', array_map( 'esc_html', $done ) )
			);
		}

		$file = get_transient( self::key() );

		if ( is_array( $file ) ) {
			self::render_preview( $file );
			return;
		}

		$sections = Custcc_Transfer::sections();
		?>
		<div class="custcc-columns">
			<div class="custcc-card">
				<h2><?php esc_html_e( 'Export', 'lobbit-cookie-consent' ); ?></h2>
				<p><?php esc_html_e( 'Saves the configuration in a JSON file: a backup, or a starting point for another site.', 'lobbit-cookie-consent' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="custcc_export_settings">
					<?php wp_nonce_field( 'custcc_export_settings' ); ?>
					<fieldset>
						<legend class="screen-reader-text"><?php esc_html_e( 'Parts to export', 'lobbit-cookie-consent' ); ?></legend>
						<?php foreach ( $sections as $slug => $label ) : ?>
							<p><label><input type="checkbox" name="sections[]" value="<?php echo esc_attr( $slug ); ?>" checked> <?php echo esc_html( $label ); ?></label></p>
						<?php endforeach; ?>
					</fieldset>
					<p class="description"><?php esc_html_e( 'Not in the file: the consent log (export it as CSV from its tab), the history of the policy versions and the linked pages.', 'lobbit-cookie-consent' ); ?></p>
					<p class="description"><?php esc_html_e( 'The file holds the data of the controller, the ids of the services and the scripts: keep it as you would keep a password.', 'lobbit-cookie-consent' ); ?></p>
					<?php submit_button( __( 'Download the file', 'lobbit-cookie-consent' ), 'primary', 'submit', false ); ?>
				</form>
			</div>

			<div class="custcc-card">
				<h2><?php esc_html_e( 'Import', 'lobbit-cookie-consent' ); ?></h2>
				<p><?php esc_html_e( 'Reads a file exported from this plugin. Before anything is written you see what would change and choose the parts to import.', 'lobbit-cookie-consent' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
					<input type="hidden" name="action" value="custcc_import_check">
					<?php wp_nonce_field( 'custcc_import_check' ); ?>
					<p>
						<label for="custcc-file"><?php esc_html_e( 'Export file (.json)', 'lobbit-cookie-consent' ); ?></label><br>
						<input type="file" id="custcc-file" name="custcc_file" accept=".json,application/json" required>
					</p>
					<?php submit_button( __( 'Check the file', 'lobbit-cookie-consent' ), 'secondary', 'submit', false ); ?>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * What the import would change, with the parts to confirm.
	 *
	 * @param array<string, mixed> $file The file kept after the upload.
	 */
	private static function render_preview( array $file ): void {
		$labels  = Custcc_Transfer::sections();
		$changes = Custcc_Transfer::preview( $file );
		$date    = '' !== $file['exported'] ? (int) strtotime( $file['exported'] ) : 0;
		?>
		<div class="custcc-card custcc-import-preview">
			<h2><?php esc_html_e( 'Check the import', 'lobbit-cookie-consent' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: 1: site address, 2: date, 3: plugin version */
					esc_html__( 'File exported from %1$s on %2$s, plugin version %3$s.', 'lobbit-cookie-consent' ),
					'<code>' . esc_html( '' !== $file['site'] ? $file['site'] : '?' ) . '</code>',
					esc_html( $date ? (string) wp_date( (string) get_option( 'date_format' ), $date ) : '?' ),
					esc_html( '' !== $file['version'] ? $file['version'] : '?' )
				);
				?>
			</p>
			<p><?php esc_html_e( 'Each part you choose replaces the current one as a whole.', 'lobbit-cookie-consent' ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="custcc_import_apply">
				<?php wp_nonce_field( 'custcc_import_apply' ); ?>
				<fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'Parts to import', 'lobbit-cookie-consent' ); ?></legend>
					<ul class="custcc-import-list">
						<?php foreach ( $changes as $slug => $change ) : ?>
							<?php $count = count( $change['changed'] ) + count( $change['added'] ?? array() ) + count( $change['removed'] ?? array() ); ?>
							<li>
								<label>
									<input type="checkbox" name="sections[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( $count > 0 ); ?>>
									<strong><?php echo esc_html( $labels[ $slug ] ); ?></strong>
								</label>
								<p class="description"><?php echo esc_html( self::summary( $slug, $change ) ); ?></p>
								<?php if ( $count > 0 ) : ?>
									<details>
										<summary><?php esc_html_e( 'Details', 'lobbit-cookie-consent' ); ?></summary>
										<?php self::render_details( $change ); ?>
									</details>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</fieldset>
				<?php if ( isset( $file['sections']['settings'] ) && ! current_user_can( 'unfiltered_html' ) ) : ?>
					<p class="description"><?php esc_html_e( 'Your account cannot save scripts: the scripts of the categories stay as they are on this site.', 'lobbit-cookie-consent' ); ?></p>
				<?php endif; ?>
				<?php if ( isset( $file['sections']['cookies'] ) ) : ?>
					<p class="description"><?php esc_html_e( 'If the list brings new optional cookies or new providers, the plugin asks you to publish a new policy version, as after a scan: run a scan afterwards to check the list against this site.', 'lobbit-cookie-consent' ); ?></p>
				<?php endif; ?>
				<p>
					<?php submit_button( __( 'Import the chosen parts', 'lobbit-cookie-consent' ), 'primary', 'submit', false ); ?>
				</p>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="custcc_import_cancel">
				<?php wp_nonce_field( 'custcc_import_cancel' ); ?>
				<?php submit_button( __( 'Cancel', 'lobbit-cookie-consent' ), 'link', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * One line about the changes of a section.
	 *
	 * @param string               $slug   Section slug.
	 * @param array<string, mixed> $change Changes from Custcc_Transfer::preview().
	 * @return string
	 */
	private static function summary( string $slug, array $change ): string {
		if ( 'cookies' === $slug ) {
			if ( array() === $change['added'] && array() === $change['removed'] && array() === $change['changed'] ) {
				return __( 'Same list as on this site.', 'lobbit-cookie-consent' );
			}

			/* translators: 1: cookies added, 2: cookies changed, 3: cookies removed */
			return sprintf( __( 'Cookies added: %1$d, changed: %2$d, removed: %3$d.', 'lobbit-cookie-consent' ), count( $change['added'] ), count( $change['changed'] ), count( $change['removed'] ) );
		}

		if ( array() === $change['changed'] ) {
			return __( 'Same values as on this site.', 'lobbit-cookie-consent' );
		}

		/* translators: %d: number of values */
		return sprintf( __( 'Values that change: %d.', 'lobbit-cookie-consent' ), count( $change['changed'] ) );
	}

	/**
	 * The names behind the summary.
	 *
	 * @param array<string, mixed> $change Changes from Custcc_Transfer::preview().
	 */
	private static function render_details( array $change ): void {
		$groups = array(
			'added'   => __( 'Added', 'lobbit-cookie-consent' ),
			'changed' => __( 'Changed', 'lobbit-cookie-consent' ),
			'removed' => __( 'Removed', 'lobbit-cookie-consent' ),
		);

		foreach ( $groups as $key => $label ) {
			if ( empty( $change[ $key ] ) ) {
				continue;
			}

			printf(
				'<p>%s: <code>%s</code></p>',
				esc_html( $label ),
				implode( '</code>, <code>', array_map( 'esc_html', $change[ $key ] ) )
			);
		}
	}
}
