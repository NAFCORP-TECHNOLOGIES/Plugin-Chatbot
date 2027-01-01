/**
 * Plug ChatBot AI Builder: one step at a time, live preview, unsaved-changes
 * bar. Without JavaScript every step shows on one long page.
 */
( function () {
	'use strict';

	var form = document.getElementById( 'nafcorp-builder' );
	if ( ! form ) {
		return;
	}

	var cfg = window.nafcorpBuilder || { steps: {}, strings: {}, template: '' };
	var s = cfg.strings || {};
	var keys = Object.keys( cfg.steps || {} );
	var stepField = form.querySelector( '[data-step-field]' );
	var status = form.querySelector( '[data-status]' );
	var back = form.querySelector( '[data-back]' );
	var next = form.querySelector( '[data-next]' );
	var storeKey = 'nafcorpBuilderVisited:' + ( cfg.template || '' );
	var dirty = false;
	var visited = [];

	form.classList.add( 'is-js' );

	try {
		visited = JSON.parse( window.sessionStorage.getItem( storeKey ) || '[]' );
	} catch ( e ) {
		visited = [];
	}

	function $all( sel, root ) {
		return Array.prototype.slice.call( ( root || form ).querySelectorAll( sel ) );
	}

	/* ------------------------------------------------------------ steps */

	function show( step, focus ) {
		if ( keys.indexOf( step ) < 0 ) {
			step = keys[ 0 ];
		}
		if ( visited.indexOf( step ) < 0 ) {
			visited.push( step );
			try {
				window.sessionStorage.setItem( storeKey, JSON.stringify( visited ) );
			} catch ( e ) {}
		}
		stepField.value = step;
		form.setAttribute( 'data-step', step );

		$all( '[data-panel]' ).forEach( function ( panel ) {
			panel.classList.toggle( 'is-current', panel.getAttribute( 'data-panel' ) === step );
		} );
		$all( '[data-go]' ).forEach( function ( link ) {
			var key = link.getAttribute( 'data-go' );
			var on = key === step;
			link.classList.toggle( 'is-current', on );
			link.classList.toggle( 'is-done', ! on && visited.indexOf( key ) >= 0 );
			if ( on ) {
				link.setAttribute( 'aria-current', 'step' );
			} else {
				link.removeAttribute( 'aria-current' );
			}
		} );

		var i = keys.indexOf( step );
		back.hidden = i === 0;
		if ( i < keys.length - 1 ) {
			next.hidden = false;
			next.textContent = ( s.next || 'Next: %s' ).replace( '%s', cfg.steps[ keys[ i + 1 ] ] );
		} else {
			next.hidden = true;
		}

		try {
			var url = new URL( window.location.href );
			url.searchParams.set( 'step', step );
			url.searchParams.delete( 'nafcorp_notice' );
			window.history.replaceState( null, '', url.toString() );
		} catch ( e ) {}

		if ( focus ) {
			var heading = form.querySelector( '[data-panel="' + step + '"] h2' );
			if ( heading ) {
				heading.setAttribute( 'tabindex', '-1' );
				heading.focus();
			}
			window.scrollTo( { top: 0, behavior: 'smooth' } );
		}
	}

	$all( '[data-go]' ).forEach( function ( link ) {
		link.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			show( link.getAttribute( 'data-go' ), true );
		} );
	} );
	back.addEventListener( 'click', function () {
		show( keys[ Math.max( 0, keys.indexOf( stepField.value ) - 1 ) ], true );
	} );
	next.addEventListener( 'click', function () {
		show( keys[ Math.min( keys.length - 1, keys.indexOf( stepField.value ) + 1 ) ], true );
	} );

	/* ------------------------------------------------------------ unsaved changes */

	function markDirty( e ) {
		// Fields without a name (like "Try a search") are not saved, and the
		// knowledge sources card saves on its own.
		if ( e && e.target && e.target.matches && ( e.target.matches( 'input:not([name]), select:not([name]), textarea:not([name])' ) || e.target.closest( '[data-kbs]' ) ) ) {
			return;
		}
		if ( dirty ) {
			return;
		}
		dirty = true;
		status.textContent = s.unsaved || 'Unsaved changes';
		status.classList.add( 'is-dirty' );
	}

	form.addEventListener( 'input', markDirty );
	form.addEventListener( 'change', markDirty );
	form.addEventListener( 'submit', function () {
		dirty = false;
	} );
	window.addEventListener( 'beforeunload', function ( e ) {
		if ( dirty ) {
			e.preventDefault();
			e.returnValue = s.leave || '';
		}
	} );

	/* ------------------------------------------------------------ show / hide */

	function valueOf( name ) {
		var fields = form.querySelectorAll( '[name="' + name + '"]' );
		for ( var i = 0; i < fields.length; i++ ) {
			var f = fields[ i ];
			if ( f.type === 'radio' ) {
				if ( f.checked ) {
					return f.value;
				}
			} else if ( f.type === 'checkbox' ) {
				return f.checked ? '1' : '';
			} else {
				return f.value;
			}
		}
		return '';
	}

	function applyConditions() {
		$all( '[data-show-when]' ).forEach( function ( el ) {
			var rule = el.getAttribute( 'data-show-when' ).split( '=' );
			var ok;
			if ( '[]' === rule[ 0 ].slice( -2 ) ) {
				// A list of checkboxes: shown when one of the values is ticked.
				ok = rule[ 1 ].split( ',' ).some( function ( v ) {
					var box = form.querySelector( '[name="' + rule[ 0 ] + '"][value="' + v + '"]' );
					return !! ( box && box.checked );
				} );
			} else {
				ok = rule[ 1 ].split( ',' ).indexOf( valueOf( rule[ 0 ] ) ) >= 0;
			}
			el.hidden = ! ok;
		} );
		var provider = valueOf( 'ai_provider' ) || 'openai';
		$all( '[data-provider-only]' ).forEach( function ( el ) {
			el.hidden = el.getAttribute( 'data-provider-only' ) !== provider;
		} );
	}

	form.addEventListener( 'change', applyConditions );

	/* ------------------------------------------------------------ live preview */

	var stage = form.querySelector( '.nafcorp-ui-pv-stage' );
	var pvStarters = form.querySelector( '[data-pv-starters]' );
	var pvStatus = form.querySelector( '[data-pv-status]' );
	var pvSize = form.querySelector( '[data-pv-size]' );
	var sizes = { small: [ 340, 560 ], medium: [ 400, 680 ], large: [ 460, 760 ] };

	function updatePreview() {
		$all( '[data-preview]' ).forEach( function ( input ) {
			var target = form.querySelector( '[data-pv="' + input.getAttribute( 'data-preview' ) + '"]' );
			if ( target ) {
				target.textContent = input.value;
			}
		} );

		var starters = form.querySelector( '[data-preview-starters]' );
		if ( starters && pvStarters ) {
			pvStarters.textContent = '';
			starters.value.split( /\r?\n/ ).map( function ( line ) {
				return line.trim();
			} ).filter( Boolean ).slice( 0, 4 ).forEach( function ( line ) {
				var chip = document.createElement( 'span' );
				chip.textContent = line.slice( 0, 120 );
				pvStarters.appendChild( chip );
			} );
		}

		var color = valueOf( 'primary_color' );
		if ( /^#[0-9a-f]{6}$/i.test( color ) ) {
			stage.style.setProperty( '--pv-color', color );
			// Dark text on light colours, white text on dark ones.
			var rgb = [ 1, 3, 5 ].map( function ( i ) {
				return parseInt( color.substr( i, 2 ), 16 );
			} );
			var light = ( rgb[ 0 ] * 299 + rgb[ 1 ] * 587 + rgb[ 2 ] * 114 ) / 1000 > 150;
			stage.style.setProperty( '--pv-ink', light ? '#111111' : '#ffffff' );
		}
		stage.setAttribute( 'data-pv-position', valueOf( 'position' ) || 'right' );

		var size = valueOf( 'widget_size' );
		var wh = sizes[ size ] || [
			Math.max( 320, Math.min( 520, parseInt( valueOf( 'widget_width' ), 10 ) || 400 ) ),
			Math.max( 480, Math.min( 820, parseInt( valueOf( 'widget_height' ), 10 ) || 680 ) )
		];
		// The preview is drawn at 70% of the real size.
		stage.style.setProperty( '--pv-w', Math.round( wh[ 0 ] * 0.7 ) + 'px' );
		stage.style.setProperty( '--pv-h', Math.round( wh[ 1 ] * 0.7 ) + 'px' );
		if ( pvSize ) {
			pvSize.textContent = wh[ 0 ] + ' × ' + wh[ 1 ] + ' px';
		}

		if ( pvStatus ) {
			var voice = valueOf( 'enable_tts' ) === '1' && ( valueOf( 'ai_provider' ) || 'openai' ) === 'openai';
			pvStatus.textContent = ( s.online || 'Online' ) + ( voice ? ' · ' + ( s.voice || 'AI-generated voice' ) : '' );
		}

		var temp = form.querySelector( '[data-temp-out]' );
		if ( temp ) {
			temp.textContent = Number( valueOf( 'temperature' ) ).toFixed( 1 );
		}

		$all( '[data-count-for]' ).forEach( function ( counter ) {
			var field = document.getElementById( counter.getAttribute( 'data-count-for' ) );
			if ( field ) {
				counter.textContent = field.value.length + ' / ' + counter.getAttribute( 'data-max' );
			}
		} );
	}

	form.addEventListener( 'input', updatePreview );
	form.addEventListener( 'change', updatePreview );

	/* ------------------------------------------------------------ colour */

	var picker = form.querySelector( '[data-color-picker]' );
	var colorText = form.querySelector( '[data-color-text]' );
	if ( picker && colorText ) {
		picker.addEventListener( 'input', function () {
			colorText.value = picker.value.toUpperCase();
			updatePreview();
		} );
		colorText.addEventListener( 'input', function () {
			if ( /^#[0-9a-f]{6}$/i.test( colorText.value ) ) {
				picker.value = colorText.value;
			}
		} );
	}

	/* ------------------------------------------------------------ profile image */

	var pick = form.querySelector( '[data-avatar-pick]' );
	var remove = form.querySelector( '[data-avatar-remove]' );
	var avatarId = form.querySelector( '[data-avatar-id]' );
	var avatarImg = form.querySelector( '[data-avatar-img]' );
	var pvAvatar = form.querySelector( '[data-pv-avatar]' );
	var frame = null;

	function setAvatar( id, url ) {
		avatarId.value = id || 0;
		[ avatarImg, pvAvatar ].forEach( function ( el ) {
			if ( el ) {
				el.style.backgroundImage = url ? 'url("' + url.replace( /"/g, '%22' ) + '")' : '';
			}
		} );
		remove.hidden = ! id;
		markDirty();
	}

	if ( pick && window.wp && window.wp.media ) {
		pick.addEventListener( 'click', function () {
			if ( ! frame ) {
				frame = window.wp.media( {
					title: s.chooseImage || 'Choose a profile image',
					button: { text: s.useImage || 'Use this image' },
					library: { type: 'image' },
					multiple: false
				} );
				frame.on( 'select', function () {
					var file = frame.state().get( 'selection' ).first().toJSON();
					var url = file.sizes && file.sizes.thumbnail ? file.sizes.thumbnail.url : file.url;
					setAvatar( file.id, url );
				} );
			}
			frame.open();
		} );
	}
	if ( remove ) {
		remove.addEventListener( 'click', function () {
			setAvatar( 0, '' );
		} );
	}

	/* ------------------------------------------------------------ saved replies */

	$all( '[data-insert-placeholder]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			var field = button.closest( '.nafcorp-ui-field' );
			var box   = field ? field.querySelector( '[data-reply-body]' ) : null;
			if ( ! box ) {
				return;
			}
			var tag   = '{' + button.getAttribute( 'data-insert-placeholder' ) + '}';
			var start = typeof box.selectionStart === 'number' ? box.selectionStart : box.value.length;
			var end   = typeof box.selectionEnd === 'number' ? box.selectionEnd : box.value.length;
			if ( box.value.length - ( end - start ) + tag.length > box.maxLength && box.maxLength > 0 ) {
				return;
			}
			box.value = box.value.slice( 0, start ) + tag + box.value.slice( end );
			box.focus();
			box.setSelectionRange( start + tag.length, start + tag.length );
		} );
	} );

	/* ------------------------------------------------------------ business hours */

	$all( '[data-allday]' ).forEach( function ( box ) {
		var periods = box.closest( 'td' ) ? box.closest( 'td' ).querySelector( '[data-periods]' ) : null;
		if ( ! periods ) {
			return;
		}
		box.addEventListener( 'change', function () {
			periods.hidden = box.checked;
		} );
	} );

	$all( '[data-add-period]' ).forEach( function ( button ) {
		setupPeriodButton( button );
	} );

	function setupPeriodButton( button ) {
		function refresh() {
			button.hidden = ! button.parentNode.querySelector( '[data-extra-period][hidden]' );
		}
		button.addEventListener( 'click', function () {
			var hidden = button.parentNode.querySelector( '[data-extra-period][hidden]' );
			if ( hidden ) {
				hidden.hidden = false;
				var input = hidden.querySelector( 'input' );
				if ( input ) {
					input.focus();
				}
			}
			refresh();
		} );
		refresh();
	}

	var staffList = form.querySelector( '[data-appt-staff-list]' );
	var staffAdd = form.querySelector( '[data-add-appt-staff]' );
	var staffTemplate = form.querySelector( '[data-appt-staff-template]' );
	if ( staffList && staffAdd && staffTemplate ) {
		function refreshStaffAdd() {
			staffAdd.hidden = staffList.querySelectorAll( '[data-appt-staff-row]' ).length >= 20;
		}
		staffAdd.addEventListener( 'click', function () {
			if ( staffList.querySelectorAll( '[data-appt-staff-row]' ).length >= 20 ) {
				refreshStaffAdd();
				return;
			}
			var index = parseInt( staffList.getAttribute( 'data-next-index' ) || '0', 10 );
			var holder = document.createElement( 'div' );
			holder.innerHTML = staffTemplate.innerHTML.replace( /__INDEX__/g, String( index ) );
			var row = holder.querySelector( '[data-appt-staff-row]' );
			if ( ! row ) {
				return;
			}
			staffList.appendChild( row );
			staffList.setAttribute( 'data-next-index', String( index + 1 ) );
			row.querySelectorAll( '[data-add-period]' ).forEach( setupPeriodButton );
			applyConditions();
			refreshStaffAdd();
			markDirty();
			var name = row.querySelector( 'input[type="text"]' );
			if ( name ) {
				name.focus();
			}
		} );
		staffList.addEventListener( 'click', function ( e ) {
			var remove = e.target.closest( '[data-remove-appt-staff]' );
			if ( ! remove ) {
				return;
			}
			e.preventDefault();
			var row = remove.closest( '[data-appt-staff-row]' );
			if ( row ) {
				row.remove();
				applyConditions();
				refreshStaffAdd();
				markDirty();
			}
		} );
		refreshStaffAdd();
	}

	/* ------------------------------------------------------------ store offers */

	var addOffer = form.querySelector( '[data-add-offer]' );
	if ( addOffer ) {
		addOffer.addEventListener( 'click', function () {
			var row = form.querySelector( '[data-extra-offer][hidden]' );
			if ( row ) {
				row.hidden = false;
				var input = row.querySelector( 'input[type=text]' );
				if ( input ) {
					input.focus();
				}
			}
			addOffer.hidden = ! form.querySelector( '[data-extra-offer][hidden]' );
		} );
	}

	/* ------------------------------------------------------------ store: try a search */

	var tryButton = form.querySelector( '[data-store-try]' );
	var tryInput = form.querySelector( '[data-store-try-input]' );
	var tryResults = form.querySelector( '[data-store-results]' );

	function money( cents, currency ) {
		try {
			return new Intl.NumberFormat( undefined, { style: 'currency', currency: currency } ).format( cents / 100 );
		} catch ( e ) {
			return ( cents / 100 ).toFixed( 2 ) + ' ' + currency;
		}
	}

	function tryMessage( text ) {
		var p = document.createElement( 'p' );
		p.className = 'nafcorp-ui-store-msg';
		p.textContent = text;
		tryResults.replaceChildren( p );
	}

	function runTry() {
		var query = tryInput.value.trim();
		if ( ! query ) {
			return;
		}
		tryMessage( s.searching );
		var body = new FormData();
		body.append( 'action', 'nafcorp_store_try' );
		body.append( 'nonce', cfg.storeNonce );
		body.append( 'query', query );
		fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( res ) {
				var products = res && res.success ? res.data.products : [];
				if ( ! res || ! res.success ) {
					tryMessage( ( res && res.data && res.data.error ) || s.noProducts );
					return;
				}
				if ( ! products.length ) {
					tryMessage( s.noProducts );
					return;
				}
				tryResults.replaceChildren();
				products.forEach( function ( item ) {
					var card = document.createElement( 'div' );
					card.className = 'nafcorp-ui-store-card';
					if ( item.image ) {
						var img = document.createElement( 'img' );
						img.src = item.image;
						img.alt = '';
						card.appendChild( img );
					}
					var name = document.createElement( 'strong' );
					name.textContent = item.title;
					var price = document.createElement( 'span' );
					price.textContent = money( item.price, item.currency ) + ( item.inStock ? '' : ' · ' + s.outOfStock );
					card.appendChild( name );
					card.appendChild( price );
					tryResults.appendChild( card );
				} );
			} )
			.catch( function () {
				tryMessage( s.noProducts );
			} );
	}

	if ( tryButton && tryInput && tryResults ) {
		tryButton.addEventListener( 'click', runTry );
		tryInput.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key ) {
				e.preventDefault();
				runTry();
			}
		} );
	}

	/* ------------------------------------------------------------ start */

	applyConditions();
	updatePreview();
	show( stepField.value, false );
}() );
