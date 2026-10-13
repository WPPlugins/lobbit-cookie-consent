/**
 * Lobbit Cookie Consent - admin page.
 *
 * Small helpers: the scan form takes along the names of the cookies this
 * browser holds for the site, the buttons that replace something ask before
 * doing it, and the Privacy Policy questions are shown one step at a time.
 */
( function () {
	'use strict';

	var scan = document.getElementById( 'custcc-scan-form' );

	if ( scan ) {
		scan.addEventListener( 'submit', function () {
			var names = ( document.cookie ? document.cookie.split( ';' ) : [] ).map( function ( entry ) {
				return entry.split( '=' )[ 0 ].trim();
			} ).filter( Boolean );

			// Only the names leave the browser, never the values.
			scan.elements.browser_cookies.value = names.join( '\n' );
			scan.elements.browser_seen.value = '1';
		} );
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest ? event.target.closest( '[data-custcc-confirm]' ) : null;

		if ( button && ! window.confirm( button.getAttribute( 'data-custcc-confirm' ) ) ) {
			event.preventDefault();
		}
	} );

	// Privacy Policy questions. Without this script every step is visible and
	// the form still works: here the steps are shown one at a time.
	var wizard = document.getElementById( 'custcc-privacy-form' );

	if ( wizard ) {
		var steps = wizard.querySelectorAll( '.custcc-step' );
		var links = wizard.querySelectorAll( '.custcc-steps a' );
		var referer = wizard.querySelector( 'input[name="_wp_http_referer"]' );

		var show = function ( number ) {
			Array.prototype.forEach.call( steps, function ( step ) {
				step.hidden = step.getAttribute( 'data-step' ) !== String( number );
			} );

			Array.prototype.forEach.call( links, function ( link ) {
				var current = link.getAttribute( 'data-custcc-step' ) === String( number );

				link.classList.toggle( 'custcc-steps-current', current );

				if ( current ) {
					link.setAttribute( 'aria-current', 'step' );
				} else {
					link.removeAttribute( 'aria-current' );
				}
			} );

			wizard.setAttribute( 'data-step', String( number ) );
		};

		// After the save WordPress comes back to the address in this field:
		// the step to open goes into it.
		var comeBackTo = function ( number ) {
			if ( ! referer ) {
				return;
			}

			var parts = referer.value.split( '?' );
			var query = ( parts[ 1 ] || '' ).split( '&' ).filter( function ( pair ) {
				return pair && ! /^(step|settings-updated|custcc_msg)=/.test( pair );
			} );

			query.push( 'step=' + number );
			referer.value = parts[ 0 ] + '?' + query.join( '&' );
		};

		wizard.classList.add( 'custcc-wizard--js' );

		// The page button sends the answer of the last step too: it follows
		// the field of the wizard.
		var changes = document.getElementById( 'custcc-changes' );
		var changesCopy = document.getElementById( 'custcc-privacy-page-changes' );

		if ( changes && changesCopy ) {
			changes.addEventListener( 'change', function () {
				changesCopy.value = changes.value;
			} );
		}
		show( wizard.getAttribute( 'data-step' ) || 1 );

		wizard.addEventListener( 'click', function ( event ) {
			var target = event.target.closest ? event.target.closest( '[data-custcc-step], [data-custcc-next]' ) : null;

			if ( ! target ) {
				return;
			}

			if ( target.hasAttribute( 'data-custcc-next' ) ) {
				comeBackTo( target.getAttribute( 'data-custcc-next' ) );

				return;
			}

			event.preventDefault();
			show( target.getAttribute( 'data-custcc-step' ) );
			wizard.scrollIntoView( { block: 'start' } );
		} );

		// Recipients: one more blank row, and the role that usually goes
		// with the kind of service.
		var add = document.getElementById( 'custcc-add-recipient' );
		var body = wizard.querySelector( '.custcc-recipients tbody' );

		if ( add && body ) {
			add.addEventListener( 'click', function () {
				var rows = body.querySelectorAll( '.custcc-recipient' );
				var row = rows[ rows.length - 1 ].cloneNode( true );
				var index = rows.length;

				Array.prototype.forEach.call( row.querySelectorAll( 'input, select' ), function ( field ) {
					field.name = field.name.replace( /\[recipients\]\[\d+\]/, '[recipients][' + index + ']' );

					if ( field.tagName === 'SELECT' ) {
						field.selectedIndex = 0;
					} else {
						field.value = '';
					}
				} );

				body.appendChild( row );
				row.querySelector( 'input' ).focus();
			} );

			body.addEventListener( 'change', function ( event ) {
				if ( ! event.target.classList.contains( 'custcc-recipient-service' ) ) {
					return;
				}

				var role = event.target.options[ event.target.selectedIndex ].getAttribute( 'data-role' );
				var select = event.target.closest( 'tr' ).querySelector( '.custcc-recipient-role' );

				if ( role && select ) {
					select.value = role;
				}
			} );
		}
	}

	// Contrast of the banner colors, checked while they are picked. Same
	// formula as Custcc_Settings::contrast() (WCAG relative luminance).
	var contrast = document.getElementById( 'custcc-contrast' );

	if ( contrast ) {
		var luminance = function ( hex ) {
			hex = String( hex || '' ).replace( '#', '' );

			if ( hex.length === 3 ) {
				hex = hex.replace( /(.)/g, '$1$1' );
			}

			if ( ! /^[0-9a-f]{6}$/i.test( hex ) ) {
				return 0;
			}

			var channels = [ 0, 2, 4 ].map( function ( start ) {
				var value = parseInt( hex.slice( start, start + 2 ), 16 ) / 255;

				return value <= 0.04045 ? value / 12.92 : Math.pow( ( value + 0.055 ) / 1.055, 2.4 );
			} );

			return 0.2126 * channels[ 0 ] + 0.7152 * channels[ 1 ] + 0.0722 * channels[ 2 ];
		};

		var colorOf = function ( key ) {
			var field = document.getElementById( 'custcc-' + key );

			return field ? ( field.value || field.getAttribute( 'data-default-color' ) ) : '';
		};

		var checkContrast = function () {
			var any = false;

			Array.prototype.forEach.call( contrast.querySelectorAll( '[data-custcc-pair]' ), function ( item ) {
				var pair = item.getAttribute( 'data-custcc-pair' ).split( ',' );
				var first = luminance( colorOf( pair[ 0 ] ) );
				var second = luminance( colorOf( pair[ 1 ] ) );
				var ratio = ( Math.max( first, second ) + 0.05 ) / ( Math.min( first, second ) + 0.05 );
				var low = ratio < parseFloat( pair[ 2 ] );

				item.hidden = ! low;
				item.querySelector( '.custcc-ratio' ).textContent = ( Math.floor( ratio * 10 ) / 10 ).toLocaleString( document.documentElement.lang || undefined, { minimumFractionDigits: 1 } );
				any = any || low;
			} );

			contrast.hidden = ! any;
		};

		document.addEventListener( 'custcc-color', checkContrast, true );
		document.addEventListener( 'input', function ( event ) {
			if ( event.target.classList && event.target.classList.contains( 'custcc-color' ) ) {
				checkContrast();
			}
		} );
	}

	// Banner tab: the icon settings are shown only when the icon is the way
	// back to the preferences.
	var recalls = document.querySelectorAll( 'input[type="radio"][name$="[recall]"]' );

	Array.prototype.forEach.call( recalls, function ( radio ) {
		radio.addEventListener( 'change', function () {
			var footer = 'footer' === radio.value && radio.checked;

			Array.prototype.forEach.call( document.querySelectorAll( '.custcc-icon-row' ), function ( row ) {
				row.hidden = footer;
			} );
		} );
	} );

	// About tab: the Copy button puts the environment lines on the clipboard.
	// The Clipboard API needs a secure context (HTTPS or localhost); on a plain
	// HTTP admin the text is selected and copied the old way.
	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest ? event.target.closest( '[data-custcc-copy]' ) : null;
		var source = button ? document.getElementById( button.getAttribute( 'data-custcc-copy' ) ) : null;

		if ( ! source ) {
			return;
		}

		var label = button.getAttribute( 'data-custcc-label' ) || button.textContent;
		var done = function () {
			button.setAttribute( 'data-custcc-label', label );
			button.textContent = button.getAttribute( 'data-custcc-copied' );
			window.setTimeout( function () {
				button.textContent = label;
			}, 2000 );
		};
		var fallback = function () {
			source.focus();
			source.select();

			if ( document.execCommand( 'copy' ) ) {
				done();
			}
		};

		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( source.value ).then( done, fallback );
		} else {
			fallback();
		}
	} );
} )();
