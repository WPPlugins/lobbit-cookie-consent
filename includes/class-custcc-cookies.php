<?php
/**
 * The cookies of this site: what the scan found, what was classified by
 * hand, and the list the policy version was published with.
 *
 * @package Lobbit_Cookie_Consent
 */

defined( 'ABSPATH' ) || exit;

/**
 * One option holds the rows. A row only stores what the catalog cannot say:
 * where the cookie was found and what the site owner changed. Texts of the
 * recognized cookies are read from the catalog every time, so they follow
 * the site language and the plugin updates.
 */
final class Custcc_Cookies {

	const OPTION         = 'custcc_cookies';
	const HISTORY_OPTION = 'custcc_policy_history';
	const HISTORY_LIMIT  = 20;

	const SOURCES       = array( 'plugin', 'server', 'browser' );
	const CUSTOM_FIELDS = array( 'category', 'provider', 'provider_url', 'purpose', 'duration', 'party', 'transfer' );

	/**
	 * The stored rows and the facts about the last scan.
	 *
	 * @return array{rows: array<string, array<string, mixed>>, scan: array<string, mixed>}
	 */
	public static function data(): array {
		$data = get_option( self::OPTION, array() );
		$data = is_array( $data ) ? $data : array();

		return array(
			'rows' => is_array( $data['rows'] ?? null ) ? $data['rows'] : array(),
			'scan' => is_array( $data['scan'] ?? null ) ? $data['scan'] : array(),
		);
	}

	/**
	 * True for a cookie name the plugin can store. A trailing * stands for
	 * "every name with this beginning".
	 *
	 * @param string $name Cookie name.
	 * @return bool
	 */
	public static function is_name( string $name ): bool {
		return 1 === preg_match( '/^[A-Za-z0-9_.\-]{1,64}\*?$/', $name );
	}

	/**
	 * Name shown for the site itself as a provider.
	 *
	 * @return string
	 */
	public static function site_name(): string {
		$name = (string) Custcc_Controller::get( 'name' );

		return '' !== $name ? $name : (string) get_bloginfo( 'name' );
	}

	/**
	 * Every row with its texts: catalog values first, then the changes made
	 * by hand.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all(): array {
		$data      = self::data();
		$catalog   = Custcc_Catalog::cookies();
		$providers = Custcc_Catalog::providers();
		$out       = array();

		foreach ( $data['rows'] as $name => $row ) {
			$name   = (string) $name;
			$custom = is_array( $row['custom'] ?? null ) ? $row['custom'] : array();
			$known  = $catalog[ $name ] ?? null;

			$resolved = array(
				'name'         => $name,
				'category'     => '',
				'provider_key' => '',
				'provider'     => '',
				'provider_url' => '',
				'country'      => '',
				'transfer'     => 'none',
				'party'        => 'first',
				'purpose'      => '',
				'duration'     => self::ttl_label( $row['ttl'] ?? null ),
				'sources'      => array_values( array_intersect( self::SOURCES, (array) ( $row['sources'] ?? array() ) ) ),
				'manual'       => ! empty( $row['manual'] ),
				'ignored'      => ! empty( $row['ignored'] ),
				'in_catalog'   => null !== $known,
				'edited'       => array() !== $custom,
			);

			if ( null !== $known ) {
				$provider = $providers[ $known['provider'] ] ?? $providers[ Custcc_Catalog::SITE ];

				$resolved = array_merge(
					$resolved,
					array(
						'category'     => $known['category'],
						'provider_key' => $known['provider'],
						'provider'     => (string) $provider['name'],
						'provider_url' => (string) $provider['url'],
						'country'      => (string) $provider['country'],
						'transfer'     => (string) $provider['transfer'],
						'party'        => $known['party'],
						'purpose'      => $known['purpose'],
						'duration'     => $known['duration'],
					)
				);
			}

			foreach ( $custom as $field => $value ) {
				if ( '' === (string) $value ) {
					continue;
				}

				$resolved[ $field ] = (string) $value;

				// A provider typed by hand replaces the catalog one as a whole.
				if ( 'provider' === $field ) {
					$resolved['provider_key'] = 'custom';
					$resolved['provider_url'] = (string) ( $custom['provider_url'] ?? '' );
					$resolved['country']      = '';
					$resolved['transfer']     = (string) ( $custom['transfer'] ?? 'none' );
				}
			}

			if ( '' === $resolved['provider_key'] || Custcc_Catalog::SITE === $resolved['provider_key'] ) {
				$resolved['provider_key'] = Custcc_Catalog::SITE;
				$resolved['provider']     = self::site_name();
			}

			if ( '' === $resolved['category'] ) {
				$resolved['status'] = 'unknown';
			} elseif ( null !== $known && ! $resolved['edited'] ) {
				$resolved['status'] = 'known';
			} else {
				$resolved['status'] = 'manual';
			}

			$out[ $name ] = $resolved;
		}

		uasort(
			$out,
			static function ( array $a, array $b ): int {
				$order = array_flip( array_merge( Custcc_Settings::category_slugs(), array( '' ) ) );

				return array( $order[ $a['category'] ] ?? 9, strtolower( $a['provider'] ), strtolower( $a['name'] ) ) <=> array( $order[ $b['category'] ] ?? 9, strtolower( $b['provider'] ), strtolower( $b['name'] ) );
			}
		);

		return $out;
	}

	/**
	 * The rows that go into the Cookie Policy: classified and not ignored.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function published_rows(): array {
		return array_filter(
			self::all(),
			static function ( array $row ): bool {
				return ! $row['ignored'] && '' !== $row['category'];
			}
		);
	}

	/**
	 * How many cookies still wait for a category.
	 *
	 * @return int
	 */
	public static function count_unknown(): int {
		return count(
			array_filter(
				self::all(),
				static function ( array $row ): bool {
					return ! $row['ignored'] && 'unknown' === $row['status'];
				}
			)
		);
	}

	/**
	 * Lifetime seen in a Set-Cookie header, in words.
	 *
	 * @param mixed $ttl Seconds, 0 for a session cookie, null when unknown.
	 * @return string
	 */
	public static function ttl_label( $ttl ): string {
		if ( null === $ttl || '' === $ttl ) {
			return '';
		}

		$ttl = (int) $ttl;

		if ( $ttl <= 0 ) {
			return __( 'Session', 'lobbit-cookie-consent' );
		}

		if ( $ttl < 90 ) {
			return __( '1 minute', 'lobbit-cookie-consent' );
		}

		if ( $ttl < 2 * HOUR_IN_SECONDS ) {
			/* translators: %d: number of minutes, 2 or more */
			return sprintf( __( '%d minutes', 'lobbit-cookie-consent' ), (int) round( $ttl / MINUTE_IN_SECONDS ) );
		}

		if ( $ttl < 2 * DAY_IN_SECONDS ) {
			/* translators: %d: number of hours, 2 or more */
			return sprintf( __( '%d hours', 'lobbit-cookie-consent' ), (int) round( $ttl / HOUR_IN_SECONDS ) );
		}

		if ( $ttl < 60 * DAY_IN_SECONDS ) {
			/* translators: %d: number of days */
			return sprintf( __( '%d days', 'lobbit-cookie-consent' ), (int) round( $ttl / DAY_IN_SECONDS ) );
		}

		/* translators: %d: number of months */
		return sprintf( __( '%d months', 'lobbit-cookie-consent' ), (int) round( $ttl / ( 30 * DAY_IN_SECONDS ) ) );
	}

	/**
	 * Cleans the values typed in the edit form.
	 *
	 * @param array<string, mixed> $input Raw values.
	 * @return array<string, string> Only the fields with a value.
	 */
	public static function sanitize_custom( array $input ): array {
		$clean = array(
			'category'     => in_array( $input['category'] ?? '', Custcc_Settings::category_slugs(), true ) ? (string) $input['category'] : '',
			'provider'     => sanitize_text_field( (string) ( $input['provider'] ?? '' ) ),
			'provider_url' => esc_url_raw( trim( (string) ( $input['provider_url'] ?? '' ) ), array( 'http', 'https' ) ),
			'purpose'      => sanitize_textarea_field( (string) ( $input['purpose'] ?? '' ) ),
			'duration'     => sanitize_text_field( (string) ( $input['duration'] ?? '' ) ),
			'party'        => in_array( $input['party'] ?? '', Custcc_Catalog::PARTIES, true ) ? (string) $input['party'] : '',
			'transfer'     => in_array( $input['transfer'] ?? '', Custcc_Catalog::TRANSFERS, true ) ? (string) $input['transfer'] : '',
		);

		// Address and transfer describe the provider typed by hand: alone they mean nothing.
		if ( '' === $clean['provider'] ) {
			$clean['provider_url'] = '';
			$clean['transfer']     = '';
		}

		return array_filter(
			$clean,
			static function ( string $value ): bool {
				return '' !== $value;
			}
		);
	}

	/**
	 * Adds a cookie by hand or changes one.
	 *
	 * For a cookie of the catalog only the values that differ from the
	 * catalog are kept, so an untouched field keeps following it.
	 *
	 * @param string               $name  Cookie name.
	 * @param array<string, mixed> $input Raw values of the form.
	 * @return bool False when the name is not valid.
	 */
	public static function save_row( string $name, array $input ): bool {
		$name = trim( $name );

		if ( ! self::is_name( $name ) ) {
			return false;
		}

		$data   = self::data();
		$custom = self::sanitize_custom( $input );
		$all    = self::all();

		if ( isset( $data['rows'][ $name ] ) && isset( $all[ $name ] ) && $all[ $name ]['in_catalog'] ) {
			// Compare with the plain catalog values, not with the current ones.
			$data['rows'][ $name ]['custom'] = array();
			update_option( self::OPTION, $data );
			$plain = self::all()[ $name ];

			foreach ( $custom as $field => $value ) {
				$same = (string) ( $plain[ $field ] ?? '' ) === $value;

				if ( $same ) {
					unset( $custom[ $field ] );
				}
			}

			if ( ! isset( $custom['provider'] ) ) {
				unset( $custom['provider_url'], $custom['transfer'] );
			}
		}

		if ( ! isset( $data['rows'][ $name ] ) ) {
			$data['rows'][ $name ] = array(
				'sources' => array(),
				// A name of the catalog added by hand is still a catalog cookie.
				'manual'  => true,
			);
		}

		$data['rows'][ $name ]['custom'] = $custom;

		self::store( $data );

		return true;
	}

	/**
	 * Leaves a cookie out of the policy, or takes it back in.
	 *
	 * @param string $name    Cookie name.
	 * @param bool   $ignored True to leave it out.
	 */
	public static function set_ignored( string $name, bool $ignored ): void {
		$data = self::data();

		if ( ! isset( $data['rows'][ $name ] ) ) {
			return;
		}

		$data['rows'][ $name ]['ignored'] = $ignored;

		self::store( $data );
	}

	/**
	 * Removes a row. A cookie that is still on the site comes back with the
	 * next scan.
	 *
	 * @param string $name Cookie name.
	 */
	public static function delete( string $name ): void {
		$data = self::data();

		unset( $data['rows'][ $name ] );

		self::store( $data );
	}

	/**
	 * Takes the result of a scan in.
	 *
	 * @param array<string, array<string, int|null>> $found   Source => cookie name => lifetime in seconds (null when unknown).
	 * @param string[]                               $sources The sources this scan covered: their old marks are replaced.
	 * @param array<string, mixed>                   $scan    Facts about the scan, kept for the admin page. Empty leaves the old ones.
	 */
	public static function apply_scan( array $found, array $sources, array $scan = array() ): void {
		$data    = self::data();
		$sources = array_values( array_intersect( self::SOURCES, $sources ) );
		$catalog = array_keys( Custcc_Catalog::cookies() );

		foreach ( $data['rows'] as $name => $row ) {
			$data['rows'][ $name ]['sources'] = array_values( array_diff( (array) ( $row['sources'] ?? array() ), $sources ) );
		}

		foreach ( $sources as $source ) {
			foreach ( (array) ( $found[ $source ] ?? array() ) as $seen => $ttl ) {
				$seen = (string) $seen;

				// The closest name wins, among the rows already there (also the
				// ones typed by hand) and the catalog; otherwise the bare name.
				$name = Custcc_Catalog::best_match( $seen, array_merge( array_map( 'strval', array_keys( $data['rows'] ) ), $catalog ) );
				$name = '' !== $name ? $name : $seen;

				if ( ! self::is_name( $name ) ) {
					continue;
				}

				if ( ! isset( $data['rows'][ $name ] ) ) {
					$data['rows'][ $name ] = array( 'sources' => array() );
				}

				if ( ! in_array( $source, $data['rows'][ $name ]['sources'], true ) ) {
					$data['rows'][ $name ]['sources'][] = $source;
				}

				if ( null !== $ttl ) {
					$data['rows'][ $name ]['ttl'] = (int) $ttl;
				}
			}
		}

		// What no source sees any more goes away, unless somebody worked on it.
		foreach ( $data['rows'] as $name => $row ) {
			if ( empty( $row['sources'] ) && empty( $row['custom'] ) && empty( $row['manual'] ) && empty( $row['ignored'] ) ) {
				unset( $data['rows'][ $name ] );
			}
		}

		if ( array() !== $scan ) {
			$data['scan'] = $scan;
		}

		self::store( $data );
	}

	/**
	 * Replaces every row, as an import does. The facts about the last scan
	 * of this site stay.
	 *
	 * @param array<string, array<string, mixed>> $rows Clean rows by cookie name.
	 */
	public static function replace_rows( array $rows ): void {
		$data         = self::data();
		$data['rows'] = $rows;

		self::store( $data );
	}

	/**
	 * Saves the rows and notes the day the published list changed.
	 *
	 * @param array<string, mixed> $data Rows and scan facts.
	 */
	private static function store( array $data ): void {
		update_option( self::OPTION, $data );

		$policy = get_option( Custcc_Settings::POLICY_OPTION, array() );
		$policy = is_array( $policy ) ? $policy : array();
		$hash   = self::list_hash();
		$change = false;

		// The first list is the one the current version stands for.
		if ( ! isset( $policy['published'] ) ) {
			$policy['published'] = self::snapshot();
			$policy['list_hash'] = $hash;
			$change              = true;
		} elseif ( ( $policy['list_hash'] ?? '' ) !== $hash ) {
			$policy['list_hash'] = $hash;
			$policy['updated']   = gmdate( 'Y-m-d' );
			$change              = true;
		}

		if ( $change ) {
			update_option( Custcc_Settings::POLICY_OPTION, $policy );
		}
	}

	/**
	 * Fingerprint of everything the policy table shows.
	 *
	 * @return string
	 */
	private static function list_hash(): string {
		$parts = array();

		foreach ( self::published_rows() as $row ) {
			$parts[] = implode( '|', array( $row['name'], $row['category'], $row['provider'], $row['party'], $row['purpose'], $row['duration'], $row['transfer'] ) );
		}

		sort( $parts );

		return md5( implode( "\n", $parts ) );
	}

	/**
	 * What a visitor agrees to: the optional cookies with their category and
	 * the third parties involved.
	 *
	 * @return array{cookies: array<string, string>, providers: string[]}
	 */
	public static function snapshot(): array {
		$cookies   = array();
		$providers = array();

		foreach ( self::published_rows() as $row ) {
			if ( in_array( $row['category'], Custcc_Settings::OPTIONAL_CATEGORIES, true ) ) {
				$cookies[ $row['name'] ] = $row['category'];
			}

			if ( Custcc_Catalog::SITE !== $row['provider_key'] ) {
				$providers[] = $row['provider'];
			}
		}

		ksort( $cookies );
		$providers = array_values( array_unique( $providers ) );
		sort( $providers );

		return array(
			'cookies'   => $cookies,
			'providers' => $providers,
		);
	}

	/**
	 * What is new since the current policy version was published and needs
	 * a new consent: a new optional cookie, a cookie moved to another
	 * optional category, a new third party.
	 *
	 * Removed cookies and changes among the necessary ones are not here:
	 * they only update the date of the policy.
	 *
	 * @return array{cookies: array<string, string>, providers: string[]}
	 */
	public static function pending(): array {
		$policy    = get_option( Custcc_Settings::POLICY_OPTION, array() );
		$published = is_array( $policy ) && is_array( $policy['published'] ?? null ) ? $policy['published'] : null;
		$none      = array(
			'cookies'   => array(),
			'providers' => array(),
		);

		// No list yet: nothing was scanned, so nothing can be new.
		if ( null === $published ) {
			return $none;
		}

		$now = self::snapshot();

		return array(
			'cookies'   => array_diff_assoc( $now['cookies'], (array) ( $published['cookies'] ?? array() ) ),
			'providers' => array_values( array_diff( $now['providers'], (array) ( $published['providers'] ?? array() ) ) ),
		);
	}

	/**
	 * True when the list changed in a way that needs a new consent.
	 *
	 * @return bool
	 */
	public static function has_pending(): bool {
		$pending = self::pending();

		return array() !== $pending['cookies'] || array() !== $pending['providers'];
	}

	/**
	 * Called when the policy version is raised: the current list becomes the
	 * published one and a copy is kept with the version, as the proof of
	 * what the visitors were told.
	 *
	 * @param int $version The new version.
	 */
	public static function record_version( int $version ): void {
		$policy = get_option( Custcc_Settings::POLICY_OPTION, array() );
		$policy = is_array( $policy ) ? $policy : array();

		$policy['published'] = self::snapshot();
		$policy['list_hash'] = self::list_hash();
		$policy['updated']   = gmdate( 'Y-m-d' );

		update_option( Custcc_Settings::POLICY_OPTION, $policy );

		$history = self::history();
		$cookies = array();

		foreach ( self::published_rows() as $row ) {
			$cookies[] = array(
				'name'     => $row['name'],
				'category' => $row['category'],
				'provider' => $row['provider'],
				'purpose'  => $row['purpose'],
				'duration' => $row['duration'],
			);
		}

		array_unshift(
			$history,
			array(
				'version' => $version,
				'date'    => gmdate( 'Y-m-d' ),
				'cookies' => $cookies,
			)
		);

		update_option( self::HISTORY_OPTION, array_slice( $history, 0, self::HISTORY_LIMIT ), false );
	}

	/**
	 * The published versions with their list, newest first.
	 *
	 * @return array<int, array{version: int, date: string, cookies: array<int, array<string, string>>}>
	 */
	public static function history(): array {
		$history = get_option( self::HISTORY_OPTION, array() );

		return is_array( $history ) ? $history : array();
	}

	/**
	 * Names to remove from the browser when a category is withdrawn.
	 *
	 * @return array<string, string[]>
	 */
	public static function clear_names(): array {
		$names = array();

		foreach ( self::published_rows() as $row ) {
			if ( in_array( $row['category'], Custcc_Settings::OPTIONAL_CATEGORIES, true ) ) {
				$names[ $row['category'] ][] = $row['name'];
			}
		}

		return $names;
	}
}
