/**
 * Plug ChatBot Leads page: select leads for bulk actions, open a lead by
 * clicking its row, close the details panel with Escape, confirm Forget.
 * Works without this file too (plain links and forms).
 */
( function () {
	'use strict';

	var text = window.nafcorpLeads || {};
	var bulk = document.querySelector( '[data-leads-bulk]' );
	var all = document.querySelector( '[data-leads-all]' );
	var boxes = Array.prototype.slice.call( document.querySelectorAll( '[data-leads-one]' ) );
	var count = document.querySelector( '[data-leads-count]' );
	var clear = document.querySelector( '[data-leads-clear]' );

	function update() {
		var picked = boxes.filter( function ( box ) { return box.checked; } ).length;
		if ( bulk ) {
			bulk.classList.toggle( 'has-selection', picked > 0 );
			bulk.querySelectorAll( 'button[type="submit"]' ).forEach( function ( button ) {
				button.disabled = picked === 0;
			} );
		}
		if ( count ) {
			count.textContent = picked ? String( text.selected || '%s selected' ).replace( '%s', picked ) : ( text.none || '' );
		}
		if ( clear ) {
			clear.hidden = picked === 0;
		}
		if ( all ) {
			all.checked = picked > 0 && picked === boxes.length;
			all.indeterminate = picked > 0 && picked < boxes.length;
		}
		boxes.forEach( function ( box ) {
			var row = box.closest( 'tr' );
			if ( row ) {
				row.classList.toggle( 'is-selected', box.checked );
			}
		} );
	}

	if ( bulk ) {
		bulk.classList.add( 'is-js' );
	}
	boxes.forEach( function ( box ) {
		box.addEventListener( 'change', update );
	} );
	if ( all ) {
		all.addEventListener( 'change', function () {
			boxes.forEach( function ( box ) { box.checked = all.checked; } );
			update();
		} );
	}
	if ( clear ) {
		clear.addEventListener( 'click', function () {
			boxes.forEach( function ( box ) { box.checked = false; } );
			update();
		} );
	}
	update();

	// Click anywhere on a row (not on a link or checkbox) to open the lead.
	document.querySelectorAll( '[data-lead-row]' ).forEach( function ( row ) {
		row.addEventListener( 'click', function ( event ) {
			if ( event.target.closest( 'a, input, button, label, select' ) ) {
				return;
			}
			window.location.href = row.getAttribute( 'data-lead-row' );
		} );
	} );

	// Details panel: focus it, close with Escape or a click outside.
	var drawer = document.querySelector( '[data-leads-drawer]' );
	if ( drawer ) {
		var closeLink = drawer.querySelector( '[data-leads-close-link]' );
		var backdrop = document.querySelector( '[data-leads-close]' );
		var close = function () {
			if ( closeLink ) {
				window.location.href = closeLink.href;
			}
		};
		if ( closeLink ) {
			closeLink.focus();
		}
		if ( backdrop ) {
			backdrop.addEventListener( 'click', close );
		}
		document.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key ) {
				close();
			}
			if ( 'Tab' !== event.key ) {
				return;
			}
			var items = Array.prototype.slice.call( drawer.querySelectorAll( 'a[href], button:not([disabled]), input:not([type="hidden"])' ) );
			if ( ! items.length ) {
				return;
			}
			if ( event.shiftKey && document.activeElement === items[ 0 ] ) {
				event.preventDefault();
				items[ items.length - 1 ].focus();
			} else if ( ! event.shiftKey && document.activeElement === items[ items.length - 1 ] ) {
				event.preventDefault();
				items[ 0 ].focus();
			} else if ( ! drawer.contains( document.activeElement ) ) {
				event.preventDefault();
				items[ 0 ].focus();
			}
		} );
	}

	document.querySelectorAll( 'button[data-confirm]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function ( event ) {
			if ( ! window.confirm( button.getAttribute( 'data-confirm' ) ) ) {
				event.preventDefault();
			}
		} );
	} );

	document.querySelectorAll( 'form[data-confirm]' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( event ) {
			if ( ! window.confirm( form.getAttribute( 'data-confirm' ) ) ) {
				event.preventDefault();
			}
		} );
	} );

	// Close the Filters / Add lead menus when clicking elsewhere.
	document.addEventListener( 'click', function ( event ) {
		document.querySelectorAll( '.nafcorp-ld details[open]' ).forEach( function ( menu ) {
			if ( ! menu.contains( event.target ) ) {
				menu.removeAttribute( 'open' );
			}
		} );
	} );
}() );
