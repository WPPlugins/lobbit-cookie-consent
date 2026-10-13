<?php
/**
 * The data controller: who answers for the personal data of the site.
 *
 * @package Lobbit_Cookie_Consent
 */

defined( 'ABSPATH' ) || exit;

/**
 * Kept in its own option, apart from the banner settings: every generated
 * document reads the same data from here.
 */
final class Custcc_Controller {

	const OPTION = 'custcc_controller';
	const GROUP  = 'custcc_controller';

	/**
	 * Without these the Cookie Policy cannot say who the controller is.
	 */
	const REQUIRED = array( 'name', 'address', 'email' );

	/**
	 * Default values.
	 *
	 * @return array<string, string>
	 */
	public static function defaults(): array {
		return array(
			'name'      => '',
			'address'   => '',
			'vat'       => '',
			'email'     => '',
			'pec'       => '',
			'phone'     => '',
			'dpo_name'  => '',
			'dpo_email' => '',
			'rep'       => '',
		);
	}

	/**
	 * All the values, merged with the defaults.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );

		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * One value.
	 *
	 * @param string $key Field name.
	 * @return string
	 */
	public static function get( string $key ): string {
		$all = self::all();

		return (string) ( $all[ $key ] ?? '' );
	}

	/**
	 * True when the required fields are filled in.
	 *
	 * @return bool
	 */
	public static function is_complete(): bool {
		foreach ( self::REQUIRED as $key ) {
			if ( '' === self::get( $key ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Sanitize callback for register_setting(). Unknown keys already saved
	 * are kept: other documents can add their own fields to this option.
	 *
	 * @param mixed $input Raw form values.
	 * @return array<string, string>
	 */
	public static function sanitize( $input ): array {
		$saved = get_option( self::OPTION, array() );
		$clean = is_array( $saved ) ? $saved : array();
		$input = is_array( $input ) ? $input : array();

		foreach ( array( 'name', 'address', 'vat', 'phone', 'dpo_name', 'rep' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$clean[ $key ] = sanitize_text_field( (string) $input[ $key ] );
			}
		}

		foreach ( array( 'email', 'pec', 'dpo_email' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$clean[ $key ] = sanitize_email( (string) $input[ $key ] );
			}
		}

		return $clean;
	}

	/**
	 * Who the controller is and how to reach them, as shown at the top of
	 * the Cookie Policy and of the Privacy Policy.
	 *
	 * @return string
	 */
	public static function html(): string {
		$data  = self::all();
		$lines = array( '<strong>' . esc_html( $data['name'] ) . '</strong>', esc_html( $data['address'] ) );

		if ( '' !== $data['vat'] ) {
			/* translators: %s: VAT number or tax code */
			$lines[] = esc_html( sprintf( __( 'VAT number / tax code: %s', 'lobbit-cookie-consent' ), $data['vat'] ) );
		}

		/* translators: %s: email address */
		$lines[] = sprintf( esc_html__( 'Email: %s', 'lobbit-cookie-consent' ), '<a href="mailto:' . esc_attr( $data['email'] ) . '">' . esc_html( $data['email'] ) . '</a>' );

		if ( '' !== $data['pec'] ) {
			/* translators: %s: certified email address */
			$lines[] = sprintf( esc_html__( 'Certified email (PEC): %s', 'lobbit-cookie-consent' ), '<a href="mailto:' . esc_attr( $data['pec'] ) . '">' . esc_html( $data['pec'] ) . '</a>' );
		}

		if ( '' !== $data['phone'] ) {
			/* translators: %s: phone number */
			$lines[] = esc_html( sprintf( __( 'Phone: %s', 'lobbit-cookie-consent' ), $data['phone'] ) );
		}

		$html  = '<p>' . esc_html__( 'The data controller, who decides how and why the personal data collected through this site is used, is:', 'lobbit-cookie-consent' ) . '</p>';
		$html .= '<p class="custcc-policy-controller">' . implode( '<br>', $lines ) . '</p>';

		if ( '' !== $data['rep'] ) {
			/* translators: %s: name and contacts of the representative */
			$html .= '<p>' . esc_html( sprintf( __( 'Representative of the controller in the European Union (article 27 GDPR): %s.', 'lobbit-cookie-consent' ), $data['rep'] ) ) . '</p>';
		}

		if ( '' !== $data['dpo_email'] ) {
			$dpo = '<a href="mailto:' . esc_attr( $data['dpo_email'] ) . '">' . esc_html( $data['dpo_email'] ) . '</a>';

			if ( '' !== $data['dpo_name'] ) {
				$dpo = esc_html( $data['dpo_name'] ) . ', ' . $dpo;
			}

			/* translators: %s: name and email of the data protection officer */
			$html .= '<p>' . sprintf( esc_html__( 'The controller appointed a data protection officer (DPO), who can be reached here: %s.', 'lobbit-cookie-consent' ), $dpo ) . '</p>';
		}

		return $html;
	}
}
