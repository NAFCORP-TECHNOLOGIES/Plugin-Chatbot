/**
 * Plug ChatBot Appointments page: filters, confirm boxes, free-time chips
 * and service length.
 */
( function () {
	'use strict';

	var cfg = window.nafcorpAppt || {};

	document.querySelectorAll( '[data-ap-autosubmit]' ).forEach( function ( form ) {
		form.addEventListener( 'change', function ( e ) {
			if ( e.target.matches( 'select' ) ) {
				form.submit();
			}
		} );
	} );

	document.querySelectorAll( 'form[data-confirm]' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( e ) {
			if ( ! window.confirm( form.getAttribute( 'data-confirm' ) ) ) {
				e.preventDefault();
			}
		} );
	} );

	// Opening a "why" box puts the cursor in it.
	document.querySelectorAll( '.nafcorp-ap-reason' ).forEach( function ( box ) {
		box.addEventListener( 'toggle', function () {
			var input = box.querySelector( 'input[type=text]' );
			if ( box.open && input ) {
				input.focus();
			}
		} );
	} );

	function chip( label, onPick ) {
		var b = document.createElement( 'button' );
		b.type = 'button';
		b.className = 'nafcorp-ap-chip';
		b.textContent = label;
		b.addEventListener( 'click', onPick );
		return b;
	}

	function note( text ) {
		var p = document.createElement( 'p' );
		p.className = 'nafcorp-tk-muted';
		p.textContent = text;
		return p;
	}

	function setupFree( box ) {
		var dateInput = box.querySelector( '[data-ap-date]' );
		var clock = box.querySelector( '[data-ap-clock]' );
		var chips = box.querySelector( '[data-ap-chips]' );
		var form = box.closest( 'form' );
		var minutesInput = form ? form.querySelector( '[data-ap-minutes]' ) : null;
		var botSelect = form ? form.querySelector( 'select[name=bot]' ) : null;
		var staffInput = form ? form.querySelector( '[data-ap-staff]' ) : null;
		var requiresStaff = box.getAttribute( 'data-requires-staff' ) === '1';
		var timer = null;
		var asked = 0;

		function load( refreshStaff ) {
			if ( ! dateInput.value || ! cfg.ajax ) {
				chips.textContent = '';
				return;
			}
			if ( requiresStaff && staffInput && ! staffInput.value && ! refreshStaff ) {
				chips.textContent = '';
				chips.appendChild( note( cfg.chooseStaff ) );
				return;
			}
			var id = ++asked;
			chips.textContent = '';
			chips.appendChild( note( cfg.loading ) );
			var body = new URLSearchParams();
			body.append( 'action', 'nafcorp_appt_admin_free' );
			body.append( 'nonce', cfg.nonce );
			body.append( 'date', dateInput.value );
			body.append( 'template', botSelect ? botSelect.value : box.getAttribute( 'data-template' ) || '' );
			body.append( 'minutes', minutesInput ? minutesInput.value : box.getAttribute( 'data-minutes' ) );
			body.append( 'exclude', box.getAttribute( 'data-exclude' ) || '0' );
			body.append( 'staff', staffInput ? staffInput.value : box.getAttribute( 'data-staff' ) || '' );
			fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } )
				.then( function ( r ) {
					return r.json();
				} )
				.then( function ( res ) {
					if ( id !== asked ) {
						return;
					}
					var data = res && res.success && res.data ? res.data : null;
					if ( refreshStaff && staffInput && data ) {
						var requestedStaff = staffInput.value;
						var staff = Array.isArray( data.staff ) ? data.staff : [];
						staffInput.textContent = '';
						var option = document.createElement( 'option' );
						option.value = '';
						option.textContent = data.requires_staff ? cfg.selectStaff : cfg.unassigned;
						staffInput.appendChild( option );
						staff.forEach( function ( person ) {
							var staffOption = document.createElement( 'option' );
							staffOption.value = person.id;
							staffOption.textContent = person.name;
							staffInput.appendChild( staffOption );
						} );
						requiresStaff = !! data.requires_staff;
						box.setAttribute( 'data-requires-staff', requiresStaff ? '1' : '0' );
						staffInput.required = requiresStaff;
						if ( requiresStaff && 1 === staff.length ) {
							staffInput.value = staff[ 0 ].id;
						}
						if ( staffInput.value !== requestedStaff ) {
							load();
							return;
						}
					}
					chips.textContent = '';
					var days = data ? data.days : [];
					if ( requiresStaff && staffInput && ! staffInput.value ) {
						chips.appendChild( note( cfg.chooseStaff ) );
						return;
					}
					if ( ! days || ! days.length ) {
						chips.appendChild( note( cfg.none ) );
						return;
					}
					var day = days[ 0 ];
					var other = day.date !== dateInput.value;
					chips.appendChild( note( other ? cfg.next.replace( '%s', day.label ) : cfg.free ) );
					var row = document.createElement( 'div' );
					row.className = 'nafcorp-ap-chip-row';
					day.times.forEach( function ( t ) {
						var b = chip( t.label, function () {
							dateInput.value = day.date;
							clock.value = t.time;
							row.querySelectorAll( '.is-picked' ).forEach( function ( x ) {
								x.classList.remove( 'is-picked' );
							} );
							b.classList.add( 'is-picked' );
						} );
						if ( ! other && t.time === clock.value ) {
							b.classList.add( 'is-picked' );
						}
						row.appendChild( b );
					} );
					chips.appendChild( row );
				} )
				.catch( function () {
					if ( id === asked ) {
						chips.textContent = '';
					}
				} );
		}

		function later() {
			window.clearTimeout( timer );
			timer = window.setTimeout( load, 250 );
		}

		dateInput.addEventListener( 'change', later );
		if ( minutesInput ) {
			minutesInput.addEventListener( 'change', later );
		}
		if ( botSelect ) {
			botSelect.addEventListener( 'change', function () {
				if ( staffInput ) {
					staffInput.value = '';
					load( true );
				} else {
					later();
				}
			} );
		}
		if ( staffInput ) {
			staffInput.addEventListener( 'change', later );
		}
		// Load when the box is visible (the Move box opens on click).
		var details = box.closest( 'details' );
		if ( details && ! details.open ) {
			details.addEventListener( 'toggle', function once() {
				if ( details.open ) {
					details.removeEventListener( 'toggle', once );
					load();
				}
			} );
		} else {
			load();
		}
	}

	document.querySelectorAll( '[data-ap-free]' ).forEach( setupFree );

	// Picking a known service fills in its length.
	document.querySelectorAll( '[data-ap-new]' ).forEach( function ( form ) {
		var durations = {};
		try {
			durations = JSON.parse( form.getAttribute( 'data-durations' ) || '{}' ) || {};
		} catch ( e ) {
			durations = {};
		}
		var service = form.querySelector( '[data-ap-service]' );
		var minutes = form.querySelector( '[data-ap-minutes]' );
		if ( ! service || ! minutes ) {
			return;
		}
		service.addEventListener( 'change', function () {
			var key = Object.keys( durations ).filter( function ( k ) {
				return k.toLowerCase() === service.value.trim().toLowerCase();
			} )[ 0 ];
			if ( key ) {
				minutes.value = durations[ key ];
				minutes.dispatchEvent( new Event( 'change' ) );
			}
		} );
	} );
} )();
