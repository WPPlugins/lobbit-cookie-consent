<?php
/**
 * The answers of the Privacy Policy questions: what the site does with
 * personal data, who receives it and for how long it is kept.
 *
 * @package Lobbit_Cookie_Consent
 */

defined( 'ABSPATH' ) || exit;

/**
 * One option holds the answers. The legal basis of each activity is fixed
 * here and not left to the site owner: it follows from what the activity is.
 */
final class Custcc_Privacy {

	const OPTION = 'custcc_privacy';
	const GROUP  = 'custcc_privacy';
	const STEPS  = 5;

	/**
	 * The activity every site has: the server keeps a log of the visits.
	 */
	const LOGS = 'logs';

	const NEWSLETTER_MODES = array( 'consent', 'soft', 'both' );
	const ROLES            = array( 'processor', 'controller', 'joint' );
	const SAFEGUARDS       = array( 'none', 'adequacy', 'dpf', 'scc' );
	const MINORS           = array( 'adults', 'from14', 'under14' );
	const SOURCES          = array( 'social', 'marketplace', 'third' );
	const CHANGES          = array( 'site', 'email', 'both' );
	const MAX_RECIPIENTS   = 30;

	/**
	 * Kinds of personal data the activities can use.
	 *
	 * @return array<string, string>
	 */
	public static function data_labels(): array {
		return array(
			'name'        => __( 'name and surname', 'lobbit-cookie-consent' ),
			'email'       => __( 'email address', 'lobbit-cookie-consent' ),
			'phone'       => __( 'phone number', 'lobbit-cookie-consent' ),
			'address'     => __( 'postal address', 'lobbit-cookie-consent' ),
			'tax'         => __( 'tax and billing data', 'lobbit-cookie-consent' ),
			'order'       => __( 'orders and purchases', 'lobbit-cookie-consent' ),
			'payment'     => __( 'payment data, handled by the payment provider (the site does not store card numbers)', 'lobbit-cookie-consent' ),
			'message'     => __( 'content of the message', 'lobbit-cookie-consent' ),
			'cv'          => __( 'CV and the data written in it', 'lobbit-cookie-consent' ),
			'credentials' => __( 'username and password (the password is stored encrypted)', 'lobbit-cookie-consent' ),
			'ip'          => __( 'IP address', 'lobbit-cookie-consent' ),
			'browser'     => __( 'type of browser and device', 'lobbit-cookie-consent' ),
			'pages'       => __( 'pages visited, with date and time', 'lobbit-cookie-consent' ),
		);
	}

	/**
	 * What a site can do with personal data. Each activity has its purpose,
	 * its legal basis, the data it usually needs and a prudent default for
	 * how long the data is kept.
	 *
	 * @return array<string, array{label: string, hint: string, purpose: string, basis: string, data: string[], retention: string, required: string}>
	 */
	public static function activities(): array {
		$request  = __( 'The data marked as required in the form is needed to answer: without it the request cannot be sent.', 'lobbit-cookie-consent' );
		$contract = __( 'The data is needed for the contract: without it the service cannot be provided.', 'lobbit-cookie-consent' );
		$free     = __( 'Giving the data is optional and refusing has no consequence on the other services of the site.', 'lobbit-cookie-consent' );

		return array(
			'contact'    => array(
				'label'     => __( 'Contact form and messages', 'lobbit-cookie-consent' ),
				'hint'      => __( 'Visitors can write through a form, by email or by phone.', 'lobbit-cookie-consent' ),
				'purpose'   => __( 'To answer the requests sent through the contact form, by email or by phone.', 'lobbit-cookie-consent' ),
				'basis'     => __( 'Your request: the steps taken at your request before a contract (article 6(1)(b) GDPR) or, for the other messages, the legitimate interest of the controller in answering who writes (article 6(1)(f) GDPR).', 'lobbit-cookie-consent' ),
				'data'      => array( 'name', 'email', 'phone', 'message' ),
				'retention' => __( '12 months from the last message.', 'lobbit-cookie-consent' ),
				'required'  => $request,
			),
			'quote'      => array(
				'label'     => __( 'Quotes, appointments and bookings', 'lobbit-cookie-consent' ),
				'hint'      => __( 'Visitors can ask for a quote, book an appointment or a service.', 'lobbit-cookie-consent' ),
				'purpose'   => __( 'To prepare the quote you asked for, or to manage your appointment or booking.', 'lobbit-cookie-consent' ),
				'basis'     => __( 'The steps taken at your request before a contract, and then the contract itself (article 6(1)(b) GDPR).', 'lobbit-cookie-consent' ),
				'data'      => array( 'name', 'email', 'phone', 'message' ),
				'retention' => __( '24 months from the request, if no contract follows.', 'lobbit-cookie-consent' ),
				'required'  => $request,
			),
			'newsletter' => array(
				'label'     => __( 'Newsletter', 'lobbit-cookie-consent' ),
				'hint'      => __( 'The site sends news or offers by email.', 'lobbit-cookie-consent' ),
				'purpose'   => __( 'To send news and offers by email.', 'lobbit-cookie-consent' ),
				// The legal basis depends on the newsletter mode: see newsletter_basis().
				'basis'     => '',
				'data'      => array( 'email' ),
				'retention' => __( 'Until you unsubscribe: every message has the link to do it.', 'lobbit-cookie-consent' ),
				'required'  => $free,
			),
			'comments'   => array(
				'label'     => __( 'Comments', 'lobbit-cookie-consent' ),
				'hint'      => __( 'Visitors can comment the articles.', 'lobbit-cookie-consent' ),
				'purpose'   => __( 'To publish the comments you write under the articles and to keep spam away.', 'lobbit-cookie-consent' ),
				'basis'     => __( 'Your request to publish the comment (article 6(1)(b) GDPR); the IP address is kept for the legitimate interest of the controller in preventing spam and abuse (article 6(1)(f) GDPR).', 'lobbit-cookie-consent' ),
				'data'      => array( 'name', 'email', 'message', 'ip' ),
				'retention' => __( 'For as long as the comment stays published: you can ask for its removal at any time.', 'lobbit-cookie-consent' ),
				'required'  => $request,
			),
			'account'    => array(
				'label'     => __( 'User accounts', 'lobbit-cookie-consent' ),
				'hint'      => __( 'Visitors can register and log in.', 'lobbit-cookie-consent' ),
				'purpose'   => __( 'To create your account and let you use the reserved area.', 'lobbit-cookie-consent' ),
				'basis'     => __( 'The contract for the service you registered to (article 6(1)(b) GDPR).', 'lobbit-cookie-consent' ),
				'data'      => array( 'name', 'email', 'credentials' ),
				'retention' => __( 'Until you ask to delete the account.', 'lobbit-cookie-consent' ),
				'required'  => $contract,
			),
			'shop'       => array(
				'label'     => __( 'Orders and payments', 'lobbit-cookie-consent' ),
				'hint'      => __( 'The site sells products or services online.', 'lobbit-cookie-consent' ),
				'purpose'   => __( 'To handle your orders: payment, delivery, invoices, returns and customer service.', 'lobbit-cookie-consent' ),
				'basis'     => __( 'The sales contract (article 6(1)(b) GDPR) and the legal obligations on accounting and tax (article 6(1)(c) GDPR).', 'lobbit-cookie-consent' ),
				'data'      => array( 'name', 'email', 'phone', 'address', 'tax', 'order', 'payment' ),
				'retention' => __( '10 years from the order, as the rules on accounting records require (in Italy, article 2220 of the Civil Code).', 'lobbit-cookie-consent' ),
				'required'  => $contract,
			),
			'jobs'       => array(
				'label'     => __( 'Job applications', 'lobbit-cookie-consent' ),
				'hint'      => __( 'Visitors can send a CV or apply for a position.', 'lobbit-cookie-consent' ),
				'purpose'   => __( 'To evaluate the applications and the CVs received.', 'lobbit-cookie-consent' ),
				'basis'     => __( 'The steps taken at your request before a possible contract (article 6(1)(b) GDPR). A CV sent on your own initiative needs no consent (in Italy, article 111-bis of the Privacy Code).', 'lobbit-cookie-consent' ),
				'data'      => array( 'name', 'email', 'phone', 'cv' ),
				'retention' => __( '12 months from the day the application is received.', 'lobbit-cookie-consent' ),
				'required'  => $request,
			),
			'reviews'    => array(
				'label'     => __( 'Reviews', 'lobbit-cookie-consent' ),
				'hint'      => __( 'Customers can publish reviews on the site.', 'lobbit-cookie-consent' ),
				'purpose'   => __( 'To publish the reviews you write about products or services.', 'lobbit-cookie-consent' ),
				'basis'     => __( 'Your request to publish the review (article 6(1)(b) GDPR).', 'lobbit-cookie-consent' ),
				'data'      => array( 'name', 'email', 'message' ),
				'retention' => __( 'For as long as the review stays published: you can ask for its removal at any time.', 'lobbit-cookie-consent' ),
				'required'  => $request,
			),
			'chat'       => array(
				'label'     => __( 'Chat or automated assistant', 'lobbit-cookie-consent' ),
				'hint'      => __( 'The site has a live chat or an assistant based on artificial intelligence.', 'lobbit-cookie-consent' ),
				'purpose'   => __( 'To answer your questions through the chat of the site. When an automated assistant answers instead of a person, the chat says so.', 'lobbit-cookie-consent' ),
				'basis'     => __( 'Your request: the steps taken at your request before a contract (article 6(1)(b) GDPR) or, for the other messages, the legitimate interest of the controller in answering who writes (article 6(1)(f) GDPR).', 'lobbit-cookie-consent' ),
				'data'      => array( 'message', 'ip' ),
				'retention' => __( '6 months from the conversation.', 'lobbit-cookie-consent' ),
				'required'  => $free,
			),
			'profiling'  => array(
				'label'     => __( 'Personalized marketing', 'lobbit-cookie-consent' ),
				'hint'      => __( 'The site uses purchases or interests to send personalized offers.', 'lobbit-cookie-consent' ),
				'purpose'   => __( 'To send offers chosen on the basis of your purchases and interests.', 'lobbit-cookie-consent' ),
				'basis'     => __( 'Your consent, asked separately from any other consent (article 6(1)(a) GDPR).', 'lobbit-cookie-consent' ),
				'data'      => array( 'name', 'email', 'order' ),
				'retention' => __( 'Data used for marketing: 24 months from the collection. Data used to build the profile: 12 months. In both cases, earlier if you withdraw your consent.', 'lobbit-cookie-consent' ),
				'required'  => $free,
			),
			self::LOGS   => array(
				'label'     => __( 'Browsing data and security logs', 'lobbit-cookie-consent' ),
				'hint'      => __( 'Every web server records the requests it receives. Ask your hosting provider how long the logs are kept.', 'lobbit-cookie-consent' ),
				'purpose'   => __( 'To make the site work, keep it secure and find out abuse or attacks. The server that hosts the site records every request it receives.', 'lobbit-cookie-consent' ),
				'basis'     => __( 'The legitimate interest of the controller in the security of the site and in defending its rights (article 6(1)(f) GDPR).', 'lobbit-cookie-consent' ),
				'data'      => array( 'ip', 'browser', 'pages' ),
				'retention' => __( '6 months.', 'lobbit-cookie-consent' ),
				'required'  => __( 'This data is sent by the browser to open the pages: without it the site cannot be shown.', 'lobbit-cookie-consent' ),
			),
		);
	}

	/**
	 * Legal basis of the newsletter, according to who receives it.
	 *
	 * @param string $mode One of NEWSLETTER_MODES.
	 * @return string
	 */
	public static function newsletter_basis( string $mode ): string {
		$consent = __( 'Your consent, given when you subscribe (article 6(1)(a) GDPR).', 'lobbit-cookie-consent' );
		$soft    = __( 'For customers, the email address given with a purchase can be used to offer similar products or services of the controller, unless you object, now or with the link in every message (in Italy, article 130(4) of the Privacy Code).', 'lobbit-cookie-consent' );

		if ( 'soft' === $mode ) {
			return $soft;
		}

		return 'both' === $mode ? $consent . ' ' . $soft : $consent;
	}

	/**
	 * Kinds of recipients, each with the role it usually has.
	 *
	 * @return array<string, array{label: string, role: string}>
	 */
	public static function services(): array {
		return array(
			'hosting'     => array(
				'label' => __( 'Hosting of the site', 'lobbit-cookie-consent' ),
				'role'  => 'processor',
			),
			'email'       => array(
				'label' => __( 'Email service', 'lobbit-cookie-consent' ),
				'role'  => 'processor',
			),
			'newsletter'  => array(
				'label' => __( 'Newsletter platform', 'lobbit-cookie-consent' ),
				'role'  => 'processor',
			),
			'payments'    => array(
				'label' => __( 'Payments', 'lobbit-cookie-consent' ),
				'role'  => 'controller',
			),
			'shipping'    => array(
				'label' => __( 'Shipping', 'lobbit-cookie-consent' ),
				'role'  => 'controller',
			),
			'accountant'  => array(
				'label' => __( 'Accounting and tax', 'lobbit-cookie-consent' ),
				'role'  => 'controller',
			),
			'maintenance' => array(
				'label' => __( 'Development and maintenance of the site', 'lobbit-cookie-consent' ),
				'role'  => 'processor',
			),
			'crm'         => array(
				'label' => __( 'Customer management', 'lobbit-cookie-consent' ),
				'role'  => 'processor',
			),
			'chat'        => array(
				'label' => __( 'Chat or automated assistant', 'lobbit-cookie-consent' ),
				'role'  => 'processor',
			),
			'other'       => array(
				'label' => __( 'Other', 'lobbit-cookie-consent' ),
				'role'  => 'processor',
			),
		);
	}

	/**
	 * Default answers.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'activities'      => array(),
			'newsletter_mode' => 'consent',
			'recipients'      => array(),
			'minors'          => 'adults',
			'health'          => false,
			'sources'         => array(),
			'sources_text'    => '',
			'joint'           => false,
			'automated'       => false,
			'automated_text'  => '',
			'changes'         => 'site',
			'saved'           => false,
			'updated'         => '',
			'hash'            => '',
		);
	}

	/**
	 * All the answers, merged with the defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );

		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * One activity as it goes into the policy: the data chosen, the other
	 * data typed by the site owner (such as the city asked by a form) and
	 * the retention, or the defaults.
	 *
	 * @param string $slug Activity slug.
	 * @return array{on: bool, data: string[], other: string[], retention: string, custom_retention: string}
	 */
	public static function activity( string $slug ): array {
		$definitions = self::activities();
		$all         = self::all();
		$saved       = is_array( $all['activities'][ $slug ] ?? null ) ? $all['activities'][ $slug ] : array();
		$definition  = $definitions[ $slug ] ?? null;

		if ( null === $definition ) {
			return array(
				'on'               => false,
				'data'             => array(),
				'other'            => array(),
				'retention'        => '',
				'custom_retention' => '',
			);
		}

		$data   = isset( $saved['data'] ) && is_array( $saved['data'] ) ? array_values( array_intersect( array_keys( self::data_labels() ), $saved['data'] ) ) : $definition['data'];
		$custom = (string) ( $saved['retention'] ?? '' );
		$other  = self::other_data( (string) ( $saved['other'] ?? '' ) );

		return array(
			// The server log is always there.
			'on'               => self::LOGS === $slug || ! empty( $saved['on'] ),
			// Other data alone is a valid answer: the defaults come back only when nothing is given.
			'data'             => $data || $other ? $data : $definition['data'],
			'other'            => $other,
			'retention'        => '' !== $custom ? $custom : $definition['retention'],
			'custom_retention' => $custom,
		);
	}

	/**
	 * The other data typed by the site owner, one item per line. Commas and
	 * semicolons belong to the item: "type of request (windows or doors,
	 * private or company)" is one piece of data, so the line is the only
	 * separator.
	 *
	 * @param string $text Text saved in the settings.
	 * @return string[]
	 */
	public static function other_data( string $text ): array {
		$items = array_map( 'trim', (array) preg_split( '/[\r\n]+/', $text ) );

		return array_values( array_unique( array_filter( $items, 'strlen' ) ) );
	}

	/**
	 * Slugs of the activities the site does, the server log last.
	 *
	 * @return string[]
	 */
	public static function active(): array {
		return array_values(
			array_filter(
				array_keys( self::activities() ),
				static function ( string $slug ): bool {
					return self::activity( $slug )['on'];
				}
			)
		);
	}

	/**
	 * True when the policy can be shown: the controller is known and the
	 * questions were answered at least once.
	 *
	 * @return bool
	 */
	public static function is_ready(): bool {
		return Custcc_Controller::is_complete() && ! empty( self::all()['saved'] );
	}

	/**
	 * What the site seems to do, from the plugins and the settings of
	 * WordPress. Only a suggestion: the site owner decides.
	 *
	 * @return array<string, string> Activity slug => what was found.
	 */
	public static function detected(): array {
		$active = (array) get_option( 'active_plugins', array() );
		$found  = array();

		$plugins = array(
			'contact'    => array(
				'contact-form-7/wp-contact-form-7.php' => 'Contact Form 7',
				'wpforms-lite/wpforms.php'             => 'WPForms',
				'wpforms/wpforms.php'                  => 'WPForms',
				'ninja-forms/ninja-forms.php'          => 'Ninja Forms',
				'fluentform/fluentform.php'            => 'Fluent Forms',
				'formidable/formidable.php'            => 'Formidable Forms',
				'elementor-pro/elementor-pro.php'      => 'Elementor Pro',
			),
			'newsletter' => array(
				'mailchimp-for-wp/mailchimp-for-wp.php' => 'MC4WP: Mailchimp for WordPress',
				'mailpoet/mailpoet.php'                 => 'MailPoet',
				'newsletter/plugin.php'                 => 'Newsletter',
				'mailin/sendinblue.php'                 => 'Brevo',
			),
			'shop'       => array(
				'woocommerce/woocommerce.php' => 'WooCommerce',
				'easy-digital-downloads/easy-digital-downloads.php' => 'Easy Digital Downloads',
			),
			'quote'      => array(
				'bookly-responsive-appointment-booking-tool/main.php' => 'Bookly',
				'ameliabooking/ameliabooking.php' => 'Amelia',
			),
		);

		foreach ( $plugins as $slug => $list ) {
			foreach ( $list as $file => $name ) {
				if ( in_array( $file, $active, true ) ) {
					$found[ $slug ] = $name;
					break;
				}
			}
		}

		if ( 'open' === get_option( 'default_comment_status' ) ) {
			$found['comments'] = __( 'comments are open in the WordPress settings', 'lobbit-cookie-consent' );
		}

		if ( get_option( 'users_can_register' ) ) {
			$found['account'] = __( 'registration is open in the WordPress settings', 'lobbit-cookie-consent' );
		} elseif ( isset( $found['shop'] ) ) {
			$found['account'] = $found['shop'];
		}

		if ( in_array( 'woocommerce/woocommerce.php', $active, true ) && 'yes' === get_option( 'woocommerce_enable_reviews', 'yes' ) ) {
			$found['reviews'] = 'WooCommerce';
		}

		return $found;
	}

	/**
	 * True when the site uses tools of other companies that make the site
	 * owner a joint controller: the Meta Pixel connected here, or a
	 * marketing cookie of a social network in the list.
	 *
	 * @return bool
	 */
	public static function joint_suggested(): bool {
		$connected = Custcc_Integrations::config();

		if ( isset( $connected['pixel'] ) ) {
			return true;
		}

		foreach ( Custcc_Cookies::published_rows() as $row ) {
			if ( in_array( $row['provider_key'], array( 'meta', 'linkedin', 'tiktok' ), true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Sanitize callback for register_setting().
	 *
	 * The form shows the details only of the activities already switched on,
	 * so the details that are not in the request are kept as saved. WordPress
	 * can run this callback twice on the same save: the value it returns goes
	 * through unchanged.
	 *
	 * @param mixed $input Raw form values.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $input ): array {
		$saved = self::all();
		$input = is_array( $input ) ? $input : array();
		$clean = self::defaults();
		$data  = array_keys( self::data_labels() );

		foreach ( array_keys( self::activities() ) as $slug ) {
			$old = is_array( $saved['activities'][ $slug ] ?? null ) ? $saved['activities'][ $slug ] : array();
			$new = is_array( $input['activities'][ $slug ] ?? null ) ? $input['activities'][ $slug ] : array();
			$row = array( 'on' => ! empty( $new['on'] ) );

			if ( isset( $new['shown'] ) || isset( $new['data'] ) ) {
				$row['data'] = array_values( array_intersect( $data, array_map( 'strval', (array) ( $new['data'] ?? array() ) ) ) );
			} elseif ( isset( $old['data'] ) ) {
				$row['data'] = (array) $old['data'];
			}

			if ( isset( $new['other'] ) ) {
				$row['other'] = implode( "\n", self::other_data( sanitize_textarea_field( (string) $new['other'] ) ) );
			} elseif ( isset( $old['other'] ) ) {
				$row['other'] = (string) $old['other'];
			}

			if ( isset( $new['retention'] ) ) {
				$row['retention'] = sanitize_textarea_field( (string) $new['retention'] );
			} elseif ( isset( $old['retention'] ) ) {
				$row['retention'] = (string) $old['retention'];
			}

			$clean['activities'][ $slug ] = $row;
		}

		$clean['newsletter_mode'] = in_array( $input['newsletter_mode'] ?? '', self::NEWSLETTER_MODES, true ) ? $input['newsletter_mode'] : 'consent';

		$services = self::services();

		foreach ( (array) ( $input['recipients'] ?? array() ) as $recipient ) {
			$name = is_array( $recipient ) ? sanitize_text_field( (string) ( $recipient['name'] ?? '' ) ) : '';

			if ( '' === $name || count( $clean['recipients'] ) >= self::MAX_RECIPIENTS ) {
				continue;
			}

			$service   = isset( $services[ $recipient['service'] ?? '' ] ) ? (string) $recipient['service'] : 'other';
			$safeguard = in_array( $recipient['safeguard'] ?? '', self::SAFEGUARDS, true ) ? (string) $recipient['safeguard'] : 'none';

			$clean['recipients'][] = array(
				'name'      => $name,
				'service'   => $service,
				'role'      => in_array( $recipient['role'] ?? '', self::ROLES, true ) ? (string) $recipient['role'] : $services[ $service ]['role'],
				'country'   => sanitize_text_field( (string) ( $recipient['country'] ?? '' ) ),
				'safeguard' => $safeguard,
			);
		}

		$clean['minors']         = in_array( $input['minors'] ?? '', self::MINORS, true ) ? $input['minors'] : 'adults';
		$clean['health']         = ! empty( $input['health'] );
		$clean['sources']        = array_values( array_intersect( self::SOURCES, array_map( 'strval', (array) ( $input['sources'] ?? array() ) ) ) );
		$clean['sources_text']   = sanitize_textarea_field( (string) ( $input['sources_text'] ?? '' ) );
		$clean['joint']          = ! empty( $input['joint'] );
		$clean['automated_text'] = sanitize_textarea_field( (string) ( $input['automated_text'] ?? '' ) );
		// Saying "yes" without saying how would leave the policy without the required explanation.
		$clean['automated'] = ! empty( $input['automated'] ) && '' !== $clean['automated_text'];
		$clean['changes']   = in_array( $input['changes'] ?? '', self::CHANGES, true ) ? $input['changes'] : 'site';
		$clean['saved']     = true;

		// The date shown in the policy moves only when an answer changes.
		$content = $clean;
		unset( $content['updated'], $content['hash'], $content['saved'] );
		$hash = md5( (string) wp_json_encode( $content ) );

		$clean['hash']    = $hash;
		$clean['updated'] = $hash === $saved['hash'] && '' !== $saved['updated'] ? $saved['updated'] : gmdate( 'Y-m-d' );

		return $clean;
	}
}
