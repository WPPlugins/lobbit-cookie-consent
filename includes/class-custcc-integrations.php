<?php
/**
 * Integrations: Google Analytics 4, Google Tag Manager, Meta Pixel, custom
 * scripts by category and the attribute that keeps any other script blocked.
 *
 * @package Lobbit_Cookie_Consent
 */

defined( 'ABSPATH' ) || exit;

/**
 * PHP only prints data: IDs and options go into the JSON block of the banner,
 * custom scripts into inert <template> elements. assets/js/integrations.js
 * loads each service when the visitor allows its category.
 */
final class Custcc_Integrations {

	/**
	 * Registers the hooks.
	 */
	public static function init(): void {
		add_filter( 'script_loader_tag', array( __CLASS__, 'block_tag' ), 10, 2 );
	}

	/**
	 * True for a GA4 measurement ID.
	 *
	 * @param string $id Value to check.
	 * @return bool
	 */
	public static function is_ga4_id( string $id ): bool {
		return 1 === preg_match( '/^G-[A-Z0-9]{4,20}$/', $id );
	}

	/**
	 * True for a Google Tag Manager container ID.
	 *
	 * @param string $id Value to check.
	 * @return bool
	 */
	public static function is_gtm_id( string $id ): bool {
		return 1 === preg_match( '/^GTM-[A-Z0-9]{4,12}$/', $id );
	}

	/**
	 * True for a Meta Pixel ID.
	 *
	 * @param string $id Value to check.
	 * @return bool
	 */
	public static function is_pixel_id( string $id ): bool {
		return 1 === preg_match( '/^[0-9]{5,20}$/', $id );
	}

	/**
	 * Values the script needs. Only the services with a valid ID are listed.
	 *
	 * @return array<string, mixed>
	 */
	public static function config(): array {
		$settings = Custcc_Settings::all();

		$config = array(
			'mode'            => in_array( $settings['google_mode'], Custcc_Settings::GOOGLE_MODES, true ) ? $settings['google_mode'] : 'basic',
			'signals'         => ! empty( $settings['ga4_signals'] ),
			'adsPersonalized' => ! empty( $settings['ads_personalized'] ),
		);

		if ( self::is_ga4_id( (string) $settings['ga4_id'] ) ) {
			$config['ga4'] = $settings['ga4_id'];
		}

		if ( self::is_gtm_id( (string) $settings['gtm_id'] ) ) {
			$config['gtm'] = $settings['gtm_id'];
		}

		if ( self::is_pixel_id( (string) $settings['pixel_id'] ) ) {
			$config['pixel'] = $settings['pixel_id'];
		}

		return $config;
	}

	/**
	 * Cookies removed from the browser when a category is withdrawn: the
	 * built-in names, the ones typed in the settings and the ones in the
	 * list of the cookies of the site.
	 *
	 * @return array<string, string[]>
	 */
	public static function clear_patterns(): array {
		$patterns = Custcc_Banner::CLEAR_ON_WITHDRAW;
		$listed   = Custcc_Cookies::clear_names();

		foreach ( Custcc_Settings::OPTIONAL_CATEGORIES as $category ) {
			$extra = array_filter( explode( "\n", (string) Custcc_Settings::get( 'clear_' . $category ) ) );
			$extra = array_merge( $extra, $listed[ $category ] ?? array() );

			$patterns[ $category ] = array_values( array_unique( array_merge( $patterns[ $category ] ?? array(), $extra ) ) );
		}

		return $patterns;
	}

	/**
	 * Prints the custom scripts of each category inside a <template>: the
	 * browser parses it but runs and loads nothing until the script of the
	 * plugin copies it into the page.
	 */
	public static function render_templates(): void {
		foreach ( Custcc_Settings::OPTIONAL_CATEGORIES as $category ) {
			$code = trim( (string) Custcc_Settings::get( 'scripts_' . $category ) );

			if ( '' === $code ) {
				continue;
			}

			printf(
				'<template data-custcc-category="%s">%s</template>' . "\n",
				esc_attr( $category ),
				$code // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML and JavaScript saved by a user with the unfiltered_html capability.
			);
		}
	}

	/**
	 * Keeps the scripts enqueued by a theme or another plugin blocked until
	 * the visitor allows their category.
	 *
	 * The handles come from the custcc_blocked_handles filter, as an array
	 * of handle => category: array( 'some-tracker' => 'marketing' ).
	 *
	 * @param string $tag    The script tag, with its inline parts.
	 * @param string $handle Script handle.
	 * @return string
	 */
	public static function block_tag( $tag, $handle ) {
		/**
		 * Filters the script handles to keep blocked.
		 *
		 * @param array<string, string> $handles Handle => category (statistics or marketing).
		 */
		$handles  = apply_filters( 'custcc_blocked_handles', array() );
		$category = is_array( $handles ) ? ( $handles[ $handle ] ?? '' ) : '';

		if ( ! in_array( $category, Custcc_Settings::OPTIONAL_CATEGORIES, true ) || ! Custcc_Banner::is_active() ) {
			return $tag;
		}

		$processor = new WP_HTML_Tag_Processor( (string) $tag );

		while ( $processor->next_tag( 'script' ) ) {
			$type = $processor->get_attribute( 'type' );
			$src  = $processor->get_attribute( 'src' );

			// The real type comes back when the script is released.
			if ( is_string( $type ) && '' !== $type && 'text/javascript' !== $type ) {
				$processor->set_attribute( 'data-custcc-type', $type );
			}

			if ( is_string( $src ) ) {
				$processor->set_attribute( 'data-src', $src );
				$processor->remove_attribute( 'src' );
			}

			$processor->set_attribute( 'type', 'text/plain' );
			$processor->set_attribute( 'data-custcc-category', $category );
		}

		return $processor->get_updated_html();
	}
}
