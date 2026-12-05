/**
 * Setup behaviour.
 *
 * One job: filling in the live row when an assistant makes its first call.
 * Copying is shared with every screen and lives in admin.js. Every control is
 * a real link or a real form, so JavaScript adds convenience and never carries
 * the path.
 */
( function () {
	'use strict';

	/**
	 * Watch for the first tool call.
	 *
	 * Polling rather than anything cleverer, because the answer arrives once
	 * and then this screen is finished with. It gives up after five minutes: a
	 * page left open overnight should not keep asking.
	 */
	function wireWatch() {
		var panel = document.getElementById( 'pookie-mcp-first-call' );

		if ( ! panel || ! window.pkmcpSetup ) {
			return;
		}

		var deadline = Date.now() + 5 * 60 * 1000;

		var ask = function () {
			if ( Date.now() > deadline ) {
				return;
			}

			var url = window.pkmcpSetup.ajaxUrl
				+ '?action=pkmcp_first_call&_wpnonce=' + encodeURIComponent( panel.dataset.pkmcpWatch )
				+ '&since=' + encodeURIComponent( panel.dataset.pkmcpSince );

			window.fetch( url, { credentials: 'same-origin' } )
				.then( function ( response ) {
					return response.json();
				} )
				.then( function ( body ) {
					if ( ! body || ! body.success || ! body.data.found ) {
						window.setTimeout( ask, 3000 );
						return;
					}

					panel.innerHTML = '';
					panel.classList.remove( 'pkmcp-bg-sunken', 'pkmcp-border-hairline' );
					panel.classList.add( 'pkmcp-bg-success-tint', 'pkmcp-border-success' );

					var line = document.createElement( 'span' );
					line.className = 'pkmcp-text-body pkmcp-text-ink';
					line.textContent = body.data.summary;

					panel.appendChild( line );
				} )
				.catch( function () {
					window.setTimeout( ask, 5000 );
				} );
		};

		window.setTimeout( ask, 2000 );
	}

	function start() {
		wireWatch();
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
