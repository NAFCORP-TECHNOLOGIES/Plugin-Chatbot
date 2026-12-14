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

	// Trend chart tooltip: mouse, touch, or arrow keys when the chart has focus.
	var text = window.nafcorpAnalytics || { now: 'This period', before: 'Period before' };
	// Same drawing area as nafcorp_an_trend_chart() (viewBox 1000 x 260).
	var VB_W = 1000, VB_H = 260, LEFT = 40, RIGHT = 12, TOP = 12, BASE = 228;

	Array.prototype.forEach.call( document.querySelectorAll( '.nafcorp-an-chart' ), function ( box ) {
		var points;
		try {
			points = JSON.parse( box.getAttribute( 'data-points' ) || '[]' );
		} catch ( e ) {
			points = [];
		}
		if ( ! points.length ) {
			return;
		}
		var peak = 1;
		points.forEach( function ( pt ) {
			peak = Math.max( peak, pt.n, pt.b );
		} );
		var max = Math.max( 1, Math.ceil( peak / 4 ) ) * 4;
		var count = points.length;
		var current = -1;

		var line = document.createElement( 'span' );
		line.className = 'nafcorp-an-hover-line';
		var dotNow = document.createElement( 'span' );
		dotNow.className = 'nafcorp-an-hover-dot is-now';
		var dotBefore = document.createElement( 'span' );
		dotBefore.className = 'nafcorp-an-hover-dot is-before';
		var tip = document.createElement( 'div' );
		tip.className = 'nafcorp-an-tooltip';
		tip.setAttribute( 'role', 'status' );
		tip.setAttribute( 'aria-live', 'polite' );
		[ line, dotNow, dotBefore, tip ].forEach( function ( el ) {
			el.hidden = true;
			box.appendChild( el );
		} );

		function xAt( i ) {
			return count > 1 ? LEFT + ( VB_W - LEFT - RIGHT ) * i / ( count - 1 ) : LEFT + ( VB_W - LEFT - RIGHT ) / 2;
		}
		function yAt( v ) {
			return BASE - ( BASE - TOP ) * v / max;
		}
		function row( cls, label, value, date ) {
			var div = document.createElement( 'div' );
			div.className = 'nafcorp-an-tooltip-row ' + cls;
			var name = document.createElement( 'span' );
			name.textContent = label + ( date ? ' (' + date + ')' : '' );
			var strong = document.createElement( 'strong' );
			strong.textContent = value.toLocaleString();
			div.appendChild( name );
			div.appendChild( strong );
			return div;
		}

		function show( i ) {
			i = Math.max( 0, Math.min( count - 1, i ) );
			current = i;
			var svg = box.querySelector( 'svg' );
			if ( ! svg ) {
				return;
			}
			var w = svg.clientWidth, h = svg.clientHeight;
			var sx = w / VB_W, sy = h / VB_H;
			var x = xAt( i ) * sx;
			var pt = points[ i ];

			line.style.left = x + 'px';
			line.style.top = ( TOP * sy ) + 'px';
			line.style.height = ( ( BASE - TOP ) * sy ) + 'px';
			dotNow.style.left = x + 'px';
			dotNow.style.top = ( yAt( pt.n ) * sy ) + 'px';
			dotBefore.style.left = x + 'px';
			dotBefore.style.top = ( yAt( pt.b ) * sy ) + 'px';

			tip.textContent = '';
			var head = document.createElement( 'div' );
			head.className = 'nafcorp-an-tooltip-date';
			head.textContent = pt.d;
			tip.appendChild( head );
			tip.appendChild( row( 'is-now', text.now, pt.n, '' ) );
			tip.appendChild( row( 'is-before', text.before, pt.b, pt.p ) );

			[ line, dotNow, dotBefore, tip ].forEach( function ( el ) {
				el.hidden = false;
			} );
			// Keep the box inside the chart: flip to the left near the right edge.
			var tw = tip.offsetWidth;
			var left = x + 14;
			if ( left + tw > w ) {
				left = Math.max( 0, x - tw - 14 );
			}
			tip.style.left = left + 'px';
			tip.style.top = Math.max( 0, Math.min( yAt( Math.max( pt.n, pt.b ) ) * sy - 10, h - tip.offsetHeight ) ) + 'px';
		}

		function hide() {
			current = -1;
			[ line, dotNow, dotBefore, tip ].forEach( function ( el ) {
				el.hidden = true;
			} );
		}

		function fromPointer( clientX ) {
			var svg = box.querySelector( 'svg' );
			var r = svg.getBoundingClientRect();
			var vx = ( clientX - r.left ) / r.width * VB_W;
			var i = count > 1 ? Math.round( ( vx - LEFT ) / ( VB_W - LEFT - RIGHT ) * ( count - 1 ) ) : 0;
			show( i );
		}

		box.addEventListener( 'mousemove', function ( e ) {
			fromPointer( e.clientX );
		} );
		box.addEventListener( 'mouseleave', hide );
		box.addEventListener( 'touchstart', function ( e ) {
			if ( e.touches[ 0 ] ) {
				fromPointer( e.touches[ 0 ].clientX );
			}
		}, { passive: true } );
		box.addEventListener( 'touchmove', function ( e ) {
			if ( e.touches[ 0 ] ) {
				fromPointer( e.touches[ 0 ].clientX );
			}
		}, { passive: true } );
		box.addEventListener( 'focus', function () {
			show( current < 0 ? count - 1 : current );
		} );
		box.addEventListener( 'blur', hide );
		box.addEventListener( 'keydown', function ( e ) {
			var next = null;
			if ( 'ArrowRight' === e.key ) {
				next = current + 1;
			} else if ( 'ArrowLeft' === e.key ) {
				next = current - 1;
			} else if ( 'Home' === e.key ) {
				next = 0;
			} else if ( 'End' === e.key ) {
				next = count - 1;
			} else if ( 'Escape' === e.key ) {
				hide();
				return;
			}
			if ( null !== next ) {
				e.preventDefault();
				show( next );
			}
		} );
	} );

	var drill = document.getElementById( 'nafcorp-an-drill' );
	if ( drill && '#nafcorp-an-drill' === window.location.hash ) {
		drill.focus();
	}
}() );
