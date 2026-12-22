// @ts-check
/**
 * BlueFairy Consent: the floating settings button keeps page links clear
 * (WPMAP-588), in the position the site is set to. Runs against any site with
 * the banner and the floating button on (no WP-CLI needed):
 *   BFC_BASE=https://wp-testing.test BFC_PAGE=/ npx playwright test -c tests/e2e reopen-button
 * The links are added to the page by the test. The rig certifies the same
 * promises in both corners, and that nothing is added while the banner is
 * open, with the button off or with an empty corner, in wp-testkit's
 * suites/consent/tests/05-reopen-button.spec.js (T-05), whose probes below
 * are copied from: keep them in step.
 *
 * Planted breaks (consent.js), as in T-05:
 * - Tab test: in the focusin listener put back `var b = banner();` and
 *   `if ( ! b || b.hidden || ...`; predicted red: linkOnTop and overlaps
 *   after the Tab.
 * - Last link: in updateReserve() replace `room = px ? shortfall( px, r ) : 0;`
 *   with `room = 0;`; predicted red: linkOnTop and the click's hash.
 */
const { test, expect } = require( '@playwright/test' );

const BASE = process.env.BFC_BASE || 'https://wp-testing.test';
const PAGE = BASE + ( process.env.BFC_PAGE || '/' );

test.use( { viewport: { width: 1280, height: 720 } } );

/** The link's box against the reopen button's, and what is on top at the link's centre. */
function probeLink( sel ) {
	const a = document.querySelector( sel );
	const btn = document.querySelector( '.bfc-reopen' );
	const vw = document.documentElement.clientWidth;
	const vh = document.documentElement.clientHeight;
	const r = a.getBoundingClientRect();
	const b = btn.getBoundingClientRect();
	const cx = r.left + r.width / 2;
	const cy = r.top + r.height / 2;
	const hit = document.elementFromPoint( cx, cy );
	return {
		focused: document.activeElement === a,
		buttonShown: ! btn.hidden && b.width > 0 && b.height > 0,
		sameColumn: r.right > b.left && r.left < b.right,
		inViewport: r.top >= -0.5 && r.left >= -0.5 && r.bottom <= vh + 0.5 && r.right <= vw + 0.5,
		linkOnTop: !! hit && ( hit === a || a.contains( hit ) ),
		buttonOnTop: !! hit && btn.contains( hit ),
		onTop: hit ? hit.tagName.toLowerCase() + ( hit.id ? '#' + hit.id : '' ) : 'nothing',
		overlaps: ! ( r.right <= b.left || r.left >= b.right || r.bottom <= b.top || r.top >= b.bottom ),
		cx, cy, top: r.top, bottom: r.bottom, buttonTop: b.top,
	};
}

/** At DOMContentLoaded (before the plugin starts), a last block with one link in the button's corner column. */
function addLastLink() {
	document.addEventListener( 'DOMContentLoaded', () => {
		const wrap = document.createElement( 'div' );
		wrap.style.cssText = 'position:relative;margin:0;padding:0;height:32px';
		wrap.innerHTML = '<a id="e2e-last" href="#e2e-last-clicked" style="position:absolute;top:4px;white-space:nowrap">Last link</a>';
		document.body.appendChild( wrap );
		const a = wrap.querySelector( 'a' );
		const btn = document.querySelector( '.bfc-reopen' );
		const right = btn && /bfc--bottom-right/.test( btn.className );
		const vw = document.documentElement.clientWidth;
		const w = a.getBoundingClientRect().width;
		a.style.left = ( ( right ? vw - 16 - w : 16 ) - wrap.getBoundingClientRect().left ) + 'px';
	} );
}

const settle = ( page ) => page.evaluate( () => new Promise( ( r ) => requestAnimationFrame( () => requestAnimationFrame( r ) ) ) );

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
	await settle( page );
	const pre = await page.evaluate( probeLink, '#e2e-under' );
	expect( pre.sameColumn ).toBe( true );
	expect( pre.buttonOnTop, `the link starts under the button (on top: ${ pre.onTop })` ).toBe( true );
	await page.locator( '#e2e-before' ).focus();
	await page.keyboard.press( 'Tab' );
	await settle( page );
	const f = await page.evaluate( probeLink, '#e2e-under' );
	expect( f.focused ).toBe( true );
	expect( f.inViewport ).toBe( true );
	expect( f.linkOnTop, `on top at its centre: ${ f.onTop }` ).toBe( true );
	expect( f.overlaps, `link bottom ${ f.bottom }, button top ${ f.buttonTop }` ).toBe( false );
} );

test( 'the last link at the very end of the page, in the button\'s corner, can be scrolled clear and clicked', async ( { page } ) => {
	await page.addInitScript( addLastLink );
	await choose( page );
	await page.evaluate( () => window.scrollTo( { top: document.documentElement.scrollHeight, left: 0, behavior: 'instant' } ) );
	await settle( page );
	const f = await page.evaluate( probeLink, '#e2e-last' );
	expect( f.sameColumn ).toBe( true );
	expect( f.inViewport ).toBe( true );
	expect( f.linkOnTop, `on top at its centre: ${ f.onTop }` ).toBe( true );
	expect( f.overlaps, `link bottom ${ f.bottom }, button top ${ f.buttonTop }` ).toBe( false );
	await page.mouse.click( f.cx, f.cy );
	await expect.poll( () => page.evaluate( () => location.hash ) ).toBe( '#e2e-last-clicked' );
	await expect( page.locator( '#bfc-banner' ) ).toBeHidden();
} );
