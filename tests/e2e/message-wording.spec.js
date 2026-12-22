// @ts-check
/**
 * Message wording (WPMAP-591). Local copy of wp-testkit
 * suites/consent/tests/07-message-wording.spec.js. Run on the rig:
 *   BFC_BASE=https://wp-testing.test npx playwright test -c tests/e2e message-wording
 *
 * The site must have BlueFairy Consent active with its default message and the
 * reopen button on. docs/FEATURES.md promises that the default message tells
 * visitors the list of all cookies is under Cookie list in the banner. A
 * visitor reads the sentence about the list, looks for the control it names and
 * opens it: the sentence names exactly one control visible in the banner, not
 * the reopen control (Cookie settings, hidden while the banner is open), and
 * clicking the named control shows the cookie table.
 *
 * Planted break: in includes/Settings.php put back the old default "...is
 * available in Cookie settings, where you can change your mind at any time."
 * The assertion "the sentence about the cookie list names one control in the
 * banner" goes red (it names none), and so does "it does not name the reopen
 * control".
 */
const { test, expect } = require( '@playwright/test' );

const BASE = process.env.BFC_BASE || 'https://wp-testing.test';

/** Every element a visitor can operate, in document order. */
const CONTROLS = 'a[href], button, summary, input, select, textarea, [role="button"]';

test( 'the default message names the banner control that opens the cookie list, and that control opens it', async ( { page } ) => {
	await page.route( /googletagmanager\.com|google-analytics\.com/, ( route ) => route.fulfill( { status: 200, contentType: 'text/javascript', body: '/* stub */' } ) );
	await page.goto( BASE + '/' );
	const banner = page.locator( '#bfc-banner' );
	await expect( banner ).toBeVisible();

	const message = ( await banner.locator( '.bfc-message' ).innerText() ).replace( /\s+/g, ' ' ).trim();
	const sentence = message.split( /(?<=[.!?])\s+/ ).find( ( s ) => /list of all the cookies/i.test( s ) ) || '';
	expect( sentence, `the message has a sentence about the list of all cookies: "${ message }"` ).not.toBe( '' );

	const seen = await page.evaluate( ( sel ) => {
		const b = /** @type {HTMLElement} */ ( document.getElementById( 'bfc-banner' ) );
		const vw = window.innerWidth;
		const vh = window.innerHeight;
		const controls = Array.from( b.querySelectorAll( sel ) ).map( ( el, i ) => {
			const r = el.getBoundingClientRect();
			const cs = getComputedStyle( el );
			const visible = el.getClientRects().length > 0 && cs.visibility !== 'hidden' && cs.display !== 'none' &&
				r.width > 0 && r.height > 0 && r.bottom > 0 && r.right > 0 && r.top < vh && r.left < vw;
			const name = ( el.getAttribute( 'aria-label' ) || /** @type {HTMLElement} */ ( el ).innerText || el.textContent || '' ).replace( /\s+/g, ' ' ).trim();
			return { i, name, visible };
		} );
		const reopen = document.querySelector( '.bfc-reopen' );
		return { controls, reopen: reopen ? ( reopen.getAttribute( 'aria-label' ) || '' ).trim() : '' };
	}, CONTROLS );

	const visible = seen.controls.filter( ( c ) => c.visible && c.name );
	const named = visible.filter( ( c ) => sentence.includes( c.name ) );
	expect( named.map( ( c ) => c.name ), `the sentence about the cookie list names one control in the banner; it reads "${ sentence }"; the banner shows ${ JSON.stringify( visible.map( ( c ) => c.name ) ) }` ).toHaveLength( 1 );
	expect( seen.reopen, 'the reopen control has a label' ).not.toBe( '' );
	expect( sentence.includes( seen.reopen ), `it does not name the reopen control "${ seen.reopen }", which is not in the banner` ).toBe( false );

	const control = banner.locator( CONTROLS ).nth( named[ 0 ].i );
	await expect( control, `"${ named[ 0 ].name }" is visible` ).toBeVisible();
	await expect( control ).toHaveText( named[ 0 ].name );

	const table = banner.locator( 'table' );
	await expect( table, 'the cookie list is closed before the visitor opens it' ).toBeHidden();
	await control.click();
	await expect( table, `clicking "${ named[ 0 ].name }" shows the cookie list` ).toBeVisible();
	await expect( table.locator( 'tbody' ) ).toContainText( 'bfc_consent' );
} );
