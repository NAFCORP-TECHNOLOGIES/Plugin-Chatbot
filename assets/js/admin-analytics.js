/**
 * Analytics page: chart and question tabs, chatbot filter submits on change.
 * Without JavaScript every panel shows, one under the other.
 */
( function () {
	'use strict';

	var wrap = document.querySelector( '.nafcorp-ui-wrap' );
	if ( wrap ) {
		wrap.classList.add( 'nafcorp-an-js' );
	}

	Array.prototype.forEach.call( document.querySelectorAll( '[data-nafcorp-hide]' ), function ( panel ) {
		panel.hidden = true;
	} );

	Array.prototype.forEach.call( document.querySelectorAll( '[data-nafcorp-tabs]' ), function ( list ) {
		var tabs = Array.prototype.slice.call( list.querySelectorAll( '[role="tab"]' ) );

		function show( tab, focus ) {
			tabs.forEach( function ( other ) {
				var on    = other === tab;
				var panel = document.getElementById( other.getAttribute( 'aria-controls' ) );
				other.classList.toggle( 'is-on', on );
				other.setAttribute( 'aria-selected', on ? 'true' : 'false' );
				other.tabIndex = on ? 0 : -1;
				if ( panel ) {
					panel.hidden = ! on;
				}
			} );
			if ( focus ) {
				tab.focus();
			}
		}

		tabs.forEach( function ( tab, i ) {
			tab.tabIndex = tab.classList.contains( 'is-on' ) ? 0 : -1;
			tab.addEventListener( 'click', function () {
				show( tab, false );
			} );
			tab.addEventListener( 'keydown', function ( e ) {
				var next = null;
				if ( 'ArrowRight' === e.key ) {
					next = tabs[ ( i + 1 ) % tabs.length ];
				} else if ( 'ArrowLeft' === e.key ) {
					next = tabs[ ( i - 1 + tabs.length ) % tabs.length ];
				} else if ( 'Home' === e.key ) {
					next = tabs[ 0 ];
				} else if ( 'End' === e.key ) {
					next = tabs[ tabs.length - 1 ];
				}
				if ( next ) {
					e.preventDefault();
					show( next, true );
				}
			} );
		} );
	} );

	Array.prototype.forEach.call( document.querySelectorAll( '[data-nafcorp-autosubmit]' ), function ( select ) {
		select.addEventListener( 'change', function () {
			if ( select.form ) {
				select.form.submit();
			}
		} );
	} );

	var drill = document.getElementById( 'nafcorp-an-drill' );
	if ( drill && '#nafcorp-an-drill' === window.location.hash ) {
		drill.focus();
	}
}() );
