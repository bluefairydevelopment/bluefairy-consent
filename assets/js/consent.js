/**
 * BlueFairy Consent: banner, stored choice, tag loading, withdrawal.
 *
 * The page HTML is identical for every visitor (page-cache safe); this script
 * decides what to show and what to load.
 *
 * Public API (window.BFConsent), used by add-ons:
 *   get()                -> the visitor's choice {v, c, id, t, s, g} or null: the
 *                          stored record or, when the browser keeps no cookie,
 *                          the choice made on this page
 *   granted(slug)        -> bool: what counts now on this page view
 *   set(choices, source) -> save a choice ({slug: bool}) and apply it
 *   applyDefault(choices, force) -> apply choices for this page view only,
 *                          without storing them (add-ons: region rules,
 *                          cookie scanner). Ignored after the visitor has
 *                          chosen unless force is true: then granted() answers
 *                          these choices until the next set(). Returns true when
 *                          they are applied. false, without force: a choice is
 *                          stored, the GPC signal is on, or the visitor refused
 *                          something in a choice made before the policy version
 *                          was raised, which they are still to answer.
 *   acceptAll(source) / rejectAll(source)
 *   open()               -> open the banner. Focus goes to its title only when a
 *                          person's click or key press is being handled; else
 *                          the control in use keeps focus
 *   close()              -> close it; focus that was in it goes back to the
 *                          control that opened it, else to the floating button,
 *                          else to the page's main content
 *   lastChange           -> the detail of the last 'bfconsent:change' on this page view, undefined
 *                          before the first: for an add-on that a speed plugin runs after the
 *                          visitor has chosen. Look once, when you add your listener
 * Event: document 'bfconsent:open' each time the banner opens.
 * Event: document 'bfconsent:change' with detail {choices, previous, source, id, version,
 *   stored}; version is the policy version of the page the choice was made on;
 *   stored is false when the browser did not keep the cookie.
 * Event: document 'bfconsent:default' with detail {choices} after applyDefault().
 * Event: document 'bfconsent:follow' with detail {choices} when the page is shown again and has
 *   taken over a choice made on another page or in another tab. It is not a new choice: for a
 *   record of choices listen to 'bfconsent:change' only.
 * Event: document 'bfconsent:first-visit' (cancelable) when there is no stored
 *   choice and no GPC signal, just before the banner opens. An add-on that
 *   calls preventDefault() takes over: it must call open() or applyDefault().
 *   With bfconsentConfig.region (region rules) and nobody taking over, the banner
 *   waits up to 5 seconds and the event comes again each time something has loaded.
 */
( function begin() {
	'use strict';

	// A speed plugin can run the settings (bfconsent-mode) after this script. Without them no category is known: wait
	// until a script, or else the page, has loaded and they are there.
	if ( ! window.bfconsentConfig ) {
		var look = function () {
			if ( ! window.bfconsentConfig ) {
				return;
			}
			document.removeEventListener( 'load', look, true );
			window.removeEventListener( 'load', look );
			// An add-on can wait for the same load: it listens first, then this script starts.
			window.setTimeout( function () {
				begin();
				// One that waits for window.BFConsent looks again when something has loaded.
				document.documentElement.dispatchEvent( new Event( 'load' ) );
			} );
		};
		document.addEventListener( 'load', look, true );
		window.addEventListener( 'load', look );
		return;
	}

	var cfg = window.bfconsentConfig;
	var cats = cfg.categories || {};
	var COOKIE = cfg.cookie || 'bfc_consent';
	// The Google scripts asked for on this page (loadTag).
	var tags = {};
	// How long, in ms, the held scripts wait for one that neither loads nor fails.
	var HELD_WAIT = 10000;
	// The held script that is loading, which the ones after it wait for.
	var heldLoading = null;
	// Choices applied for this page view without being stored (applyDefault).
	var defaults = null;
	// Whether that default also stands before a stored choice (force).
	var forced = false;
	// The visitor's choice on this page when the browser did not keep the cookie, else null.
	var unsaved = null;
	// The choices this page went by last, as text (apply). '' before the start.
	var applied = '';
	// Whether the open banner is one that waits for a first answer.
	var unanswered = false;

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

	/**
	 * The visitor's choice: the stored one or, when the browser keeps no
	 * cookie, the one made on this page. One made under a newer policy version
	 * than this page's counts: a page cache can still hold pages from before
	 * the version was raised. One made under an older version does not.
	 */
	function current() {
		var rec = unsaved || readCookie();
		return rec && rec.v >= cfg.version ? rec : null;
	}

	/**
	 * Whether the GPC signal wins over this stored choice: an opt-in made before
	 * the visitor switched GPC on. One made while GPC was already on (rec.g) is
	 * the visitor's explicit choice.
	 */
	function overruled( rec ) {
		return gpcOn() && ! rec.g && grantsOptional( rec.c );
	}

	/**
	 * The choices that count now: a forced default, else the visitor's choice,
	 * else this page view's default, else null. An overruled choice does not
	 * count, also not for an add-on that asks before start-up has stored the
	 * reject. Nor does a default without force while the GPC signal is on.
	 */
	function choicesNow() {
		var rec = forced ? null : current();
		if ( rec && overruled( rec ) ) {
			return null;
		}
		return rec ? rec.c : ! forced && gpcOn() ? null : defaults;
	}

	/** Whether choices c (or null) allow a category. One the site does not offer is never allowed. */
	function allowed( slug, c ) {
		return !! ( cats[ slug ] && ( cats[ slug ].required || ( c && c[ slug ] === true ) ) );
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

	/** Request a Google script; done runs once it has loaded and run. */
	function addScript( src, done ) {
		var s = document.createElement( 'script' );
		s.async = true;
		s.onload = done;
		s.src = src;
		s.setAttribute( 'data-bfc-loaded', '1' );
		document.head.appendChild( s );
	}

	/**
	 * Request a Google script once a page and queue its start commands in
	 * dataLayer. The script reads that queue, in order, only when it arrives.
	 * When the visitor changes the choice before then, the start commands are
	 * taken out of the queue and, if the tag is still allowed, put back after
	 * the newer consent update: otherwise the script would start under the
	 * earlier choice. A script that has already run hears of a change through
	 * the consent update.
	 *
	 * @param {string}   name  Key in tags.
	 * @param {boolean}  on    Whether the choice allows this tag.
	 * @param {string}   src   Script address.
	 * @param {Function} start Queues the start commands.
	 */
	function loadTag( name, on, src, start ) {
		var tag = tags[ name ];
		if ( tag && tag.ready && tag.queued ) {
			return;
		}
		if ( tag && tag.queued ) {
			tag.queued.forEach( function ( entry ) {
				var i = window.dataLayer.indexOf( entry );
				if ( i !== -1 ) {
					window.dataLayer.splice( i, 1 );
				}
			} );
			tag.queued = null;
		}
		if ( ! on ) {
			return;
		}
		if ( ! tag ) {
			tag = tags[ name ] = { ready: false, queued: null };
			addScript( src, function () {
				tag.ready = true;
			} );
		}
		var from = window.dataLayer.length;
		start();
		tag.queued = window.dataLayer.slice( from );
	}

	function loadTags( choices ) {
		var anyOptional = slugs().some( function ( slug ) {
			return ! cats[ slug ].required && choices[ slug ];
		} );
		if ( cfg.ga4 ) {
			window[ 'ga-disable-' + cfg.ga4 ] = ! choices.analytics;
			loadTag( 'ga4', !! choices.analytics, 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent( cfg.ga4 ), function () {
				window.gtag( 'js', new Date() );
				window.gtag( 'config', cfg.ga4 );
			} );
		}
		if ( cfg.gtm ) {
			loadTag( 'gtm', anyOptional, 'https://www.googletagmanager.com/gtm.js?id=' + encodeURIComponent( cfg.gtm ), function () {
				window.dataLayer.push( { 'gtm.start': Date.now(), event: 'gtm.js' } );
			} );
		}
	}

	/**
	 * The scripts held as <script type="text/plain" data-bfc-category="slug">,
	 * in document order, that have not run and whose category is allowed now.
	 */
	function allowedHeld() {
		var list = document.querySelectorAll( 'script[type="text/plain"][data-bfc-category]:not([data-bfc-done])' );
		var c = choicesNow();
		return Array.prototype.filter.call( list, function ( old ) {
			return allowed( old.getAttribute( 'data-bfc-category' ), c );
		} );
	}

	/** Whether a held script is a module. */
	function isModule( old ) {
		return /^module$/i.test( old.getAttribute( 'data-bfc-type' ) || '' );
	}

	/**
	 * Run one held script. An external script that is not async must finish
	 * loading before the next held script runs: heldLoading says that one is
	 * on its way. A browser that knows modules skips a nomodule script and
	 * reports nothing about it, so nothing waits for that one.
	 */
	function runScript( old ) {
		old.setAttribute( 'data-bfc-done', '1' );
		var s = document.createElement( 'script' );
		Array.prototype.forEach.call( old.attributes, function ( a ) {
			if ( a.name === 'type' || a.name.indexOf( 'data-bfc-' ) === 0 ) {
				return;
			}
			s.setAttribute( a.name, a.value );
		} );
		// Browsers empty the nonce attribute once the script is in the page; the property keeps it.
		if ( old.nonce ) {
			s.nonce = old.nonce;
		}
		var type = old.getAttribute( 'data-bfc-type' );
		if ( type ) {
			s.type = type;
		}
		var src = old.getAttribute( 'data-bfc-src' );
		if ( src ) {
			s.async = old.hasAttribute( 'async' );
			var skipped = 'noModule' in s && old.hasAttribute( 'nomodule' ) && ! isModule( old );
			if ( ! s.async && ! skipped ) {
				heldLoading = s;
				var goOn = function () {
					// Once only: a script given up on can still arrive.
					if ( heldLoading === s ) {
						heldLoading = null;
						activateScripts();
					}
				};
				// Listeners: the script's own onload and onerror, copied above, run first.
				s.addEventListener( 'load', goOn );
				s.addEventListener( 'error', goOn );
				window.setTimeout( goOn, HELD_WAIT );
			}
			s.src = src;
		} else {
			// Not old.text: a script in a drawing (SVG) has none.
			s.text = old.textContent;
		}
		old.parentNode.insertBefore( s, old.nextSibling );
	}

	/**
	 * Have the browser fetch the external scripts that wait behind the one that
	 * is loading, so they do not download one after another. Only those allowed
	 * now. Fetching runs nothing: the queue decides that, in its own order.
	 * They wait anyway, so the page's own content is fetched before them, unless
	 * the script asks for another priority.
	 */
	function preloadHeld() {
		allowedHeld().forEach( function ( old ) {
			var src = old.getAttribute( 'data-bfc-src' );
			// A module is fetched in another way, and nomodule scripts do not run.
			if ( ! src || old.hasAttribute( 'data-bfc-preloaded' ) || old.hasAttribute( 'nomodule' ) || isModule( old ) ) {
				return;
			}
			old.setAttribute( 'data-bfc-preloaded', '1' );
			var link = document.createElement( 'link' );
			link.rel = 'preload';
			link.as = 'script';
			// The browser uses the fetched file only when these are the same.
			[ 'crossorigin', 'integrity', 'referrerpolicy' ].forEach( function ( name ) {
				if ( old.hasAttribute( name ) ) {
					link.setAttribute( name, old.getAttribute( name ) );
				}
			} );
			if ( old.nonce ) {
				link.nonce = old.nonce;
			}
			link.setAttribute( 'fetchpriority', old.getAttribute( 'fetchpriority' ) || 'low' );
			link.href = src;
			document.head.appendChild( link );
		} );
	}

	/**
	 * Run the held scripts, one at a time in document order. The page has one
	 * queue: a choice made while a script loads only changes which scripts are
	 * allowed when the queue goes on, so each script runs at most once, and none
	 * that waits behind it runs after its category has been refused.
	 */
	function activateScripts() {
		var old;
		while ( ! heldLoading && ( old = allowedHeld()[ 0 ] ) ) {
			runScript( old );
		}
		if ( heldLoading ) {
			preloadHeld();
		}
	}

	/** Go by these choices, normalised, on this page. */
	function apply( choices ) {
		applied = JSON.stringify( choices );
		window.gtag( 'consent', 'update', signals( choices ) );
		loadTags( choices );
		activateScripts();
	}

	/** Delete the cookies of every category that these choices refuse. After apply(): what writes them has been told no by then. */
	function deleteRefused( choices ) {
		slugs().forEach( function ( slug ) {
			if ( ! choices[ slug ] ) {
				deleteCookies( slug );
			}
		} );
	}

	/**
	 * Whether the stored choice refuses something, also one made before the policy version was raised: that one does not
	 * count as the answer to this page, but it says that nothing may be on until there is one.
	 */
	function refusedInStored() {
		var rec = readCookie();
		return !! rec && Object.keys( rec.c ).some( function ( slug ) {
			return rec.c[ slug ] !== true;
		} );
	}

	/**
	 * The page is shown again: the visitor comes back to this tab or window, or the
	 * browser shows the page as it had kept it (Back). They may have chosen in another
	 * tab or on another page since, so go by the choice that counts now. Nothing is
	 * stored, recorded or said: it is no new choice. A default applied with force, a
	 * choice that the browser did not keep and a Global Privacy Control signal stand
	 * above the stored choice here as everywhere (choicesNow). A default without force
	 * ends here with a Global Privacy Control signal, and with a refusal in the stored
	 * choice (refusedInStored).
	 */
	function follow( e ) {
		if ( forced || ( e.type === 'pageshow' ? ! e.persisted : document.visibilityState !== 'visible' ) ) {
			return;
		}
		if ( gpcOn() || refusedInStored() ) {
			defaults = null;
		}
		var now = normalise( choicesNow() || {} );
		if ( JSON.stringify( now ) !== applied ) {
			apply( now );
			deleteRefused( now );
			document.dispatchEvent( new CustomEvent( 'bfconsent:follow', { detail: { choices: now } } ) );
		}
		var b = banner();
		if ( current() && b ) {
			if ( b.hidden ) {
				// The page was still waiting for an add-on (firstVisit).
				showReopen( true );
			} else if ( unanswered ) {
				api.close();
			} else {
				showNow( b );
			}
		}
	}

	function gpcOn() {
		return !! cfg.gpc && navigator.globalPrivacyControl === true;
	}

	function grantsOptional( c ) {
		return slugs().some( function ( slug ) {
			return ! cats[ slug ].required && c[ slug ] === true;
		} );
	}

	/**
	 * The plugin's own banner, else null. Anyone who may write a post can put a
	 * copy of the banner's id in it. The plugin prints its banner in the footer,
	 * after the content, so the last one is its own.
	 */
	function banner() {
		var list = document.querySelectorAll( '#bfc-banner' );
		return list.length ? list[ list.length - 1 ] : null;
	}

	/** The banner's title, else null. */
	function bannerTitle() {
		var b = banner();
		return b && b.querySelector( '#bfc-title' );
	}

	/**
	 * Whether el is in the plugin's own banner. Only there does a
	 * data-bfc-action count as the visitor's choice: anyone who may write a post
	 * can put that attribute on a link.
	 */
	function inBanner( el ) {
		var b = banner();
		return !! b && b.contains( el );
	}

	function showReopen( show ) {
		Array.prototype.forEach.call( document.querySelectorAll( '.bfc-reopen' ), function ( b ) {
			b.hidden = ! show;
		} );
		// While it shows, keep page controls clear of it (WPMAP-588).
		if ( show && reopenButton() ) {
			startReserve();
		} else {
			stopReserve();
		}
	}

	// ---- Keep the page usable around the open banner (WPMAP-543) ------------
	// The banner is fixed to the bottom of the window. While it is open:
	// - the root's scroll-padding-bottom covers it, so the browser scrolls a
	//   link the visitor tabs to (or jumps to) clear of it;
	// - when the page cannot otherwise scroll its last content above the
	//   banner, a spacer at the end of the page adds just the room missing;
	// - if the browser did not honour scroll-padding when moving focus, the
	//   focused element is scrolled clear here (WCAG 2.4.11);
	// - a bar or control pinned to the bottom of the window under it cannot be
	//   scrolled clear, so the banner is lifted GAP above it (WPMAP-688).
	//   Never for a box that reaches higher than a third of the window (half in
	//   a very low one), which would leave the banner too little room.
	// Everything is removed when the banner closes.
	var GAP = 8;
	// A browser without `translate` does not move the banner: a lift counted there would start the next look from a wrong place.
	var canLift = !! ( window.CSS && window.CSS.supports && window.CSS.supports( 'translate', '0 1px' ) );
	var guard = { on: false, inline: '', base: 0, spacer: null, ro: null, px: -1, room: -1, lift: 0, bars: [], queued: false };
	// While the page scrolls, what is pinned to the window is looked for once in
	// so many ms, not in every frame, and once more after the last scroll event.
	// A bar that slides in or out is still moving then: looked for again when its
	// movement ends (barMoved) and SETTLE ms after the last scroll event.
	var LOOK = 120;
	var SETTLE = 400;
	var scrollTimer = 0;
	var settleTimer = 0;

	// ---- Keep page controls clear of the reopen button (WPMAP-588) ----------
	// The reopen button is fixed in a bottom corner, above the page. While it
	// shows (and the banner is closed):
	// - a page control a keyboard user tabs to under it is scrolled clear by
	//   reveal(), the banner's own mechanism (WCAG 2.4.11). A control the
	//   visitor clicks or taps stays where it is, under the pointer;
	// - a bar or control pinned to the window in its corner (position fixed,
	//   or sticky to the bottom) cannot be scrolled clear, so the button is
	//   lifted to sit GAP above it, and comes back down when it goes. Never
	//   for a box taller than half the window (a drawer, an overlay): the
	//   button stays where it is;
	// - when a control near the end of the page sits in the button's column
	//   and the page cannot scroll it above the button, an empty block at the
	//   end of the page adds the room missing, at most the button's footprint
	//   (where it actually sits, so a lifted button counts its lift) and GAP,
	//   so a mouse can reach it too. The block is kept only if adding
	//   it leaves that control where it is and lets the page scroll it further.
	//   A footer the theme attaches to the bottom of the page (position
	//   absolute, or margin-top: auto in a flex column) moves with it: the
	//   block is then taken away again in the same frame, before anything is
	//   drawn, and not tried again until the page's height or width, or the
	//   lift, changes, or a keyboard user focuses another control;
	// - a bar that scrolls with the page at its end (sticky to the bottom, or
	//   fixed inside a box with a transform) takes the lifted button with it,
	//   so no lift is counted for it. If the page's last control would stay
	//   under the lifted button, the block is instead made just large enough
	//   (the same 68px at most) to scroll that bar above the button's own
	//   place: the button then comes back down and the control is clear.
	// A control a keyboard user focuses under the button is revealed only
	// after the room and the lift are brought up to date (reveal() runs the
	// update itself), so a jump to the page's last link scrolls it clear.
	// A pinned bar or widget added to the page later (a direct child of body)
	// is looked for in the next frame, and a block a script adds after the
	// room moves the room back to the end. A keyboard focus counts the room
	// again even if the page's size has not changed (a control shown later).
	// The work runs at most once a frame, and every LOOK ms while the page
	// scrolls. The room is only looked for while
	// the end of the page is within two window heights of the window's
	// bottom: it sits below everything, so adding it then moves nothing the
	// visitor sees. No scroll-padding here: it spans the whole width of the
	// window and would move controls nowhere near the corner. Nothing is
	// added, and nothing is watched, while the button is hidden or the banner
	// is open.
	var reserve = { on: false, el: null, room: 0, grew: 0, lift: 0, bar: null, low: null, held: '', ro: null, mo: null, frame: 0, sig: '', stuck: '' };
	// What a visitor can press or tab to.
	var CONTROLS = 'a[href],button,input:not([type="hidden"]),select,textarea,summary,[tabindex]:not([tabindex="-1"])';
	// Walking back from the end of the document, the walk stops after this
	// many controls in a row that lie above the end of the page.
	var WALK = 50;
	// The last input was a key, not a mouse press or a touch.
	var lastKey = false;
	// What had focus when the page lost it (to the browser's toolbar, another
	// window or an embedded frame): focus coming back to it is not a move.
	var leftAt = null;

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

	/** The box around el pinned to the window (position fixed, or sticky to the bottom), else null. */
	function pinBox( el ) {
		for ( var p = el; p && p !== document.body && p !== document.documentElement; p = p.parentElement ) {
			var cs = window.getComputedStyle( p );
			if ( cs.position === 'fixed' || ( cs.position === 'sticky' && cs.bottom !== 'auto' ) ) {
				return p;
			}
		}
		return null;
	}

	/**
	 * The box a position: fixed element is laid out against instead of the
	 * window, else null: a parent with a transform, a filter and the like
	 * holds it, so it scrolls with the page. Body and html are left out: they
	 * would hold the reopen button in the same way.
	 */
	function holder( el ) {
		for ( var p = el.parentElement; p && p !== document.body && p !== document.documentElement; p = p.parentElement ) {
			var cs = window.getComputedStyle( p );
			var set = [ cs.transform, cs.translate, cs.rotate, cs.scale, cs.perspective, cs.filter, cs.backdropFilter ].some( function ( v ) {
				return !! v && v !== 'none';
			} );
			if ( set || /transform|translate|rotate|scale|perspective|filter|contain/.test( cs.willChange || '' ) || /paint|layout|strict|content/.test( cs.contain || '' ) || /size/.test( cs.containerType || '' ) || cs.contentVisibility === 'auto' ) {
				return p;
			}
		}
		return null;
	}

	/** Whether the element stays where it is in the window at the end of the page too: it, or a box around it, is fixed to the window. */
	function still( el ) {
		for ( var p = el; p && p !== document.body && p !== document.documentElement; p = p.parentElement ) {
			if ( window.getComputedStyle( p ).position === 'fixed' ) {
				var held = holder( p );
				return ! held || still( held );
			}
		}
		return false;
	}

	/** The page element on top at a point of the window (the plugin's own boxes left out), else null. */
	function topAt( x, y ) {
		var list = document.elementsFromPoint ? document.elementsFromPoint( x, y ) : [];
		var own = Array.prototype.slice.call( document.querySelectorAll( '.bfc-reopen, #bfc-banner' ) );
		var isOwn = function ( el ) {
			return own.some( function ( box ) {
				return box.contains( el );
			} );
		};
		for ( var i = 0; i < list.length; i++ ) {
			var el = list[ i ];
			if ( isOwn( el ) ) {
				continue;
			}
			return el === document.body || el === document.documentElement ? null : el;
		}
		return null;
	}

	/**
	 * Whether focus came from the keyboard: the last input was a key, and
	 * the browser shows a focus ring (:focus-visible, where it has it). Both:
	 * a text field clicked with a mouse matches :focus-visible too (it shows
	 * a ring for typing), and must stay under the pointer. A key pressed
	 * outside the page (in the browser's toolbar, or inside an embedded
	 * frame) never reaches it, so the page losing focus counts as a key: a
	 * mouse press or a touch that brings focus back clears it first.
	 */
	function byKeyboard( el ) {
		if ( ! lastKey ) {
			return false;
		}
		try {
			return el.matches( ':focus-visible' );
		} catch ( e ) {
			return true;
		}
	}

	/**
	 * Whether a block that takes up space in the page's flow follows el in
	 * body. A fixed or absolute widget (a chat button), a hidden node or a
	 * script after the room leaves no gap above it, so the room is not moved
	 * for it: a widget that keeps itself last would otherwise swap places
	 * with the room on every frame (and reload any frame inside it).
	 */
	function flowAfter( el ) {
		for ( var n = el.nextElementSibling; n; n = n.nextElementSibling ) {
			if ( /^(SCRIPT|STYLE|LINK|TEMPLATE|NOSCRIPT)$/.test( n.tagName ) ) {
				continue;
			}
			var cs = window.getComputedStyle( n );
			if ( 'none' === cs.display || 'fixed' === cs.position || 'absolute' === cs.position ) {
				continue;
			}
			return true;
		}
		return false;
	}

	/** Start keeping page controls clear of the reopen button. */
	function startReserve() {
		if ( reserve.on ) {
			return;
		}
		reserve.on = true;
		reserve.sig = '';
		if ( window.ResizeObserver ) {
			// The page's height changes as content loads, grows or shrinks.
			reserve.ro = new window.ResizeObserver( queueReserve );
			reserve.ro.observe( document.body );
		}
		if ( window.MutationObserver ) {
			// A bar or widget pinned to the window is out of the page's flow, so
			// adding one does not resize body: watch body's own children (not
			// the whole tree). Called only when a child is added or removed, so
			// it costs nothing in a frame where nothing changes.
			reserve.mo = new window.MutationObserver( bodyChanged );
			reserve.mo.observe( document.body, { childList: true } );
		}
		queueReserve();
	}

	/** A child of body was added or removed: look again in the next frame, unless it was only the room itself. */
	function bodyChanged( list ) {
		for ( var i = 0; i < list.length; i++ ) {
			var nodes = Array.prototype.slice.call( list[ i ].addedNodes ).concat( Array.prototype.slice.call( list[ i ].removedNodes ) );
			for ( var k = 0; k < nodes.length; k++ ) {
				if ( 1 === nodes[ k ].nodeType && nodes[ k ] !== reserve.el ) {
					queueReserve();
					return;
				}
			}
		}
	}

	/** Stop, take the room away and put the button back down. */
	function stopReserve() {
		if ( ! reserve.on ) {
			return;
		}
		reserve.on = false;
		if ( reserve.ro ) {
			reserve.ro.disconnect();
			reserve.ro = null;
		}
		if ( reserve.mo ) {
			reserve.mo.disconnect();
			reserve.mo = null;
		}
		reserve.bar = null;
		reserve.low = null;
		reserve.held = '';
		if ( reserve.frame ) {
			window.cancelAnimationFrame( reserve.frame );
			reserve.frame = 0;
		}
		setRoom( 0 );
		setLift( 0 );
	}

	/** The page scrolls: a pinned bar may have come, gone or moved. */
	function pageScrolled() {
		if ( ! reserve.on && ! guard.on ) {
			return;
		}
		if ( ! scrollTimer ) {
			scrollTimer = window.setTimeout( function () {
				scrollTimer = 0;
				lookAgain();
			}, LOOK );
		}
		window.clearTimeout( settleTimer );
		settleTimer = window.setTimeout( lookAgain, SETTLE );
	}

	function lookAgain() {
		queueReserve();
		queueGuard();
	}

	/** A movement in the page has ended (transition or animation): look again when it was that of a pinned bar. */
	function barMoved( e ) {
		if ( ( reserve.on || guard.on ) && e.target.nodeType === 1 && ! inBanner( e.target ) && pinned( e.target ) ) {
			lookAgain();
		}
	}

	/** Update in the next frame, once however many changes come before it. */
	function queueReserve() {
		if ( reserve.on && ! reserve.frame ) {
			reserve.frame = window.requestAnimationFrame( function () {
				reserve.frame = 0;
				updateReserve();
			} );
		}
	}

	/** Update now, in place of a queued frame: before a focused control is measured against the button. */
	function flushReserve() {
		if ( reserve.frame ) {
			window.cancelAnimationFrame( reserve.frame );
			reserve.frame = 0;
		}
		updateReserve();
	}

	function updateReserve() {
		var btn = reopenButton();
		if ( ! reserve.on || ! btn ) {
			return;
		}
		updateLift( btn );
		updateRoom( btn );
	}

	function setLift( lift ) {
		if ( lift === reserve.lift ) {
			return;
		}
		reserve.lift = lift;
		Array.prototype.forEach.call( document.querySelectorAll( '.bfc-reopen' ), function ( b ) {
			b.style.transform = lift ? 'translateY(' + ( -lift ) + 'px)' : '';
		} );
	}

	/** Lift the button GAP above a bar or control pinned in its corner, or put it back down. */
	function updateLift( btn ) {
		var view = document.documentElement.clientHeight;
		var r = btn.getBoundingClientRect();
		// Where the button sits when it is not lifted.
		var top = r.top + reserve.lift;
		var bottom = r.bottom + reserve.lift;
		var bar = null;
		var barTop = bottom;
		// Six points over the button's place. Only what is on top at a point
		// counts: a pinned box under page content is not seen. Each element
		// found is walked up once.
		var tops = [];
		var boxes = [];
		[ r.left + 4, ( r.left + r.right ) / 2, r.right - 4 ].forEach( function ( x ) {
			[ top + 2, bottom - 2 ].forEach( function ( y ) {
				var el = topAt( x, y );
				if ( ! el ) {
					return;
				}
				var k = tops.indexOf( el );
				if ( k < 0 ) {
					var found = pinBox( el );
					tops.push( el );
					boxes.push( found && window.getComputedStyle( found ).opacity !== '0' ? found : null );
					k = tops.length - 1;
				}
				var box = boxes[ k ];
				var t = box ? box.getBoundingClientRect().top : bottom;
				if ( box && t < barTop ) {
					bar = box;
					barTop = t;
				}
			} );
		} );
		var lift = 0;
		// Never above the middle of the window: a box taller than half of it
		// keeps the button where it is.
		if ( bar && view - barTop <= view / 2 ) {
			lift = Math.max( 0, Math.ceil( bottom - barTop + GAP ) );
		} else {
			bar = null;
		}
		// Follow the bar: when it is hidden or resized the button comes back down or moves.
		if ( bar !== reserve.bar && reserve.ro ) {
			if ( reserve.bar ) {
				reserve.ro.unobserve( reserve.bar );
			}
			if ( bar ) {
				reserve.ro.observe( bar );
			}
		}
		reserve.bar = bar;
		// Remembered after the bar has left the button's place: updateRoom()
		// needs it while the visitor is scrolled into the room.
		if ( bar ) {
			reserve.low = still( bar ) ? null : bar;
		}
		setLift( lift );
	}

	function setRoom( room ) {
		if ( room === reserve.room ) {
			return;
		}
		reserve.room = room;
		if ( room && ! reserve.el ) {
			reserve.el = document.createElement( 'div' );
			reserve.el.className = 'bfc-reopen-room';
			reserve.el.setAttribute( 'aria-hidden', 'true' );
			reserve.el.hidden = true;
			document.body.appendChild( reserve.el );
		}
		if ( ! reserve.el ) {
			return;
		}
		if ( room ) {
			reserve.el.style.height = room + 'px';
			// Shown again after something was added to body below it.
			if ( reserve.el.hidden && ( reserve.el.parentNode !== document.body || flowAfter( reserve.el ) ) ) {
				document.body.appendChild( reserve.el );
			}
		}
		if ( reserve.el.hidden !== ! room ) {
			reserve.el.hidden = ! room;
		}
	}

	/** Whether a visitor can see the control: not hidden, not see-through, not in an inert or hidden part. */
	function seen( c ) {
		if ( c.checkVisibility ) {
			if ( ! c.checkVisibility( { visibilityProperty: true, checkVisibilityCSS: true, opacityProperty: true, checkOpacity: true } ) ) {
				return false;
			}
		} else if ( window.getComputedStyle( c ).visibility !== 'visible' ) {
			return false;
		}
		if ( c.closest( '[inert]' ) ) {
			return false;
		}
		return ! ( c.tabIndex < 0 && c.closest( '[aria-hidden="true"]' ) );
	}

	/** The lowest bottom (in the window) of the element's boxes in the column of r, each line of a wrapped link on its own; -1 if none is. */
	function columnBottom( el, r ) {
		var list = el.getClientRects();
		var low = -1;
		for ( var i = 0; i < list.length; i++ ) {
			var c = list[ i ];
			if ( c.width >= 2 && c.height >= 2 && c.right > r.left && c.left < r.right ) {
				low = Math.max( low, c.bottom );
			}
		}
		return low;
	}

	/**
	 * The lowest control the visitor can see and the page can scroll, in the
	 * column of r, ending below from (page coordinates), else null. Walks back
	 * from the end of the document and stops after WALK controls in a row
	 * that end above from, so a long page is not measured whole.
	 */
	function lastControl( r, y, from ) {
		var list = document.querySelectorAll( CONTROLS );
		var best = null;
		var above = 0;
		for ( var i = list.length - 1; i >= 0 && above < WALK; i-- ) {
			var c = list[ i ];
			var box = c.getBoundingClientRect();
			if ( ! box.width || ! box.height ) {
				continue;
			}
			if ( box.bottom + y < from ) {
				above++;
				continue;
			}
			above = 0;
			// Only a control in the button's column can be under it.
			var low = columnBottom( c, r );
			if ( low < 0 ) {
				continue;
			}
			if ( ( best && low + y <= best.bottom ) || c.closest( '#bfc-banner, .bfc-reopen' ) || ! seen( c ) || pinned( c ) ) {
				continue;
			}
			best = { el: c, bottom: low + y };
		}
		return best;
	}

	/**
	 * The room that scrolls the bar reserve.low clear of the button's own
	 * place, so the button comes back down, when the page's last control would
	 * otherwise end under the lifted button; else 0. Only for a page scrolled
	 * to its own end (natural) or into the room: the bar is then at its place
	 * in the page, which no lift and no room changes, so neither does the
	 * answer, and the room cannot grow.
	 *
	 * @param {Object}  last    The page's last control, from lastControl().
	 * @param {DOMRect} r       The button's box.
	 * @param {number}  y       How far the page is scrolled.
	 * @param {number}  natural The page's own height, without the room.
	 * @param {number}  px      The unlifted button's footprint from the window's bottom.
	 */
	function roomForBar( last, r, y, natural, px ) {
		var b = reserve.low.getBoundingClientRect();
		var top = b.top + y;
		var bottom = b.bottom + y;
		// The bar does not lift the button at the page's end, or the control
		// ends above the lifted button.
		if ( top >= natural - px + r.height || bottom <= natural - px || last.bottom <= top - GAP - r.height ) {
			return 0;
		}
		return Math.ceil( bottom - natural + px + GAP );
	}

	/** Add, resize or take away the room at the end of the page for its last control in the button's column. */
	function updateRoom( btn ) {
		var root = document.documentElement;
		var view = root.clientHeight;
		var width = root.clientWidth;
		var y = window.pageYOffset || 0;
		var full = root.scrollHeight;
		// The page's own height, without the room.
		var natural = full - ( reserve.room ? reserve.grew : 0 );
		// Something was added to body after the room (a "load more" block, a
		// footer a script adds): move the room back to the end, before
		// anything is drawn, so it never shows as a gap in the middle of the
		// page. bodyChanged() ignores the room's own move. Only while the room
		// shows (hidden, it leaves no gap; setRoom() moves it when it shows
		// again), and only for a block in the page's flow (flowAfter()). The
		// same when a script has moved the room out of body, with the rest of
		// the page into a wrapper, or taken it out of the page.
		if ( reserve.room && reserve.el && ( reserve.el.parentNode !== document.body || flowAfter( reserve.el ) ) ) {
			document.body.appendChild( reserve.el );
		}
		// Far from the end of the page: look again when the visitor scrolls near it.
		if ( natural - ( y + view ) > 2 * view ) {
			return;
		}
		// The lift the room may count: only above a bar fixed to the window. A
		// bar sticky to the bottom, or fixed inside a box with a transform
		// (reserve.low), is held in the theme's page wrapper, which ends above
		// the room: scrolled into the room, the bar rises with the page and the
		// lift with it, so counting the lift would make the room grow on every
		// scroll and the page end run away. Above such a bar the room counts
		// the button where it sits unlifted.
		var lift = reserve.bar && reserve.bar !== reserve.low ? reserve.lift : 0;
		var rises = !! reserve.low && reserve.low.getClientRects().length > 0;
		// Scrolled to the page's own end, or into the room (roomForBar()).
		var atEnd = rises && y + view >= natural - 1;
		// Nothing changed since the last look. The lift is part of it: a
		// button lifted above a bar covers a higher band of the page.
		var shape = natural + ' ' + width + ' ' + lift;
		var key = shape + ' ' + view;
		// The room made for such a bar at the page's end stays while the
		// visitor scrolls back up, until the page changes.
		if ( rises && ! atEnd && reserve.held === key ) {
			return;
		}
		var sig = key + ( atEnd ? ' end' : '' );
		if ( sig === reserve.sig ) {
			return;
		}
		reserve.sig = sig;
		// A room that did not help is not tried again until the page's height or
		// width, or the lift, changes, or a control is focused from the keyboard.
		if ( ! reserve.room && reserve.stuck === shape ) {
			return;
		}
		var r = btn.getBoundingClientRect();
		// The button's footprint from the bottom of the window, where it
		// actually sits: lifted above a bar fixed to the window, it reaches
		// higher (not above a bar that rises with the page: see lift above).
		var px = Math.max( 0, Math.ceil( view - r.top - ( reserve.lift - lift ) ) );
		var last = lastControl( r, y, natural - 2 * view );
		var need = 0;
		var bar = 0;
		if ( last ) {
			need = Math.ceil( last.bottom - ( view - px - GAP ) - Math.max( 0, natural - view ) );
			if ( atEnd ) {
				bar = roomForBar( last, r, y, natural, px );
				need = Math.max( need, bar );
			}
			// At most the button's footprint and GAP: 68px, plus the lift
			// while the button is lifted (never above the window's middle).
			need = Math.min( Math.max( 0, need ), px + GAP );
		}
		reserve.held = bar ? key : '';
		if ( Math.abs( need - reserve.room ) <= 1 && ( need > 0 ) === ( reserve.room > 0 ) ) {
			return;
		}
		var was = reserve.room;
		var before = last ? last.bottom - Math.max( 0, full - view ) : 0;
		setRoom( need );
		if ( ! reserve.room ) {
			reserve.grew = 0;
			return;
		}
		// Measured in the same frame, before anything is drawn.
		var y2 = window.pageYOffset || 0;
		var tall = root.scrollHeight;
		var low = columnBottom( last.el, r ) + y2;
		var moved = Math.abs( low - last.bottom ) > 1;
		var gained = before - ( low - Math.max( 0, tall - view ) );
		if ( moved || ( need > was && gained < 1 ) ) {
			// The control moved with the room, or the page cannot scroll any
			// further for it: go back to the room there was (it helps another
			// control), or to none, and then leave this layout alone.
			setRoom( was );
			reserve.held = '';
			if ( ! was ) {
				reserve.grew = 0;
				reserve.stuck = root.scrollHeight + ' ' + width + ' ' + lift;
				reserve.sig = reserve.stuck + ' ' + view;
			}
			return;
		}
		reserve.grew = tall - natural;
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
	 * banner, at most the banner's px and GAP. In the page's normal flow it
	 * never needs more; the cap stops a footer the theme attaches to the
	 * bottom of the page (position absolute), which the spacer pushes down
	 * with it, from asking for more on every resize.
	 */
	function shortfall( px ) {
		var root = document.documentElement;
		var view = root.clientHeight;
		var y = window.pageYOffset || 0;
		var end = 0;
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
		var spacer = guard.spacer && ! guard.spacer.hidden ? guard.spacer.offsetHeight : 0;
		var maxScroll = Math.max( 0, root.scrollHeight - spacer - view );
		return Math.min( px + GAP, Math.max( 0, Math.ceil( end - ( view - px - GAP ) - maxScroll ) ) );
	}

	/**
	 * Lift the open banner above what is pinned to the bottom of the window
	 * under it, or put it back down. Looks at what is on top of the page every
	 * 40px along the banner's lower edge, and at what has focus. In a very low
	 * window (400% zoom) a bar of ordinary height is more than a third of it:
	 * there it may be half, and the stylesheet makes the lifted banner lower.
	 */
	function updateBannerLift( b ) {
		var view = document.documentElement.clientHeight;
		var most = view <= 480 ? view / 2 : view / 3;
		var r = b.getBoundingClientRect();
		// Where its lower edge is when it is not lifted.
		var bottom = r.bottom + guard.lift;
		var top = bottom;
		var bars = [];
		var tops = [];
		var add = function ( el ) {
			var box = tops.indexOf( el ) < 0 ? pinBox( el ) : null;
			tops.push( el );
			if ( ! box || bars.indexOf( box ) >= 0 || window.getComputedStyle( box ).opacity === '0' ) {
				return;
			}
			var c = box.getBoundingClientRect();
			if ( c.height && c.top < bottom && view - c.top <= most && c.right > r.left && c.left < r.right ) {
				bars.push( box );
				top = Math.min( top, c.top );
			}
		};
		// Not while the banner is in a dialog of its own: nothing else can be used then.
		if ( ! over ) {
			var from;
			var n = 0;
			// One bar can stand on another: look again above the one found.
			do {
				from = top;
				for ( var x = r.left + 4; x < r.right; x += 40 ) {
					[ 2, 24, 46 ].forEach( function ( up ) {
						var el = topAt( x, from - up );
						if ( el ) {
							add( el );
						}
					} );
				}
			} while ( top < from && ++n < 3 );
			var used = document.activeElement;
			if ( used && ! b.contains( used ) ) {
				add( used );
			}
		}
		// Follow the bars: when one is hidden or resized the banner comes back down or moves.
		if ( guard.ro ) {
			guard.bars.forEach( function ( box ) {
				if ( bars.indexOf( box ) < 0 ) {
					guard.ro.unobserve( box );
				}
			} );
			bars.forEach( function ( box ) {
				if ( guard.bars.indexOf( box ) < 0 ) {
					guard.ro.observe( box );
				}
			} );
		}
		guard.bars = bars;
		var lift = canLift && top < bottom ? Math.ceil( bottom - top + GAP ) : 0;
		if ( lift !== guard.lift ) {
			guard.lift = lift;
			b.style.setProperty( '--bfc-lift', lift + 'px' );
			b.classList.toggle( 'bfc--lifted', lift > 0 );
		}
	}

	/** Look again in the next frame, while the banner is open. */
	function queueGuard() {
		if ( guard.on && ! guard.queued ) {
			guard.queued = true;
			window.requestAnimationFrame( function () {
				guard.queued = false;
				if ( guard.on ) {
					updateGuard();
					markMore();
				}
			} );
		}
	}

	function updateGuard() {
		var open = banner();
		if ( open && ! open.hidden ) {
			updateBannerLift( open );
		}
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

	/** Follow size changes of the banner and the page while the banner is open (the reopen button has its own, startReserve()). */
	function watchBanner( b ) {
		if ( guard.ro || ! window.ResizeObserver ) {
			return;
		}
		// Measured in the next frame, not inside the observer's callback: the
		// spacer and the banner's cap change sizes this observer watches, and
		// a change made inside the callback makes the browser report "ResizeObserver
		// loop completed with undelivered notifications" as a page error.
		guard.ro = new window.ResizeObserver( queueGuard );
		guard.ro.observe( b );
		// The page's own content can grow or shrink while the banner is open.
		guard.ro.observe( document.body );
		// A pinned bar that is added later does not change the page's size.
		new window.MutationObserver( queueGuard ).observe( document.body, { childList: true } );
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

	/** Whether the element's box (or, with lines, any one of its line boxes) overlaps br. */
	function overlaps( el, r, br, lines ) {
		var list = lines ? el.getClientRects() : [ r ];
		for ( var i = 0; i < list.length; i++ ) {
			var c = list[ i ];
			if ( c.right > br.left && c.left < br.right && c.bottom > br.top && c.top < br.bottom ) {
				return true;
			}
		}
		return false;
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
		// The reopen button covers only its corner: each line of a wrapped
		// link is tested on its own, not the box around all its lines.
		var lines = b !== banner();
		if ( lines ) {
			// Bring the lift and the page-end room up to date first. A jump
			// to the page's last link scrolls the page to an end the room has
			// not been added to yet (it is only looked for near the end), and
			// the frame queued by that scroll would run after this one: with
			// no room the page cannot scroll the link clear, and nothing would
			// reveal it again.
			flushReserve();
		}
		var r = el.getBoundingClientRect();
		var br = b.getBoundingClientRect();
		if ( ! overlaps( el, r, br, lines ) ) {
			return;
		}
		// Clear the banner, but never push the element's top under a sticky
		// header (the theme's scroll-padding-top) or off the window.
		var top = Math.max( GAP, rootPadding( 'scrollPaddingTop' ) );
		if ( br.top - r.height < top + GAP ) {
			// Too little room for both gaps: being clear of the banner comes first.
			top = Math.min( top, Math.max( rootPadding( 'scrollPaddingTop' ), Math.floor( br.top - r.height ) ) );
		}
		var by = Math.min( r.bottom - br.top + GAP, Math.max( 0, r.top - top ) );
		if ( by <= 0 ) {
			return;
		}
		// The window first: a scrolling box around the element moves with it.
		// Not for an element pinned to the window, which scrolling cannot move.
		if ( ! pinned( el ) ) {
			window.scrollBy( { top: by, left: 0, behavior: 'instant' } );
			r = el.getBoundingClientRect();
			br = b.getBoundingClientRect();
			if ( ! overlaps( el, r, br, lines ) ) {
				return;
			}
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

	// Ends the watch on the control focused last, while there is one.
	var endWatch = null;

	/**
	 * Whether a key pressed in the focused control can scroll the page. Typing,
	 * Enter, Ctrl and the like cannot; nor can an arrow or Space that the
	 * control uses itself.
	 */
	function scrolls( key, el ) {
		if ( /^Page(Up|Down)$/.test( key ) ) {
			return true;
		}
		var press = /^(checkbox|button|submit|reset|image|file)$/;
		// A theme's own controls take the keys the browser's own take: these all
		// of them, a button, checkbox or switch only Space.
		var role = el.getAttribute( 'role' );
		if ( /^(combobox|listbox|menuitem|menuitemcheckbox|menuitemradio|option|radio|slider|spinbutton|tab|textbox)$/.test( role ) ) {
			return false;
		}
		if ( el.isContentEditable || ( el.matches( 'input,textarea,select' ) && ! press.test( el.type ) ) ) {
			return false;
		}
		if ( key === ' ' ) {
			return ! el.matches( 'input,button,summary' ) && ! /^(button|checkbox|switch)$/.test( role );
		}
		return /^(Arrow(Up|Down|Left|Right)|Home|End)$/.test( key );
	}

	/**
	 * Keep a control that has just been focused clear while the browser
	 * scrolls to it, until the visitor scrolls the page themselves (wheel,
	 * touch, mouse press or a key that scrolls): that is not undone.
	 *
	 * Without smooth scrolling: look after any scroll that comes shortly after
	 * the focus (Safari's engine can scroll a frame or more late).
	 *
	 * With it: look each time scrolling ends (scrollend, or no scroll event
	 * for 150 ms, for a browser without it), not only the first time. That
	 * may be the end of an earlier scroll, with the one to this control still
	 * running. If nothing scrolls, look once after 600 ms, and once more when
	 * the time is up. Scrolling of a box that does not hold the control (a
	 * carousel) says nothing about it and is ignored. reveal() does
	 * nothing when the control is clear or the page can scroll no further, so
	 * its own scroll does not start another.
	 *
	 * @param {Element} el     Focused element.
	 * @param {boolean} smooth Whether the page scrolls smoothly.
	 */
	function watchFocus( el, smooth ) {
		var inputs = [ 'wheel', 'touchstart', 'mousedown', 'keydown' ];
		var passive = { capture: true, passive: true };
		var quiet = 0;
		var limit = 0;
		var look = function () {
			if ( document.activeElement !== el ) {
				// Focus was dropped, or the control was taken out of the page.
				stop();
				return;
			}
			reveal( el );
		};
		// Whether what scrolled (the page, or a box in it) holds the control.
		var moved = function ( e ) {
			return ! e.target.contains || e.target.contains( el );
		};
		var scrolled = function ( e ) {
			if ( ! moved( e ) ) {
				return;
			}
			if ( ! smooth ) {
				look();
				return;
			}
			window.clearTimeout( quiet );
			quiet = window.setTimeout( look, 150 );
		};
		var ended = function ( e ) {
			if ( moved( e ) ) {
				look();
			}
		};
		var acted = function ( e ) {
			// A key that scrolls nothing does not stop the browser's own scroll.
			if ( ! smooth || e.type !== 'keydown' || scrolls( e.key, el ) ) {
				stop();
			}
		};
		var last = function () {
			if ( smooth ) {
				look();
			}
			stop();
		};
		var stop = function () {
			window.clearTimeout( quiet );
			window.clearTimeout( limit );
			window.removeEventListener( 'scroll', scrolled, true );
			window.removeEventListener( 'scrollend', ended, true );
			inputs.forEach( function ( type ) {
				window.removeEventListener( type, acted, true );
			} );
			if ( endWatch === stop ) {
				endWatch = null;
			}
		};
		if ( endWatch ) {
			endWatch();
		}
		endWatch = stop;
		window.addEventListener( 'scroll', scrolled, passive );
		if ( smooth ) {
			window.addEventListener( 'scrollend', ended, passive );
			quiet = window.setTimeout( look, 600 );
		}
		inputs.forEach( function ( type ) {
			window.addEventListener( type, acted, passive );
		} );
		// Smooth: longer than any browser's scroll takes, page growth included.
		limit = window.setTimeout( last, smooth ? 3000 : 300 );
	}

	// The control a person used to open the banner, while it is open.
	var opener = null;
	// What the visitor hears after a choice, put in place a moment after it.
	var sayTimer = 0;

	/** The element a person's click or key press, being handled right now, landed on; else null. */
	function pressed() {
		var e = window.event;
		return e && e.isTrusted && /^(click|keydown|keyup)$/.test( e.type ) ? e.target : null;
	}

	// The banner opened by itself with nothing focused, and the visitor has not
	// moved into the page since: the first Tab goes to the banner.
	var firstTab = false;

	/** Whether nothing on the page has focus. */
	function nothingFocused() {
		var el = document.activeElement;
		return ! el || el === document.body || el === document.documentElement;
	}

	// The copy of the status in an open modal dialog, else null.
	var inDialog = null;

	/** The modal dialog on top, else null. While one is open, a screen reader hears nothing from the page around it. */
	function topDialog() {
		try {
			var open = document.querySelectorAll( 'dialog:modal' );
			// A press, and focus, can only be in the one on top. A press in the
			// banner says nothing: it may have left that dialog's place by now.
			var el = pressed();
			el = el && ! inBanner( el ) ? el : document.activeElement;
			return ( el && el.closest( 'dialog:modal' ) ) || open[ open.length - 1 ] || null;
		} catch ( e ) {
			// A browser that does not know :modal.
			return null;
		}
	}

	// ---- The banner over a modal dialog of the page (WPMAP-679) -------------
	// While a modal dialog is open the browser draws it over everything and lets
	// nobody use the page around it, the banner included. So when a person asks
	// for the banner then, it is shown in a modal dialog of our own, on top of
	// the page's. Not in the page's dialog: that one may be closed by a click
	// beside it or taken out of the page, and the banner with it. Ours is in a
	// shadow root, where the page's styles and scripts for dialogs do not reach.
	// The element with that dialog while the banner is in it, else null.
	var over = null;

	/** Put the banner on top when a modal dialog is open. */
	function raise( b ) {
		lower();
		if ( ! topDialog() ) {
			return;
		}
		var host = document.createElement( 'div' );
		var own = document.createElement( 'dialog' );
		host.className = 'bfc-over';
		host.style.display = 'contents';
		// No box of its own: only the banner is seen.
		own.style.cssText = 'all:unset!important';
		own.setAttribute( 'aria-label', bannerTitle() ? bannerTitle().textContent : '' );
		own.appendChild( document.createElement( 'slot' ) );
		// Closed by the browser itself: Back on a phone.
		own.addEventListener( 'close', function () {
			if ( over === host ) {
				stepBack();
			}
		} );
		host.attachShadow( { mode: 'open' } ).appendChild( own );
		b.parentNode.insertBefore( host, b );
		host.appendChild( b );
		over = host;
		own.showModal();
	}

	/** Put the banner back where it was in the page. */
	function lower() {
		var host = over;
		if ( host ) {
			over = null;
			host.shadowRoot.firstChild.close();
			host.replaceWith( host.firstChild );
		}
	}

	/** Close the banner. Before a first choice it stays open, and only goes back behind the page's dialog. */
	function stepBack() {
		if ( current() ) {
			api.close();
		} else {
			lower();
			giveFocusBack( opener );
		}
	}

	function leaveDialog() {
		if ( inDialog ) {
			inDialog.remove();
			inDialog = null;
		}
	}

	/**
	 * Tell screen readers that the choice was saved, or (no argument) take the
	 * words away. They go in a moment later: a status is read out only when it
	 * changes, and focus moves first. With a modal dialog open they go into a
	 * copy of the status in it, which goes when the dialog closes.
	 */
	function saySaved( saved ) {
		window.clearTimeout( sayTimer );
		leaveDialog();
		var status = document.querySelector( '.bfc-status' );
		if ( ! status ) {
			return;
		}
		status.textContent = '';
		if ( saved ) {
			var dialog = topDialog();
			if ( dialog ) {
				inDialog = dialog.appendChild( status.cloneNode() );
				dialog.addEventListener( 'close', leaveDialog, { once: true } );
			}
			sayTimer = window.setTimeout( function () {
				( inDialog && inDialog.isConnected ? inDialog : status ).textContent = status.getAttribute( 'data-bfc-saved' ) || '';
			}, 150 );
		}
	}

	/**
	 * For a visitor who has chosen, show in the banner what is allowed now and
	 * the Close button. Never before a choice: there is no way round it.
	 */
	function showNow( b ) {
		var row = b.querySelector( '.bfc-now' );
		if ( ! row ) {
			return;
		}
		row.hidden = ! current();
		if ( row.hidden ) {
			return;
		}
		var c = choicesNow() || {};
		var text = row.querySelector( '.bfc-now__text' );
		var names = slugs().filter( function ( slug ) {
			return allowed( slug, c );
		} ).map( function ( slug ) {
			return text.getAttribute( 'data-bfc-label-' + slug ) || slug;
		} ).join( text.getAttribute( 'data-bfc-separator' ) );
		text.textContent = grantsOptional( c ) ? text.getAttribute( 'data-bfc-some' ).split( '%s' ).join( names ) : text.getAttribute( 'data-bfc-none' );
	}

	/**
	 * Open the banner.
	 *
	 * @param {boolean}      person Whether a person asked for it. Then focus goes to its title.
	 * @param {Element|null} from   The control they used, which gets focus back afterwards.
	 */
	function show( person, from ) {
		var b = banner();
		if ( ! b ) {
			return;
		}
		firstTab = false;
		if ( b.hidden || from ) {
			opener = from;
		}
		showNow( b );
		unanswered = ! current();
		b.hidden = false;
		if ( person ) {
			raise( b );
		}
		saySaved();
		showReopen( false );
		watchBanner( b );
		updateGuard();
		markMore();
		document.dispatchEvent( new CustomEvent( 'bfconsent:open' ) );
		var title = bannerTitle();
		if ( person ) {
			if ( title ) {
				title.focus();
			}
		} else if ( ! nothingFocused() ) {
			// It opened by itself: the field the visitor is typing in keeps
			// focus, and is scrolled out from under the banner.
			reveal( document.activeElement );
		} else if ( title ) {
			// Nothing has focus, and nothing gets it, but the next Tab goes to
			// the banner's first control, not to the top of the page.
			// Not while focus is in another window or, for a page in a frame, in
			// the page around it: it would be taken from there.
			if ( document.hasFocus() ) {
				title.focus( { preventScroll: true } );
				title.blur();
			}
			// Safari's engine forgets that place: the Tab key itself is
			// watched for as well (firstTab, in start-up).
			firstTab = true;
		}
	}

	/**
	 * Focus the page's main content, else its first heading, without scrolling:
	 * the next Tab goes on from there. One that is hidden (in a closed menu,
	 * say) is passed over. Neither is a control, so it can take focus only as
	 * long as it has it.
	 */
	function focusContent() {
		[ 'main,[role="main"]', 'h1,h2,h3' ].some( function ( selector ) {
			return Array.prototype.some.call( document.querySelectorAll( selector ), function ( el ) {
				if ( inBanner( el ) || ! el.getClientRects().length ) {
					return false;
				}
				var plain = ! el.hasAttribute( 'tabindex' );
				if ( plain ) {
					el.setAttribute( 'tabindex', '-1' );
				}
				el.focus( { preventScroll: true } );
				var took = document.activeElement === el;
				if ( plain && ! took ) {
					el.removeAttribute( 'tabindex' );
				} else if ( plain ) {
					el.addEventListener( 'blur', function left() {
						// Not when only the window lost focus: it comes back to el.
						if ( document.activeElement !== el ) {
							el.removeAttribute( 'tabindex' );
							el.removeEventListener( 'blur', left );
						}
					} );
				}
				return took;
			} );
		} );
	}

	/**
	 * Focus was in the banner that has just closed: give it to the control that
	 * opened it, else to the floating button, else to the page's content.
	 */
	function giveFocusBack( from ) {
		var given = [ from, reopenButton() ].some( function ( el ) {
			if ( ! el || ! el.isConnected || ! el.getClientRects().length ) {
				return false;
			}
			el.focus();
			return document.activeElement === el;
		} );
		if ( ! given ) {
			focusContent();
		}
	}

	var api = {
		get: current,
		granted: function ( slug ) {
			return allowed( slug, choicesNow() );
		},
		set: function ( choices, source ) {
			var prev = current();
			var next = normalise( choices || {} );
			var rec = {
				// A page from a cache can be older than the visitor's last choice:
				// the newer version stays, or the next page would ask again.
				v: prev ? prev.v : cfg.version,
				c: next,
				id: prev && prev.id ? prev.id : ( readCookie() || {} ).id || randomId(),
				t: Math.floor( Date.now() / 1000 ),
				s: source || 'banner',
				g: gpcOn()
			};
			writeCookie( rec );
			defaults = null;
			forced = false;
			var kept = JSON.stringify( readCookie() ) === JSON.stringify( rec );
			unsaved = kept ? null : rec;
			apply( next );
			deleteRefused( next );
			api.close();
			// Not for a Reject the browser's GPC signal made: nobody chose just now.
			saySaved( kept && rec.s !== 'gpc' );
			// The version whose words the visitor had before them, for a record of the choice.
			api.lastChange = { choices: next, previous: prev ? prev.c : null, source: rec.s, id: rec.id, version: cfg.version, stored: kept };
			document.dispatchEvent( new CustomEvent( 'bfconsent:change', { detail: api.lastChange } ) );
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
			// Without force, a stored choice, a GPC signal or a refusal on an older page wins.
			if ( ! force && ( current() || gpcOn() || refusedInStored() ) ) {
				return false;
			}
			defaults = normalise( choices || {} );
			forced = !! force;
			apply( defaults );
			document.dispatchEvent( new CustomEvent( 'bfconsent:default', { detail: { choices: defaults } } ) );
			return true;
		},
		open: function () {
			var el = pressed();
			show( !! el, el );
		},
		close: function () {
			var b = banner();
			// Safari gives no focus to a button that is pressed with a mouse or by
			// touch: then nothing has it, and the press was in the banner.
			var inside = !! b && ! b.hidden && ( !! over || b.contains( document.activeElement ) || ( nothingFocused() && b.contains( pressed() ) ) );
			var from = opener;
			opener = null;
			if ( b ) {
				b.hidden = true;
			}
			lower();
			releaseGuard();
			showReopen( true );
			if ( inside ) {
				giveFocusBack( from );
			}
		}
	};
	window.BFConsent = api;

	/** No choice yet: an add-on decides what the visitor gets, else the banner opens. */
	function firstVisit() {
		var tookOver = function () {
			return ! document.dispatchEvent( new CustomEvent( 'bfconsent:first-visit', { cancelable: true } ) );
		};
		// If nothing has opened the banner or applied a default after 5 seconds, open it so the visitor can choose.
		var openLater = function () {
			return window.setTimeout( function () {
				var b = banner();
				waiting = false;
				if ( ! current() && ! defaults && b && b.hidden ) {
					api.open();
				}
			}, 5000 );
		};
		var waiting = false;
		if ( tookOver() ) {
			openLater();
			return;
		}
		if ( ! cfg.region ) {
			api.open();
			return;
		}
		// Region rules, and a speed plugin runs the script that knows them after this one: ask again each time something
		// has loaded. A banner opened now would show a visitor the words of another region.
		waiting = true;
		var timer = openLater();
		var again = function () {
			if ( waiting && ( current() || defaults || tookOver() ) ) {
				waiting = false;
				window.clearTimeout( timer );
				openLater();
			}
			if ( ! waiting ) {
				document.removeEventListener( 'load', again, true );
				window.removeEventListener( 'load', again );
			}
		};
		document.addEventListener( 'load', again, true );
		window.addEventListener( 'load', again );
	}

	/**
	 * A cookie table on a page that is wider than its column ([bluefairy_consent_cookie_list]): Tab stops at it, so that the
	 * arrow keys can scroll it. Safari does not do that by itself. One that fits is no stop.
	 */
	function reachTables() {
		Array.prototype.forEach.call( document.querySelectorAll( '.bfc-cookie-list' ), function ( box ) {
			var caption = box.querySelector( 'caption' );
			var wide = box.scrollWidth > box.clientWidth;
			var set = { tabindex: '0', role: 'region', 'aria-label': caption ? caption.textContent : '' };
			Object.keys( set ).forEach( function ( name ) {
				if ( wide ) {
					box.setAttribute( name, set[ name ] );
				} else {
					box.removeAttribute( name );
				}
			} );
		} );
	}

	/**
	 * The address of the page ends in #bfc-settings: open the banner and take the ending off, so that the next link to it
	 * works too, and loading the page again does not open the banner again.
	 *
	 * @param {boolean} open Whether the banner is still to be opened.
	 */
	function openFromAddress( open ) {
		if ( location.hash !== '#bfc-settings' ) {
			return;
		}
		try {
			window.history.replaceState( window.history.state, '', location.pathname + location.search );
		} catch ( e ) {
			// A page in a closed frame (sandbox) may not.
		}
		if ( open ) {
			show( true, null );
		}
	}

	/** Whether a link leads to this page itself: its address without the ending is the page's, or is not written. As in consent-mode.js. */
	function toThisPage( link ) {
		return link.getAttribute( 'href' ).charAt( 0 ) === '#' || String( link.href ).split( '#' )[ 0 ] === location.href.split( '#' )[ 0 ];
	}

	function init() {
		document.addEventListener( 'click', function ( e ) {
			var t = e.target.closest ? e.target.closest( '[data-bfc-action],[data-bfc-open],a[href$="#bfc-settings"]' ) : null;
			if ( ! t || ! ( t.hasAttribute( 'data-bfc-action' ) || t.hasAttribute( 'data-bfc-open' ) || toThisPage( t ) ) ) {
				return;
			}
			var action = t.getAttribute( 'data-bfc-action' );
			if ( action && ! inBanner( t ) ) {
				return;
			}
			if ( action === 'accept' ) {
				api.acceptAll();
			} else if ( action === 'reject' ) {
				api.rejectAll();
			} else if ( action === 'close' ) {
				if ( current() ) {
					api.close();
				}
			} else if ( ! action ) {
				e.preventDefault();
				show( true, t );
			}
		} );
		document.addEventListener( 'focusin', function ( e ) {
			// The open banner, or the reopen button while the banner is closed.
			var b = obstacle();
			var el = e.target;
			// Focus coming back to where it was when the page lost it.
			var back = el === leftAt;
			leftAt = null;
			firstTab = false;
			if ( ! back && endWatch ) {
				endWatch();
			}
			if ( ! b || ! el || ! el.getBoundingClientRect || b.contains( el ) ) {
				return;
			}
			if ( b === banner() ) {
				// In a pinned bar: the banner is lifted above it.
				if ( pinned( el ) ) {
					updateGuard();
				}
			} else {
				// The reopen button: only focus from the keyboard is moved. A
				// click or tap focuses what is under the pointer, which must stay
				// there for the click to land on it.
				if ( back || ! byKeyboard( el ) ) {
					return;
				}
				// Look at the page end again, even if its size has not
				// changed: this control may have just been shown or made
				// tabbable without changing the page's height or width. Also
				// where a room did not help before: that was for another
				// control, and one that does not help is taken away again
				// before anything is drawn.
				reserve.sig = '';
				reserve.stuck = '';
				// A pinned bar in the button's corner is cleared by lifting the
				// button: look now, before the reveal below.
				if ( pinned( el ) ) {
					flushReserve();
				}
			}
			// After the browser's own scroll into view.
			var smooth = window.getComputedStyle( document.documentElement ).scrollBehavior === 'smooth';
			if ( ! smooth ) {
				window.requestAnimationFrame( function () {
					reveal( el );
				} );
			}
			watchFocus( el, smooth );
		} );
		window.addEventListener( 'resize', function () {
			if ( guard.on ) {
				updateGuard();
			}
			queueReserve();
			reachTables();
		} );
		window.addEventListener( 'scroll', pageScrolled, { passive: true } );
		document.addEventListener( 'transitionend', barMoved );
		document.addEventListener( 'animationend', barMoved );
		reachTables();
		// Once more with the page's own fonts.
		window.addEventListener( 'load', reachTables );
		if ( window.ResizeObserver ) {
			// A table in a closed tab, accordion or Details has no width until the visitor opens it.
			var tables = new window.ResizeObserver( reachTables );
			Array.prototype.forEach.call( document.querySelectorAll( '.bfc-cookie-list' ), function ( box ) {
				tables.observe( box );
			} );
		}
		// Was the last input a key? (byKeyboard)
		document.addEventListener( 'keydown', function () {
			lastKey = true;
		}, true );
		// Focus left the page: a key that moves it back in is not seen here.
		window.addEventListener( 'blur', function () {
			lastKey = true;
			leftAt = document.activeElement;
		} );
		[ 'mousedown', 'touchstart' ].forEach( function ( type ) {
			document.addEventListener( type, function () {
				lastKey = false;
				// From here the next Tab goes on from where they pressed.
				firstTab = false;
			}, { capture: true, passive: true } );
		} );
		document.addEventListener( 'keydown', function ( e ) {
			var b = banner();
			if ( e.key === 'Escape' && b && ! b.hidden && ( over ? ! e.target.closest( 'dialog:modal' ) : current() ) ) {
				if ( over ) {
					// The browser would close the page's dialog with the same key.
					e.preventDefault();
				}
				stepBack();
			}
			if ( e.key === 'Tab' && ! e.shiftKey && firstTab && b && ! b.hidden && nothingFocused() ) {
				// Only the start: the browser's own Tab then moves on from the
				// title to the banner's first control.
				bannerTitle().focus( { preventScroll: true } );
			}
		} );

		// From here on this script hears the presses itself (consent-mode.js).
		var press = cfg.early;
		cfg.early = null;

		// '' unless an add-on has applied something already.
		applied = applied || JSON.stringify( normalise( {} ) );
		document.addEventListener( 'visibilitychange', follow );
		window.addEventListener( 'focus', follow );
		window.addEventListener( 'pageshow', follow );

		var rec = current();
		if ( rec && overruled( rec ) ) {
			api.rejectAll( 'gpc' );
		} else if ( rec ) {
			apply( normalise( rec.c ) );
			// A script of the page before can have written one again after the refusal.
			deleteRefused( normalise( rec.c ) );
			showReopen( true );
		} else if ( gpcOn() ) {
			api.rejectAll( 'gpc' );
		} else {
			firstVisit();
		}
		if ( press ) {
			press.removeAttribute( 'aria-busy' );
			// A visitor who has gone on to something else since stays there. In a dialog nothing outside it can be used: the banner must have the focus.
			show( nothingFocused() || document.activeElement.contains( press ) || !! topDialog(), press );
		}
		openFromAddress( ! press );
		window.addEventListener( 'hashchange', function () {
			openFromAddress( true );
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
