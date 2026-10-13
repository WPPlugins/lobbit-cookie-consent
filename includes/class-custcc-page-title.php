<?php
/**
 * Title of the policy pages: the plugin prints it in line with the text and
 * takes away the one of the theme.
 *
 * @package Lobbit_Cookie_Consent
 */

defined( 'ABSPATH' ) || exit;

/**
 * Some themes print the page title outside the column of the content, and
 * not all of them let it be turned off. On the pages of the generated
 * policies the plugin owns the title: it hides the one of the theme and
 * prints its own at the top of the policy, in the same frame as the text.
 */
class Custcc_Page_Title {

	/**
	 * Registers the hooks.
	 */
	public static function init(): void {
		add_filter( 'the_title', array( __CLASS__, 'filter_the_title' ), 99, 2 );
		add_filter( 'render_block_core/post-title', array( __CLASS__, 'filter_title_block' ), 99, 3 );
		add_filter( 'elementor/frontend/widget/should_render', array( __CLASS__, 'filter_elementor_widget' ), 99, 2 );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );

		// Themes with their own switch for the page title.
		foreach ( array( 'hello_elementor_page_title', 'astra_the_title_enabled', 'generate_show_title', 'ocean_display_page_header' ) as $hook ) {
			add_filter( $hook, array( __CLASS__, 'filter_theme_switch' ), 99 );
		}
	}

	/**
	 * True when the current request shows a policy page and the plugin
	 * prints its title.
	 *
	 * @return bool
	 */
	public static function active(): bool {
		$ours    = self::is_policy_page();
		$page_id = (int) get_queried_object_id();

		/**
		 * Filters whether the plugin prints the title of a policy page in
		 * place of the one of the theme.
		 *
		 * @param bool $ours    True on the page of a generated policy.
		 * @param int  $page_id The page shown.
		 */
		return (bool) apply_filters( 'custcc_policy_own_title', $ours, $page_id );
	}

	/**
	 * True when the current request shows the page of a generated policy.
	 *
	 * @return bool
	 */
	public static function is_policy_page(): bool {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! is_singular( 'page' ) ) {
			return false;
		}

		$page_id = (int) get_queried_object_id();

		if ( ! $page_id ) {
			return false;
		}

		// On a multilingual site these are the translations shown, not the pages saved.
		return ( Custcc_Settings::page_id( 'policy_page_id' ) === $page_id && Custcc_Policy::is_generated_page( $page_id ) )
			|| ( Custcc_Privacy_Page::page_id() === $page_id && Custcc_Privacy_Page::is_generated_page( $page_id ) );
	}

	/**
	 * The title printed by the plugin, with the script that hides a title
	 * of the theme the hooks could not reach (for example one printed
	 * outside the loop, in a banner above the content).
	 *
	 * @return string Empty when the page is not a policy page.
	 */
	public static function heading(): string {
		if ( ! self::active() ) {
			return '';
		}

		$title = (string) get_post_field( 'post_title', (int) get_queried_object_id() );

		if ( '' === trim( $title ) ) {
			return '';
		}

		// The script goes into the content, where WordPress filters can turn
		// & < > into entities: it is written without them.
		$script = '(function(){var me=document.currentScript;if(!me)return;var own=me.previousElementSibling;if(!own)return;'
			. 'var text=own.textContent.replace(/\\s+/g," ").trim();'
			. 'document.querySelectorAll("h1,h2,.entry-title,.page-title,.elementor-page-title").forEach(function(el){'
			. 'if(el===own||el.closest(".custcc-frame,nav,[role=navigation],.menu"))return;'
			// 2 = the heading comes before the policy and does not hold it.
			. 'if(own.compareDocumentPosition(el)!==2)return;'
			. 'if(el.textContent.replace(/\\s+/g," ").trim()!==text)return;'
			. 'el.style.display="none";'
			// A banner left with no text goes too: up to three boxes, never one with media, links or the policy.
			. 'var box=el.parentElement,n=0;'
			. 'while(box){if(n===3||box===document.body||box.contains(own)||box.querySelector("img,picture,video,iframe,form,a,input,button")||box.innerText.trim()!=="")break;'
			. 'box.style.display="none";box=box.parentElement;n++;}'
			. '});})();';

		return '<h1 class="custcc-policy-title">' . esc_html( $title ) . '</h1>'
			. wp_get_inline_script_tag( $script );
	}

	/**
	 * Empties the title of the theme in the loop of a policy page. Menus
	 * and lists of pages pass other IDs or run outside the loop, so they
	 * keep the title.
	 *
	 * @param string $title   The title.
	 * @param int    $post_id Post ID.
	 * @return string
	 */
	public static function filter_the_title( $title, $post_id = 0 ) {
		if ( in_the_loop() && (int) get_queried_object_id() === (int) $post_id && self::active() ) {
			return '';
		}

		return $title;
	}

	/**
	 * Block themes: the Post Title block of the policy page prints nothing.
	 *
	 * @param string   $content The block HTML.
	 * @param array    $block   The parsed block.
	 * @param WP_Block $instance The block instance.
	 * @return string
	 */
	public static function filter_title_block( $content, $block, $instance = null ) {
		$post_id = $instance instanceof WP_Block && isset( $instance->context['postId'] ) ? (int) $instance->context['postId'] : (int) get_the_ID();

		if ( (int) get_queried_object_id() === $post_id && self::active() ) {
			return '';
		}

		return $content;
	}

	/**
	 * Elementor Theme Builder: the Page Title and Post Title widgets are
	 * not shown on a policy page.
	 *
	 * @param bool   $should_render Whether the widget is shown.
	 * @param object $widget        The widget.
	 * @return bool
	 */
	public static function filter_elementor_widget( $should_render, $widget ) {
		if ( $should_render && is_object( $widget ) && method_exists( $widget, 'get_name' ) && in_array( $widget->get_name(), array( 'theme-page-title', 'theme-post-title' ), true ) && self::active() ) {
			return false;
		}

		return $should_render;
	}

	/**
	 * Hello Elementor, Astra, GeneratePress, OceanWP: their own switch for
	 * the page title is turned off on a policy page.
	 *
	 * @param mixed $show Whether the theme shows the title.
	 * @return mixed
	 */
	public static function filter_theme_switch( $show ) {
		return self::active() ? false : $show;
	}

	/**
	 * The stylesheet of the policy goes in the head of a policy page, so
	 * the boxes of the theme title are hidden before the first paint.
	 */
	public static function enqueue(): void {
		if ( self::active() ) {
			wp_enqueue_style( 'custcc-policy' );
		}
	}

	/**
	 * A class on the body, so the empty boxes the theme title leaves can be
	 * hidden by the stylesheet of the policy.
	 *
	 * @param string[] $classes Body classes.
	 * @return string[]
	 */
	public static function body_class( $classes ) {
		if ( self::active() ) {
			$classes[] = 'custcc-own-title';
		}

		return $classes;
	}
}
