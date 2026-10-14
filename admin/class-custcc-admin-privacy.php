<?php
/**
 * Admin page: the Controller tab and the Privacy Policy tab with its
 * questions.
 *
 * @package Lobbit_Cookie_Consent
 */

defined( 'ABSPATH' ) || exit;

/**
 * Everything here is for users who can manage_options.
 */
final class Custcc_Admin_Privacy {

	/**
	 * Registers the hooks.
	 */
	public static function init(): void {
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_custcc_privacy_page', array( __CLASS__, 'handle_page' ) );
	}

	/**
	 * Registers the option with the answers.
	 */
	public static function register_settings(): void {
		register_setting(
			Custcc_Privacy::GROUP,
			Custcc_Privacy::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Custcc_Privacy', 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Creates the Privacy Policy page or puts the generated text in the
	 * existing one.
	 */
	public static function handle_page(): void {
		if ( ! current_user_can( Custcc_Admin::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'lobbit-cookie-consent' ), 403 );
		}

		check_admin_referer( 'custcc_privacy_page' );

		// A page written by hand in the Banner tab stays as it is.
		if ( Custcc_Settings::hand_made_page( 'privacy_page_id' ) ) {
			wp_safe_redirect( Custcc_Admin::url( array( 'tab' => 'privacy' ) ) );
			exit;
		}

		// On the last step the page button takes the place of "Save the
		// answers": the answer of that step comes along with it.
		$changes = isset( $_POST['changes'] ) ? sanitize_key( wp_unslash( $_POST['changes'] ) ) : '';
		$answers = Custcc_Privacy::all();

		if ( in_array( $changes, Custcc_Privacy::CHANGES, true ) && $changes !== $answers['changes'] ) {
			$answers['changes'] = $changes;
			update_option( Custcc_Privacy::OPTION, Custcc_Privacy::sanitize( $answers ) );
		}

		$result = Custcc_Privacy_Page::create_page( ! empty( $_POST['replace'] ) );

		wp_safe_redirect(
			Custcc_Admin::url(
				is_wp_error( $result )
					? array(
						'tab'        => 'privacy',
						'wizard'     => 1,
						'step'       => Custcc_Privacy::STEPS,
						'custcc_msg' => 'privacy_error',
					)
					: array(
						'tab'        => 'privacy',
						'custcc_msg' => 'privacy_done',
					)
			)
		);
		exit;
	}

	/**
	 * Controller tab: the data shared by the Cookie Policy and the Privacy
	 * Policy.
	 */
	public static function render_controller_tab(): void {
		?>
		<p><?php esc_html_e( 'Who answers for the personal data collected by the site: the owner, a professional or a company. The Cookie Policy and the Privacy Policy both read this data; the fields marked with * are needed to generate them.', 'lobbit-cookie-consent' ); ?></p>
		<form method="post" action="options.php" id="custcc-controller-form">
			<?php settings_fields( Custcc_Controller::GROUP ); ?>
			<?php self::controller_fields(); ?>
			<?php submit_button( __( 'Save the controller', 'lobbit-cookie-consent' ) ); ?>
		</form>
		<?php
	}

	/**
	 * The fields of the data controller, also used by the first step of the
	 * Cookie Policy path.
	 */
	public static function controller_fields(): void {
		$controller = Custcc_Controller::all();
		$name       = static function ( string $key ): string {
			return Custcc_Controller::OPTION . '[' . $key . ']';
		};

		$fields = array(
			'name'      => array( __( 'Name or company name', 'lobbit-cookie-consent' ), 'text', true, '' ),
			'address'   => array( __( 'Address', 'lobbit-cookie-consent' ), 'text', true, __( 'Street, postcode, town, country of the registered office.', 'lobbit-cookie-consent' ) ),
			'email'     => array( __( 'Email for privacy requests', 'lobbit-cookie-consent' ), 'email', true, __( 'Visitors write here to exercise their rights.', 'lobbit-cookie-consent' ) ),
			'vat'       => array( __( 'VAT number or tax code', 'lobbit-cookie-consent' ), 'text', false, '' ),
			'pec'       => array( __( 'Certified email (PEC)', 'lobbit-cookie-consent' ), 'email', false, '' ),
			'phone'     => array( __( 'Phone', 'lobbit-cookie-consent' ), 'text', false, '' ),
			'dpo_name'  => array( __( 'Data protection officer (DPO): name', 'lobbit-cookie-consent' ), 'text', false, __( 'Only if one was appointed. Most small sites have none: a single professional and a small business with ordinary processing are not required to.', 'lobbit-cookie-consent' ) ),
			'dpo_email' => array( __( 'Data protection officer (DPO): email', 'lobbit-cookie-consent' ), 'email', false, '' ),
			'rep'       => array( __( 'Representative in the European Union', 'lobbit-cookie-consent' ), 'text', false, __( 'Only if the controller is based outside the European Union (article 27 GDPR): name and contacts of the representative.', 'lobbit-cookie-consent' ) ),
		);
		?>
		<table class="form-table" role="presentation">
				<?php foreach ( $fields as $key => $field ) : ?>
					<tr>
						<th scope="row"><label for="custcc-controller-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $field[0] . ( $field[2] ? ' *' : '' ) ); ?></label></th>
						<td>
							<input type="<?php echo esc_attr( $field[1] ); ?>" id="custcc-controller-<?php echo esc_attr( $key ); ?>" class="regular-text" name="<?php echo esc_attr( $name( $key ) ); ?>" value="<?php echo esc_attr( $controller[ $key ] ); ?>"<?php echo $field[2] ? ' required' : ''; ?>>
							<?php if ( '' !== $field[3] ) : ?>
								<p class="description"><?php echo esc_html( $field[3] ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
		</table>
		<?php
	}

	/**
	 * Field name inside the option of the answers.
	 *
	 * @param string $path Keys, as "[a][b]".
	 * @return string
	 */
	private static function name( string $path ): string {
		return Custcc_Privacy::OPTION . $path;
	}

	/**
	 * Buttons at the end of a step.
	 *
	 * @param int $step Step number.
	 */
	private static function step_actions( int $step ): void {
		?>
		<p class="custcc-step-actions">
			<?php if ( $step > 1 ) : ?>
				<button type="button" class="button custcc-step-back" data-custcc-step="<?php echo esc_attr( (string) ( $step - 1 ) ); ?>"><?php esc_html_e( 'Back', 'lobbit-cookie-consent' ); ?></button>
			<?php endif; ?>
			<?php if ( $step < Custcc_Privacy::STEPS ) : ?>
				<button type="submit" class="button button-primary" data-custcc-next="<?php echo esc_attr( (string) ( $step + 1 ) ); ?>"><?php esc_html_e( 'Save and continue', 'lobbit-cookie-consent' ); ?></button>
			<?php elseif ( Custcc_Privacy::is_ready() ) : ?>
				<?php // With JavaScript the page button below saves this step too: one primary button only, the one that creates the page. ?>
				<button type="submit" class="button button-primary custcc-step-save-nojs" data-custcc-next="<?php echo esc_attr( (string) $step ); ?>"><?php esc_html_e( 'Save the answers', 'lobbit-cookie-consent' ); ?></button>
				<span class="custcc-step-next-hint"><?php esc_html_e( 'Last step: finish with the button in the page box below. This answer is saved with it.', 'lobbit-cookie-consent' ); ?> <a href="#custcc-privacy-page"><?php esc_html_e( 'Go to the page box', 'lobbit-cookie-consent' ); ?></a></span>
			<?php else : ?>
				<button type="submit" class="button button-primary" data-custcc-next="<?php echo esc_attr( (string) $step ); ?>"><?php esc_html_e( 'Save the answers', 'lobbit-cookie-consent' ); ?></button>
			<?php endif; ?>
		</p>
		<?php
	}

	/**
	 * True when the privacy page of WordPress shows the generated policy.
	 *
	 * @return bool
	 */
	private static function page_generated(): bool {
		$page_id = Custcc_Privacy_Page::page_id();

		return $page_id && Custcc_Privacy_Page::is_generated_page( $page_id ) && 'publish' === get_post_status( $page_id ) && (int) Custcc_Settings::get( 'privacy_page_id' ) === $page_id;
	}

	/**
	 * One row of the recipients table.
	 *
	 * @param int                   $index     Row number.
	 * @param array<string, string> $recipient Saved values, empty for a blank row.
	 */
	private static function recipient_row( int $index, array $recipient ): void {
		$services = Custcc_Privacy::services();
		$base     = '[recipients][' . $index . ']';

		$roles = array(
			'processor'  => __( 'Works for you (processor)', 'lobbit-cookie-consent' ),
			'controller' => __( 'Works on its own (independent controller)', 'lobbit-cookie-consent' ),
			'joint'      => __( 'Decides with you (joint controller)', 'lobbit-cookie-consent' ),
		);

		$safeguards = array(
			'none'     => __( 'No: the data stays in the European Economic Area', 'lobbit-cookie-consent' ),
			'adequacy' => __( 'Yes, to a country found adequate (UK, Switzerland, Japan…)', 'lobbit-cookie-consent' ),
			'dpf'      => __( 'Yes, to the United States: certified under the Data Privacy Framework', 'lobbit-cookie-consent' ),
			'scc'      => __( 'Yes, with standard contractual clauses', 'lobbit-cookie-consent' ),
		);

		$service = (string) ( $recipient['service'] ?? 'hosting' );
		$role    = (string) ( $recipient['role'] ?? $services[ $service ]['role'] ?? 'processor' );
		?>
		<tr class="custcc-recipient">
			<td>
				<input type="text" class="regular-text" name="<?php echo esc_attr( self::name( $base . '[name]' ) ); ?>" value="<?php echo esc_attr( (string) ( $recipient['name'] ?? '' ) ); ?>" aria-label="<?php esc_attr_e( 'Name of the company', 'lobbit-cookie-consent' ); ?>">
			</td>
			<td>
				<select class="custcc-recipient-service" name="<?php echo esc_attr( self::name( $base . '[service]' ) ); ?>" aria-label="<?php esc_attr_e( 'What it does', 'lobbit-cookie-consent' ); ?>">
					<?php foreach ( $services as $value => $definition ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" data-role="<?php echo esc_attr( $definition['role'] ); ?>" <?php selected( $service, $value ); ?>><?php echo esc_html( $definition['label'] ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
			<td>
				<select class="custcc-recipient-role" name="<?php echo esc_attr( self::name( $base . '[role]' ) ); ?>" aria-label="<?php esc_attr_e( 'Role', 'lobbit-cookie-consent' ); ?>">
					<?php foreach ( $roles as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $role, $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
			<td>
				<input type="text" class="custcc-recipient-country" name="<?php echo esc_attr( self::name( $base . '[country]' ) ); ?>" value="<?php echo esc_attr( (string) ( $recipient['country'] ?? '' ) ); ?>" aria-label="<?php esc_attr_e( 'Country', 'lobbit-cookie-consent' ); ?>">
			</td>
			<td>
				<select name="<?php echo esc_attr( self::name( $base . '[safeguard]' ) ); ?>" aria-label="<?php esc_attr_e( 'Data outside the European Economic Area', 'lobbit-cookie-consent' ); ?>">
					<?php foreach ( $safeguards as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( (string) ( $recipient['safeguard'] ?? 'none' ), $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<?php
	}

	/**
	 * Privacy Policy tab: the questions, then the page.
	 */
	public static function render_privacy_tab(): void {
		$all         = Custcc_Privacy::all();
		$activities  = Custcc_Privacy::activities();
		$data_labels = Custcc_Privacy::data_labels();
		$detected    = Custcc_Privacy::detected();
		$first_time  = empty( $all['saved'] );
		$complete    = Custcc_Controller::is_complete();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which step the page opens on.
		$step = isset( $_GET['step'] ) ? min( Custcc_Privacy::STEPS, max( 1, absint( $_GET['step'] ) ) ) : 1;

		$generated = self::page_generated();
		$wizard    = ! $generated || Custcc_Admin::wizard_requested();

		$steps = array(
			1 => __( 'What the site does', 'lobbit-cookie-consent' ),
			2 => __( 'Data and time limits', 'lobbit-cookie-consent' ),
			3 => __( 'Who receives the data', 'lobbit-cookie-consent' ),
			4 => __( 'Special cases', 'lobbit-cookie-consent' ),
			5 => __( 'Changes and page', 'lobbit-cookie-consent' ),
		);
		?>
		<div class="notice notice-info inline">
			<p><?php esc_html_e( 'The text is generated from your answers and from the data of the controller, following articles 13 and 14 GDPR and the transparency guidelines of the European data protection authorities. It is a careful starting point, not legal advice: read it, and ask a lawyer when the site does more than the questions cover, for example health data or large-scale profiling.', 'lobbit-cookie-consent' ); ?></p>
		</div>

		<?php
		$hand_made = Custcc_Settings::hand_made_page( 'privacy_page_id' );

		if ( $hand_made ) {
			?>
			<div class="notice notice-warning inline custcc-hand-made-page">
				<p>
					<strong>
						<?php
						printf(
							/* translators: %s: page title */
							esc_html__( 'The banner links to the page %s, written by hand: the guided setup of the Privacy Policy is off.', 'lobbit-cookie-consent' ),
							'<em>' . esc_html( get_the_title( $hand_made ) ) . '</em>'
						);
						?>
					</strong>
				</p>
				<p>
					<?php esc_html_e( 'If you want the plugin to generate the Privacy Policy, do not choose the page in the Banner tab: set the Privacy Policy page to "No link", save, and come back here.', 'lobbit-cookie-consent' ); ?>
					<a href="<?php echo esc_url( Custcc_Admin::url( array( 'tab' => 'banner' ) ) . '#custcc-privacy-page' ); ?>"><?php esc_html_e( 'Open the Banner tab', 'lobbit-cookie-consent' ); ?></a>
				</p>
			</div>
			<?php
			return;
		}

		if ( ! $wizard ) {
			self::render_page_box( false );

			return;
		}
		?>

		<?php if ( $generated ) : ?>
			<div class="notice notice-info inline custcc-wizard-repeat">
				<p>
					<?php esc_html_e( 'You are going through the guided setup again. At the end the generated text goes back into the same page; if it was changed by hand, WordPress keeps the old text in the revisions of the page.', 'lobbit-cookie-consent' ); ?>
					<a href="<?php echo esc_url( Custcc_Admin::url( array( 'tab' => 'privacy' ) ) ); ?>"><?php esc_html_e( 'Cancel', 'lobbit-cookie-consent' ); ?></a>
				</p>
			</div>
		<?php endif; ?>

		<?php if ( ! $complete ) : ?>
			<div class="notice notice-warning inline">
				<p>
					<?php esc_html_e( 'The policy starts with who the controller is: save name, address and email first.', 'lobbit-cookie-consent' ); ?>
					<a href="<?php echo esc_url( Custcc_Admin::url( array( 'tab' => 'controller' ) ) ); ?>"><?php esc_html_e( 'Open the Controller tab', 'lobbit-cookie-consent' ); ?></a>
				</p>
			</div>
		<?php endif; ?>

		<form method="post" action="options.php" id="custcc-privacy-form" class="custcc-wizard" data-step="<?php echo esc_attr( (string) $step ); ?>">
			<?php settings_fields( Custcc_Privacy::GROUP ); ?>

			<ol class="custcc-steps">
				<?php foreach ( $steps as $number => $label ) : ?>
					<li><a href="#custcc-step-<?php echo esc_attr( (string) $number ); ?>" data-custcc-step="<?php echo esc_attr( (string) $number ); ?>"><?php echo esc_html( $label ); ?></a></li>
				<?php endforeach; ?>
			</ol>

			<fieldset class="custcc-step" id="custcc-step-1" data-step="1">
				<legend><?php echo esc_html( '1. ' . $steps[1] ); ?></legend>
				<p><?php esc_html_e( 'Tick everything the site does with the data of the visitors. The plugin looked at the active plugins and at the WordPress settings and marked what it found: check it, you decide.', 'lobbit-cookie-consent' ); ?></p>
				<?php foreach ( $activities as $slug => $activity ) : ?>
					<?php
					if ( Custcc_Privacy::LOGS === $slug ) {
						continue;
					}

					$saved = ! empty( $all['activities'][ $slug ]['on'] );
					$on    = $first_time ? isset( $detected[ $slug ] ) : $saved;
					?>
					<p class="custcc-activity">
						<label>
							<input type="checkbox" name="<?php echo esc_attr( self::name( '[activities][' . $slug . '][on]' ) ); ?>" value="1" <?php checked( $on ); ?>>
							<strong><?php echo esc_html( $activity['label'] ); ?></strong>
						</label>
						<br><span class="description"><?php echo esc_html( $activity['hint'] ); ?></span>
						<?php if ( isset( $detected[ $slug ] ) ) : ?>
							<span class="custcc-pill custcc-pill--known">
								<?php
								/* translators: %s: plugin name or setting */
								printf( esc_html__( 'Found: %s', 'lobbit-cookie-consent' ), esc_html( $detected[ $slug ] ) );
								?>
							</span>
						<?php endif; ?>
					</p>
				<?php endforeach; ?>
				<?php self::step_actions( 1 ); ?>
			</fieldset>

			<fieldset class="custcc-step" id="custcc-step-2" data-step="2">
				<legend><?php echo esc_html( '2. ' . $steps[2] ); ?></legend>
				<p><?php esc_html_e( 'For each thing the site does: which data it uses and for how long it is kept. The time limits proposed are prudent choices, not legal terms, except the 10 years of the accounting records: change them to what you really do. A policy cannot say "for as long as needed".', 'lobbit-cookie-consent' ); ?></p>
				<?php foreach ( Custcc_Privacy::active() as $slug ) : ?>
					<?php
					$activity = $activities[ $slug ];
					$answers  = Custcc_Privacy::activity( $slug );
					?>
					<div class="custcc-card custcc-card--wide custcc-activity-detail" data-activity="<?php echo esc_attr( $slug ); ?>">
						<h3><?php echo esc_html( $activity['label'] ); ?></h3>
						<?php if ( Custcc_Privacy::LOGS === $slug ) : ?>
							<p class="description"><?php echo esc_html( $activity['hint'] ); ?></p>
						<?php endif; ?>
						<p class="description"><strong><?php esc_html_e( 'Legal basis:', 'lobbit-cookie-consent' ); ?></strong> <?php echo esc_html( 'newsletter' === $slug ? Custcc_Privacy::newsletter_basis( (string) $all['newsletter_mode'] ) : $activity['basis'] ); ?></p>
						<input type="hidden" name="<?php echo esc_attr( self::name( '[activities][' . $slug . '][shown]' ) ); ?>" value="1">
						<?php if ( 'newsletter' === $slug ) : ?>
							<p>
								<label for="custcc-newsletter-mode"><strong><?php esc_html_e( 'Who receives the newsletter?', 'lobbit-cookie-consent' ); ?></strong></label><br>
								<select id="custcc-newsletter-mode" name="<?php echo esc_attr( self::name( '[newsletter_mode]' ) ); ?>">
									<option value="consent" <?php selected( $all['newsletter_mode'], 'consent' ); ?>><?php esc_html_e( 'Only who subscribed and gave consent', 'lobbit-cookie-consent' ); ?></option>
									<option value="soft" <?php selected( $all['newsletter_mode'], 'soft' ); ?>><?php esc_html_e( 'Only customers, about products similar to the ones they bought', 'lobbit-cookie-consent' ); ?></option>
									<option value="both" <?php selected( $all['newsletter_mode'], 'both' ); ?>><?php esc_html_e( 'Both', 'lobbit-cookie-consent' ); ?></option>
								</select>
							</p>
							<p class="description"><?php esc_html_e( 'Writing to customers without consent is allowed only for your own similar products, to the address given with a purchase, if they were told and did not object, and with an easy way out in every message.', 'lobbit-cookie-consent' ); ?></p>
						<?php endif; ?>
						<p><strong><?php esc_html_e( 'Data used', 'lobbit-cookie-consent' ); ?></strong></p>
						<p class="custcc-checks">
							<?php foreach ( $data_labels as $key => $label ) : ?>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( self::name( '[activities][' . $slug . '][data][]' ) ); ?>" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $answers['data'], true ) ); ?>>
									<?php echo esc_html( $label ); ?>
								</label>
							<?php endforeach; ?>
						</p>
						<p>
							<label for="custcc-other-<?php echo esc_attr( $slug ); ?>"><strong><?php esc_html_e( 'Other data', 'lobbit-cookie-consent' ); ?></strong></label><br>
							<textarea id="custcc-other-<?php echo esc_attr( $slug ); ?>" class="large-text" rows="2" name="<?php echo esc_attr( self::name( '[activities][' . $slug . '][other]' ) ); ?>" placeholder="<?php esc_attr_e( "For example: city\ntype of request (windows or doors, private or company)", 'lobbit-cookie-consent' ); ?>"><?php echo esc_textarea( implode( "\n", $answers['other'] ) ); ?></textarea>
							<span class="description"><?php esc_html_e( 'Data the form asks for that is not in the list, one per line: commas inside an item are fine. It is added to the list in the policy.', 'lobbit-cookie-consent' ); ?></span>
						</p>
						<p>
							<label for="custcc-retention-<?php echo esc_attr( $slug ); ?>"><strong><?php esc_html_e( 'Kept for', 'lobbit-cookie-consent' ); ?></strong></label><br>
							<textarea id="custcc-retention-<?php echo esc_attr( $slug ); ?>" class="large-text" rows="2" name="<?php echo esc_attr( self::name( '[activities][' . $slug . '][retention]' ) ); ?>" placeholder="<?php echo esc_attr( $activity['retention'] ); ?>"><?php echo esc_textarea( $answers['custom_retention'] ); ?></textarea>
							<span class="description"><?php esc_html_e( 'Leave empty to use the proposed text, shown in grey.', 'lobbit-cookie-consent' ); ?></span>
						</p>
					</div>
				<?php endforeach; ?>
				<?php self::step_actions( 2 ); ?>
			</fieldset>

			<fieldset class="custcc-step" id="custcc-step-3" data-step="3">
				<legend><?php echo esc_html( '3. ' . $steps[3] ); ?></legend>
				<p><?php esc_html_e( 'The companies and the professionals who see the data because of the service they give you. Almost every site has at least the hosting provider; then come the email or newsletter service, the payment provider, the courier, the accountant, who maintains the site. The policy must name them.', 'lobbit-cookie-consent' ); ?></p>
				<p class="description"><?php esc_html_e( 'The role is proposed from what the recipient does: who works on your instructions is a processor (you need a data processing agreement with them), who decides on its own, like a bank, a courier or an accountant, is an independent controller. The companies behind the cookies are already listed in the Cookie Policy: do not repeat them here.', 'lobbit-cookie-consent' ); ?></p>
				<table class="widefat striped custcc-recipients">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Name of the company', 'lobbit-cookie-consent' ); ?></th>
							<th scope="col"><?php esc_html_e( 'What it does', 'lobbit-cookie-consent' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Role', 'lobbit-cookie-consent' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Country', 'lobbit-cookie-consent' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Data outside the European Economic Area', 'lobbit-cookie-consent' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php
						$index = 0;

						foreach ( (array) $all['recipients'] as $recipient ) {
							self::recipient_row( $index, (array) $recipient );
							++$index;
						}

						// Blank rows to fill in; the script adds more.
						for ( $blank = 0; $blank < 2; $blank++ ) {
							self::recipient_row( $index, array() );
							++$index;
						}
						?>
					</tbody>
				</table>
				<p>
					<button type="button" class="button" id="custcc-add-recipient"><?php esc_html_e( 'Add a recipient', 'lobbit-cookie-consent' ); ?></button>
					<span class="description"><?php esc_html_e( 'To remove a recipient, empty its name.', 'lobbit-cookie-consent' ); ?></span>
				</p>
				<?php self::step_actions( 3 ); ?>
			</fieldset>

			<fieldset class="custcc-step" id="custcc-step-4" data-step="4">
				<legend><?php echo esc_html( '4. ' . $steps[4] ); ?></legend>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="custcc-minors"><?php esc_html_e( 'Who is the site for?', 'lobbit-cookie-consent' ); ?></label></th>
						<td>
							<select id="custcc-minors" name="<?php echo esc_attr( self::name( '[minors]' ) ); ?>">
								<option value="adults" <?php selected( $all['minors'], 'adults' ); ?>><?php esc_html_e( 'Adults only', 'lobbit-cookie-consent' ); ?></option>
								<option value="from14" <?php selected( $all['minors'], 'from14' ); ?>><?php esc_html_e( 'Also minors from the age of 14', 'lobbit-cookie-consent' ); ?></option>
								<option value="under14" <?php selected( $all['minors'], 'under14' ); ?>><?php esc_html_e( 'Also children under 14', 'lobbit-cookie-consent' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'In Italy a minor can consent alone to online services from the age of 14; below that, the parents decide.', 'lobbit-cookie-consent' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Health and other sensitive data', 'lobbit-cookie-consent' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::name( '[health]' ) ); ?>" value="1" <?php checked( $all['health'] ); ?>>
								<?php esc_html_e( 'Visitors might write sensitive data in the forms (a doctor, a psychologist, a lawyer…)', 'lobbit-cookie-consent' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'The policy asks visitors not to write health data or other sensitive information in the forms. It covers the site only: the data of patients and clients needs its own notice, to be prepared with a lawyer.', 'lobbit-cookie-consent' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Data received from others', 'lobbit-cookie-consent' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Data received from others', 'lobbit-cookie-consent' ); ?></legend>
								<label><input type="checkbox" name="<?php echo esc_attr( self::name( '[sources][]' ) ); ?>" value="social" <?php checked( in_array( 'social', (array) $all['sources'], true ) ); ?>> <?php esc_html_e( 'Login with a social network or another service', 'lobbit-cookie-consent' ); ?></label><br>
								<label><input type="checkbox" name="<?php echo esc_attr( self::name( '[sources][]' ) ); ?>" value="marketplace" <?php checked( in_array( 'marketplace', (array) $all['sources'], true ) ); ?>> <?php esc_html_e( 'Marketplaces or payment providers that send the data of the orders', 'lobbit-cookie-consent' ); ?></label><br>
								<label><input type="checkbox" name="<?php echo esc_attr( self::name( '[sources][]' ) ); ?>" value="third" <?php checked( in_array( 'third', (array) $all['sources'], true ) ); ?>> <?php esc_html_e( 'Visitors who give the data of somebody else (a gift, a booking for another person)', 'lobbit-cookie-consent' ); ?></label>
							</fieldset>
							<p>
								<label for="custcc-sources-text"><?php esc_html_e( 'Other sources: say who gives the data and which data', 'lobbit-cookie-consent' ); ?></label><br>
								<textarea id="custcc-sources-text" class="large-text" rows="2" name="<?php echo esc_attr( self::name( '[sources_text]' ) ); ?>"><?php echo esc_textarea( (string) $all['sources_text'] ); ?></textarea>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Social plugins and advertising pixels', 'lobbit-cookie-consent' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::name( '[joint]' ) ); ?>" value="1" <?php checked( $first_time ? Custcc_Privacy::joint_suggested() : $all['joint'] ); ?>>
								<?php esc_html_e( 'The site uses the Meta Pixel, social buttons or similar tools of other companies', 'lobbit-cookie-consent' ); ?>
							</label>
							<?php if ( Custcc_Privacy::joint_suggested() ) : ?>
								<span class="custcc-pill custcc-pill--known"><?php esc_html_e( 'Found in the list of the cookies', 'lobbit-cookie-consent' ); ?></span>
							<?php endif; ?>
							<p class="description"><?php esc_html_e( 'For collecting the data through these tools and sending it to their provider, the site and the provider are joint controllers (Court of Justice of the European Union, Fashion ID case): the policy says so.', 'lobbit-cookie-consent' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Automated decisions', 'lobbit-cookie-consent' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::name( '[automated]' ) ); ?>" value="1" <?php checked( $all['automated'] ); ?>>
								<?php esc_html_e( 'A program decides by itself something important for the person (accepting an order, a price, a credit)', 'lobbit-cookie-consent' ); ?>
							</label>
							<p>
								<label for="custcc-automated-text"><?php esc_html_e( 'If so, explain how the decision is taken and what it means for the person', 'lobbit-cookie-consent' ); ?></label><br>
								<textarea id="custcc-automated-text" class="large-text" rows="2" name="<?php echo esc_attr( self::name( '[automated_text]' ) ); ?>"><?php echo esc_textarea( (string) $all['automated_text'] ); ?></textarea>
							</p>
							<p class="description"><?php esc_html_e( 'Rare on small sites. Without the explanation the answer stays "no".', 'lobbit-cookie-consent' ); ?></p>
						</td>
					</tr>
				</table>
				<?php self::step_actions( 4 ); ?>
			</fieldset>

			<fieldset class="custcc-step" id="custcc-step-5" data-step="5">
				<legend><?php echo esc_html( '5. ' . $steps[5] ); ?></legend>
				<p>
					<label for="custcc-changes"><strong><?php esc_html_e( 'How will you tell people when the policy changes in a substantial way?', 'lobbit-cookie-consent' ); ?></strong></label><br>
					<select id="custcc-changes" name="<?php echo esc_attr( self::name( '[changes]' ) ); ?>">
						<option value="site" <?php selected( $all['changes'], 'site' ); ?>><?php esc_html_e( 'With a notice on the site', 'lobbit-cookie-consent' ); ?></option>
						<option value="email" <?php selected( $all['changes'], 'email' ); ?>><?php esc_html_e( 'By email', 'lobbit-cookie-consent' ); ?></option>
						<option value="both" <?php selected( $all['changes'], 'both' ); ?>><?php esc_html_e( 'Both', 'lobbit-cookie-consent' ); ?></option>
					</select>
				</p>
				<p class="description"><?php esc_html_e( 'Inviting people to check the page from time to time is not enough. The policy says what you choose here: remember to do it.', 'lobbit-cookie-consent' ); ?></p>
				<?php self::step_actions( 5 ); ?>
			</fieldset>
		</form>

		<?php
		self::render_page_box( true );
	}

	/**
	 * The box of the page: under the questions it ends the path, alone it
	 * is the summary of a page already made.
	 *
	 * @param bool $wizard True under the questions.
	 */
	private static function render_page_box( bool $wizard ): void {
		$ready     = Custcc_Privacy::is_ready();
		$page_id   = Custcc_Privacy_Page::page_id();
		$page      = $page_id ? get_post( $page_id ) : null;
		$generated = self::page_generated();
		$all       = Custcc_Privacy::all();
		?>
		<div class="custcc-card custcc-card--wide" id="custcc-privacy-page">
			<h2><?php esc_html_e( 'Privacy Policy page', 'lobbit-cookie-consent' ); ?></h2>
			<?php if ( $generated && $wizard ) : ?>
				<p>
					<?php
					printf(
						/* translators: %s: page title */
						esc_html__( 'The answers go into the page %s, at the same address.', 'lobbit-cookie-consent' ),
						'<strong>' . esc_html( get_the_title( $page ) ) . '</strong>'
					);
					?>
				</p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="custcc-privacy-page-form">
					<input type="hidden" name="action" value="custcc_privacy_page">
					<?php wp_nonce_field( 'custcc_privacy_page' ); ?>
					<input type="hidden" name="changes" id="custcc-privacy-page-changes" value="<?php echo esc_attr( (string) $all['changes'] ); ?>">
					<?php submit_button( __( 'Update the Privacy Policy page', 'lobbit-cookie-consent' ), 'primary', 'replace', false, $ready ? array() : array( 'disabled' => 'disabled' ) ); ?>
				</form>
			<?php elseif ( $generated ) : ?>
				<p>
					<?php
					printf(
						/* translators: 1: page title, 2: date */
						esc_html__( 'The page %1$s shows the generated policy: it follows your answers by itself. Answers last changed on %2$s.', 'lobbit-cookie-consent' ),
						'<strong>' . esc_html( get_the_title( $page ) ) . '</strong>',
						esc_html( date_i18n( get_option( 'date_format' ), strtotime( (string) $all['updated'] ) ) )
					);
					?>
				</p>
				<p>
					<a class="button" href="<?php echo esc_url( (string) get_permalink( $page ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View the page', 'lobbit-cookie-consent' ); ?></a>
					<a class="button" href="<?php echo esc_url( (string) get_edit_post_link( $page_id ) ); ?>"><?php esc_html_e( 'Edit the page', 'lobbit-cookie-consent' ); ?></a>
					<a class="button custcc-wizard-again" href="<?php echo esc_url( Custcc_Admin::wizard_url( 'privacy' ) ); ?>"><?php esc_html_e( 'Repeat the guided setup', 'lobbit-cookie-consent' ); ?></a>
				</p>
			<?php else : ?>
				<?php if ( $page instanceof WP_Post ) : ?>
					<p>
						<?php
						printf(
							/* translators: %s: page title */
							esc_html__( 'WordPress already has the privacy page %s. You can put the generated text in it and publish it, or create a new page and leave that one as it is.', 'lobbit-cookie-consent' ),
							'<strong>' . esc_html( get_the_title( $page ) ) . '</strong>'
						);
						?>
					</p>
				<?php else : ?>
					<p><?php esc_html_e( 'The plugin creates a published page called "Privacy Policy" with the generated text.', 'lobbit-cookie-consent' ); ?></p>
				<?php endif; ?>
				<?php if ( ! $ready ) : ?>
					<p><em><?php esc_html_e( 'Save the data controller and answer the questions first.', 'lobbit-cookie-consent' ); ?></em></p>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="custcc-privacy-page-form">
					<input type="hidden" name="action" value="custcc_privacy_page">
					<?php wp_nonce_field( 'custcc_privacy_page' ); ?>
					<input type="hidden" name="changes" id="custcc-privacy-page-changes" value="<?php echo esc_attr( (string) $all['changes'] ); ?>">
					<?php if ( $page instanceof WP_Post ) : ?>
						<?php
						submit_button(
							__( 'Put the generated text in the existing page', 'lobbit-cookie-consent' ),
							'primary',
							'replace',
							false,
							array_merge(
								array( 'data-custcc-confirm' => __( 'The current text of the page is replaced by the generated one. WordPress keeps the old text in the revisions of the page. Continue?', 'lobbit-cookie-consent' ) ),
								$ready ? array() : array( 'disabled' => 'disabled' )
							)
						);
						?>
					<?php endif; ?>
					<?php submit_button( __( 'Create the Privacy Policy page', 'lobbit-cookie-consent' ), $page instanceof WP_Post ? 'secondary' : 'primary', 'create', false, $ready ? array() : array( 'disabled' => 'disabled' ) ); ?>
				</form>
			<?php endif; ?>
			<p class="description">
				<?php
				printf(
					/* translators: 1: block name, 2: shortcode */
					esc_html__( 'The page becomes the privacy page of WordPress and gets a link in the banner and in the Cookie Policy. In any other page you can use the %1$s block or the shortcode %2$s.', 'lobbit-cookie-consent' ),
					'<strong>' . esc_html__( 'Privacy Policy', 'lobbit-cookie-consent' ) . '</strong>',
					'<code>[' . esc_html( Custcc_Privacy_Page::SHORTCODE ) . ']</code>'
				);
				?>
			</p>
			<?php Custcc_Admin::page_title_note(); ?>
		</div>
		<?php
		Custcc_Admin::render_page_space_form();
	}
}
