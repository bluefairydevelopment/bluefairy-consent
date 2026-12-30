// @ts-check
/**
 * BlueFairy Consent: the floating settings button keeps page links clear
 * (WPMAP-588, reworked in the WPMAP-543 cure), in the position the site is
 * set to. Runs against any site with the banner and the floating button on
 * (no WP-CLI needed):
 *   BFC_BASE=https://wp-testing.test BFC_PAGE=/ npx playwright test -c tests/e2e reopen-button
 * BFC_PAGE should be a page long enough to scroll (three window heights or
 * more). The links, bars and footers are added to the page by the tests. The
 * rig certifies the same promises in both corners, and that nothing is added
 * while the banner is open, with the button off or with an empty corner, in
 * wp-testkit's suites/consent/tests/05-reopen-button.spec.js (T-05), whose
 * probes and fixtures below are copied from: keep them in step.
 *
 * Planted breaks (consent.js), as in T-05 (each must turn the named check red):
 * - Tab test (T-05-Na): in the focusin listener replace `var b = obstacle();`
 *   with `var b = banner(); if ( ! b || b.hidden ) { return; }`; red:
 *   linkOnTop and overlaps after the Tab.
 * - Last link (T-05-Nb): in updateRoom() replace
 *   `need = Math.min( Math.max( 0, need ), px + GAP );` with `need = 0;`;
 *   red: roomShown, linkOnTop, overlaps (soft) and the click's hash.
 * - Pinned bar (T-05-Nc): in updateLift() (i) `lift = 0;` in place of
 *   `lift = Math.max( 0, Math.ceil( bottom - barTop + GAP ) );`; red: the
 *   button 8px above the bar, linkOnTop (soft), the click's hash.
 *   (ii) delete `reserve.ro.observe( bar );`; red: the button back down.
 * - Absolute footer (T-05-5): in updateRoom() replace
 *   `if ( moved || ( need > was && gained < 1 ) ) {` with `if ( false ) {`;
 *   red: no room kept.
 * - Flex footer (T-05-6): the same break; red: no room (soft) and the
 *   footer keeps its place through the resizes.
 * - Mouse click (T-05-7): in the focusin listener replace
 *   `if ( back || ! byKeyboard( el ) ) {` with `if ( false ) {`; red in Chromium:
 *   no scroll between mousedown and mouseup, the click lands. Shown in
 *   Chromium only: WebKit does not focus a button on mousedown.
 * - Tall box (T-05-8): in updateLift() replace
 *   `if ( bar && view - barTop <= view / 2 ) {` with `if ( bar ) {`; red:
 *   the button stays 16px from the bottom.
 * - Lifted button, last link above the bar (T-05-9): in updateRoom() replace
 *   `var px = Math.max( 0, Math.ceil( view - r.top - ( reserve.lift - lift ) ) );` with
 *   `var px = Math.max( 0, Math.ceil( view - r.top - reserve.lift ) );`;
 *   red: overlaps, linkOnTop (soft) and the click's hash.
 * - Keyboard jump to the last link (T-05-10): in reveal() delete
 *   `flushReserve();`; red: overlaps and linkOnTop.
 */
const { test, expect } = require( '@playwright/test' );

const BASE = process.env.BFC_BASE || 'https://wp-testing.test';
const PAGE = BASE + ( process.env.BFC_PAGE || '/' );
const STABLE_MS = 400;

test.use( { viewport: { width: 1280, height: 720 } } );

/** The link's box against the reopen button's, and what is on top at the link's centre. */
function probeLink( sel ) {
	const a = document.querySelector( sel );
	const btn = document.querySelector( '.bfc-reopen' );
	const room = document.querySelector( '.bfc-reopen-room' );
	const vw = document.documentElement.clientWidth;
	const vh = document.documentElement.clientHeight;
	const r = a.getBoundingClientRect();
	const b = btn.getBoundingClientRect();
	const cx = r.left + r.width / 2;
	const cy = r.top + r.height / 2;
	const hit = document.elementFromPoint( cx, cy );
	const roomPx = room && ! room.hidden ? room.getBoundingClientRect().height : 0;
	return {
		focused: document.activeElement === a,
		buttonShown: ! btn.hidden && b.width > 0 && b.height > 0,
		sameColumn: r.right > b.left && r.left < b.right,
		inViewport: r.top >= -0.5 && r.left >= -0.5 && r.bottom <= vh + 0.5 && r.right <= vw + 0.5,
		linkOnTop: !! hit && ( hit === a || a.contains( hit ) ),
		buttonOnTop: !! hit && btn.contains( hit ),
		onTop: hit ? hit.tagName.toLowerCase() + ( hit.id ? '#' + hit.id : '' ) : 'nothing',
		overlaps: ! ( r.right <= b.left || r.left >= b.right || r.bottom <= b.top || r.top >= b.bottom ),
		// The link's centre scrolled to the very end without the room, wherever the page is now.
		wouldBeUnder: Math.hypot( cx - ( b.left + b.width / 2 ), cy - ( document.documentElement.scrollHeight - roomPx - vh - window.pageYOffset ) - ( b.top + b.height / 2 ) ) <= b.width / 2 - 2,
		room: roomPx,
		scrollY: window.pageYOffset,
		cx, cy, top: r.top, bottom: r.bottom, buttonTop: b.top,
	};
}

function probeEnd() {
	const room = document.querySelector( '.bfc-reopen-room' );
	return {
		scrollHeight: document.documentElement.scrollHeight,
		roomShown: !! room && ! room.hidden && room.getBoundingClientRect().height > 0,
		room: room && ! room.hidden ? room.getBoundingClientRect().height : 0,
	};
}

function probeBar() {
	const btn = document.querySelector( '.bfc-reopen' );
	const bar = document.getElementById( 'e2e-bar' );
	const a = document.getElementById( 'e2e-bar-link' );
	const vh = document.documentElement.clientHeight;
	const b = btn.getBoundingClientRect();
	const s = bar.getBoundingClientRect();
	const r = a.getBoundingClientRect();
	const cx = r.left + r.width / 2;
	const cy = r.top + r.height / 2;
	const hit = document.elementFromPoint( cx, cy );
	return {
		vh,
		barShown: getComputedStyle( bar ).display !== 'none',
		barTop: s.top,
		barInCorner: document.elementsFromPoint( b.left + b.width / 2, vh - 16 - b.height / 2 ).includes( bar ),
		buttonTop: b.top,
		buttonBottom: b.bottom,
		linkOnTop: !! hit && ( hit === a || a.contains( hit ) ),
		onTop: hit ? hit.tagName.toLowerCase() + ( hit.id ? '#' + hit.id : '' ) : 'nothing',
		cx, cy,
	};
}

/** At DOMContentLoaded (before the plugin starts), a last 56px block with one 24px link centred on the button's corner. */
function addLastLink() {
	document.addEventListener( 'DOMContentLoaded', () => {
		const wrap = document.createElement( 'div' );
		wrap.id = 'e2e-last-wrap';
		wrap.style.cssText = 'position:relative;margin:0;padding:0;height:56px';
		wrap.innerHTML = '<a id="e2e-last" href="#e2e-last-clicked" style="position:absolute;top:4px;display:inline-block;line-height:24px;height:24px;white-space:nowrap">Last link</a>';
		document.body.appendChild( wrap );
		const a = wrap.querySelector( 'a' );
		const btn = document.querySelector( '.bfc-reopen' );
		const right = btn && /bfc--bottom-right/.test( btn.className );
		const vw = document.documentElement.clientWidth;
		const w = a.getBoundingClientRect().width;
		a.style.left = ( ( right ? vw - 38 : 38 ) - w / 2 - wrap.getBoundingClientRect().left ) + 'px';
	} );
}

/** A bar fixed to the bottom of the window with a link under the button's usual place. */
function addBottomBar( height ) {
	document.addEventListener( 'DOMContentLoaded', () => {
		const btn = document.querySelector( '.bfc-reopen' );
		const side = btn && /bfc--bottom-right/.test( btn.className ) ? 'right' : 'left';
		const bar = document.createElement( 'div' );
		bar.id = 'e2e-bar';
		bar.style.cssText = 'position:fixed;left:0;right:0;bottom:0;height:' + height + 'px;background:#eee;z-index:1000;margin:0;padding:0';
		bar.innerHTML = '<a id="e2e-bar-link" href="#e2e-bar-clicked" style="position:absolute;' + side + ':16px;bottom:16px;display:inline-block;line-height:24px;height:24px;white-space:nowrap">Account</a>';
		document.body.appendChild( bar );
	} );
}

/** A footer attached to the bottom of the document (Bootstrap 3/4 sticky footer), its link in the button's column. */
function addAbsoluteFooter() {
	document.addEventListener( 'DOMContentLoaded', () => {
		const btn = document.querySelector( '.bfc-reopen' );
		const side = btn && /bfc--bottom-right/.test( btn.className ) ? 'right' : 'left';
		const st = document.createElement( 'style' );
		st.textContent = 'html{position:relative;min-height:100%}body{position:static;margin-bottom:56px}';
		document.head.appendChild( st );
		const f = document.createElement( 'footer' );
		f.id = 'e2e-abs-foot';
		f.style.cssText = 'position:absolute;left:0;right:0;bottom:0;height:56px;margin:0;padding:0';
		f.innerHTML = '<a id="e2e-abs-link" href="#e2e-abs-clicked" style="position:absolute;' + side + ':5px;top:4px;display:inline-block;line-height:24px;height:24px;white-space:nowrap">Privacy policy</a>';
		document.body.appendChild( f );
	} );
}

/** A short page whose body is a flex column with its footer pushed down by margin-top:auto; the theme's blocks are hidden. */
function addFlexFooter() {
	document.addEventListener( 'DOMContentLoaded', () => {
		const btn = document.querySelector( '.bfc-reopen' );
		const side = btn && /bfc--bottom-right/.test( btn.className ) ? 'right' : 'left';
		const st = document.createElement( 'style' );
		st.textContent = 'body{display:flex;flex-direction:column;min-height:100vh;margin:0}' +
			'body > :not(#bfc-banner):not(.bfc-reopen):not(.bfc-reopen-room):not(.bfc-spacer):not(script):not(style):not([id^="e2e-"]){display:none!important}';
		document.head.appendChild( st );
		const main = document.createElement( 'main' );
		main.id = 'e2e-flex-main';
		main.innerHTML = '<p style="margin:16px">A short page.</p>';
		const foot = document.createElement( 'footer' );
		foot.id = 'e2e-flex-foot';
		foot.style.cssText = 'margin-top:auto;position:relative;height:56px;padding:0';
		foot.innerHTML = '<a id="e2e-flex-link" href="#e2e-flex-clicked" style="position:absolute;' + side + ':5px;top:4px;display:inline-block;line-height:24px;height:24px;white-space:nowrap">Contact</a>';
		document.body.append( main, foot );
	} );
}

/** The page end for a theme with a 56px bar fixed at the bottom (use with addBottomBar( 56 )): body padded 56px, a last 40px block with "Before" mid-window and the last link centred on the button's corner, 4px from its top. */
function addLiftedEnd() {
	document.addEventListener( 'DOMContentLoaded', () => {
		const btn = document.querySelector( '.bfc-reopen' );
		const right = btn && /bfc--bottom-right/.test( btn.className );
		const st = document.createElement( 'style' );
		st.textContent = 'body{padding-bottom:56px!important}';
		document.head.appendChild( st );
		const wrap = document.createElement( 'div' );
		wrap.id = 'e2e-lift-wrap';
		wrap.style.cssText = 'position:relative;margin:0;padding:0;height:40px';
		const style = 'position:absolute;top:4px;display:inline-block;line-height:24px;height:24px;white-space:nowrap';
		wrap.innerHTML = '<a id="e2e-lift-before" href="#e2e-lift-before-clicked" style="' + style + '">Before</a><a id="e2e-lift-last" href="#e2e-lift-clicked" style="' + style + '">Privacy policy</a>';
		document.body.appendChild( wrap );
		const vw = document.documentElement.clientWidth;
		const left = wrap.getBoundingClientRect().left;
		const before = document.getElementById( 'e2e-lift-before' );
		const last = document.getElementById( 'e2e-lift-last' );
		before.style.left = ( vw / 2 - before.getBoundingClientRect().width / 2 - left ) + 'px';
		last.style.left = ( ( right ? vw - 38 : 38 ) - last.getBoundingClientRect().width / 2 - left ) + 'px';
	} );
}

/** 3000px of empty space and a last 56px block with one link centred on the button's corner, both just before the reopen button in the document. */
function addFarLastLink() {
	document.addEventListener( 'DOMContentLoaded', () => {
		const btn = document.querySelector( '.bfc-reopen' );
		const right = btn && /bfc--bottom-right/.test( btn.className );
		const tall = document.createElement( 'div' );
		tall.id = 'e2e-far-tall';
		tall.style.cssText = 'height:3000px;margin:0;padding:0';
		const wrap = document.createElement( 'div' );
		wrap.id = 'e2e-far-wrap';
		wrap.style.cssText = 'position:relative;margin:0;padding:0;height:56px';
		wrap.innerHTML = '<a id="e2e-far-last" href="#e2e-far-clicked" style="position:absolute;top:4px;display:inline-block;line-height:24px;height:24px;white-space:nowrap">Last link</a>';
		if ( btn ) {
			btn.before( tall, wrap );
		} else {
			document.body.append( tall, wrap );
		}
		const a = wrap.querySelector( 'a' );
		const vw = document.documentElement.clientWidth;
		a.style.left = ( ( right ? vw - 38 : 38 ) - a.getBoundingClientRect().width / 2 - wrap.getBoundingClientRect().left ) + 'px';
	} );
}

/** One second at the end of the page: drawn room changes, DOM changes to the room in the last 500ms, page height at 500 and 1000ms. */
function watchEnd() {
	return new Promise( ( resolve ) => {
		const roomEl = () => document.querySelector( '.bfc-reopen-room' );
		const drawn = () => {
			const r = roomEl();
			return r && ! r.hidden ? Math.round( r.getBoundingClientRect().height ) : 0;
		};
		let records = 0;
		const mo = new MutationObserver( ( list ) => {
			list.forEach( ( m ) => {
				const t = /** @type {Element} */ ( m.target );
				const added = Array.prototype.some.call( m.addedNodes || [], ( n ) => n.classList && n.classList.contains( 'bfc-reopen-room' ) );
				if ( added || ( t.classList && t.classList.contains( 'bfc-reopen-room' ) ) ) {
					records++;
				}
			} );
		} );
		mo.observe( document.body, { subtree: true, childList: true, attributes: true, attributeFilter: [ 'style', 'hidden' ] } );
		let last = drawn();
		let changes = 0;
		let maxRoom = last;
		let sh1 = null;
		const start = performance.now();
		window.scrollTo( { top: document.documentElement.scrollHeight, left: 0, behavior: 'instant' } );
		const tick = () => {
			const now = drawn();
			if ( now !== last ) {
				changes++;
				last = now;
			}
			maxRoom = Math.max( maxRoom, now );
			const t = performance.now() - start;
			if ( sh1 === null && t >= 500 ) {
				sh1 = document.documentElement.scrollHeight;
				records = 0;
			}
			if ( t >= 1000 ) {
				mo.disconnect();
				resolve( { changes, records, maxRoom, room: now, sh1, sh2: document.documentElement.scrollHeight } );
				return;
			}
			window.scrollTo( { top: document.documentElement.scrollHeight, left: 0, behavior: 'instant' } );
			requestAnimationFrame( tick );
		};
		requestAnimationFrame( tick );
	} );
}

const scrollToEnd = ( page ) => page.evaluate( () => window.scrollTo( { top: document.documentElement.scrollHeight, left: 0, behavior: 'instant' } ) );
const frames = ( page, n = 3 ) => page.evaluate( ( k ) => new Promise( ( r ) => {
	const f = ( i ) => ( i ? requestAnimationFrame( () => f( i - 1 ) ) : r() );
	f( k );
} ), n );

async function settled( page, probe, arg, keyOf ) {
	let lastKey = null;
	let since = 0;
	let out = null;
	await expect.poll( async () => {
		out = await page.evaluate( probe, arg );
		const key = keyOf( out );
		if ( key !== lastKey ) {
			lastKey = key;
			since = Date.now();
			return false;
		}
		return Date.now() - since >= STABLE_MS;
	}, { intervals: [ 100 ] } ).toBe( true );
	return out;
}
const linkKey = ( f ) => [ f.top, f.buttonTop, f.room, f.scrollY, f.focused ].join( '|' );
const barKey = ( g ) => [ g.buttonTop, g.barTop, g.barShown ].join( '|' );

async function choose( page ) {
	await page.route( /googletagmanager\.com|google-analytics\.com/, ( route ) => route.fulfill( { status: 200, contentType: 'text/javascript', body: '/* stub */' } ) );
	await page.goto( PAGE );
	await expect( page.locator( '#bfc-banner' ) ).toBeVisible();
	await page.locator( '[data-bfc-action="reject"]' ).click();
	await expect( page.locator( '#bfc-banner' ) ).toBeHidden();
	await expect( page.locator( '.bfc-reopen' ) ).toBeVisible();
}

test( 'Tab to a page link under the reopen button: it is scrolled wholly clear and on top at its centre', async ( { page } ) => {
	await choose( page );
	await page.evaluate( () => {
		// Room above and below, so the window can scroll the link both ways.
		const box = document.createElement( 'div' );
		box.innerHTML = '<div style="height:1200px"></div><p><a id="e2e-before" href="#e2e-before">Before link</a></p>' +
			'<p><a id="e2e-under" href="#e2e-under" style="position:relative;white-space:nowrap">Under link</a></p><div style="height:1200px"></div>';
		( document.querySelector( 'main' ) || document.body ).appendChild( box );
		const a = document.getElementById( 'e2e-under' );
		const b = document.querySelector( '.bfc-reopen' ).getBoundingClientRect();
		let r = a.getBoundingClientRect();
		a.style.left = ( ( b.left + b.width / 2 ) - ( r.left + r.width / 2 ) ) + 'px';
		r = a.getBoundingClientRect();
		window.scrollBy( { top: ( r.top + r.height / 2 ) - ( b.top + b.height / 2 ), left: 0, behavior: 'instant' } );
	} );
	const pre = await settled( page, probeLink, '#e2e-under', linkKey );
	expect( pre.sameColumn ).toBe( true );
	expect( pre.buttonOnTop, `the link starts under the button (on top: ${ pre.onTop })` ).toBe( true );
	await page.locator( '#e2e-before' ).focus();
	await page.keyboard.press( 'Tab' );
	const f = await settled( page, probeLink, '#e2e-under', linkKey );
	expect( f.focused ).toBe( true );
	expect( f.inViewport ).toBe( true );
	expect( f.linkOnTop, `on top at its centre: ${ f.onTop }` ).toBe( true );
	expect( f.overlaps, `link bottom ${ f.bottom }, button top ${ f.buttonTop }` ).toBe( false );
} );

test( 'the last link at the very end of the page, in the button\'s corner, can be scrolled clear and clicked', async ( { page } ) => {
	await page.addInitScript( addLastLink );
	await choose( page );
	await scrollToEnd( page );
	await page.waitForFunction( () => {
		const r = document.querySelector( '.bfc-reopen-room' );
		return !! r && ! r.hidden && r.getBoundingClientRect().height > 0;
	}, null, { timeout: 2000 } ).catch( () => {} );
	const end = await page.evaluate( probeEnd );
	expect.soft( end.roomShown, 'the page has room at its end' ).toBe( true );
	expect.soft( end.room, 'at most 68px' ).toBeLessThanOrEqual( 68 );
	await scrollToEnd( page );
	const f = await settled( page, probeLink, '#e2e-last', linkKey );
	expect( f.sameColumn ).toBe( true );
	expect( f.wouldBeUnder, `without the room the link's centre would be under the button (room ${ f.room })` ).toBe( true );
	expect( f.inViewport ).toBe( true );
	expect.soft( f.linkOnTop, `on top at its centre: ${ f.onTop }` ).toBe( true );
	expect.soft( f.overlaps, `link bottom ${ f.bottom }, button top ${ f.buttonTop }` ).toBe( false );
	await page.mouse.click( f.cx, f.cy );
	await expect.poll( () => page.evaluate( () => location.hash ) ).toBe( '#e2e-last-clicked' );
	await expect( page.locator( '#bfc-banner' ) ).toBeHidden();
} );

test( 'a bar pinned to the bottom of the window in the button\'s corner lifts the button above it; hidden, the button comes back', async ( { page } ) => {
	await page.addInitScript( addBottomBar, 56 );
	await choose( page );
	const g = await settled( page, probeBar, undefined, barKey );
	expect( g.barInCorner, 'the bar is under the button\'s usual place' ).toBe( true );
	expect.soft( Math.abs( g.buttonBottom - ( g.barTop - 8 ) ), `the button sits 8px above the bar (button bottom ${ g.buttonBottom }, bar top ${ g.barTop })` ).toBeLessThanOrEqual( 1 );
	expect.soft( g.linkOnTop, `the bar's link is on top (on top: ${ g.onTop })` ).toBe( true );
	await page.mouse.click( g.cx, g.cy );
	await expect.poll( () => page.evaluate( () => location.hash ) ).toBe( '#e2e-bar-clicked' );
	await expect( page.locator( '#bfc-banner' ) ).toBeHidden();
	await page.evaluate( () => {
		document.getElementById( 'e2e-bar' ).style.display = 'none';
	} );
	await expect.poll( async () => {
		const p = await page.evaluate( probeBar );
		return Math.abs( p.buttonBottom - ( p.vh - 16 ) ) <= 1;
	}, { message: 'the button is back down, 16px from the bottom' } ).toBe( true );
} );

test( 'a footer attached to the bottom of the page: the room does not grow, the page height settles, nothing loops', async ( { page } ) => {
	await page.addInitScript( addAbsoluteFooter );
	await choose( page );
	const pre = await page.evaluate( probeLink, '#e2e-abs-link' );
	expect( pre.sameColumn, 'the footer link is in the button\'s column' ).toBe( true );
	const w = await page.evaluate( watchEnd );
	expect( w.changes, `room changes ${ w.changes }` ).toBeLessThanOrEqual( 2 );
	expect( w.records, 'nothing touches the room in the last 500ms' ).toBe( 0 );
	expect( w.sh2, `page height ${ w.sh1 } then ${ w.sh2 }` ).toBe( w.sh1 );
	expect( w.maxRoom ).toBeLessThanOrEqual( 68 );
	expect( w.room, 'no room is kept' ).toBe( 0 );
} );

test( 'a short page whose body is a flex column: the footer does not move as the window resizes', async ( { page } ) => {
	await choose( page );
	await page.addInitScript( addFlexFooter );
	await page.goto( PAGE );
	await expect( page.locator( '#e2e-flex-foot' ) ).toBeVisible();
	await expect( page.locator( '.bfc-reopen' ) ).toBeVisible();
	const probeFoot = () => {
		const f = document.getElementById( 'e2e-flex-foot' ).getBoundingClientRect();
		const a = document.getElementById( 'e2e-flex-link' ).getBoundingClientRect();
		const b = document.querySelector( '.bfc-reopen' ).getBoundingClientRect();
		const room = document.querySelector( '.bfc-reopen-room' );
		return {
			gap: Math.round( document.documentElement.clientHeight - f.bottom ),
			sameColumn: a.right > b.left && a.left < b.right,
			roomShown: !! room && ! room.hidden && room.getBoundingClientRect().height > 0,
		};
	};
	const first = await settled( page, probeFoot, undefined, ( p ) => [ p.gap, p.roomShown ].join( '|' ) );
	expect( first.sameColumn ).toBe( true );
	expect.soft( first.roomShown, 'no room on this page' ).toBe( false );
	const gaps = [ first.gap ];
	const rooms = [ first.roomShown ];
	for ( let i = 0; i < 5; i++ ) {
		await page.setViewportSize( { width: 1280, height: i % 2 === 0 ? 680 : 720 } );
		await frames( page, 4 );
		const p = await page.evaluate( probeFoot );
		gaps.push( p.gap );
		rooms.push( p.roomShown );
	}
	expect( gaps.every( ( g ) => Math.abs( g - gaps[ 0 ] ) <= 1 ), `gaps ${ gaps.join( ', ' ) }` ).toBe( true );
	expect( rooms.every( ( r ) => r === false ), `rooms ${ rooms.join( ', ' ) }` ).toBe( true );
} );

test( 'a mouse click on a wide control in the button\'s band does not scroll the page, and the click lands', async ( { page } ) => {
	await choose( page );
	await page.evaluate( () => {
		const box = document.createElement( 'div' );
		box.innerHTML = '<div style="height:1200px"></div><button id="e2e-wide" type="button" style="display:block;position:relative;height:40px;margin:0;padding:0">Load more</button><div style="height:1200px"></div>';
		( document.querySelector( 'main' ) || document.body ).appendChild( box );
		const w = document.getElementById( 'e2e-wide' );
		const r0 = w.getBoundingClientRect();
		w.style.width = document.documentElement.clientWidth + 'px';
		w.style.left = ( -r0.left ) + 'px';
		window.e2eClick = { down: null, up: null, clicked: false };
		document.addEventListener( 'mousedown', () => {
			window.e2eClick.down = window.pageYOffset;
		}, true );
		document.addEventListener( 'mouseup', () => {
			window.e2eClick.up = window.pageYOffset;
		}, true );
		w.addEventListener( 'click', () => {
			window.e2eClick.clicked = true;
		} );
		const b = document.querySelector( '.bfc-reopen' ).getBoundingClientRect();
		const r = w.getBoundingClientRect();
		window.scrollBy( { top: ( r.top + r.height / 2 ) - ( b.top + b.height / 2 ), left: 0, behavior: 'instant' } );
	} );
	const pre = await settled( page, () => {
		const w = document.getElementById( 'e2e-wide' ).getBoundingClientRect();
		const b = document.querySelector( '.bfc-reopen' ).getBoundingClientRect();
		const right = /bfc--bottom-right/.test( document.querySelector( '.bfc-reopen' ).className );
		// The half away from the button.
		const x = document.documentElement.clientWidth * ( right ? 0.25 : 0.75 );
		const y = w.top + w.height / 2;
		const hit = document.elementFromPoint( x, y );
		return {
			overlaps: ! ( w.right <= b.left || w.left >= b.right || w.bottom <= b.top || w.top >= b.bottom ),
			onTop: !! hit && hit.id === 'e2e-wide',
			x, y, top: w.top,
		};
	}, undefined, ( p ) => String( p.top ) );
	expect( pre.overlaps, 'the wide control runs under the button' ).toBe( true );
	expect( pre.onTop, 'the wide control is on top where the visitor clicks' ).toBe( true );
	await page.mouse.move( pre.x, pre.y );
	await page.mouse.down();
	await frames( page, 3 );
	await page.mouse.up();
	const c = await page.evaluate( () => window.e2eClick );
	expect( c.up, `no scroll between mousedown (${ c.down }) and mouseup (${ c.up })` ).toBe( c.down );
	expect( c.clicked, 'the click lands on the wide control' ).toBe( true );
} );

test( 'a box pinned in the button\'s corner taller than half the window does not lift the button', async ( { page } ) => {
	await page.addInitScript( addBottomBar, 400 );
	await choose( page );
	const g = await settled( page, probeBar, undefined, barKey );
	expect( g.barInCorner ).toBe( true );
	expect( g.vh - g.barTop ).toBeGreaterThan( g.vh / 2 );
	expect( Math.abs( g.buttonBottom - ( g.vh - 16 ) ), `button bottom ${ g.buttonBottom }, window ${ g.vh }` ).toBeLessThanOrEqual( 1 );
} );

test( 'with the button lifted above a pinned bar, the page\'s last link just above the bar can be reached by keyboard and by mouse', async ( { page } ) => {
	await page.addInitScript( addBottomBar, 56 );
	await page.addInitScript( addLiftedEnd );
	await choose( page );
	await scrollToEnd( page );
	await page.waitForFunction( () => {
		const r = document.querySelector( '.bfc-reopen-room' );
		return !! r && ! r.hidden && r.getBoundingClientRect().height > 0;
	}, null, { timeout: 2000 } ).catch( () => {} );
	await scrollToEnd( page );
	const g = await settled( page, probeBar, undefined, barKey );
	const pre = await settled( page, probeLink, '#e2e-lift-last', linkKey );
	expect( g.barInCorner, 'the bar is under the button\'s usual place' ).toBe( true );
	expect( Math.abs( g.buttonBottom - ( g.barTop - 8 ) ), `the button is lifted 8px above the bar (button bottom ${ g.buttonBottom }, bar top ${ g.barTop })` ).toBeLessThanOrEqual( 1 );
	expect( pre.sameColumn ).toBe( true );
	expect( pre.wouldBeUnder, `without the room the link's centre would be under the lifted button (room ${ pre.room })` ).toBe( true );
	const homeTop = g.vh - 16 - ( g.buttonBottom - g.buttonTop );
	expect( pre.bottom + pre.room, `without the room the link would end above the button's usual place (usual top ${ homeTop })` ).toBeLessThanOrEqual( homeTop + 0.5 );
	await page.locator( '#e2e-lift-before' ).focus();
	await page.keyboard.press( 'Tab' );
	const f = await settled( page, probeLink, '#e2e-lift-last', linkKey );
	expect( f.focused ).toBe( true );
	expect( f.inViewport ).toBe( true );
	expect.soft( f.overlaps, `link bottom ${ f.bottom }, button top ${ f.buttonTop }, room ${ f.room }` ).toBe( false );
	expect.soft( f.linkOnTop, `on top at its centre: ${ f.onTop }` ).toBe( true );
	await page.mouse.click( f.cx, f.cy );
	await expect.poll( () => page.evaluate( () => location.hash ) ).toBe( '#e2e-lift-clicked' );
	await expect( page.locator( '#bfc-banner' ) ).toBeHidden();
} );

test( 'a keyboard jump from the top of a long page to its last link in the button\'s corner leaves it wholly clear and on top', async ( { page } ) => {
	await page.addInitScript( addFarLastLink );
	await choose( page );
	// A returning visitor: nothing clicked on this page view, so Shift+Tab starts from the end.
	await page.goto( PAGE );
	await expect( page.locator( '.bfc-reopen' ) ).toBeVisible();
	await page.evaluate( () => window.scrollTo( { top: 0, left: 0, behavior: 'instant' } ) );
	await frames( page );
	const top = await page.evaluate( () => {
		const root = document.documentElement;
		const room = document.querySelector( '.bfc-reopen-room' );
		return {
			far: root.scrollHeight - window.pageYOffset - root.clientHeight > 2 * root.clientHeight,
			roomShown: !! room && ! room.hidden && room.getBoundingClientRect().height > 0,
		};
	} );
	expect( top.far, 'the end is more than two window heights away' ).toBe( true );
	expect( top.roomShown, 'no room yet' ).toBe( false );
	await page.keyboard.press( 'Shift+Tab' );
	const onButton = await page.evaluate( () => ( {
		focused: !! document.activeElement && document.activeElement.classList.contains( 'bfc-reopen' ),
		scrollY: window.pageYOffset,
	} ) );
	expect( onButton.focused, 'the first Shift+Tab focuses the reopen button' ).toBe( true );
	expect( onButton.scrollY, 'the page does not scroll' ).toBe( 0 );
	await page.keyboard.press( 'Shift+Tab' );
	const f = await settled( page, probeLink, '#e2e-far-last', linkKey );
	expect( f.focused ).toBe( true );
	expect( f.sameColumn ).toBe( true );
	expect( f.wouldBeUnder, `without the room the link's centre would be under the button (room ${ f.room })` ).toBe( true );
	expect( f.inViewport ).toBe( true );
	expect( f.overlaps, `link bottom ${ f.bottom }, button top ${ f.buttonTop }, room ${ f.room }` ).toBe( false );
	expect( f.linkOnTop, `on top at its centre: ${ f.onTop }` ).toBe( true );
} );
