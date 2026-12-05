/**
 * Behaviour shared by every Pookie MCP screen.
 *
 * Small on purpose: selecting a read-only value on click, copying a value with
 * a button, and filling a connection snippet with its HTTP Basic value. Every
 * control works without it; JavaScript adds convenience only.
 */
( function () {
	'use strict';

	/**
	 * Select the whole value when somebody clicks a read-only field.
	 *
	 * @param {Event} event The click or focus.
	 * @return {void}
	 */
	function selectAll( event ) {
		var field = event.target.closest( '[data-pkmcp-select]' );

		if ( ! field || 'function' !== typeof field.select ) {
			return;
		}

		field.select();
	}

	/**
	 * Copy the value of a field named by the button, and say so in the past
	 * tense. A click that changes nothing visible reads as a dead button.
	 *
	 * @param {HTMLElement} button The pressed control.
	 * @return {void}
	 */
	function copyFrom( button ) {
		var field = document.getElementById( button.dataset.pkmcpCopyFrom );

		if ( ! field ) {
			return;
		}

		var done = function () {
			button.textContent = button.dataset.pkmcpCopied;

			window.setTimeout( function () {
				button.textContent = button.dataset.pkmcpLabel;
			}, 2000 );
		};

		// The clipboard API is unavailable on a plain http origin, so the
		// older selection copy is tried next rather than treated as failure.
		var fallback = function () {
			field.focus();
			field.select();

			try {
				if ( document.execCommand( 'copy' ) ) {
					done();
				}
			} catch ( e ) {
				// The field is selected, and the person can copy it themselves.
			}
		};

		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( field.value ).then( done, fallback );
			return;
		}

		fallback();
	}

	/**
	 * Put the HTTP Basic value into a freshly created connection's snippet.
	 *
	 * The server sends the user name and the Application Password once, in
	 * this page only. HTTP Basic is "user:password" in base64, which the
	 * browser builds here; without JavaScript the snippet keeps a placeholder
	 * and the raw values are listed beneath it.
	 *
	 * @return {void}
	 */
	function fillCredentials() {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-pkmcp-basic-user]' ), function ( field ) {
			var value = window.btoa( field.dataset.pkmcpBasicUser + ':' + field.dataset.pkmcpBasicPass );

			field.value = field.value.split( 'YOUR_CREDENTIALS' ).join( value );
			field.removeAttribute( 'data-pkmcp-basic-pass' );
		} );
	}

	function start() {
		document.addEventListener( 'click', selectAll );
		document.addEventListener( 'focus', selectAll, true );
		document.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( '[data-pkmcp-copy-from]' );

			if ( button ) {
				copyFrom( button );
			}
		} );

		fillCredentials();
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
