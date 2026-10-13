<?php
/**
 * Consent log list for the admin page.
 *
 * @package Lobbit_Cookie_Consent
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Paged table of the consent events.
 */
final class Custcc_Log_Table extends WP_List_Table {

	const PER_PAGE = 50;

	/**
	 * Active filters.
	 *
	 * @var array<string, string>
	 */
	private array $filters;

	/**
	 * Sets up the table.
	 *
	 * @param array<string, string> $filters Active filters.
	 */
	public function __construct( array $filters ) {
		parent::__construct(
			array(
				'singular' => 'custcc-event',
				'plural'   => 'custcc-events',
				'ajax'     => false,
			)
		);

		$this->filters = $filters;
	}

	/**
	 * Columns.
	 *
	 * @return array<string, string>
	 */
	public function get_columns() {
		return array(
			'created_at'     => __( 'Date', 'lobbit-cookie-consent' ),
			'action'         => __( 'Action', 'lobbit-cookie-consent' ),
			'categories'     => __( 'Categories', 'lobbit-cookie-consent' ),
			'policy_version' => __( 'Policy version', 'lobbit-cookie-consent' ),
			'consent_id'     => __( 'Consent ID', 'lobbit-cookie-consent' ),
			'ip'             => __( 'IP', 'lobbit-cookie-consent' ),
			'page_url'       => __( 'Page', 'lobbit-cookie-consent' ),
		);
	}

	/**
	 * Loads the rows of the current page.
	 */
	public function prepare_items() {
		$total = Custcc_Consent_Log::count( $this->filters );

		$this->_column_headers = array( $this->get_columns(), array(), array(), 'created_at' );
		$this->items           = Custcc_Consent_Log::query( $this->filters, self::PER_PAGE, $this->get_pagenum() );

		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => self::PER_PAGE,
			)
		);
	}

	/**
	 * Text shown when the table is empty.
	 */
	public function no_items() {
		esc_html_e( 'No consent events found.', 'lobbit-cookie-consent' );
	}

	/**
	 * Date column, linked to the detail view.
	 *
	 * @param array<string, string> $item Row.
	 * @return string
	 */
	protected function column_created_at( $item ) {
		$url = Custcc_Admin::url(
			array(
				'tab'   => 'log',
				'event' => (int) $item['id'],
			)
		);

		return sprintf(
			'<a href="%s"><strong>%s</strong></a>',
			esc_url( $url ),
			esc_html( Custcc_Admin::local_date( $item['created_at'] ) )
		);
	}

	/**
	 * Action column, with the place the choice was made from.
	 *
	 * @param array<string, string> $item Row.
	 * @return string
	 */
	protected function column_action( $item ) {
		$actions = Custcc_Consent_Log::action_labels();
		$sources = Custcc_Consent_Log::source_labels();

		return sprintf(
			'<span class="custcc-pill custcc-pill--%s">%s</span><br><span class="description">%s</span>',
			esc_attr( $item['action'] ),
			esc_html( $actions[ $item['action'] ] ?? $item['action'] ),
			esc_html( $sources[ $item['source'] ] ?? $item['source'] )
		);
	}

	/**
	 * Categories column.
	 *
	 * @param array<string, string> $item Row.
	 * @return string
	 */
	protected function column_categories( $item ) {
		return esc_html( Custcc_Admin::category_names( $item['categories'] ) );
	}

	/**
	 * Consent ID column: a click filters the list by that visitor.
	 *
	 * @param array<string, string> $item Row.
	 * @return string
	 */
	protected function column_consent_id( $item ) {
		$url = Custcc_Admin::url(
			array(
				'tab' => 'log',
				's'   => $item['consent_id'],
			)
		);

		return sprintf( '<a href="%s"><code>%s</code></a>', esc_url( $url ), esc_html( $item['consent_id'] ) );
	}

	/**
	 * Other columns.
	 *
	 * @param array<string, string> $item        Row.
	 * @param string                $column_name Column.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		$value = (string) ( $item[ $column_name ] ?? '' );

		return '' === $value ? '&mdash;' : esc_html( $value );
	}
}
