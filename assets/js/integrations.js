/**
 * Lobbit Cookie Consent - integrations.
 *
 * Loads Google Analytics 4, Google Tag Manager and Meta Pixel only when the
 * visitor allows their category, and releases the scripts kept blocked with:
 *
 *   <script type="text/plain" data-custcc-category="statistics" data-src="https://example.com/tracker.js"></script>
 *   <script type="text/plain" data-custcc-category="marketing">inline code</script>
 *
 * Videos and other iframes of known services are printed by PHP inside a
 * placeholder (span.custcc-embed with a <template>): they appear when their
 * category is allowed and go back behind the placeholder when it is
 * withdrawn. Content added later (themes that load pages with AJAX) is
 * handled too.
 *
 * Google services follow Consent Mode v2. In basic mode nothing is downloaded
 * from Google before consent; in advanced mode the library is loaded at once
 * with everything denied and Google receives cookieless pings.
 */
( function () {
	'use strict';

	var api = window.custcc;
	var configNode = document.getElementById( 'custcc-config' );
	var config;

	if ( ! api || ! configNode ) {
		return;
	}

	try {
		config = JSON.parse( configNode.textContent ).integrations || {};
	} catch ( error ) {
		return;
	}

	// 13 months, instead of the 2 years Google uses by default.
	var GA_COOKIE_SECONDS = 34128000;

	var google = !! ( config.ga4 || config.gtm );
	var advanced = config.mode === 'advanced';
	var loaded = {};

	// Categories whose scripts already ran on this page. They cannot be
	// stopped, so withdrawing one of them reloads the page.
	var ran = {};

	function gtag() {
		window.dataLayer.push( arguments );
	}

	function load( src ) {
		var script = document.createElement( 'script' );

		script.async = true;
		script.src = src;
		document.head.appendChild( script );
	}

	function flag( allowed ) {
		return allowed ? 'granted' : 'denied';
	}

	function consentState( statistics, marketing ) {
		return {
			analytics_storage: flag( statistics ),
			ad_storage: flag( marketing ),
			ad_user_data: flag( marketing ),
			ad_personalization: flag( marketing && config.adsPersonalized )
		};
	}

	function loadAnalytics() {
		loaded.ga4 = true;

		gtag( 'js', new Date() );
		// No anonymize_ip: it is a leftover of Universal Analytics, GA4 never
		// stores the full IP and would send the flag along with every event.
		gtag( 'config', config.ga4, {
			cookie_expires: GA_COOKIE_SECONDS,
			allow_google_signals: !! config.signals,
			allow_ad_personalization_signals: !! config.adsPersonalized
		} );
		load( 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent( config.ga4 ) );
	}

	function loadTagManager() {
		loaded.gtm = true;

		window.dataLayer.push( { 'gtm.start': Date.now(), event: 'gtm.js' } );
		load( 'https://www.googletagmanager.com/gtm.js?id=' + encodeURIComponent( config.gtm ) );
	}

	function loadPixel() {
		loaded.pixel = true;

		if ( ! window.fbq ) {
			var fbq = window.fbq = function () {
				if ( fbq.callMethod ) {
					fbq.callMethod.apply( fbq, arguments );
				} else {
					fbq.queue.push( arguments );
				}
			};

			if ( ! window._fbq ) {
				window._fbq = fbq;
			}

			fbq.push = fbq;
			fbq.loaded = true;
			fbq.version = '2.0';
			fbq.queue = [];
		}

		window.fbq( 'consent', 'grant' );
		window.fbq( 'init', config.pixel );
		window.fbq( 'track', 'PageView' );
		load( 'https://connect.facebook.net/en_US/fbevents.js' );
	}

	// A script the browser already skipped never runs again: it has to be
	// replaced with a new element carrying the same attributes and code.
	function revive( blocked ) {
		var script = document.createElement( 'script' );
		var src = blocked.getAttribute( 'data-src' ) || blocked.getAttribute( 'src' );
		var type = blocked.getAttribute( 'data-custcc-type' ) || blocked.getAttribute( 'type' );

		Array.prototype.forEach.call( blocked.attributes, function ( attribute ) {
			if ( [ 'type', 'src', 'data-src', 'data-custcc-type', 'data-custcc-category' ].indexOf( attribute.name ) === -1 ) {
				script.setAttribute( attribute.name, attribute.value );
			}
		} );

		if ( type && type !== 'text/plain' ) {
			script.type = type;
		}

		if ( src ) {
			script.src = src;

			// Scripts added from code are async by default: keep the order
			// of the page unless the author asked for async.
			if ( ! blocked.hasAttribute( 'async' ) ) {
				script.async = false;
			}
		} else {
			script.text = blocked.text;
		}

		return script;
	}

	function release( categories ) {
		var blocked = document.querySelectorAll( 'script[type="text/plain"][data-custcc-category], template[data-custcc-category]' );

		Array.prototype.forEach.call( blocked, function ( node ) {
			var category = node.getAttribute( 'data-custcc-category' );

			if ( categories.indexOf( category ) === -1 || ! node.parentNode ) {
				return;
			}

			ran[ category ] = true;

			if ( node.tagName === 'SCRIPT' ) {
				node.parentNode.replaceChild( revive( node ), node );

				return;
			}

			var content = node.content.cloneNode( true );

			Array.prototype.forEach.call( content.querySelectorAll( 'script' ), function ( script ) {
				script.parentNode.replaceChild( revive( script ), script );
			} );

			node.parentNode.replaceChild( content, node );
		} );
	}

	var EMBED = 'span.custcc-embed[data-custcc-embed-category]';
	var BLOCKED = 'script[type="text/plain"][data-custcc-category], template[data-custcc-category], ' + EMBED;

	// Embeds on show: the placeholder taken away and the nodes put in its
	// place, to swap them back if consent is withdrawn.
	var shown = [];

	function within( scope, selector ) {
		var nodes = Array.prototype.slice.call( scope.querySelectorAll( selector ) );

		if ( scope.matches && scope.matches( selector ) ) {
			nodes.unshift( scope );
		}

		return nodes;
	}

	// Video players of themes and plugins (Jetpack, FitVids) size the
	// iframes on resize: one event lets them see the new ones.
	function resized() {
		window.dispatchEvent( new Event( 'resize' ) );
	}

	function showEmbeds( categories, scope ) {
		var changed = false;

		within( scope || document, EMBED ).forEach( function ( placeholder ) {
			var category = placeholder.getAttribute( 'data-custcc-embed-category' );
			var template = placeholder.querySelector( 'template[data-custcc-embed]' );

			if ( categories.indexOf( category ) === -1 || ! template || ! placeholder.parentNode ) {
				return;
			}

			var focused = placeholder.contains( document.activeElement );
			var content = template.content.cloneNode( true );
			var nodes = Array.prototype.slice.call( content.childNodes );

			placeholder.parentNode.replaceChild( content, placeholder );
			shown.push( { placeholder: placeholder, nodes: nodes, category: category } );
			changed = true;

			// The button just pressed is gone: the focus goes to the video.
			if ( focused ) {
				nodes.some( function ( node ) {
					var frame = node.nodeType === 1 ? ( node.matches( 'iframe' ) ? node : node.querySelector( 'iframe' ) ) : null;

					if ( frame ) {
						frame.focus();
					}

					return !! frame;
				} );
			}
		} );

		if ( changed ) {
			resized();
		}
	}

	// Taking the iframe out of the page stops it at once: no reload needed.
	function hideEmbeds( categories ) {
		shown = shown.filter( function ( entry ) {
			var attached = entry.nodes.filter( function ( node ) {
				return document.documentElement.contains( node );
			} );

			// Gone with a page loaded by the theme: nothing to swap back.
			if ( ! attached.length ) {
				return false;
			}

			if ( categories.indexOf( entry.category ) !== -1 ) {
				return true;
			}

			attached[ 0 ].parentNode.insertBefore( entry.placeholder, attached[ 0 ] );
			attached.forEach( function ( node ) {
				node.parentNode.removeChild( node );
			} );

			return false;
		} );
	}

	// Brings every service in line with the allowed categories. Without a
	// choice (first visit) nothing is allowed.
	function apply( categories, decided ) {
		var statistics = categories.indexOf( 'statistics' ) !== -1;
		var marketing = categories.indexOf( 'marketing' ) !== -1;

		if ( google && decided ) {
			gtag( 'consent', 'update', consentState( statistics, marketing ) );
		}

		if ( config.ga4 && ! loaded.ga4 && ( advanced || statistics ) ) {
			loadAnalytics();
		}

		if ( config.gtm && ! loaded.gtm && ( advanced || statistics || marketing ) ) {
			loadTagManager();
		}

		if ( config.gtm && decided ) {
			window.dataLayer.push( {
				event: 'custcc_consent_update',
				custcc_statistics: statistics,
				custcc_marketing: marketing
			} );
		}

		if ( config.pixel && loaded.pixel ) {
			window.fbq( 'consent', marketing ? 'grant' : 'revoke' );
		} else if ( config.pixel && marketing ) {
			loadPixel();
		}

		// In advanced mode Google itself stops using cookies when consent is
		// denied; in basic mode the services were started for these categories.
		if ( ! advanced ) {
			if ( loaded.ga4 && statistics ) {
				ran.statistics = true;
			}

			if ( loaded.gtm ) {
				ran.statistics = ran.statistics || statistics;
				ran.marketing = ran.marketing || marketing;
			}
		}

		if ( loaded.pixel && marketing ) {
			ran.marketing = true;
		}

		release( categories );
		hideEmbeds( categories );
		showEmbeds( categories );
	}

	// The categories allowed now, for the content that arrives later.
	function allowed() {
		var choice = api.get();

		return choice ? choice.c : [];
	}

	// The button of a placeholder allows its category; when the banner does
	// not offer it (an old cached page), the panel opens instead.
	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest ? event.target.closest( '[data-custcc-allow]' ) : null;

		if ( ! button ) {
			return;
		}

		event.preventDefault();

		if ( ! api.allow || ! api.allow( button.getAttribute( 'data-custcc-allow' ) ) ) {
			api.open();
		}
	} );

	// Themes that load the next page with AJAX (djax, Barba, Swup...) add
	// the new content after this script ran: blocked scripts and embeds in
	// it follow the choice already made.
	if ( window.MutationObserver ) {
		var pending = false;

		new MutationObserver( function ( mutations ) {
			var found = mutations.some( function ( mutation ) {
				return Array.prototype.some.call( mutation.addedNodes, function ( node ) {
					return node.nodeType === 1 && ( node.matches( BLOCKED ) || !! node.querySelector( BLOCKED ) );
				} );
			} );

			if ( ! found || pending ) {
				return;
			}

			pending = true;

			window.setTimeout( function () {
				var categories = allowed();

				pending = false;
				release( categories );
				showEmbeds( categories );
			}, 0 );
		} ).observe( document.documentElement, { childList: true, subtree: true } );
	}

	if ( google ) {
		window.dataLayer = window.dataLayer || [];
		gtag( 'consent', 'default', consentState( false, false ) );
	}

	var current = api.get();

	apply( current ? current.c : [], !! current );

	document.addEventListener( 'custcc:change', function ( event ) {
		var categories = event.detail.categories;

		var withdrawn = Object.keys( ran ).some( function ( category ) {
			return ran[ category ] && categories.indexOf( category ) === -1;
		} );

		apply( categories, true );

		// Consent is already updated and the cookies are removed right after
		// this event: the reload stops the scripts that are still running.
		if ( withdrawn ) {
			window.location.reload();
		}
	} );
}() );
