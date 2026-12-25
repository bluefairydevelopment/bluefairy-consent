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

/*
 * Local copy of wp-testkit suites/consent/tests/08-message-update.spec.js
 * (T-08-1 to T-08-3, WPMAP-591 cure). Planted breaks, in includes/Settings.php:
 * - T-08-1: in upgrade() delete `unset( $saved['message'] );`: red at "the
 *   banner shows the new wording".
 * - T-08-2: in upgrade() replace `in_array( $saved['message'],
 *   self::OLD_MESSAGES, true )` with `str_starts_with( (string)
 *   $saved['message'], 'We use cookies' )`: red at "the edited message is
 *   shown as written".
 * - T-08-3: put back "... is available under Cookie list, and you can change
 *   your mind at any time.": red at "the sentence about changing your mind
 *   names the reopen control".
 * T-08-1 and T-08-2 need wp-cli on the rig (WP_TEST_PATH) to store the
 * settings as 1.2.0 did.
 */
const OLD_EN = 'We use cookies to run this site and, with your permission, to measure how it is used. We use Google Consent Mode, which tells Google tags what you have chosen. Choose Accept All to allow analytics cookies or Reject All to decline everything that is not essential. A list of all the cookies we use is available in Cookie settings, where you can change your mind at any time.';
const WP_PATH = process.env.WP_TEST_PATH || '';

/** Run PHP inside WordPress on the rig; $in is the JSON payload. */
function wpEval( php, payload ) {
	const { execFileSync } = require( 'child_process' );
	const fs = require( 'fs' );
	const os = require( 'os' );
	const path = require( 'path' );
	const file = path.join( os.tmpdir(), `bfc-msg-${ process.pid }-${ Date.now() }.php` );
	fs.writeFileSync( file, `<?php\n$in = json_decode(base64_decode("${ Buffer.from( JSON.stringify( payload || null ) ).toString( 'base64' ) }"), true); ${ php }\n` );
	try {
		return execFileSync( 'wp', [ '--path=' + WP_PATH, 'eval-file', file ], { encoding: 'utf8' } ).trim();
	} finally {
		fs.unlinkSync( file );
	}
}

/** Settings as 1.2.0 stored them on Save, and the update marker cleared. Nothing with plugins loaded may boot WordPress before the page load: the first such request runs the update. */
function plantAs120( message ) {
	expect( wpEval( '$s = BlueFairy\\Consent\\Settings::all(); $s["message"] = $in["m"]; update_option("bfconsent_settings", $s); delete_option("bfconsent_db_version"); echo "planted";', { m: message } ) ).toBe( 'planted' );
}

async function readMessage( page ) {
	await page.route( /googletagmanager\.com|google-analytics\.com/, ( route ) => route.fulfill( { status: 200, contentType: 'text/javascript', body: '/* stub */' } ) );
	await page.goto( BASE + '/' );
	await expect( page.locator( '#bfc-banner' ) ).toBeVisible();
	return ( await page.locator( '#bfc-banner .bfc-message' ).innerText() ).replace( /\s+/g, ' ' ).trim();
}

test.describe( 'after an update from 1.2.0 (rig only)', () => {
	test.beforeAll( () => {
		test.skip( ! WP_PATH || process.env.BFC_LIVE === '1', 'rig only (WP_TEST_PATH)' );
	} );
	test.afterAll( () => {
		if ( WP_PATH && process.env.BFC_LIVE !== '1' ) {
			wpEval( 'delete_option("bfconsent_settings");' );
		}
	} );

	test( 'T-08-1 the old default stored word for word shows the new wording', async ( { page } ) => {
		plantAs120( OLD_EN );
		const message = await readMessage( page );
		expect( message, `the banner shows the new wording; it reads "${ message }"` ).toContain( 'A list of all the cookies we use is available under Cookie list.' );
		expect( message ).not.toContain( 'available in Cookie settings' );
		// It stays done. Read with plugins skipped so this read cannot run the
		// update itself (kit T-08-1, cure 2). Planted break: delete the last line
		// of Settings::upgrade(); red at "the update recorded 1.3.1".
		const { execFileSync } = require( 'child_process' );
		const cli = ( ...a ) => {
			try {
				return execFileSync( 'wp', [ '--path=' + WP_PATH, '--skip-plugins', ...a ], { encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'pipe' ] } ).trim();
			} catch ( e ) {
				return '';
			}
		};
		const raw = JSON.parse( cli( 'option', 'get', 'bfconsent_settings', '--format=json' ) || '{}' );
		expect( Object.prototype.hasOwnProperty.call( raw, 'message' ), 'the stored option no longer holds a message' ).toBe( false );
		expect( cli( 'option', 'get', 'bfconsent_db_version' ), 'the update recorded 1.3.1' ).toBe( '1.3.1' );
	} );

	test( 'T-08-2 a message one character off the old default is kept', async ( { page } ) => {
		const edited = OLD_EN.replace( /at any time\.$/, 'at any time!' );
		plantAs120( edited );
		expect( await readMessage( page ), 'the edited message is shown as written' ).toBe( edited );
	} );
} );

test( 'T-08-3 the default message names the control that reopens your choices, and that control reopens them', async ( { page } ) => {
	const message = await readMessage( page );
	const sentence = message.split( /(?<=[.!?])\s+/ ).find( ( s ) => /change your mind/i.test( s ) ) || '';
	expect( sentence, `the message has a sentence about changing your mind: "${ message }"` ).not.toBe( '' );
	await page.locator( '#bfc-banner [data-bfc-action="reject"]' ).click();
	const reopen = page.locator( '.bfc-reopen' );
	await expect( reopen ).toBeVisible();
	const name = ( ( await reopen.getAttribute( 'aria-label' ) ) || '' ).trim();
	expect( name ).not.toBe( '' );
	expect( sentence.includes( name ), `the sentence about changing your mind names the reopen control "${ name }"; it reads "${ sentence }"` ).toBe( true );
	await reopen.click();
	await expect( page.locator( '#bfc-banner' ) ).toBeVisible();
} );

/*
 * Local copy of wp-testkit suites/consent/tests/11-message-as-written.spec.js
 * (T-11-1, WPMAP-543 cure 3). The kit saves through the real settings form;
 * this copy has no admin login, so it hands the plugin's own
 * Settings::sanitize() what the form posts: every setting as the screen
 * shows it, the message with only the "change your mind" sentence deleted.
 * Planted break: in includes/Settings.php, Settings::all(), drop
 * `&& empty( $saved[ self::MESSAGE_AS_WRITTEN ] )`: red at "no
 * change-your-mind sentence".
 */
test.describe( 'a deleted change-your-mind sentence (rig only)', () => {
	test.beforeAll( () => {
		test.skip( ! WP_PATH || process.env.BFC_LIVE === '1', 'rig only (WP_TEST_PATH)' );
	} );
	test.afterAll( () => {
		if ( WP_PATH && process.env.BFC_LIVE !== '1' ) {
			wpEval( 'delete_option("bfconsent_settings");' );
		}
	} );

	test( 'T-11-1 the owner deletes only the change-your-mind sentence and saves; the visitor reads the message without it', async ( { page } ) => {
		const saved = wpEval( 'delete_option("bfconsent_settings"); $s = BlueFairy\\Consent\\Settings::all(); $sentence = " " . BlueFairy\\Consent\\Settings::reopen_sentence( (string) $s["settings_label"] ); if ( ! str_ends_with( (string) $s["message"], $sentence ) ) { echo "NO SENTENCE ON THE SCREEN"; return; } $s["message"] = substr( (string) $s["message"], 0, -strlen( $sentence ) ); update_option( "bfconsent_settings", BlueFairy\\Consent\\Settings::sanitize( $s ) ); echo $s["message"];' );
		expect( saved, 'the screen showed the sentence' ).not.toBe( 'NO SENTENCE ON THE SCREEN' );
		const message = await readMessage( page );
		expect( message, 'no change-your-mind sentence' ).not.toContain( 'change your mind' );
		expect( message, 'the message is shown exactly as saved' ).toBe( saved.replace( /\s+/g, ' ' ).trim() );
	} );
} );
