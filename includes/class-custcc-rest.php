<?php
/**
 * Public REST endpoint that records the choices made in the banner.
 *
 * @package Lobbit_Cookie_Consent
 */

defined( 'ABSPATH' ) || exit;

/**
 * POST /wp-json/custcc/v1/events
 *
 * The endpoint is public and has no nonce on purpose: the banner also runs on
 * pages served from a full-page cache, where a nonce would be expired. It is
 * protected by a same-site check, a strict schema and a rate limit, and it
 * can only add rows to the log.
 */
final class Custcc_Rest {

	const REST_NAMESPACE = 'custcc/v1';
	const RATE_LIMIT     = 10;
	const RATE_WINDOW    = 60;

	/**
	 * Registers the hooks.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Registers the route.
	 */
	public static function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/events',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'create_event' ),
				// Public by design: visitors are not logged in. See the class comment.
				'permission_callback' => '__return_true',
				'args'                => array(
					'consent_id'     => array(
						'type'     => 'string',
						'required' => true,
						'pattern'  => '^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$',
					),
					'action'         => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => Custcc_Consent_Log::ACTIONS,
					),
					'source'         => array(
						'type'    => 'string',
						'enum'    => Custcc_Consent_Log::SOURCES,
						'default' => 'banner',
					),
					'categories'     => array(
						'type'     => 'array',
						'required' => true,
						'maxItems' => 10,
						'items'    => array(
							'type' => 'string',
							'enum' => Custcc_Settings::category_slugs(),
						),
					),
					'policy_version' => array(
						'type'      => 'string',
						'maxLength' => 40,
						'default'   => '',
					),
					'page_url'       => array(
						'type'      => 'string',
						'maxLength' => 2000,
						'default'   => '',
					),
				),
			)
		);
	}

	/**
	 * Stores one consent event.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_event( WP_REST_Request $request ) {
		if ( ! self::is_same_site( $request ) ) {
			return new WP_Error( 'custcc_forbidden', __( 'Request not allowed.', 'lobbit-cookie-consent' ), array( 'status' => 403 ) );
		}

		$ip = self::client_ip();

		if ( ! self::within_rate_limit( $ip ) ) {
			return new WP_Error( 'custcc_too_many', __( 'Too many requests.', 'lobbit-cookie-consent' ), array( 'status' => 429 ) );
		}

		$action     = (string) $request['action'];
		$categories = Custcc_Consent_Log::normalize_categories( (array) $request['categories'] );

		// The action decides the categories, not the other way round.
		if ( 'accept_all' === $action ) {
			$categories = Custcc_Settings::category_slugs();
		} elseif ( 'reject' === $action || 'withdraw' === $action ) {
			$categories = array( 'necessary' );
		}

		$id = Custcc_Consent_Log::insert(
			array(
				'consent_id'     => (string) $request['consent_id'],
				'action'         => $action,
				'source'         => (string) $request['source'],
				'categories'     => $categories,
				// The stored version is the one published by the site. The one
				// the browser was answering is kept next to it: they differ
				// only when a page stayed open across a policy change.
				'policy_version' => Custcc_Settings::policy_version(),
				'client_version' => sanitize_text_field( (string) $request['policy_version'] ),
				'ip'             => Custcc_Consent_Log::anonymize_ip( $ip, (string) Custcc_Settings::get( 'ip_mode' ) ),
				'user_agent'     => sanitize_text_field( (string) $request->get_header( 'user_agent' ) ),
				'page_url'       => self::clean_page_url( (string) $request['page_url'] ),
			)
		);

		if ( false === $id ) {
			return new WP_Error( 'custcc_not_stored', __( 'The choice could not be stored.', 'lobbit-cookie-consent' ), array( 'status' => 500 ) );
		}

		$response = new WP_REST_Response( array( 'ok' => true ), 201 );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * True when the request comes from a page of this site. Browsers always
	 * send Origin on a cross-site POST, so a foreign page cannot fill the log
	 * through its visitors.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	private static function is_same_site( WP_REST_Request $request ): bool {
		$source = (string) $request->get_header( 'origin' );

		if ( '' === $source ) {
			$source = (string) $request->get_header( 'referer' );
		}

		if ( '' === $source ) {
			return true;
		}

		$source_host = wp_parse_url( $source, PHP_URL_HOST );
		$site_host   = wp_parse_url( home_url(), PHP_URL_HOST );

		return is_string( $source_host ) && is_string( $site_host ) && strtolower( $source_host ) === strtolower( $site_host );
	}

	/**
	 * Visitor address. Only REMOTE_ADDR is trusted; a site behind a proxy
	 * can supply the real one with the custcc_client_ip filter.
	 *
	 * @return string
	 */
	private static function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Filters the visitor IP address used for the rate limit and the log.
		 *
		 * @param string $ip Address from REMOTE_ADDR.
		 */
		return (string) apply_filters( 'custcc_client_ip', $ip );
	}

	/**
	 * Counts the requests of one address in the current window.
	 *
	 * @param string $ip Visitor address.
	 * @return bool False when the limit is passed.
	 */
	private static function within_rate_limit( string $ip ): bool {
		/**
		 * Filters how many events one address can send per minute.
		 *
		 * @param int $limit Events per minute.
		 */
		$limit = (int) apply_filters( 'custcc_rate_limit', self::RATE_LIMIT );
		// Fixed window: the minute is part of the key, so the counter starts
		// again by itself and the stored value never needs its expiry extended.
		$window = (int) floor( time() / self::RATE_WINDOW );
		$key    = 'custcc_rl_' . substr( hash_hmac( 'sha256', $ip . '|' . $window, wp_salt( 'auth' ) ), 0, 32 );
		$count  = (int) get_transient( $key );

		if ( $count >= $limit ) {
			return false;
		}

		set_transient( $key, $count + 1, self::RATE_WINDOW );

		return true;
	}

	/**
	 * Keeps only scheme, host and path of a page of this site. The query
	 * string is dropped because it can carry personal data.
	 *
	 * @param string $url URL sent by the browser.
	 * @return string
	 */
	private static function clean_page_url( string $url ): string {
		$parts = wp_parse_url( esc_url_raw( $url ) );
		$host  = wp_parse_url( home_url(), PHP_URL_HOST );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) || strtolower( $parts['host'] ) !== strtolower( (string) $host ) ) {
			return '';
		}

		$scheme = isset( $parts['scheme'] ) ? $parts['scheme'] : 'https';
		$port   = isset( $parts['port'] ) ? ':' . $parts['port'] : '';
		$path   = isset( $parts['path'] ) ? $parts['path'] : '/';

		return mb_substr( $scheme . '://' . $parts['host'] . $port . $path, 0, 500 );
	}
}
