<?php
/**
 * Embedded content: iframes of known services (YouTube, Vimeo...) kept
 * inert until the visitor allows the category of their cookies.
 *
 * @package Lobbit_Cookie_Consent
 */

defined( 'ABSPATH' ) || exit;

/**
 * Rewrites the iframes of the services of the catalog in the rendered HTML.
 *
 * Each iframe moves, untouched, into a <template>: the browser parses it
 * but loads nothing. Around it a placeholder of the same size says why the
 * content is missing and offers to allow its category. assets/js/integrations.js
 * puts the iframe back when the category is allowed, also without reloading,
 * and takes it away again when consent is withdrawn.
 *
 * Only phrasing elements are used (span, template, button, a): the iframe
 * may sit inside a paragraph, where a div would break the markup.
 */
final class Custcc_Embeds {

	/**
	 * Option with the services met in the pages and their category. The
	 * banner offers those categories on every page, also on the pages a
	 * theme loads later with AJAX.
	 */
	const OPTION = 'custcc_embeds';

	/**
	 * Services found while rendering this request: service key => category.
	 *
	 * @var array<string, string>
	 */
	private static $found = array();

	/**
	 * Registers the hooks.
	 */
	public static function init(): void {
		// After blocks, shortcodes and the automatic embeds of WordPress.
		add_filter( 'the_content', array( __CLASS__, 'filter_html' ), 1000 );
		add_filter( 'widget_text_content', array( __CLASS__, 'filter_html' ), 1000 );
		add_filter( 'widget_custom_html_content', array( __CLASS__, 'filter_html' ), 1000 );
		add_filter( 'widget_block_content', array( __CLASS__, 'filter_html' ), 1000 );
		add_filter( 'embed_oembed_html', array( __CLASS__, 'filter_html' ), 1000 );
		add_filter( 'render_block', array( __CLASS__, 'filter_block' ), 1000, 2 );
	}

	/**
	 * True when the iframes have to be blocked on this page.
	 *
	 * @return bool
	 */
	public static function is_active(): bool {
		if ( ! Custcc_Settings::get( 'block_embeds' ) || ! Custcc_Banner::is_active() ) {
			return false;
		}

		// Feeds, REST answers and the like are not pages a visitor sees.
		if ( is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || wp_doing_ajax() ) {
			return false;
		}

		return true;
	}

	/**
	 * Blocks the embeds of the blocks that can hold an iframe, also in the
	 * templates of a block theme, which do not go through the_content.
	 * Content already filtered is left as it is.
	 *
	 * @param string $html  Rendered block.
	 * @param array  $block Parsed block.
	 * @return string
	 */
	public static function filter_block( $html, $block ) {
		$name = is_array( $block ) ? (string) ( $block['blockName'] ?? '' ) : '';

		if ( ! in_array( $name, array( 'core/embed', 'core/html', 'core/shortcode' ), true ) ) {
			return $html;
		}

		return self::filter_html( $html );
	}

	/**
	 * Blocks the iframes of known services in a piece of HTML.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function filter_html( $html ) {
		if ( ! is_string( $html ) || false === stripos( $html, '<iframe' ) || ! self::is_active() ) {
			return $html;
		}

		return self::block( $html );
	}

	/**
	 * Rewrites every iframe of a known service. Iframes already inside a
	 * template of the plugin are skipped, so running twice changes nothing.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function block( string $html ): string {
		$out = preg_replace_callback(
			'#<template\b[^>]*\bdata-custcc-embed\b.*?</template>|<iframe\b[^>]*>.*?</iframe>|<iframe\b[^>]*/?>#is',
			static function ( array $found ): string {
				if ( 0 === stripos( $found[0], '<template' ) ) {
					return $found[0];
				}

				return self::placeholder( $found[0] );
			},
			$html
		);

		return is_string( $out ) ? $out : $html;
	}

	/**
	 * The placeholder that takes the place of one iframe, or the iframe as
	 * it was when it does not belong to a service with optional cookies.
	 *
	 * @param string $iframe The whole iframe element.
	 * @return string
	 */
	public static function placeholder( string $iframe ): string {
		$processor = new WP_HTML_Tag_Processor( $iframe );

		if ( ! $processor->next_tag( 'iframe' ) ) {
			return $iframe;
		}

		$src     = (string) $processor->get_attribute( 'src' );
		$service = self::service_for( $src );

		if ( '' === $service ) {
			return $iframe;
		}

		$category = self::category( $service );

		/**
		 * Filters whether one iframe is kept blocked until consent.
		 *
		 * @param bool   $block    True to block it.
		 * @param string $src      Address of the iframe.
		 * @param string $service  Catalog key of the service, e.g. youtube.
		 * @param string $category Category that has to be allowed.
		 */
		if ( '' === $category || ! apply_filters( 'custcc_block_embed', true, $src, $service, $category ) ) {
			return $iframe;
		}

		self::remember( $service, $category );

		$services   = Custcc_Catalog::services();
		$categories = Custcc_Settings::categories();
		$label      = (string) ( $services[ $service ]['label'] ?? $service );
		$group      = (string) ( $categories[ $category ]['label'] ?? $category );
		$title      = (string) $processor->get_attribute( 'title' );

		return sprintf(
			'<span class="custcc-embed" data-custcc-embed-category="%1$s" data-custcc-service="%2$s"%3$s>'
			. '<template data-custcc-embed>%4$s</template>'
			. '<span class="custcc-embed-box" role="group" aria-label="%5$s">'
			. '<span class="custcc-embed-text">%6$s</span>'
			. '<button type="button" class="custcc-embed-btn" data-custcc-allow="%1$s">%7$s</button>'
			. '<a class="custcc-embed-link" href="%8$s">%9$s</a>'
			. '</span></span>',
			esc_attr( $category ),
			esc_attr( $service ),
			self::size_style( $processor->get_attribute( 'width' ), $processor->get_attribute( 'height' ) ),
			$iframe,
			esc_attr( '' !== $title ? $title : $label ),
			esc_html(
				sprintf(
					/* translators: 1: name of a service, e.g. YouTube, 2: name of a cookie category, e.g. Marketing */
					__( 'This content comes from %1$s, which uses cookies of the %2$s category. To see it, allow those cookies.', 'lobbit-cookie-consent' ),
					$label,
					$group
				)
			),
			esc_html(
				sprintf(
					/* translators: %s: name of a cookie category, e.g. Marketing */
					__( 'Allow %s cookies', 'lobbit-cookie-consent' ),
					$group
				)
			),
			esc_attr( Custcc_Banner::ANCHOR ),
			esc_html( Custcc_Settings::text( 'preferences_label' ) )
		);
	}

	/**
	 * The size of the iframe for the placeholder, as CSS custom properties:
	 * the ratio when both sides are in pixels, so the box shrinks with the
	 * column like the video would, and the width as the largest one.
	 *
	 * @param mixed $width  Width attribute.
	 * @param mixed $height Height attribute.
	 * @return string The style attribute with a leading space, or empty.
	 */
	public static function size_style( $width, $height ): string {
		$width  = is_string( $width ) ? trim( $width ) : '';
		$height = is_string( $height ) ? trim( $height ) : '';
		$rules  = array();

		$w = preg_match( '/^\d+(?:px)?$/', $width ) ? (int) $width : 0;
		$h = preg_match( '/^\d+(?:px)?$/', $height ) ? (int) $height : 0;

		if ( $w > 0 && $h > 0 ) {
			$rules[] = '--custcc-embed-ratio:' . $w . '/' . $h;
		}

		if ( $w > 0 ) {
			$rules[] = '--custcc-embed-width:' . $w . 'px';
		} elseif ( preg_match( '/^\d{1,3}%$/', $width ) ) {
			$rules[] = '--custcc-embed-width:' . $width;
		}

		if ( $h > 0 && 0 === $w ) {
			$rules[] = '--custcc-embed-height:' . $h . 'px';
		}

		return $rules ? ' style="' . esc_attr( implode( ';', $rules ) ) . '"' : '';
	}

	/**
	 * The catalog service an address belongs to: its host has to be the
	 * one of a signature (or a subdomain of it) and its path has to start
	 * with the path of the signature.
	 *
	 * @param string $src Address of the iframe.
	 * @return string Service key, empty when none fits.
	 */
	public static function service_for( string $src ): string {
		$src = trim( html_entity_decode( $src, ENT_QUOTES ) );

		if ( str_starts_with( $src, '//' ) ) {
			$src = 'https:' . $src;
		}

		$host = strtolower( (string) wp_parse_url( $src, PHP_URL_HOST ) );
		$path = (string) wp_parse_url( $src, PHP_URL_PATH );

		if ( '' === $host ) {
			return '';
		}

		foreach ( Custcc_Catalog::services() as $key => $service ) {
			foreach ( (array) ( $service['signatures'] ?? array() ) as $signature ) {
				$parts    = explode( '/', (string) $signature, 2 );
				$sig_host = strtolower( $parts[0] );
				$sig_path = '/' . ( $parts[1] ?? '' );

				if ( '' === $sig_host || ( $host !== $sig_host && ! str_ends_with( $host, '.' . $sig_host ) ) ) {
					continue;
				}

				if ( str_starts_with( $path, $sig_path ) ) {
					return (string) $key;
				}
			}
		}

		return '';
	}

	/**
	 * The category to allow for a service: the strictest optional one among
	 * its cookies, as listed on the site (where they can be moved by hand),
	 * otherwise as in the catalog. Empty when all of them are necessary.
	 *
	 * @param string $service Service key.
	 * @return string
	 */
	public static function category( string $service ): string {
		$names = Custcc_Catalog::service_cookies( $service );
		$rows  = Custcc_Cookies::all();
		$found = array();

		foreach ( $names as $name ) {
			if ( isset( $rows[ $name ] ) && ! $rows[ $name ]['ignored'] && '' !== $rows[ $name ]['category'] ) {
				$found[] = $rows[ $name ]['category'];
			}
		}

		if ( ! $found ) {
			$catalog = Custcc_Catalog::cookies();

			foreach ( $names as $name ) {
				if ( isset( $catalog[ $name ] ) ) {
					$found[] = $catalog[ $name ]['category'];
				}
			}
		}

		// Marketing before statistics: the visitor has to allow the widest use.
		foreach ( array_reverse( Custcc_Settings::OPTIONAL_CATEGORIES ) as $category ) {
			if ( in_array( $category, $found, true ) ) {
				return $category;
			}
		}

		return '';
	}

	/**
	 * Keeps track of a service met in a page: for this request and in the
	 * option, written only when something new turns up.
	 *
	 * @param string $service  Service key.
	 * @param string $category Category.
	 */
	private static function remember( string $service, string $category ): void {
		self::$found[ $service ] = $category;

		$saved = self::saved();

		if ( ( $saved[ $service ] ?? '' ) !== $category ) {
			$saved[ $service ] = $category;
			update_option( self::OPTION, $saved, true );
		}
	}

	/**
	 * The services met so far, saved and in this request.
	 *
	 * @return array<string, string> Service key => category.
	 */
	public static function seen(): array {
		return array_merge( self::saved(), self::$found );
	}

	/**
	 * The services saved in the option, limited to valid categories.
	 *
	 * @return array<string, string>
	 */
	private static function saved(): array {
		$saved = get_option( self::OPTION, array() );

		return array_filter(
			is_array( $saved ) ? $saved : array(),
			static function ( $category ): bool {
				return in_array( $category, Custcc_Settings::OPTIONAL_CATEGORIES, true );
			}
		);
	}

	/**
	 * Forgets the services met so far, for the tests and for a fresh start
	 * when blocking is switched off.
	 */
	public static function reset(): void {
		self::$found = array();
		delete_option( self::OPTION );
	}
}
