/**
 * Health screen behaviour.
 *
 * Two jobs, both of which the screen works without: copying the diagnostic
 * report, and showing that a button was pressed. Everything on this screen is a
 * real form posting to admin-post, so with JavaScript off nothing here is
 * needed and nothing is lost except the convenience.
 */
( function () {
	'use strict';

	/**
	 * Copy the report, and say so in the past tense.
	 *
	 * A click that changes nothing visible reads as a dead button, so the label
	 * changes and changes back. When the clipboard is unavailable, which
	 * happens over plain http in some browsers, the textarea is revealed and
	 * selected instead of failing silently.
	 */
	function wireCopy() {
		var button = document.querySelector( '[data-pkmcp-copy]' );
		var field = document.getElementById( 'pookie-mcp-report' );

		if ( ! button || ! field ) {
			return;
		}

		button.addEventListener( 'click', function () {
			var done = function () {
				button.textContent = button.dataset.pkmcpCopied;

				window.setTimeout( function () {
					button.textContent = button.dataset.pkmcpLabel;
				}, 2000 );
			};

			var reveal = function () {
				field.classList.remove( 'pkmcp-sr-only' );
				field.classList.add( 'pkmcp-mt-4', 'pkmcp-w-full', 'pkmcp-h-64', 'pkmcp-font-mono', 'pkmcp-text-code', 'pkmcp-p-3', 'pkmcp-rounded-md', 'pkmcp-border', 'pkmcp-border-edge' );
				field.focus();
				field.select();
			};

			/*
			 * The clipboard API is unavailable on a plain http origin, which a
			 * local site usually is, so the older selection copy is tried next
			 * rather than treated as failure. Revealing the textarea is the
			 * last resort, and it still gets the person their report.
			 */
			var fallback = function () {
				field.classList.remove( 'pkmcp-sr-only' );
				field.select();

				var copied = false;

				try {
					copied = document.execCommand( 'copy' );
				} catch ( e ) {
					copied = false;
				}

				if ( copied ) {
					field.classList.add( 'pkmcp-sr-only' );
					done();
					return;
				}

				reveal();
			};

			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( field.value ).then( done, fallback );
				return;
			}

			fallback();
		} );
	}

	/**
	 * Disable a submitted button and say what is happening.
	 *
	 * The handshake check makes two HTTP requests of its own, so a recheck can
	 * take a couple of seconds. Without this the page looks unresponsive and
	 * gets clicked again.
	 */
	function wireBusy() {
		var forms = document.querySelectorAll( '[data-pkmcp-busy]' );

		Array.prototype.forEach.call( forms, function ( form ) {
			form.addEventListener( 'submit', function () {
				var button = form.querySelector( 'button[type="submit"]' );

				if ( ! button ) {
					return;
				}

				button.disabled = true;
				button.setAttribute( 'aria-busy', 'true' );
				button.textContent = button.dataset.pkmcpBusyLabel || button.textContent;
			} );
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			wireCopy();
			wireBusy();
		} );
	} else {
		wireCopy();
		wireBusy();
	}
}() );
