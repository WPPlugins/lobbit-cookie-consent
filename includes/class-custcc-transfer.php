<?php
/**
 * Export and import of the plugin configuration as a JSON file.
 *
 * @package Lobbit_Cookie_Consent
 */

defined( 'ABSPATH' ) || exit;

/**
 * The file holds the settings, the data controller, the list of the cookies
 * and the Privacy Policy answers. Left out on purpose: the consent log (it
 * has its own CSV), the history of the policy versions (it is the proof of
 * what the visitors of this site were told) and the ids of the linked pages
 * (on another site they point to other pages).
 */
final class Custcc_Transfer {

	const FORMAT   = 1;
	const SLUG     = 'lobbit-cookie-consent';
	const MAX_SIZE = 1048576;

	/**
	 * Settings that belong to this site only.
	 */
	const LOCAL_SETTINGS = array( 'policy_page_id', 'privacy_page_id' );

	/**
	 * Values of the Privacy Policy answers worked out on save.
	 */
	const LOCAL_PRIVACY = array( 'saved', 'updated', 'hash' );

	/**
	 * The sections of the file.
	 *
	 * @return array<string, string>
	 */
	public static function sections(): array {
		return array(
			'settings'   => __( 'Settings: banner, recall, integrations with their ids and scripts, consent log', 'lobbit-cookie-consent' ),
			'controller' => __( 'Data controller', 'lobbit-cookie-consent' ),
			'cookies'    => __( 'List of the cookies, with the changes made by hand', 'lobbit-cookie-consent' ),
			'privacy'    => __( 'Privacy Policy answers', 'lobbit-cookie-consent' ),
		);
	}

	/**
	 * The current values of one section, as they go into the file.
	 *
	 * @param string $section Section slug.
	 * @return array<string, mixed>
	 */
	public static function current( string $section ): array {
		switch ( $section ) {
			case 'settings':
				$values = Custcc_Settings::all();
				return array_diff_key( $values, array_flip( self::LOCAL_SETTINGS ) );

			case 'controller':
				return Custcc_Controller::all();

			case 'cookies':
				$data = Custcc_Cookies::data();
				ksort( $data['rows'] );
				return array( 'rows' => $data['rows'] );

			case 'privacy':
				$values = Custcc_Privacy::all();
				return array_diff_key( $values, array_flip( self::LOCAL_PRIVACY ) );
		}

		return array();
	}

	/**
	 * The export file.
	 *
	 * @param string[] $sections Sections to put in it.
	 * @return array<string, mixed>
	 */
	public static function export( array $sections ): array {
		$out = array(
			'plugin'   => self::SLUG,
			'format'   => self::FORMAT,
			'version'  => CUSTCC_VERSION,
			'exported' => gmdate( 'c' ),
			'site'     => home_url( '/' ),
			'sections' => array(),
		);

		foreach ( array_intersect( array_keys( self::sections() ), $sections ) as $section ) {
			$out['sections'][ $section ] = self::current( $section );
		}

		return $out;
	}

	/**
	 * Reads an export file.
	 *
	 * @param string $json Content of the file.
	 * @return array<string, mixed>|WP_Error The file with only the known sections, or why it cannot be used.
	 */
	public static function parse( string $json ) {
		if ( strlen( $json ) > self::MAX_SIZE ) {
			return new WP_Error( 'custcc_too_big', __( 'The file is too big for an export of this plugin.', 'lobbit-cookie-consent' ) );
		}

		$data = json_decode( $json, true );

		if ( ! is_array( $data ) || self::SLUG !== ( $data['plugin'] ?? '' ) || ! is_array( $data['sections'] ?? null ) ) {
			return new WP_Error( 'custcc_not_export', __( 'This is not an export file of Lobbit Cookie Consent.', 'lobbit-cookie-consent' ) );
		}

		if ( (int) ( $data['format'] ?? 0 ) > self::FORMAT ) {
			return new WP_Error( 'custcc_newer', __( 'The file comes from a newer version of the plugin: update the plugin on this site first.', 'lobbit-cookie-consent' ) );
		}

		$sections = array();

		foreach ( array_keys( self::sections() ) as $section ) {
			if ( is_array( $data['sections'][ $section ] ?? null ) ) {
				$sections[ $section ] = $data['sections'][ $section ];
			}
		}

		if ( array() === $sections ) {
			return new WP_Error( 'custcc_empty', __( 'The file holds nothing this plugin can import.', 'lobbit-cookie-consent' ) );
		}

		return array(
			'version'  => sanitize_text_field( (string) ( $data['version'] ?? '' ) ),
			'exported' => sanitize_text_field( (string) ( $data['exported'] ?? '' ) ),
			'site'     => esc_url_raw( (string) ( $data['site'] ?? '' ) ),
			'sections' => $sections,
		);
	}

	/**
	 * A section of the file, cleaned the same way as the values saved from
	 * the settings page.
	 *
	 * @param string               $section Section slug.
	 * @param array<string, mixed> $values  Values from the file.
	 * @return array<string, mixed> The values as they would be stored.
	 */
	public static function clean( string $section, array $values ): array {
		switch ( $section ) {
			case 'settings':
				// The pages stay the ones linked on this site.
				$values = array_diff_key( $values, array_flip( array_merge( self::LOCAL_SETTINGS, array( '_tab', 'bump_version' ) ) ) );
				$values = array_merge( Custcc_Settings::defaults(), $values );

				foreach ( self::LOCAL_SETTINGS as $key ) {
					$values[ $key ] = Custcc_Settings::get( $key );
				}

				return Custcc_Settings::sanitize( $values );

			case 'controller':
				$values = array_merge( Custcc_Controller::defaults(), array_intersect_key( $values, Custcc_Controller::defaults() ) );
				return array_merge( Custcc_Controller::defaults(), Custcc_Controller::sanitize( $values ) );

			case 'cookies':
				return array( 'rows' => self::clean_rows( is_array( $values['rows'] ?? null ) ? $values['rows'] : array() ) );

			case 'privacy':
				$clean = Custcc_Privacy::sanitize( $values );

				// The sanitize callback keeps the details saved on this site
				// when the form does not send them: the file replaces them all.
				foreach ( $clean['activities'] as $slug => $row ) {
					$given = is_array( $values['activities'][ $slug ] ?? null ) ? $values['activities'][ $slug ] : array();

					foreach ( array( 'data', 'other', 'retention' ) as $key ) {
						if ( ! isset( $given[ $key ] ) ) {
							unset( $clean['activities'][ $slug ][ $key ] );
						}
					}
				}

				return array_diff_key( $clean, array_flip( self::LOCAL_PRIVACY ) );
		}

		return array();
	}

	/**
	 * Cookie rows from the file.
	 *
	 * @param array<mixed, mixed> $rows Rows by cookie name.
	 * @return array<string, array<string, mixed>>
	 */
	private static function clean_rows( array $rows ): array {
		$clean = array();

		foreach ( $rows as $name => $row ) {
			$name = (string) $name;

			if ( ! Custcc_Cookies::is_name( $name ) || ! is_array( $row ) ) {
				continue;
			}

			$item = array(
				'sources' => array_values( array_intersect( Custcc_Cookies::SOURCES, array_map( 'strval', (array) ( $row['sources'] ?? array() ) ) ) ),
				'custom'  => Custcc_Cookies::sanitize_custom( is_array( $row['custom'] ?? null ) ? $row['custom'] : array() ),
			);

			if ( ! empty( $row['manual'] ) ) {
				$item['manual'] = true;
			}

			if ( ! empty( $row['ignored'] ) ) {
				$item['ignored'] = true;
			}

			if ( isset( $row['ttl'] ) && is_numeric( $row['ttl'] ) ) {
				$item['ttl'] = max( 0, (int) $row['ttl'] );
			}

			$clean[ $name ] = $item;
		}

		ksort( $clean );

		return $clean;
	}

	/**
	 * What importing the file would change, section by section.
	 *
	 * @param array<string, mixed> $file The file as returned by parse().
	 * @return array<string, array<string, mixed>> Per section: "changed" (keys or cookie names), and for the cookies "added" and "removed".
	 */
	public static function preview( array $file ): array {
		$out = array();

		foreach ( $file['sections'] as $section => $values ) {
			$new = self::clean( $section, $values );
			$now = self::current( $section );

			if ( 'cookies' === $section ) {
				// Both sides in the same shape: a row without changes by hand has none stored.
				$now['rows'] = self::clean_rows( $now['rows'] );

				$added   = array_keys( array_diff_key( $new['rows'], $now['rows'] ) );
				$removed = array_keys( array_diff_key( $now['rows'], $new['rows'] ) );
				$changed = array();

				foreach ( array_intersect_key( $new['rows'], $now['rows'] ) as $name => $row ) {
					if ( self::normalize( $row ) !== self::normalize( $now['rows'][ $name ] ) ) {
						$changed[] = (string) $name;
					}
				}

				$out[ $section ] = array(
					'added'   => array_map( 'strval', $added ),
					'removed' => array_map( 'strval', $removed ),
					'changed' => $changed,
				);
				continue;
			}

			$changed = array();
			$new     = array_diff_key( $new, array_flip( array_merge( self::LOCAL_SETTINGS, self::LOCAL_PRIVACY ) ) );

			foreach ( $new as $key => $value ) {
				if ( self::normalize( $value ) !== self::normalize( $now[ $key ] ?? null ) ) {
					$changed[] = (string) $key;
				}
			}

			$out[ $section ] = array( 'changed' => $changed );
		}

		return $out;
	}

	/**
	 * A value in a form that compares equal however it was stored.
	 *
	 * @param mixed $value Any value.
	 * @return string
	 */
	private static function normalize( $value ): string {
		if ( is_array( $value ) ) {
			ksort( $value );
			$parts = array();

			foreach ( $value as $key => $item ) {
				$parts[] = $key . ':' . self::normalize( $item );
			}

			return '[' . implode( ',', $parts ) . ']';
		}

		if ( is_bool( $value ) ) {
			return $value ? '1' : '';
		}

		return (string) $value;
	}

	/**
	 * Writes the chosen sections of the file. Each section replaces the
	 * current one as a whole.
	 *
	 * New optional cookies or providers in the list do not raise the policy
	 * version by themselves: the admin sees the usual notice and publishes
	 * the new version, as after a scan.
	 *
	 * @param array<string, mixed> $file     The file as returned by parse().
	 * @param string[]             $sections Sections to import.
	 * @return string[] The sections written.
	 */
	public static function import( array $file, array $sections ): array {
		$done = array();

		// The cookies go first: saving the settings then adds the cookies of
		// the plugins and services active on this site, as it always does.
		$order = array_intersect( array( 'cookies', 'controller', 'settings', 'privacy' ), array_keys( $file['sections'] ), $sections );

		foreach ( $order as $section ) {
			$values = self::clean( $section, $file['sections'][ $section ] );

			switch ( $section ) {
				case 'settings':
					update_option( Custcc_Settings::OPTION, $values );
					break;

				case 'controller':
					update_option( Custcc_Controller::OPTION, $values );
					break;

				case 'cookies':
					Custcc_Cookies::replace_rows( $values['rows'] );
					break;

				case 'privacy':
					// Without the old answers the sanitize callback has nothing to fill the gaps with.
					delete_option( Custcc_Privacy::OPTION );
					update_option( Custcc_Privacy::OPTION, Custcc_Privacy::sanitize( $values ) );
					break;
			}

			$done[] = $section;
		}

		return $done;
	}
}
