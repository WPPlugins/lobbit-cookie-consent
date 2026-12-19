/**
 * Lobbit Cookie Consent - front end.
 *
 * The banner markup is printed hidden and is the same for every visitor, so
 * the page can be cached. This script reads the choice from a first-party
 * cookie, shows the banner when there is no valid choice, stores the new
 * choice and tells the rest of the page about it:
 *
 *   document.addEventListener( 'custcc:change', function ( event ) {
 *       event.detail.categories; // [ 'necessary', 'statistics' ]
 *   } );
 *   window.custcc.has( 'statistics' ); // true or false
 *   window.custcc.open();              // reopens the panel
 *   window.custcc.allow( 'marketing' ); // allows one more category
 *
 * After a withdrawal event.detail.removed lists the categories switched off.
 */
( function () {
	'use strict';

	var root = document.getElementById( 'custcc-root' );
	var configNode = document.getElementById( 'custcc-config' );
	var config;

	if ( ! root || ! configNode ) {
		return;
	}

	try {
		config = JSON.parse( configNode.textContent );
	} catch ( error ) {
		return;
	}

	var options = root.querySelector( '.custcc-options' );
	var closeButton = root.querySelector( '[data-custcc-do="close"]' );
	var customizeButton = root.querySelector( '[data-custcc-do="customize"]' );
	var title = root.querySelector( '.custcc-title' );
	var reference = root.querySelector( '.custcc-ref' );
	var fab = document.getElementById( 'custcc-fab' );
	var opener = null;
	var source = 'banner';

	function readCookie( name ) {
		var parts = document.cookie ? document.cookie.split( ';' ) : [];

		for ( var index = 0; index < parts.length; index += 1 ) {
			var part = parts[ index ].trim();

			if ( part.indexOf( name + '=' ) === 0 ) {
				try {
					return decodeURIComponent( part.slice( name.length + 1 ) );
				} catch ( error ) {
					return null;
				}
			}
		}

		return null;
	}

	function writeChoice( choice ) {
		var secure = window.location.protocol === 'https:' ? '; Secure' : '';

		document.cookie = config.cookie + '=' + encodeURIComponent( JSON.stringify( choice ) ) +
			'; Max-Age=' + ( config.days * 86400 ) + '; Path=' + config.path + '; SameSite=Lax' + secure;
	}

	// The stored choice, or null when there is none, it is damaged or it was
	// given for an older policy version: in all those cases the visitor has
	// to be asked again.
	function readChoice() {
		var choice;

		try {
			choice = JSON.parse( readCookie( config.cookie ) );
		} catch ( error ) {
			return null;
		}

		if ( ! choice || typeof choice.id !== 'string' || ! Array.isArray( choice.c ) || choice.v !== config.version ) {
			return null;
		}

		choice.c = config.categories.filter( function ( category ) {
			return category === 'necessary' || choice.c.indexOf( category ) !== -1;
		} );

		return choice;
	}

	// The ID of a choice that is no longer valid (older policy version). It
	// is kept for the next choice, so the log shows one history per browser.
	function staleId() {
		try {
			var id = JSON.parse( readCookie( config.cookie ) ).id;

			return /^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/.test( id ) ? id : null;
		} catch ( error ) {
			return null;
		}
	}

	function newId() {
		if ( window.crypto && typeof window.crypto.randomUUID === 'function' ) {
			return window.crypto.randomUUID();
		}

		// Same format, for older browsers and pages served without HTTPS.
		var bytes = new Uint8Array( 16 );
		( window.crypto || window.msCrypto ).getRandomValues( bytes );
		bytes[ 6 ] = ( bytes[ 6 ] & 0x0f ) | 0x40;
		bytes[ 8 ] = ( bytes[ 8 ] & 0x3f ) | 0x80;

		var hex = Array.prototype.map.call( bytes, function ( byte ) {
			return ( '0' + byte.toString( 16 ) ).slice( -2 );
		} ).join( '' );

		return [ hex.slice( 0, 8 ), hex.slice( 8, 12 ), hex.slice( 12, 16 ), hex.slice( 16, 20 ), hex.slice( 20 ) ].join( '-' );
	}

	// Removes the cookies of the categories that were just switched off. They
	// may live on a parent domain, so each name is expired on the host and on
	// every parent domain.
	function clearCookies( categories ) {
		var patterns = [];

		categories.forEach( function ( category ) {
			patterns = patterns.concat( ( config.clear && config.clear[ category ] ) || [] );
		} );

		if ( ! patterns.length || ! document.cookie ) {
			return;
		}

		var hostParts = window.location.hostname.split( '.' );
		var domains = [ '' ];

		for ( var start = 0; start < hostParts.length - 1; start += 1 ) {
			domains.push( '; Domain=' + hostParts.slice( start ).join( '.' ) );
			domains.push( '; Domain=.' + hostParts.slice( start ).join( '.' ) );
		}

		document.cookie.split( ';' ).forEach( function ( entry ) {
			var name = entry.split( '=' )[ 0 ].trim();

			// Never the choice itself, whatever the patterns say.
			if ( name === config.cookie ) {
				return;
			}

			var matches = patterns.some( function ( pattern ) {
				return pattern.slice( -1 ) === '*' ? name.indexOf( pattern.slice( 0, -1 ) ) === 0 : name === pattern;
			} );

			if ( ! matches ) {
				return;
			}

			domains.forEach( function ( domain ) {
				document.cookie = name + '=; Max-Age=0; Path=/' + domain;
			} );
		} );
	}

	function announce( choice, removed ) {
		document.dispatchEvent( new CustomEvent( 'custcc:change', {
			detail: {
				id: choice.id,
				categories: choice.c.slice(),
				removed: removed || [],
				version: choice.v
			}
		} ) );
	}

	// The floating icon is there only when it is useful: after a choice, and
	// not while the panel it opens is already on screen.
	function syncFab() {
		if ( fab ) {
			fab.hidden = ! root.hidden || ! readChoice();
			placeFab();
		}
	}

	// The element fixed to the screen that holds the given one, if any: a
	// bar, a chat button, a "back to top" arrow. Things that fill a large
	// part of the screen (overlays, side menus) are not something to dodge.
	function fixedBox( element ) {
		for ( var node = element; node && node !== document.body && node !== document.documentElement; node = node.parentElement ) {
			var style = window.getComputedStyle( node );

			if ( style.position !== 'fixed' && style.position !== 'sticky' ) {
				continue;
			}

			var box = node.getBoundingClientRect();

			if ( parseFloat( style.opacity ) === 0 || box.height === 0 || box.height > window.innerHeight * 0.5 ) {
				return null;
			}

			return box;
		}

		return null;
	}

	// What lies under the icon, checked in its corners and in the middle.
	function obstacleUnder( box ) {
		var xs = [ box.left + 2, ( box.left + box.right ) / 2, box.right - 2 ];
		var ys = [ box.top + 2, ( box.top + box.bottom ) / 2, box.bottom - 2 ];

		for ( var row = 0; row < ys.length; row += 1 ) {
			for ( var column = 0; column < xs.length; column += 1 ) {
				var stack = document.elementsFromPoint( xs[ column ], ys[ row ] );

				for ( var index = 0; index < stack.length; index += 1 ) {
					var element = stack[ index ];

					if ( fab.contains( element ) || root.contains( element ) ) {
						continue;
					}

					var found = fixedBox( element );

					if ( found ) {
						return found;
					}
				}
			}
		}

		return null;
	}

	// Lifts the icon right above the fixed elements it would cover. It
	// starts again from the place given by the settings each time, so the
	// icon comes back down when the other element goes away.
	function placeFab() {
		if ( ! fab || fab.hidden || ! config.fabAuto || ! document.elementsFromPoint ) {
			return;
		}

		var lift = 0;

		fab.style.setProperty( '--custcc-fab-lift', '0px' );

		for ( var step = 0; step < 6; step += 1 ) {
			var box = fab.getBoundingClientRect();
			var obstacle = obstacleUnder( box );

			if ( ! obstacle ) {
				return;
			}

			lift += Math.ceil( box.bottom - obstacle.top ) + 8;

			// Nothing sensible left above: better covered than off screen.
			if ( lift > window.innerHeight * 0.6 ) {
				fab.style.setProperty( '--custcc-fab-lift', '0px' );

				return;
			}

			fab.style.setProperty( '--custcc-fab-lift', lift + 'px' );
		}
	}

	var placeTimer = null;

	function placeFabSoon() {
		if ( placeTimer === null ) {
			placeTimer = window.setTimeout( function () {
				placeTimer = null;
				placeFab();
			}, 150 );
		}
	}

	// Sends the choice to the consent log. keepalive lets the request finish
	// even if the visitor leaves the page right after the click.
	function record( choice, action ) {
		if ( ! window.fetch ) {
			return;
		}

		window.fetch( config.endpoint, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			credentials: 'omit',
			keepalive: true,
			body: JSON.stringify( {
				consent_id: choice.id,
				action: action,
				source: source,
				categories: choice.c,
				policy_version: choice.v,
				page_url: window.location.href.split( /[?#]/ )[ 0 ]
			} )
		} ).catch( function () {} );
	}

	function decide( action, categories ) {
		var previous = readChoice();
		var optional = categories.filter( function ( category ) {
			return category !== 'necessary';
		} );

		var removed = previous ? previous.c.filter( function ( category ) {
			return categories.indexOf( category ) === -1;
		} ) : [];

		// Going from "something allowed" to "nothing allowed" is a withdrawal.
		if ( previous && previous.c.length > 1 && ! optional.length ) {
			action = 'withdraw';
		}

		var choice = {
			id: previous ? previous.id : ( staleId() || newId() ),
			c: [ 'necessary' ].concat( optional ),
			v: config.version,
			t: Math.floor( Date.now() / 1000 )
		};

		// The listeners deny consent to the services first, then the cookies
		// go: a script still running cannot write them again in between.
		writeChoice( choice );
		record( choice, action );
		announce( choice, removed );
		clearCookies( removed );
		hide();
	}

	function checks() {
		return Array.prototype.slice.call( root.querySelectorAll( '.custcc-check' ) );
	}

	function setOptionsOpen( open ) {
		options.hidden = ! open;
		customizeButton.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
	}

	function show( fromPreferences ) {
		var choice = readChoice();

		source = fromPreferences ? 'preferences' : 'banner';

		checks().forEach( function ( check ) {
			check.checked = check.disabled || ( !! choice && choice.c.indexOf( check.value ) !== -1 );
		} );

		// With a valid choice the X only closes the panel: it must not turn
		// an existing consent into a refusal.
		closeButton.setAttribute( 'aria-label', closeButton.getAttribute( choice ? 'data-label-close' : 'data-label-reject' ) );

		reference.hidden = ! choice;
		reference.querySelector( '.custcc-ref-value' ).textContent = choice ? choice.id : '';

		setOptionsOpen( !! fromPreferences );
		root.hidden = false;
		syncFab();

		if ( fromPreferences ) {
			title.focus();
		}
	}

	function hide() {
		root.hidden = true;
		syncFab();

		if ( opener && typeof opener.focus === 'function' ) {
			opener.focus();
		}

		opener = null;
	}

	function close() {
		if ( readChoice() ) {
			hide();

			return;
		}

		source = 'close_button';
		decide( 'reject', [ 'necessary' ] );
	}

	root.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-custcc-do]' );

		if ( ! button ) {
			return;
		}

		switch ( button.getAttribute( 'data-custcc-do' ) ) {
			case 'accept':
				decide( 'accept_all', config.categories.slice() );
				break;
			case 'reject':
				decide( 'reject', [ 'necessary' ] );
				break;
			case 'save':
				decide( 'custom', checks().filter( function ( check ) {
					return check.checked;
				} ).map( function ( check ) {
					return check.value;
				} ) );
				break;
			case 'customize':
				setOptionsOpen( options.hidden );
				break;
			case 'close':
				close();
				break;
		}
	} );

	// Escape never decides for the visitor: it folds the categories away,
	// and closes the panel only when a choice is already stored.
	root.addEventListener( 'keydown', function ( event ) {
		if ( event.key !== 'Escape' ) {
			return;
		}

		if ( readChoice() ) {
			hide();
		} else if ( ! options.hidden ) {
			setOptionsOpen( false );
			customizeButton.focus();
		}
	} );

	// Any link that ends with the anchor reopens the panel: the shortcode
	// link, a custom link in a menu, a link typed in the footer.
	document.addEventListener( 'click', function ( event ) {
		var link = event.target.closest ? event.target.closest( 'a[href$="' + config.anchor + '"], [data-custcc-open]' ) : null;

		if ( ! link ) {
			return;
		}

		event.preventDefault();
		opener = link;
		show( true );
	} );

	window.custcc = {
		get: readChoice,
		has: function ( category ) {
			var choice = readChoice();

			return category === 'necessary' || ( !! choice && choice.c.indexOf( category ) !== -1 );
		},
		open: function () {
			// The focus goes back where it was when the panel closes.
			opener = document.activeElement !== document.body ? document.activeElement : null;
			show( true );
		},
		// Adds one category to the choice, keeping the others: the button of
		// a blocked video. False when the banner does not offer it.
		allow: function ( category ) {
			var choice = readChoice();
			var categories = choice ? choice.c.slice() : [ 'necessary' ];

			if ( category === 'necessary' || config.categories.indexOf( category ) === -1 ) {
				return false;
			}

			if ( categories.indexOf( category ) === -1 ) {
				categories.push( category );
			}

			source = 'embed';
			decide( 'custom', categories );

			return true;
		}
	};

	// First in the page, so a keyboard user reaches it before anything else.
	// It stays fixed to the bottom: only the tab order changes.
	if ( document.body.firstChild !== root ) {
		document.body.insertBefore( root, document.body.firstChild );
	}

	// Other elements come and go: bars shown while scrolling, chat buttons
	// that load late, a phone turned on its side.
	if ( fab && config.fabAuto ) {
		window.addEventListener( 'resize', placeFabSoon );
		window.addEventListener( 'scroll', placeFabSoon, { passive: true } );
		window.addEventListener( 'load', function () {
			[ 0, 1500, 4000, 8000 ].forEach( function ( delay ) {
				window.setTimeout( placeFab, delay );
			} );
		} );
	}

	var current = readChoice();

	if ( current ) {
		announce( current );
		syncFab();
	} else {
		show( false );
	}
}() );
