<?php
/**
 * Consent log: one table row for every choice made in the banner.
 *
 * @package Lobbit_Cookie_Consent
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the consent log table.
 */
final class Custcc_Consent_Log {

	const ACTIONS = array( 'accept_all', 'reject', 'custom', 'withdraw' );
	const SOURCES = array( 'banner', 'close_button', 'preferences', 'embed' );

	/**
	 * Full table name, with the site prefix.
	 *
	 * @return string
	 */
	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'custcc_log';
	}

	/**
	 * Creates or updates the table. Safe to run again.
	 */
	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		// dbDelta is strict about the format: two spaces after PRIMARY KEY, one column per line.
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				consent_id char(36) NOT NULL,
				created_at datetime NOT NULL,
				action varchar(20) NOT NULL,
				source varchar(20) NOT NULL,
				categories varchar(190) NOT NULL,
				policy_version varchar(40) NOT NULL,
				client_version varchar(40) DEFAULT NULL,
				ip varchar(64) DEFAULT NULL,
				user_agent varchar(500) DEFAULT NULL,
				page_url varchar(500) DEFAULT NULL,
				PRIMARY KEY  (id),
				KEY consent_id (consent_id),
				KEY created_at (created_at),
				KEY action_created (action,created_at)
			) {$charset};"
		);

		update_option( 'custcc_db_version', CUSTCC_DB_VERSION, false );
	}

	/**
	 * Human labels for the actions.
	 *
	 * @return array<string, string>
	 */
	public static function action_labels(): array {
		return array(
			'accept_all' => __( 'Accept all', 'lobbit-cookie-consent' ),
			'reject'     => __( 'Reject', 'lobbit-cookie-consent' ),
			'custom'     => __( 'Custom choice', 'lobbit-cookie-consent' ),
			'withdraw'   => __( 'Withdrawal', 'lobbit-cookie-consent' ),
		);
	}

	/**
	 * Human labels for the sources.
	 *
	 * @return array<string, string>
	 */
	public static function source_labels(): array {
		return array(
			'banner'       => __( 'Banner', 'lobbit-cookie-consent' ),
			'close_button' => __( 'Close button (X)', 'lobbit-cookie-consent' ),
			'preferences'  => __( 'Preferences panel', 'lobbit-cookie-consent' ),
			'embed'        => __( 'Blocked video or content', 'lobbit-cookie-consent' ),
		);
	}

	/**
	 * Makes an IP address less identifying before it is stored.
	 *
	 * - truncated: IPv4 keeps the first 3 bytes, IPv6 the first 48 bits;
	 * - hash: keyed hash, the same visitor gives the same value but the
	 *   address cannot be read back;
	 * - none: nothing is stored.
	 *
	 * @param string $ip   Raw address.
	 * @param string $mode One of Custcc_Settings::IP_MODES.
	 * @return string
	 */
	public static function anonymize_ip( string $ip, string $mode ): string {
		if ( 'none' === $mode || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return '';
		}

		if ( 'hash' === $mode ) {
			return hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) );
		}

		$packed = inet_pton( $ip );

		if ( false === $packed ) {
			return '';
		}

		$keep   = 4 === strlen( $packed ) ? 3 : 6;
		$masked = substr( $packed, 0, $keep ) . str_repeat( "\0", strlen( $packed ) - $keep );

		return (string) inet_ntop( $masked );
	}

	/**
	 * Puts "necessary" first and drops unknown or repeated categories.
	 *
	 * @param array $categories Category slugs.
	 * @return string[]
	 */
	public static function normalize_categories( array $categories ): array {
		$categories[] = 'necessary';

		return array_values( array_intersect( Custcc_Settings::category_slugs(), array_map( 'strval', $categories ) ) );
	}

	/**
	 * Adds one event. The values are expected to be already validated.
	 *
	 * @param array<string, mixed> $data Row values.
	 * @return int|false Row ID, false on failure.
	 */
	public static function insert( array $data ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table.
		$done = $wpdb->insert(
			self::table(),
			array(
				'consent_id'     => (string) $data['consent_id'],
				'created_at'     => (string) ( $data['created_at'] ?? current_time( 'mysql', true ) ),
				'action'         => (string) $data['action'],
				'source'         => (string) ( $data['source'] ?? 'banner' ),
				'categories'     => implode( ',', self::normalize_categories( (array) ( $data['categories'] ?? array() ) ) ),
				'policy_version' => mb_substr( (string) ( $data['policy_version'] ?? Custcc_Settings::policy_version() ), 0, 40 ),
				'client_version' => mb_substr( (string) ( $data['client_version'] ?? '' ), 0, 40 ),
				'ip'             => mb_substr( (string) ( $data['ip'] ?? '' ), 0, 64 ),
				'user_agent'     => mb_substr( (string) ( $data['user_agent'] ?? '' ), 0, 500 ),
				'page_url'       => mb_substr( (string) ( $data['page_url'] ?? '' ), 0, 500 ),
			),
			'%s'
		);

		return $done ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Builds the WHERE clause for the list filters.
	 *
	 * Filters: search, action, category, date_from and date_to (Y-m-d, in the
	 * site time zone).
	 *
	 * @param array<string, string> $filters Filter values.
	 * @return array{0: string, 1: array} SQL with placeholders and its values.
	 */
	private static function where( array $filters ): array {
		global $wpdb;

		$where = array( '1=1' );
		$args  = array();

		$search = trim( (string) ( $filters['search'] ?? '' ) );
		if ( '' !== $search ) {
			$like    = '%' . $wpdb->esc_like( $search ) . '%';
			$where[] = '(consent_id LIKE %s OR page_url LIKE %s OR user_agent LIKE %s OR ip LIKE %s)';
			array_push( $args, $like, $like, $like, $like );
		}

		if ( in_array( $filters['action'] ?? '', self::ACTIONS, true ) ) {
			$where[] = 'action = %s';
			$args[]  = $filters['action'];
		}

		if ( in_array( $filters['category'] ?? '', Custcc_Settings::category_slugs(), true ) ) {
			$where[] = 'FIND_IN_SET(%s, categories) > 0';
			$args[]  = $filters['category'];
		}

		// The table stores UTC, the filter is typed in the site time zone.
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $filters['date_from'] ?? '' ) ) ) {
			$where[] = 'created_at >= %s';
			$args[]  = get_gmt_from_date( $filters['date_from'] . ' 00:00:00' );
		}

		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $filters['date_to'] ?? '' ) ) ) {
			$where[] = 'created_at <= %s';
			$args[]  = get_gmt_from_date( $filters['date_to'] . ' 23:59:59' );
		}

		return array( implode( ' AND ', $where ), $args );
	}

	/**
	 * Rows for the admin list, newest first.
	 *
	 * @param array<string, string> $filters  See where().
	 * @param int                   $per_page Rows per page, 0 for all.
	 * @param int                   $paged    Page number, from 1.
	 * @return array<int, array<string, string>>
	 */
	public static function query( array $filters = array(), int $per_page = 50, int $paged = 1 ): array {
		global $wpdb;

		list( $where, $args ) = self::where( $filters );

		$sql = "SELECT * FROM %i WHERE {$where} ORDER BY created_at DESC, id DESC";
		array_unshift( $args, self::table() );

		if ( $per_page > 0 ) {
			$sql   .= ' LIMIT %d OFFSET %d';
			$args[] = $per_page;
			$args[] = max( 0, $paged - 1 ) * $per_page;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom table; $where only holds fixed SQL with placeholders.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Number of rows matching the filters.
	 *
	 * @param array<string, string> $filters See where().
	 * @return int
	 */
	public static function count( array $filters = array() ): int {
		global $wpdb;

		list( $where, $args ) = self::where( $filters );
		array_unshift( $args, self::table() );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom table; $where only holds fixed SQL with placeholders.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", $args ) );
	}

	/**
	 * One row by ID.
	 *
	 * @param int $id Row ID.
	 * @return array<string, string>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Every event of one visitor, oldest first.
	 *
	 * @param string $consent_id Consent ID from the visitor cookie.
	 * @return array<int, array<string, string>>
	 */
	public static function history( string $consent_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE consent_id = %s ORDER BY created_at ASC, id ASC', self::table(), $consent_id ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Empties the log.
	 *
	 * @return int Deleted rows.
	 */
	public static function purge_all(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::table() ) );
	}

	/**
	 * Deletes the rows older than a number of months.
	 *
	 * @param int $months Retention period.
	 * @return int Deleted rows.
	 */
	public static function purge_older_than( int $months ): int {
		global $wpdb;

		if ( $months < 1 ) {
			return 0;
		}

		$limit = gmdate( 'Y-m-d H:i:s', (int) strtotime( "-{$months} months" ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', self::table(), $limit ) );
	}

	/**
	 * CSV header row.
	 *
	 * @return string[]
	 */
	public static function csv_header(): array {
		return array( 'id', 'consent_id', 'date_local', 'date_utc', 'action', 'source', 'categories', 'policy_version', 'client_version', 'ip', 'user_agent', 'page_url' );
	}

	/**
	 * One log row as CSV values.
	 *
	 * @param array<string, string> $row Table row.
	 * @return string[]
	 */
	public static function csv_row( array $row ): array {
		$values = array(
			$row['id'],
			$row['consent_id'],
			get_date_from_gmt( $row['created_at'] ),
			$row['created_at'],
			$row['action'],
			$row['source'],
			$row['categories'],
			$row['policy_version'],
			$row['client_version'],
			$row['ip'],
			$row['user_agent'],
			$row['page_url'],
		);

		// A cell starting with = + - @ would run as a formula in a spreadsheet.
		return array_map(
			static function ( $value ) {
				$value = (string) $value;

				return preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
			},
			$values
		);
	}

	/**
	 * Writes the filtered log as CSV to a stream: UTF-8 with BOM and ";" as
	 * separator, so it opens correctly in an Italian Excel.
	 *
	 * @param resource              $stream  Open stream.
	 * @param array<string, string> $filters See where().
	 */
	public static function write_csv( $stream, array $filters = array() ): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- writing to an output stream.
		fwrite( $stream, "\xEF\xBB\xBF" );
		fputcsv( $stream, self::csv_header(), ';', '"', '' );

		$page = 1;

		// Read in blocks, so a large log does not have to fit in memory.
		do {
			$rows  = self::query( $filters, 500, $page );
			$found = count( $rows );

			foreach ( $rows as $row ) {
				fputcsv( $stream, self::csv_row( $row ), ';', '"', '' );
			}

			++$page;
		} while ( 500 === $found );
	}
}
