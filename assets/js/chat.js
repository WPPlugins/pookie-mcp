/**
 * Ask Pookie behaviour.
 *
 * The screen is a real form posting to admin-post, and it works with JavaScript
 * off: you type, you press Send, the page reloads with the answer on it. This
 * file adds the two things that make it feel like a conversation rather than a
 * form, and nothing that the flow depends on.
 */
( function () {
	'use strict';

	/**
	 * Pressing a starter prompt fills the box and sends it.
	 *
	 * Recognition rather than recall: the empty state shows what to ask, and
	 * pressing one is the same as having typed it.
	 */
	function wireSuggestions() {
		var field = document.getElementById( 'pookie-mcp-question' );
		var form = document.getElementById( 'pookie-mcp-ask' );

		if ( ! field || ! form ) {
			return;
		}

		document.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( '[data-pkmcp-suggest]' );

			if ( ! button ) {
				return;
			}

			field.value = button.textContent.trim();
			form.requestSubmit ? form.requestSubmit() : form.submit();
		} );
	}

	/**
	 * Say that something is happening.
	 *
	 * A turn can take several seconds, because the model may call tools before
	 * it answers. Doherty's threshold says anything past 400ms without a signal
	 * reads as broken, and a second press would ask the same question twice.
	 */
	function wireBusy() {
		var form = document.getElementById( 'pookie-mcp-ask' );

		if ( ! form ) {
			return;
		}

		form.addEventListener( 'submit', function () {
			var button = form.querySelector( 'button[type="submit"]' );
			var field = document.getElementById( 'pookie-mcp-question' );

			if ( button ) {
				button.disabled = true;
				button.setAttribute( 'aria-busy', 'true' );
				button.textContent = button.dataset.pkmcpBusyLabel;
			}

			if ( field ) {
				field.readOnly = true;
			}
		} );
	}

	/**
	 * Enter sends, Shift and Enter makes a new line.
	 *
	 * The convention everywhere else people type into a conversation, so it is
	 * the one they already have in their hands.
	 */
	function wireEnter() {
		var field = document.getElementById( 'pookie-mcp-question' );
		var form = document.getElementById( 'pookie-mcp-ask' );

		if ( ! field || ! form ) {
			return;
		}

		field.addEventListener( 'keydown', function ( event ) {
			if ( 'Enter' !== event.key || event.shiftKey ) {
				return;
			}

			event.preventDefault();
			form.requestSubmit ? form.requestSubmit() : form.submit();
		} );
	}

	/**
	 * Show the end of the conversation, which is the part being read.
	 */
	function scrollToEnd() {
		var thread = document.getElementById( 'pookie-mcp-thread' );

		if ( thread && thread.lastElementChild ) {
			thread.lastElementChild.scrollIntoView( { block: 'nearest' } );
		}
	}

	function start() {
		wireSuggestions();
		wireBusy();
		wireEnter();
		scrollToEnd();
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
