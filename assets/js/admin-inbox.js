/**
 * Plug ChatBot Conversations inbox: live updates, reply without reload,
 * saved replies picker, Chat / Private notes tabs.
 */
( function () {
	'use strict';

	var cfg = window.nafcorpInbox;
	if ( ! cfg ) {
		return;
	}

	/* ---------- small forms: confirm + submit on change */
	document.querySelectorAll( 'form[data-confirm]' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( e ) {
			if ( ! window.confirm( form.getAttribute( 'data-confirm' ) ) ) {
				e.preventDefault();
			}
		} );
	} );
	document.querySelectorAll( '.nafcorp-ui-summary-form' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function () {
			var button = form.querySelector( 'button' );
			if ( button ) {
				button.disabled = true;
				button.lastChild.textContent = ' ' + ( cfg.text.summarizing || '…' );
			}
		} );
	} );
	document.querySelectorAll( '[data-autosubmit]' ).forEach( function ( field ) {
		field.addEventListener( 'change', function () {
			if ( field.form ) {
				field.form.submit();
			}
		} );
	} );

	/* ---------- Chat / Private notes tabs */
	var tabs = document.querySelectorAll( '.nafcorp-ui-panes [data-pane]' );
	tabs.forEach( function ( tab ) {
		tab.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			var name = tab.getAttribute( 'data-pane' );
			tabs.forEach( function ( t ) {
				var on = t === tab;
				t.classList.toggle( 'is-current', on );
				t.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			} );
			document.querySelectorAll( '[data-pane-body]' ).forEach( function ( body ) {
				body.hidden = body.getAttribute( 'data-pane-body' ) !== name;
			} );
			if ( 'chat' === name ) {
				scrollThread();
			}
		} );
	} );

	/* ---------- fill the screen down to the bottom */
	// The inbox always fits the window, so the reply box stays in view. When
	// the side menu is taller than the window, WordPress makes the page as
	// tall as the menu: then the inbox stays stuck under the admin bar while
	// the page scrolls (only the menu moves), so no empty area shows under it.
	var shell  = document.querySelector( '.nafcorp-ib' );
	var marker = null;
	if ( shell ) {
		marker = document.createElement( 'div' );
		marker.setAttribute( 'aria-hidden', 'true' );
		shell.parentNode.insertBefore( marker, shell );
	}
	var wide = window.matchMedia ? window.matchMedia( '(min-width: 1401px)' ) : null;
	function fitHeight() {
		if ( ! shell || ! marker ) {
			return;
		}
		var gap    = parseFloat( window.getComputedStyle( shell ).marginTop ) || 0;
		var natTop = marker.getBoundingClientRect().top + window.scrollY + gap;
		var bar    = document.getElementById( 'wpadminbar' );
		var barH   = bar && 'fixed' === window.getComputedStyle( bar ).position ? bar.offsetHeight : 0;
		var sticky = !! ( wide && wide.matches );
		var parent = shell.parentNode;
		var h;
		shell.classList.toggle( 'is-sticky', sticky );
		if ( sticky ) {
			var menu       = document.getElementById( 'adminmenuwrap' );
			var menuBottom = menu ? menu.getBoundingClientRect().bottom + window.scrollY : 0;
			var parentTop  = parent.getBoundingClientRect().top + window.scrollY;
			parent.style.minHeight = Math.max( 0, Math.round( menuBottom - parentTop ) ) + 'px';
			shell.style.setProperty( '--nafcorp-ib-top', barH + 'px' );
			h = window.innerHeight - Math.max( barH, natTop - window.scrollY );
		} else {
			parent.style.minHeight = '';
			h = window.innerHeight - natTop;
		}
		h = Math.max( 520, Math.round( h ) ) + 'px';
		if ( shell.style.getPropertyValue( '--nafcorp-ib-h' ) !== h ) {
			shell.style.setProperty( '--nafcorp-ib-h', h );
		}
	}
	var fitQueued = false;
	function fitSoon() {
		if ( fitQueued ) {
			return;
		}
		fitQueued = true;
		window.requestAnimationFrame( function () {
			fitQueued = false;
			fitHeight();
		} );
	}
	fitHeight();
	window.addEventListener( 'resize', fitSoon );
	window.addEventListener( 'scroll', fitSoon, { passive: true } );
	window.addEventListener( 'load', fitHeight );
	// Anything above the inbox that changes size (notices from other plugins
	// too), or the side menu folding, refits it.
	if ( shell && window.ResizeObserver ) {
		var watch = new window.ResizeObserver( fitSoon );
		watch.observe( document.querySelector( '#wpbody-content' ) || document.body );
		if ( document.getElementById( 'adminmenuwrap' ) ) {
			watch.observe( document.getElementById( 'adminmenuwrap' ) );
		}
	}

	// Our notices are toasts: they go away by themselves after 5 seconds.
	// Errors and notices with a link (such as Undo) stay until closed.
	document.querySelectorAll( '.nafcorp-ui-wrap > .notice' ).forEach( function ( notice ) {
		if ( notice.classList.contains( 'notice-error' ) || notice.querySelector( '.nafcorp-ui-notice-link' ) ) {
			return;
		}
		window.setTimeout( function () {
			notice.classList.add( 'is-leaving' );
			window.setTimeout( function () {
				notice.remove();
			}, 350 );
		}, 5000 );
	} );

	/* ---------- thread */
	var thread = document.querySelector( '[data-inbox-thread]' );
	var lastId = parseInt( cfg.lastId, 10 ) || 0;
	var since = cfg.since || '';

	function scrollThread() {
		if ( thread ) {
			thread.scrollTop = thread.scrollHeight;
		}
	}

	function addMessage( m ) {
		if ( ! thread || thread.querySelector( '[data-id="' + m.id + '"]' ) ) {
			return;
		}
		var li = document.createElement( 'li' );
		li.className = 'nafcorp-ib-msg is-' + m.sender;
		li.setAttribute( 'data-id', String( m.id ) );
		if ( 'system' === m.sender ) {
			var line = document.createElement( 'span' );
			line.textContent = m.body;
			li.appendChild( line );
		} else {
			var bubble = document.createElement( 'div' );
			bubble.className = 'nafcorp-ib-bubble';
			if ( 'agent' === m.sender ) {
				var who = document.createElement( 'span' );
				who.className = 'nafcorp-ib-who';
				who.textContent = m.who;
				if ( m.tag ) {
					var tag = document.createElement( 'em' );
					tag.className = 'nafcorp-ib-msg-tag';
					tag.textContent = m.tag;
					who.appendChild( document.createTextNode( ' ' ) );
					who.appendChild( tag );
				}
				bubble.appendChild( who );
			}
			var body = document.createElement( 'div' );
			body.className = 'nafcorp-ib-body';
			m.body.split( '\n' ).forEach( function ( part, i ) {
				if ( i > 0 ) {
					body.appendChild( document.createElement( 'br' ) );
				}
				body.appendChild( document.createTextNode( part ) );
			} );
			var time = document.createElement( 'time' );
			time.setAttribute( 'datetime', m.iso );
			time.textContent = m.time;
			bubble.appendChild( body );
			bubble.appendChild( time );
			li.appendChild( bubble );
		}
		thread.appendChild( li );
		lastId = Math.max( lastId, m.id );
	}

	function applyUnreadCounts( counts ) {
		if ( ! counts || 'object' !== typeof counts ) {
			return;
		}
		document.querySelectorAll( '.nafcorp-ib-items li[data-conversation-id]' ).forEach( function ( item ) {
			var id = item.getAttribute( 'data-conversation-id' );
			if ( ! Object.prototype.hasOwnProperty.call( counts, id ) ) {
				return;
			}
			var count = Math.max( 0, parseInt( counts[ id ], 10 ) || 0 );
			var badge = item.querySelector( '[data-unread-badge]' );
			item.classList.toggle( 'has-unread', count > 0 );
			if ( ! badge ) {
				return;
			}
			badge.hidden = count < 1;
			badge.textContent = count > 0 ? count.toLocaleString() : '';
			if ( count > 0 ) {
				var label = 1 === count ? cfg.text.unreadOne : cfg.text.unreadMany;
				badge.setAttribute( 'aria-label', label.replace( '%s', count.toLocaleString() ) );
				badge.removeAttribute( 'aria-hidden' );
			} else {
				badge.removeAttribute( 'aria-label' );
				badge.setAttribute( 'aria-hidden', 'true' );
			}
		} );
	}

	function applyPayload( data ) {
		var nearBottom = thread && thread.scrollHeight - thread.scrollTop - thread.clientHeight < 80;
		( data.messages || [] ).forEach( addMessage );
		applyUnreadCounts( data.unreadCounts );
		var pollError = document.querySelector( '[data-inbox-error]' );
		if ( pollError ) {
			pollError.hidden = true;
			pollError.textContent = '';
		}
		if ( data.messages && data.messages.length && nearBottom ) {
			scrollThread();
		}
		if ( data.state ) {
			var state = document.querySelector( '[data-inbox-state]' );
			if ( state && 'closed' === data.state.status ) {
				state.textContent = cfg.text.closed;
			}
		}
		if ( data.listChanged && ! ( data.messages && data.messages.length ) ) {
			var live = document.querySelector( '[data-inbox-live]' );
			if ( live ) {
				live.hidden = false;
			}
		}
		if ( data.since ) {
			since = data.since;
		}
		showWaiting( data );
		var typing = document.querySelector( '[data-inbox-typing]' );
		if ( typing ) {
			typing.hidden = ! data.visitorTyping;
		}
		updatedAt = Date.now();
		showUpdated();
	}

	function post( action, fields ) {
		var body = new FormData();
		body.append( 'action', action );
		Object.keys( fields ).forEach( function ( k ) {
			body.append( k, fields[ k ] );
		} );
		return fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( r ) {
			return r.json();
		} );
	}

	/* ---------- "Updated ..." label, like the app */
	var updated = document.querySelector( '[data-inbox-updated]' );
	var updatedAt = Date.now();
	function showUpdated() {
		if ( ! updated ) {
			return;
		}
		var mins = Math.floor( ( Date.now() - updatedAt ) / 60000 );
		updated.textContent = mins < 1 ? cfg.text.updatedNow : cfg.text.updatedAgo.replace( '%d', String( mins ) );
	}
	window.setInterval( showUpdated, 30000 );

	scrollThread();

	/* ---------- waiting chats: title count + desktop alerts */
	var baseTitle = document.title;
	var waitSince = cfg.waitingSince || '';
	var alertsBtn = document.querySelector( '[data-inbox-alerts]' );
	var canAlert = 'Notification' in window && false !== window.isSecureContext; // browsers allow alerts on https sites only.
	function alertsOn() {
		try {
			return canAlert && 'granted' === window.Notification.permission && '1' === window.localStorage.getItem( 'nafcorpAlerts' );
		} catch ( e ) {
			return false;
		}
	}
	function paintAlerts() {
		if ( ! alertsBtn ) {
			return;
		}
		alertsBtn.hidden = ! canAlert;
		var on = alertsOn();
		var label = on ? cfg.text.alertsOn : cfg.text.alertsOff;
		var sr = alertsBtn.querySelector( '[data-inbox-alerts-label]' );
		if ( sr ) {
			sr.textContent = label;
		}
		alertsBtn.title = canAlert && 'denied' === window.Notification.permission ? cfg.text.alertsBlocked : label + '. ' + cfg.text.alertsHelp;
		alertsBtn.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
		alertsBtn.classList.toggle( 'is-on', on );
	}
	if ( alertsBtn && canAlert ) {
		alertsBtn.addEventListener( 'click', function () {
			if ( alertsOn() ) {
				window.localStorage.setItem( 'nafcorpAlerts', '0' );
				paintAlerts();
				return;
			}
			if ( 'denied' === window.Notification.permission ) {
				window.alert( cfg.text.alertsBlocked );
				return;
			}
			Promise.resolve( window.Notification.requestPermission() ).then( function ( p ) {
				if ( 'granted' === p ) {
					window.localStorage.setItem( 'nafcorpAlerts', '1' );
				}
				paintAlerts();
			} );
		} );
	}
	paintAlerts();
	function showWaiting( data ) {
		if ( 'number' !== typeof data.waiting ) {
			return;
		}
		document.title = data.waiting > 0 ? '(' + data.waiting + ') ' + baseTitle : baseTitle;
		var latest = data.waitingLatest;
		if ( ! latest || ! latest.since || latest.since <= waitSince ) {
			return;
		}
		waitSince = latest.since;
		if ( ! alertsOn() || ( ! document.hidden && String( latest.id ) === String( cfg.conversation ) ) ) {
			return;
		}
		try {
			var n = new window.Notification( cfg.text.alertTitle, { body: cfg.text.alertBody.replace( '%s', latest.who ), tag: 'nafcorp-wait-' + latest.id } );
			n.onclick = function () {
				window.focus();
				window.location.href = cfg.chatUrl + '&conversation=' + encodeURIComponent( latest.id );
			};
		} catch ( e ) {}
	}

	/* ---------- live updates (every 30 seconds while the tab is hidden) */
	var busy = false;
	var lastPoll = 0;
	function poll() {
		if ( busy || ( document.hidden && Date.now() - lastPoll < 30000 ) ) {
			return;
		}
		busy = true;
		lastPoll = Date.now();
		var listIds = Array.prototype.map.call(
			document.querySelectorAll( '.nafcorp-ib-items li[data-conversation-id]' ),
			function ( item ) { return item.getAttribute( 'data-conversation-id' ); }
		);
		post( 'nafcorp_inbox_poll', {
			nonce: cfg.nonce,
			conversation: cfg.conversation,
			after: lastId,
			since: since,
			conversation_ids: listIds.join( ',' )
		} ).then( function ( res ) {
			if ( res && res.success ) {
				applyPayload( res.data );
			} else if ( res && res.data && res.data.error ) {
				var pollError = document.querySelector( '[data-inbox-error]' );
				if ( pollError ) {
					pollError.textContent = res.data.error;
					pollError.hidden = false;
				}
			}
		} ).catch( function () {} ).then( function () {
			busy = false;
		} );
	}
	window.setInterval( poll, parseInt( cfg.interval, 10 ) || 5000 );
	document.addEventListener( 'visibilitychange', function () {
		if ( ! document.hidden ) {
			poll();
		}
	} );

	/* ---------- reply */
	var form = document.querySelector( 'form.nafcorp-ui-reply' );
	var box = document.getElementById( 'nafcorp-reply-body' );
	var status = document.querySelector( '[data-reply-status]' );

	if ( form && box ) {
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var text = box.value.trim();
			if ( ! text ) {
				box.focus();
				return;
			}
			var fd = new FormData( form );
			var fields = {};
			fd.forEach( function ( v, k ) {
				fields[ k ] = v;
			} );
			delete fields.action;
			fields.after = lastId;
			var button = form.querySelector( 'button[type="submit"]' );
			button.disabled = true;
			status.textContent = cfg.text.sending;
			post( 'nafcorp_inbox_reply', fields ).then( function ( res ) {
				if ( res && res.success ) {
					box.value = '';
					status.textContent = cfg.text.sent;
					applyPayload( res.data );
					scrollThread();
					var hint = form.querySelector( '.nafcorp-ui-reply-hint' );
					if ( hint ) {
						hint.remove();
					}
					var state = document.querySelector( '[data-inbox-state]' );
					if ( state ) {
						state.textContent = cfg.text.team;
					}
				} else {
					status.textContent = ( res && res.data && res.data.error ) || cfg.text.failed;
				}
			} ).catch( function () {
				status.textContent = cfg.text.failed;
			} ).then( function () {
				button.disabled = false;
				box.focus();
			} );
		} );

		// Tell the visitor we are typing (at most every 3 seconds).
		var typedAt = 0;
		box.addEventListener( 'input', function () {
			if ( Date.now() - typedAt < 3000 || ! box.value.trim() || '/' === box.value.charAt( 0 ) ) {
				return;
			}
			typedAt = Date.now();
			post( 'nafcorp_inbox_typing', { nonce: cfg.nonce, conversation: cfg.conversation } ).catch( function () {} );
		} );

		box.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key && ( e.ctrlKey || e.metaKey ) ) {
				e.preventDefault();
				form.requestSubmit ? form.requestSubmit() : form.dispatchEvent( new Event( 'submit', { cancelable: true } ) );
			}
		} );
	}

	/* ---------- saved replies: button or "/" at the start of the box */
	var picker = document.querySelector( '[data-saved-replies]' );
	if ( picker && box ) {
		var toggle = picker.querySelector( '[data-saved-toggle]' );
		var menu = picker.querySelector( '.nafcorp-ui-saved-menu' );
		var options = Array.prototype.slice.call( menu.querySelectorAll( '[data-reply-body]' ) );

		var setOpen = function ( open ) {
			menu.hidden = ! open;
			toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		};
		var filter = function ( q ) {
			q = q.toLowerCase();
			options.forEach( function ( o ) {
				o.parentNode.hidden = q !== '' && o.textContent.toLowerCase().indexOf( q ) === -1;
			} );
		};

		toggle.addEventListener( 'click', function () {
			filter( '' );
			setOpen( menu.hidden );
		} );
		options.forEach( function ( o ) {
			o.addEventListener( 'click', function () {
				var text = o.getAttribute( 'data-reply-body' );
				box.value = /^\/\S*$/.test( box.value.trim() ) || '' === box.value.trim() ? text : box.value.replace( /\s*$/, ' ' ) + text;
				setOpen( false );
				box.focus();
			} );
		} );
		box.addEventListener( 'input', function () {
			var m = /^\/(\S*)$/.exec( box.value );
			if ( m && options.length ) {
				filter( m[ 1 ] );
				setOpen( true );
			} else if ( ! menu.hidden && box.value.charAt( 0 ) === '/' ) {
				setOpen( false );
			}
		} );
		document.addEventListener( 'click', function ( e ) {
			if ( ! picker.contains( e.target ) && e.target !== box ) {
				setOpen( false );
			}
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && ! menu.hidden ) {
				setOpen( false );
				box.focus();
			}
		} );
	}

	// WhatsApp template: show the picked one, fill the preview as you type.
	var waPick = document.querySelector( '[data-wa-pick]' );
	if ( waPick ) {
		var waSets = document.querySelectorAll( '[data-wa-tpl]' );
		var waFill = function ( set ) {
			var preview = set.querySelector( '[data-wa-preview]' );
			if ( ! preview ) {
				return;
			}
			var text = preview.getAttribute( 'data-wa-text' ) || '';
			set.querySelectorAll( '[data-wa-var]' ).forEach( function ( input ) {
				var n = input.getAttribute( 'data-wa-var' );
				if ( input.value.trim() ) {
					text = text.split( '{{' + n + '}}' ).join( input.value.trim() );
				}
			} );
			preview.textContent = text;
		};
		var waShow = function () {
			waSets.forEach( function ( set ) {
				var on = set.getAttribute( 'data-wa-tpl' ) === waPick.value;
				set.hidden = ! on;
				set.disabled = ! on;
			} );
		};
		waPick.addEventListener( 'change', waShow );
		waSets.forEach( function ( set ) {
			set.addEventListener( 'input', function () {
				waFill( set );
			} );
		} );
		waShow();
	}
}() );
