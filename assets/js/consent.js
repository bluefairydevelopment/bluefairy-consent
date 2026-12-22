/**
 * BlueFairy Consent: banner, stored choice, tag loading, withdrawal.
 *
 * The page HTML is identical for every visitor (page-cache safe); this script
 * decides what to show and what to load.
 *
 * Public API (window.BFConsent), used by add-ons:
 *   get()                -> stored record {v, c, id, t, s} or null
 *   granted(slug)        -> bool
 *   set(choices, source) -> save a choice ({slug: bool}) and apply it
 *   applyDefault(choices, force) -> apply choices for this page view only,
 *                          without storing them (add-ons: region rules,
 *                          cookie scanner). Ignored while a stored choice
 *                          exists unless force is true. Returns bool.
 *   acceptAll(source) / rejectAll(source)
 *   open() / close()
 * Event: document 'bfconsent:change' with detail {choices, previous, source, id, version}.
 * Event: document 'bfconsent:default' with detail {choices} after applyDefault().
 * Event: document 'bfconsent:first-visit' (cancelable) when there is no stored
 *   choice and no GPC signal, just before the banner opens. An add-on that
 *   calls preventDefault() takes over: it must call open() or applyDefault().
 */
( function () {
	'use strict';

	var cfg = window.bfconsentConfig || {};
	var cats = cfg.categories || {};
	var COOKIE = cfg.cookie || 'bfc_consent';
	var loaded = {};
	// Choices applied for this page view without being stored (applyDefault).
	var defaults = null;

	function slugs() {
		return Object.keys( cats );
	}

	function readCookie() {
		var m = document.cookie.match( new RegExp( '(?:^|; )' + COOKIE + '=([^;]*)' ) );
		if ( ! m ) {
			return null;
		}
		try {
			var rec = JSON.parse( decodeURIComponent( m[ 1 ] ) );
			return rec && rec.c && typeof rec.c === 'object' ? rec : null;
		} catch ( e ) {
			return null;
		}
	}

	function current() {
		var rec = readCookie();
		return rec && rec.v === cfg.version ? rec : null;
	}

	function randomId() {
		if ( window.crypto && window.crypto.randomUUID ) {
			return window.crypto.randomUUID();
		}
		return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace( /[xy]/g, function ( c ) {
			var r = Math.random() * 16 | 0;
			return ( c === 'x' ? r : ( r & 0x3 | 0x8 ) ).toString( 16 );
		} );
	}

	function writeCookie( rec ) {
		var secure = location.protocol === 'https:' ? '; Secure' : '';
		document.cookie = COOKIE + '=' + encodeURIComponent( JSON.stringify( rec ) ) +
			'; Max-Age=' + ( ( cfg.days || 365 ) * 86400 ) + '; Path=/; SameSite=Lax' + secure;
	}

	function normalise( choices ) {
		var out = {};
		slugs().forEach( function ( slug ) {
			out[ slug ] = !! cats[ slug ].required || choices[ slug ] === true;
		} );
		return out;
	}

	function signals( choices ) {
		var update = {};
		slugs().forEach( function ( slug ) {
			( cats[ slug ].signals || [] ).forEach( function ( s ) {
				if ( choices[ slug ] ) {
					update[ s ] = 'granted';
				} else if ( ! update[ s ] ) {
					update[ s ] = 'denied';
				}
			} );
		} );
		return update;
	}

	function domains() {
		var parts = location.hostname.split( '.' );
		var out = [ '' ];
		for ( var i = 0; i < parts.length - 1; i++ ) {
			out.push( '; domain=.' + parts.slice( i ).join( '.' ) );
		}
		return out;
	}

	function deleteCookies( slug ) {
		var patterns = ( cats[ slug ].cookies || [] ).map( function ( p ) {
			return new RegExp( p );
		} );
		if ( ! patterns.length ) {
			return;
		}
		document.cookie.split( '; ' ).forEach( function ( pair ) {
			var name = pair.split( '=' )[ 0 ];
			if ( ! patterns.some( function ( re ) {
				return re.test( name );
			} ) ) {
				return;
			}
			domains().forEach( function ( d ) {
				document.cookie = name + '=; Max-Age=0; Path=/' + d;
			} );
		} );
	}

	function addScript( src ) {
		var s = document.createElement( 'script' );
		s.async = true;
		s.src = src;
		s.setAttribute( 'data-bfc-loaded', '1' );
		document.head.appendChild( s );
	}

	function loadTags( choices ) {
		if ( cfg.ga4 && choices.analytics ) {
			window[ 'ga-disable-' + cfg.ga4 ] = false;
		}
		if ( cfg.ga4 && choices.analytics && ! loaded.ga4 ) {
			loaded.ga4 = true;
			addScript( 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent( cfg.ga4 ) );
			window.gtag( 'js', new Date() );
			window.gtag( 'config', cfg.ga4 );
		}
		var anyOptional = slugs().some( function ( slug ) {
			return ! cats[ slug ].required && choices[ slug ];
		} );
		if ( cfg.gtm && anyOptional && ! loaded.gtm ) {
			loaded.gtm = true;
			window.dataLayer.push( { 'gtm.start': Date.now(), event: 'gtm.js' } );
			addScript( 'https://www.googletagmanager.com/gtm.js?id=' + encodeURIComponent( cfg.gtm ) );
		}
		if ( cfg.ga4 && ! choices.analytics ) {
			window[ 'ga-disable-' + cfg.ga4 ] = true;
		}
	}

	/**
	 * Run scripts held as <script type="text/plain" data-bfc-category="slug">.
	 */
	function activateScripts( choices ) {
		var held = Array.prototype.filter.call(
			document.querySelectorAll( 'script[type="text/plain"][data-bfc-category]:not([data-bfc-done])' ),
			function ( old ) {
				return !! choices[ old.getAttribute( 'data-bfc-category' ) ];
			}
		);
		// One at a time, in document order: an external script that is not
		// async must finish loading before the next held script runs.
		( function next( i ) {
			if ( i >= held.length ) {
				return;
			}
			var old = held[ i ];
			old.setAttribute( 'data-bfc-done', '1' );
			var s = document.createElement( 'script' );
			Array.prototype.forEach.call( old.attributes, function ( a ) {
				if ( a.name === 'type' || a.name.indexOf( 'data-bfc-' ) === 0 ) {
					return;
				}
				s.setAttribute( a.name, a.value );
			} );
			var type = old.getAttribute( 'data-bfc-type' );
			if ( type ) {
				s.type = type;
			}
			var src = old.getAttribute( 'data-bfc-src' );
			var wait = false;
			if ( src ) {
				s.async = old.hasAttribute( 'async' );
				wait = ! s.async;
				if ( wait ) {
					s.onload = s.onerror = function () {
						next( i + 1 );
					};
				}
				s.src = src;
			} else {
				s.text = old.text;
			}
			old.parentNode.insertBefore( s, old.nextSibling );
			if ( ! wait ) {
				next( i + 1 );
			}
		}( 0 ) );
	}

	function apply( choices ) {
		window.gtag( 'consent', 'update', signals( choices ) );
		loadTags( choices );
		activateScripts( choices );
	}

	function gpcOn() {
		return !! cfg.gpc && navigator.globalPrivacyControl === true;
	}

	function grantsOptional( c ) {
		return slugs().some( function ( slug ) {
			return ! cats[ slug ].required && c[ slug ] === true;
		} );
	}

	function banner() {
		return document.getElementById( 'bfc-banner' );
	}

	function showReopen( show ) {
		Array.prototype.forEach.call( document.querySelectorAll( '.bfc-reopen' ), function ( b ) {
			b.hidden = ! show;
		} );
		// While it shows, keep page controls clear of it (WPMAP-588).
		if ( show && reopenButton() ) {
			watchPage();
		}
		updateReserve();
	}

	// ---- Keep the page usable around the open banner (WPMAP-543) ------------
	// The banner is fixed to the bottom of the window. While it is open:
	// - the root's scroll-padding-bottom covers it, so the browser scrolls a
	//   link the visitor tabs to (or jumps to) clear of it;
	// - when the page cannot otherwise scroll its last content above the
	//   banner, a spacer at the end of the page adds just the room missing;
	// - if the browser did not honour scroll-padding when moving focus, the
	//   focused element is scrolled clear here (WCAG 2.4.11).
	// Everything is removed when the banner closes.
	var GAP = 8;
	var guard = { on: false, inline: '', base: 0, spacer: null, ro: null, px: -1, room: -1 };

	// ---- Keep page controls clear of the reopen button (WPMAP-588) ----------
	// The reopen button is fixed in a bottom corner, above the page. While it
	// shows (and the banner is closed):
	// - a page control that takes keyboard focus under it is scrolled clear by
	//   reveal(), the banner's own mechanism (WCAG 2.4.11);
	// - when a control near the end of the page sits in the button's column
	//   and the page cannot scroll it above the button, an empty block at the
	//   end of the page adds just the room missing (at most the button's
	//   footprint and GAP), so a mouse can reach it too.
	// No scroll-padding here: it spans the whole width of the window and would
	// move controls nowhere near the corner. Nothing is added while the button
	// is hidden or the banner is open.
	var reserve = { el: null, room: -1 };
	// What a visitor can press or tab to.
	var CONTROLS = 'a[href],button,input:not([type="hidden"]),select,textarea,summary,[tabindex]:not([tabindex="-1"])';

	/** The reopen button while it shows, else null. */
	function reopenButton() {
		var list = document.querySelectorAll( '.bfc-reopen' );
		for ( var i = 0; i < list.length; i++ ) {
			if ( ! list[ i ].hidden && list[ i ].getClientRects().length ) {
				return list[ i ];
			}
		}
		return null;
	}

	/** What is fixed over the bottom of the window: the open banner, else the reopen button, else null. */
	function obstacle() {
		var b = banner();
		return b && ! b.hidden ? b : reopenButton();
	}

	/** Whether the element, or a box around it, is fixed or sticky (scrolling cannot move it). */
	function pinned( el ) {
		for ( var p = el; p && p !== document.body && p !== document.documentElement; p = p.parentElement ) {
			var pos = window.getComputedStyle( p ).position;
			if ( pos === 'fixed' || pos === 'sticky' ) {
				return true;
			}
		}
		return false;
	}

	/** Add (or remove) the room the page lacks to scroll its last control in the button's column above it. */
	function updateReserve() {
		var b = banner();
		var btn = b && ! b.hidden ? null : reopenButton();
		var room = 0;
		// The room belongs after everything: content added to the end of the
		// page after it was placed would otherwise sit below it.
		if ( reserve.el && ! reserve.el.hidden && reserve.el.nextElementSibling ) {
			document.body.appendChild( reserve.el );
		}
		if ( btn ) {
			var r = btn.getBoundingClientRect();
			var view = document.documentElement.clientHeight || window.innerHeight;
			var px = Math.max( 0, Math.ceil( view - r.top ) );
			room = px ? shortfall( px, r ) : 0;
		}
		// Only on a real change: the block itself resizes the page.
		if ( Math.abs( room - reserve.room ) <= 1 && ( room > 0 ) === ( reserve.room > 0 ) ) {
			return;
		}
		reserve.room = room;
		if ( ! reserve.el ) {
			if ( ! room ) {
				return;
			}
			reserve.el = document.createElement( 'div' );
			reserve.el.className = 'bfc-reopen-room';
			reserve.el.setAttribute( 'aria-hidden', 'true' );
			document.body.appendChild( reserve.el );
		}
		reserve.el.style.height = room + 'px';
		reserve.el.hidden = ! room;
	}

	function covered() {
		var b = banner();
		if ( ! b || b.hidden ) {
			return 0;
		}
		var view = document.documentElement.clientHeight || window.innerHeight;
		return Math.max( 0, Math.ceil( view - b.getBoundingClientRect().top ) );
	}

	/** A root scroll-padding value in px (a percentage is of the window's height). */
	function rootPadding( side ) {
		var v = window.getComputedStyle( document.documentElement )[ side ] || '';
		var n = parseFloat( v ) || 0;
		return /%$/.test( v ) ? n * document.documentElement.clientHeight / 100 : n;
	}

	/**
	 * How much room the page lacks to scroll its last content above the
	 * bottom px of the window: the open banner, or (given span, the reopen
	 * button's box) the last control in the button's column.
	 */
	function shortfall( px, span ) {
		var root = document.documentElement;
		var view = root.clientHeight;
		var y = window.pageYOffset || 0;
		var end = 0;
		if ( span ) {
			// The reopen button covers only its own column: only a control in
			// that column needs room, and only one the page can scroll.
			var inColumn = [];
			Array.prototype.forEach.call( document.querySelectorAll( CONTROLS ), function ( c ) {
				var r = c.getBoundingClientRect();
				if ( r.width && r.height && r.right > span.left && r.left < span.right && ! c.closest( '#bfc-banner, .bfc-reopen' ) ) {
					inColumn.push( { el: c, bottom: r.bottom + y } );
				}
			} );
			// Lowest first; the first one the page can scroll sets the end.
			inColumn.sort( function ( a, b ) {
				return b.bottom - a.bottom;
			} );
			for ( var i = 0; i < inColumn.length; i++ ) {
				if ( ! pinned( inColumn[ i ].el ) ) {
					end = inColumn[ i ].bottom;
					break;
				}
			}
		} else {
			Array.prototype.forEach.call( document.body.children, function ( c ) {
				if ( c === guard.spacer || c === reserve.el || c.id === 'bfc-banner' || ( c.classList && c.classList.contains( 'bfc-reopen' ) ) || /^(SCRIPT|STYLE|LINK|TEMPLATE|NOSCRIPT)$/.test( c.tagName ) ) {
					return;
				}
				// A fixed widget (a chat button, the admin bar) is not content the
				// page can scroll; it must not ask for room.
				if ( 'fixed' === window.getComputedStyle( c ).position ) {
					return;
				}
				var r = c.getBoundingClientRect();
				if ( r.height ) {
					end = Math.max( end, r.bottom + y );
				}
			} );
		}
		var spacer = ( guard.spacer && ! guard.spacer.hidden ? guard.spacer.offsetHeight : 0 ) +
			( reserve.el && ! reserve.el.hidden ? reserve.el.offsetHeight : 0 );
		var maxScroll = Math.max( 0, root.scrollHeight - spacer - view );
		return Math.max( 0, Math.ceil( end - ( view - px - GAP ) - maxScroll ) );
	}

	function updateGuard() {
		var px = covered();
		if ( ! px ) {
			releaseGuard();
			return;
		}
		var root = document.documentElement;
		if ( ! guard.on ) {
			guard.on = true;
			guard.inline = root.style.scrollPaddingBottom;
			guard.base = rootPadding( 'scrollPaddingBottom' );
		}
		var room = shortfall( px );
		// Only on a real change: the spacer can add a scrollbar that rewraps
		// the banner, and that must not feed back into another resize.
		if ( Math.abs( px - guard.px ) <= 1 && Math.abs( room - guard.room ) <= 1 ) {
			return;
		}
		guard.px = px;
		guard.room = room;
		// A theme's sticky header (declared as scroll-padding-top) is room the
		// banner must leave too: the portrait cap subtracts it.
		// At most 120px: a larger value is an anchor offset, not a header, and
		// must not squeeze the banner below its buttons.
		var inset = Math.min( rootPadding( 'scrollPaddingTop' ), 120 );
		var b = banner();
		if ( b ) {
			if ( inset > 0 ) {
				b.style.setProperty( '--bfc-top-inset', Math.ceil( inset ) + 'px' );
			} else {
				b.style.removeProperty( '--bfc-top-inset' );
			}
		}
		root.style.scrollPaddingBottom = Math.max( guard.base, px + GAP ) + 'px';
		if ( ! guard.spacer ) {
			guard.spacer = document.createElement( 'div' );
			guard.spacer.className = 'bfc-spacer';
			guard.spacer.setAttribute( 'aria-hidden', 'true' );
			guard.spacer.hidden = true;
			document.body.appendChild( guard.spacer );
		}
		guard.spacer.style.height = room + 'px';
		guard.spacer.hidden = ! room;
	}

	/** Mark the banner while it has more to scroll to below (the bottom-edge line). */
	function markMore() {
		var b = banner();
		if ( b ) {
			b.classList.toggle( 'bfc--more', ! b.hidden && b.scrollTop + b.clientHeight < b.scrollHeight - 1 );
		}
	}

	function releaseGuard() {
		if ( guard.on ) {
			document.documentElement.style.scrollPaddingBottom = guard.inline;
			guard.on = false;
		}
		guard.px = -1;
		guard.room = -1;
		if ( guard.spacer ) {
			guard.spacer.style.height = '0';
			guard.spacer.hidden = true;
		}
	}

	/** Follow size changes of the banner and the page while the banner or the reopen button shows. */
	function watchPage() {
		var b = banner();
		if ( guard.ro || ! window.ResizeObserver ) {
			return;
		}
		guard.ro = new window.ResizeObserver( function () {
			if ( b && ! b.hidden ) {
				updateGuard();
				markMore();
			} else {
				updateReserve();
			}
		} );
		// The page's own content can grow or shrink while the banner is open
		// or the reopen button shows.
		guard.ro.observe( document.body );
		if ( ! b ) {
			return;
		}
		guard.ro.observe( b );
		b.addEventListener( 'scroll', markMore, { passive: true } );
		// Opening the Cookie list or a category description changes what is
		// below without resizing the capped banner.
		var later = function () {
			window.requestAnimationFrame( markMore );
		};
		b.addEventListener( 'toggle', later, true );
		b.addEventListener( 'click', later );
	}

	/** The element's nearest ancestor that scrolls vertically, or null for the window. */
	function scroller( el ) {
		for ( var p = el.parentElement; p && p !== document.body && p !== document.documentElement; p = p.parentElement ) {
			var o = window.getComputedStyle( p ).overflowY;
			if ( ( o === 'auto' || o === 'scroll' ) && p.scrollHeight > p.clientHeight ) {
				return p;
			}
		}
		return null;
	}

	/**
	 * Scroll a focused page element out from under the open banner, or from
	 * under the reopen button while the banner is closed (WPMAP-588).
	 *
	 * @param {Element} el Focused element outside the banner and the button.
	 */
	function reveal( el ) {
		var b = obstacle();
		if ( ! b || b.contains( el ) || document.activeElement !== el ) {
			return;
		}
		var r = el.getBoundingClientRect();
		var br = b.getBoundingClientRect();
		if ( r.right <= br.left || r.left >= br.right || r.bottom <= br.top || r.top >= br.bottom ) {
			return;
		}
		// Clear the banner, but never push the element's top under a sticky
		// header (the theme's scroll-padding-top) or off the window.
		var top = Math.max( GAP, rootPadding( 'scrollPaddingTop' ) );
		var by = Math.min( r.bottom - br.top + GAP, Math.max( 0, r.top - top ) );
		if ( by <= 0 ) {
			return;
		}
		// The window first: a scrolling box around the element moves with it.
		window.scrollBy( { top: by, left: 0, behavior: 'instant' } );
		r = el.getBoundingClientRect();
		br = b.getBoundingClientRect();
		if ( r.right <= br.left || r.left >= br.right || r.bottom <= br.top || r.top >= br.bottom ) {
			return;
		}
		// Still under it (the page could not scroll far enough): scroll the box
		// for what is left, never moving the element above the box's own top.
		var box = scroller( el );
		if ( box ) {
			var bb = box.getBoundingClientRect();
			var room = r.top - Math.max( bb.top + box.clientTop, top );
			var can = Math.max( 0, box.scrollHeight - box.clientHeight - box.scrollTop );
			var more = Math.min( r.bottom - br.top + GAP, room, can );
			if ( more > 0 ) {
				box.scrollBy( { top: more, left: 0, behavior: 'instant' } );
			}
		}
	}

	var api = {
		get: current,
		granted: function ( slug ) {
			var rec = current();
			var c = rec ? rec.c : defaults;
			return !! ( cats[ slug ] && ( cats[ slug ].required || ( c && c[ slug ] === true ) ) );
		},
		set: function ( choices, source ) {
			var prev = current();
			var next = normalise( choices || {} );
			var rec = {
				v: cfg.version,
				c: next,
				id: prev && prev.id ? prev.id : ( readCookie() || {} ).id || randomId(),
				t: Math.floor( Date.now() / 1000 ),
				s: source || 'banner',
				g: gpcOn()
			};
			writeCookie( rec );
			defaults = null;
			var kept = readCookie();
			slugs().forEach( function ( slug ) {
				if ( ! next[ slug ] && ( ! prev || prev.c[ slug ] !== false ) ) {
					deleteCookies( slug );
				}
			} );
			apply( next );
			api.close();
			document.dispatchEvent( new CustomEvent( 'bfconsent:change', {
				detail: { choices: next, previous: prev ? prev.c : null, source: rec.s, id: rec.id, version: rec.v, stored: !! ( kept && kept.id === rec.id && kept.t === rec.t ) }
			} ) );
			return rec;
		},
		acceptAll: function ( source ) {
			var all = {};
			slugs().forEach( function ( slug ) {
				all[ slug ] = true;
			} );
			return api.set( all, source || 'accept' );
		},
		rejectAll: function ( source ) {
			return api.set( {}, source || 'reject' );
		},
		applyDefault: function ( choices, force ) {
			// Without force, a stored choice or a GPC signal wins.
			if ( ! force && ( current() || gpcOn() ) ) {
				return false;
			}
			defaults = normalise( choices || {} );
			apply( defaults );
			document.dispatchEvent( new CustomEvent( 'bfconsent:default', { detail: { choices: defaults } } ) );
			return true;
		},
		open: function () {
			var b = banner();
			if ( ! b ) {
				return;
			}
			b.hidden = false;
			showReopen( false );
			watchPage();
			updateGuard();
			markMore();
			document.dispatchEvent( new CustomEvent( 'bfconsent:open' ) );
			var title = document.getElementById( 'bfc-title' );
			if ( title ) {
				title.focus();
			}
		},
		close: function () {
			var b = banner();
			if ( b ) {
				b.hidden = true;
			}
			releaseGuard();
			showReopen( true );
		}
	};
	window.BFConsent = api;

	function init() {
		document.addEventListener( 'click', function ( e ) {
			var t = e.target.closest ? e.target.closest( '[data-bfc-action],[data-bfc-open],a[href="#bfc-settings"]' ) : null;
			if ( ! t ) {
				return;
			}
			var action = t.getAttribute( 'data-bfc-action' );
			if ( action === 'accept' ) {
				api.acceptAll();
			} else if ( action === 'reject' ) {
				api.rejectAll();
			} else if ( ! action ) {
				e.preventDefault();
				api.open();
			}
		} );
		document.addEventListener( 'focusin', function ( e ) {
			// The open banner, or the reopen button while the banner is closed.
			var b = obstacle();
			var el = e.target;
			if ( ! b || ! el || ! el.getBoundingClientRect || b.contains( el ) ) {
				return;
			}
			// After the browser's own scroll into view. A smooth scroll is
			// waited out: at its scrollend where the browser has one, else 600 ms.
			if ( window.getComputedStyle( document.documentElement ).scrollBehavior === 'smooth' ) {
				var done = false;
				var once = function () {
					if ( ! done ) {
						done = true;
						window.removeEventListener( 'scrollend', once );
						reveal( el );
					}
				};
				if ( 'onscrollend' in window ) {
					window.addEventListener( 'scrollend', once );
				}
				window.setTimeout( once, 600 );
			} else {
				window.requestAnimationFrame( function () {
					reveal( el );
				} );
			}
		} );
		window.addEventListener( 'resize', function () {
			if ( guard.on ) {
				updateGuard();
			}
			updateReserve();
		} );
		document.addEventListener( 'keydown', function ( e ) {
			var b = banner();
			if ( e.key === 'Escape' && b && ! b.hidden && current() ) {
				api.close();
			}
		} );

		var rec = current();
		if ( rec && gpcOn() && ! rec.g && grantsOptional( rec.c ) ) {
			// GPC switched on after an earlier opt-in: GPC wins. An opt-in made
			// while GPC was already on (rec.g) is the visitor's explicit choice.
			api.rejectAll( 'gpc' );
		} else if ( rec ) {
			apply( normalise( rec.c ) );
			showReopen( true );
		} else if ( gpcOn() ) {
			api.rejectAll( 'gpc' );
		} else if ( ! document.dispatchEvent( new CustomEvent( 'bfconsent:first-visit', { cancelable: true } ) ) ) {
			// An add-on took over. If it has neither opened the banner nor
			// applied a default after 5 seconds, open it so the visitor can choose.
			window.setTimeout( function () {
				var b = banner();
				if ( ! current() && ! defaults && b && b.hidden ) {
					api.open();
				}
			}, 5000 );
		} else {
			api.open();
			// Opening on load must not steal focus from the page.
			if ( document.activeElement && document.activeElement.id === 'bfc-title' ) {
				document.activeElement.blur();
			}
		}
		if ( location.hash === '#bfc-settings' ) {
			api.open();
		}
		window.addEventListener( 'hashchange', function () {
			if ( location.hash === '#bfc-settings' ) {
				api.open();
			}
		} );
	}

	// Start at DOMContentLoaded, which fires after every deferred script, so
	// add-ons loaded after this file are listening before the first event.
	// 'load' is the fallback for a copy of this file injected later.
	var started = false;
	function start() {
		if ( ! started ) {
			started = true;
			init();
		}
	}
	if ( document.readyState === 'complete' ) {
		start();
	} else {
		document.addEventListener( 'DOMContentLoaded', start );
		window.addEventListener( 'load', start );
	}
}() );
