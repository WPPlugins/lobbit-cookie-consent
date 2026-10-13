/**
 * Lobbit Cookie Consent - Plugins screen.
 *
 * Loaded only when deleting the plugin would delete data: asks before the
 * plugin is deactivated or deleted, from its row or with the bulk actions.
 * The listeners run in the capture phase, before the handlers of WordPress.
 */
( function () {
	'use strict';

	var config = window.custccPlugins;

	if ( ! config ) {
		return;
	}

	function row() {
		var rows = document.querySelectorAll( 'tr[data-plugin]' );

		for ( var i = 0; i < rows.length; i++ ) {
			if ( rows[ i ].getAttribute( 'data-plugin' ) === config.plugin ) {
				return rows[ i ];
			}
		}

		return null;
	}

	function stop( event ) {
		event.preventDefault();
		event.stopImmediatePropagation();
	}

	document.addEventListener( 'click', function ( event ) {
		var target = event.target instanceof Element ? event.target : null;
		var link = target ? target.closest( '.deactivate a, .delete a' ) : null;
		var mine = row();

		if ( link && mine && mine.contains( link ) ) {
			var deleting = !! link.closest( '.delete' );

			if ( ! window.confirm( deleting ? config.delete : config.deactivate ) ) {
				stop( event );
			}

			return;
		}

		var button = target ? target.closest( '#doaction, #doaction2' ) : null;

		if ( ! button || ! mine ) {
			return;
		}

		var select = document.getElementById( 'doaction2' === button.id ? 'bulk-action-selector-bottom' : 'bulk-action-selector-top' );
		var action = select ? select.value : '';
		var box = mine.querySelector( 'input[type="checkbox"]' );

		if ( ! box || ! box.checked || ( 'deactivate-selected' !== action && 'delete-selected' !== action ) ) {
			return;
		}

		if ( ! window.confirm( 'delete-selected' === action ? config.delete : config.deactivate ) ) {
			stop( event );
		}
	}, true );
}() );
