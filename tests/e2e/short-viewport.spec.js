// @ts-check
/**
 * BlueFairy Consent on short screens (WPMAP-543), in the banner position the site is
 * set to. Runs against any site with the banner (no WP-CLI needed):
 *   BFC_BASE=https://wp-testing.test BFC_PAGE=/a-long-page/ npx playwright test -c tests/e2e short-viewport
 * BFC_PAGE must be a page with links in its content; the names below are the
 * default texts and need a privacy policy URL set (the banner then has that
 * link). The rig certifies the same promises in every position, on a fixture
 * page, in wp-testkit's suites/consent (T-04), whose helpers/short-viewport.js
 * the probes below are copied from: keep them in step.
 * The phone cases at the end set the banner message through the plugin's
 * settings, so they need wp-cli (WP_TEST_PATH, rig only) and put the
 * settings back afterwards.
 */
const { test, expect } = require( '@playwright/test' );
const { execFileSync } = require( 'child_process' );
const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );

const BASE = process.env.BFC_BASE || 'https://wp-testing.test';
const PAGE = BASE + ( process.env.BFC_PAGE || '/' );
const SIZES = [
	{ name: '320x256', width: 320, height: 256 },
	{ name: '341x165', width: 341, height: 165 },
	{ name: '740x360', width: 740, height: 360 },
	{ name: '1366x657', width: 1366, height: 657, buttonsInView: true },
	{ name: '360x512', width: 360, height: 512, buttonsInView: true },
];
const capFor = ( height, width ) => ( width < height && height > 480 ? height - 64 : Math.max( height * 0.5, height - 240 ) );
const CONTROLS = [ 'Privacy policy', 'Cookie list', 'Reject All', 'Accept All' ];

/** Geometry of the open banner and what the visitor sees at its top and above it. */
function probeBanner() {
  const b = document.getElementById('bfc-banner');
  const vw = document.documentElement.clientWidth;
  const vh = document.documentElement.clientHeight;
  const br = b.getBoundingClientRect();
  const cs = getComputedStyle(b);
  const inBanner = (x, y) => { const e = document.elementFromPoint(x, y); return !!e && b.contains(e); };
  const above = document.elementFromPoint(vw / 2, br.top / 2);
  const title = document.getElementById('bfc-title');
  const tr = title.getBoundingClientRect();
  const titleHit = document.elementFromPoint(tr.left + Math.min(20, tr.width / 2), tr.top + tr.height / 2);
  const msg = b.querySelector('.bfc-message');
  const mr = msg.getBoundingClientRect();
  const line = parseFloat(getComputedStyle(msg).lineHeight) || 22;
  const msgHit = document.elementFromPoint(mr.left + 4, mr.top + line / 2);
  // The banner's visible box: inside its border.
  const vis = { top: br.top + b.clientTop, bottom: br.top + b.clientTop + b.clientHeight };
  return {
    vw, vh,
    top: br.top, bottom: br.bottom, left: br.left, right: br.right, height: br.height,
    maxHeight: parseFloat(cs.maxHeight), overflowY: cs.overflowY, scrollTop: b.scrollTop,
    scrollable: b.scrollHeight > b.clientHeight + 1,
    aboveIsPage: !!above && !b.contains(above) && above !== document.documentElement,
    bottomEdgeIsBanner: inBanner((br.left + br.right) / 2, br.bottom - 4),
    titleVisible: tr.top >= vis.top - 0.5 && tr.bottom <= vis.bottom + 0.5 && !!titleHit && title.contains(titleHit),
    messageStartVisible: mr.top + line <= vis.bottom + 0.5 && !!msgHit && msg.contains(msgHit),
    buttons: b.querySelectorAll('.bfc-actions .bfc-btn:not([hidden])').length,
    more: b.classList.contains('bfc--more'),
    edgeLine: /inset/.test(cs.boxShadow),
    // Every action button wholly inside the visible box (the laptop and phone sizes promise this).
    buttonsVisible: Array.prototype.every.call(b.querySelectorAll('.bfc-actions .bfc-btn:not([hidden])'), (btn) => {
      const r = btn.getBoundingClientRect();
      const hit = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
      return r.top >= vis.top - 0.5 && r.bottom <= vis.bottom + 0.5 && !!hit && btn.contains(hit);
    }),
  };
}

/**
 * The control that has keyboard focus: its name, whether it is in the
 * banner, and whether the visitor can see all of it.
 */
function probeFocus() {
  const el = document.activeElement;
  const b = document.getElementById('bfc-banner');
  if (!el || el === document.body || el === document.documentElement) return { none: true };
  const vw = document.documentElement.clientWidth;
  const vh = document.documentElement.clientHeight;
  const box = el.getBoundingClientRect();
  // Inside the banner the focus outline must show too: grow the box by it.
  // A Pro switch draws its ring on the track beside the (invisible) input.
  const track = el.matches('.bfc-switch input') ? el.parentElement.querySelector('.bfc-switch__track') : null;
  const cs = getComputedStyle(track || el);
  const ring = b.contains(el) && cs.outlineStyle !== 'none' ? Math.max(0, (parseFloat(cs.outlineWidth) || 0) + (parseFloat(cs.outlineOffset) || 0)) : 0;
  const r = { top: box.top - ring, bottom: box.bottom + ring, left: box.left - ring, right: box.right + ring, width: box.width, height: box.height };
  const lb = el.getAttribute('aria-labelledby');
  const name = (lb && document.getElementById(lb) ? document.getElementById(lb).textContent : (el.getAttribute('aria-label') || el.textContent || '')).trim().replace(/\s+/g, ' ');
  const cx = box.left + box.width / 2;
  const cy = box.top + box.height / 2;
  const hit = document.elementFromPoint(cx, cy);
  const centerSeen = !!hit && (hit === el || el.contains(hit));
  // What is on top at the centre when it is not the control itself: the banner
  // (a defect this suite looks for) or something of the page's own, such as a
  // theme's closed off-canvas drawer that still takes focus (not the plugin's).
  const bannerOnTop = !!hit && !centerSeen && b.contains(hit);
  const onTop = !hit ? 'nothing' : hit.tagName.toLowerCase() + (hit.id ? '#' + hit.id : '') + (typeof hit.className === 'string' && hit.className.trim() ? '.' + hit.className.trim().split(/\s+/).join('.') : '');
  const inViewport = r.top >= -0.5 && r.left >= -0.5 && r.bottom <= vh + 0.5 && r.right <= vw + 0.5;
  const inside = b.contains(el);
  const open = !b.hidden;
  const br = b.getBoundingClientRect();
  let whole;
  if (inside) {
    // A banner control must be wholly inside the banner's visible box.
    const top = br.top + b.clientTop;
    whole = r.top >= top - 0.5 && r.bottom <= top + b.clientHeight + 0.5 && r.left >= br.left - 0.5 && r.right <= br.right + 0.5;
  } else {
    // A page control must not be under the open banner at all, unless it is
    // taller than half the window (then only its centre must show).
    const overlaps = open && !(r.right <= br.left || r.left >= br.right || r.bottom <= br.top || r.top >= br.bottom);
    whole = !overlaps || r.height > vh / 2;
  }
  return { none: false, tag: el.tagName.toLowerCase(), name, inside, centerSeen, bannerOnTop, onTop, inViewport, whole, top: r.top, bottom: r.bottom, bannerTop: br.top };
}

/**
 * What a phone visitor reads and presses: the smallest text size among the
 * title, the message, the Cookie list toggle and the buttons; the title's,
 * the message's and the largest button's text size; the smallest button box;
 * the message's length as shown; and the Cookie list table (whether the list
 * is open, its cells, how many are drawn, and the smallest text size among
 * them and the cookie names in them).
 */
function probeCompact() {
  const b = document.getElementById('bfc-banner');
  const font = (e) => parseFloat(getComputedStyle(e).fontSize);
  const btns = Array.prototype.slice.call(b.querySelectorAll('.bfc-actions .bfc-btn:not([hidden])'));
  const texts = [b.querySelector('#bfc-title'), b.querySelector('.bfc-message'), b.querySelector('.bfc-cookies summary')].concat(btns).filter(Boolean);
  const boxes = btns.map((e) => e.getBoundingClientRect());
  const details = b.querySelector('details.bfc-cookies');
  const cells = Array.prototype.slice.call(b.querySelectorAll('.bfc-cookies table th, .bfc-cookies table td'));
  const cellTexts = cells.concat(Array.prototype.slice.call(b.querySelectorAll('.bfc-cookies table code')));
  return {
    texts: texts.length,
    minFont: Math.min.apply(null, texts.map(font)),
    titleFont: font(b.querySelector('#bfc-title')),
    messageFont: font(b.querySelector('.bfc-message')),
    maxButtonFont: Math.max.apply(null, btns.map(font)),
    buttons: btns.length,
    minButtonWidth: Math.min.apply(null, boxes.map((r) => r.width)),
    minButtonHeight: Math.min.apply(null, boxes.map((r) => r.height)),
    messageLength: b.querySelector('.bfc-message').textContent.length,
    cookiesOpen: !!details && details.open,
    cells: cells.length,
    cellsShown: cells.filter((e) => e.getClientRects().length > 0).length,
    minCellFont: cellTexts.length ? Math.min.apply(null, cellTexts.map(font)) : 0,
  };
}

/** Mark the first page link whose centre the open banner covers when the page loads; return its text. */
function markCoveredLink() {
  const b = document.getElementById('bfc-banner');
  const br = b.getBoundingClientRect();
  const links = Array.prototype.filter.call(document.querySelectorAll('a[href]'), (a) => !b.contains(a) && a.getClientRects().length);
  const target = links.find((a) => {
    const r = a.getBoundingClientRect();
    const cx = r.left + r.width / 2;
    const cy = r.top + r.height / 2;
    return r.width > 0 && r.height > 0 && cx > br.left && cx < br.right && cy > br.top && cy < br.bottom;
  });
  if (!target) return null;
  target.setAttribute('data-e2e-covered', '1');
  return target.textContent.trim();
}

/**
 * Mark a page link under the open banner. On a short screen the banner's top
 * half may show only the site header and the title at scroll top, so when no
 * link is under it the page is scrolled (instantly) until the first link
 * below the banner's top edge sits at the banner's middle.
 */
async function coverLink(page) {
  const first = await page.evaluate(markCoveredLink);
  if (first) return first;
  await page.evaluate(() => {
    const b = document.getElementById('bfc-banner');
    const br = b.getBoundingClientRect();
    const a = Array.prototype.find.call(document.querySelectorAll('a[href]'), (el) => {
      if (b.contains(el) || !el.getClientRects().length) return false;
      const r = el.getBoundingClientRect();
      const cx = r.left + r.width / 2;
      return r.top + r.height / 2 > br.top && cx > br.left && cx < br.right;
    });
    if (!a) return;
    const r = a.getBoundingClientRect();
    window.scrollBy({ top: r.top + r.height / 2 - (br.top + br.height / 2), behavior: 'instant' });
  });
  await page.evaluate(() => new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r))));
  return page.evaluate(markCoveredLink);
}

const settle = ( page ) => page.evaluate( () => new Promise( ( r ) => requestAnimationFrame( () => requestAnimationFrame( r ) ) ) );

for ( const size of SIZES ) {
	test.describe( 'short screen ' + size.name, () => {
		test.use( { viewport: { width: size.width, height: size.height } } );

		test( 'the banner keeps within its cap; the page shows above it; its start is readable', async ( { page } ) => {
			await page.goto( PAGE );
			await expect( page.locator( '#bfc-banner' ) ).toBeVisible();
			const g = await page.evaluate( probeBanner );
			expect( g.maxHeight ).toBeLessThanOrEqual( capFor( size.height, size.width ) + 0.5 );
			expect( g.height ).toBeLessThanOrEqual( capFor( size.height, size.width ) + 0.5 );
			expect( g.aboveIsPage ).toBe( true );
			expect( g.scrollTop ).toBe( 0 );
			expect( g.titleVisible ).toBe( true );
			expect( g.messageStartVisible ).toBe( true );
			expect( g.buttons ).toBeGreaterThanOrEqual( 2 );
			if ( size.buttonsInView ) {
				expect( g.buttonsVisible ).toBe( true );
			}
			expect( g.more ).toBe( g.scrollable );
		} );

		test( 'every banner control is in full view when it has keyboard focus', async ( { page } ) => {
			await page.goto( PAGE + '#bfc-settings' );
			await expect( page.locator( '#bfc-title' ) ).toBeFocused();
			const walk = async ( expected ) => {
				const seen = [];
				for ( let i = 0; i < expected.length + 2; i++ ) {
					await page.keyboard.press( 'Tab' );
					await settle( page );
					const f = await page.evaluate( probeFocus );
					if ( f.none || ! f.inside ) {
						break;
					}
					seen.push( f.name );
					expect.soft( f.whole && f.inViewport && f.centerSeen, f.name ).toBe( true );
				}
				expect( seen ).toEqual( expected );
			};
			await walk( CONTROLS );
		} );

		test( 'with the banner open, Tab reaches page links under it and shows each clear of it', async ( { page } ) => {
			await page.goto( PAGE );
			await expect( page.locator( '#bfc-banner' ) ).toBeVisible();
			const covered = await coverLink( page );
			expect( covered, 'BFC_PAGE has a link under the banner' ).not.toBeNull();
			let reached = false;
			let pageStops = 0;
			for ( let i = 0; i < 300; i++ ) {
				await page.keyboard.press( 'Tab' );
				await settle( page );
				const f = await page.evaluate( probeFocus );
				if ( f.none ) {
					continue;
				}
				// On load the plugin focuses and blurs the banner's title, so the
				// first Tabs walk its controls; a visitor tabs on, out of it and
				// round to the page. The walk ends on coming back to the banner.
				if ( f.inside ) {
					if ( pageStops ) {
						break;
					}
					continue;
				}
				pageStops++;
				reached = reached || await page.evaluate( () => document.activeElement.hasAttribute( 'data-e2e-covered' ) );
				expect.soft( ! f.bannerOnTop && f.whole, `${ f.name } (on top at its centre: ${ f.onTop })` ).toBe( true );
			}
			expect( reached ).toBe( true );
		} );

		test( 'Reject works, the banner closes and leaves nothing behind', async ( { page } ) => {
			await page.goto( PAGE );
			await page.locator( '[data-bfc-action="reject"]' ).click();
			await expect( page.locator( '#bfc-banner' ) ).toBeHidden();
			const after = await page.evaluate( () => {
				const sp = document.querySelector( '.bfc-spacer' );
				return { padding: document.documentElement.style.scrollPaddingBottom, spacer: !! sp && ! sp.hidden && sp.getBoundingClientRect().height > 0 };
			} );
			expect( after ).toEqual( { padding: '', spacer: false } );
		} );
	} );
}

/* Phones held upright (WPMAP-543): the compact banner. The kit's T-04 P-cases make the same promises in every position. */
const WP_PATH = process.env.WP_TEST_PATH || '';
const PHONES = [
	{ name: '360x640', width: 360, height: 640 },
	{ name: '375x667', width: 375, height: 667 },
];
const PHONE_CAP = 320;
const LONG_MESSAGE = ( () => {
	const s = 'This site uses cookies to keep it working, to remember your choices and, if you allow it, to measure how visitors use its pages. ';
	let m = '';
	while ( m.length < 600 ) {
		m += s;
	}
	return m.slice( 0, 599 ) + '.';
} )();
// The action buttons: the controls other than the privacy link and the Cookie list toggle.
const N_BUTTONS = CONTROLS.filter( ( c ) => c !== 'Privacy policy' && c !== 'Cookie list' ).length;

/*
 * wp-cli the way wp-testkit's helpers/wp-admin.js wpCli() runs it: --allow-root
 * (here only when running as root), display_errors routed to stderr through
 * PHP_INI_SCAN_DIR, and stripCliNoise() dropping the wp phar's PHP 8.5
 * deprecation line before any JSON is parsed.
 */
const INI_DIR = path.join( os.tmpdir(), 'bfc-phone-php-ini' );
const CLI_ENV = Object.assign( {}, process.env, {
	PHP_INI_SCAN_DIR: process.env.PHP_INI_SCAN_DIR ? `${ process.env.PHP_INI_SCAN_DIR }:${ INI_DIR }` : `:${ INI_DIR }`,
} );
function stripCliNoise( out ) {
	return out.split( '\n' ).filter( ( l ) => ! /^(PHP )?Deprecated: .* in phar:\/\/\S*wp\S*\/vendor\//.test( l ) ).join( '\n' ).trim();
}

/** Run PHP inside WordPress; `$in` is the JSON payload. */
function wpEval( php, payload = null ) {
	fs.mkdirSync( INI_DIR, { recursive: true } );
	fs.writeFileSync( path.join( INI_DIR, '99-display-errors-stderr.ini' ), 'display_errors=stderr\n' );
	const file = path.join( os.tmpdir(), `bfc-phone-${ process.pid }-${ Date.now() }.php` );
	fs.writeFileSync( file, `<?php\n$in = json_decode(base64_decode("${ Buffer.from( JSON.stringify( payload ) ).toString( 'base64' ) }"), true); ${ php }\n` );
	const args = [ `--path=${ WP_PATH }` ];
	if ( process.getuid && 0 === process.getuid() ) {
		args.push( '--allow-root' );
	}
	args.push( 'eval-file', file );
	try {
		return stripCliNoise( execFileSync( 'wp', args, { encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'pipe' ], env: CLI_ENV } ) );
	} finally {
		fs.unlinkSync( file );
	}
}

/** Save the banner message through the plugin's own sanitiser (an empty one restores the default). */
function setMessage( message ) {
	return JSON.parse( wpEval( '$v = BlueFairy\\Consent\\Settings::sanitize( array_merge( BlueFairy\\Consent\\Settings::all(), [ "message" => $in ] ) ); update_option( "bfconsent_settings", $v ); $m = BlueFairy\\Consent\\Settings::all()["message"]; echo wp_json_encode( [ "message" => $m, "isDefault" => ! array_key_exists( "message", (array) get_option( "bfconsent_settings", [] ) ) ] );', message ) );
}

test.describe( 'phone held upright', () => {
	let saved;
	test.beforeAll( () => {
		test.skip( ! WP_PATH || process.env.BFC_LIVE === '1', 'rig only (WP_TEST_PATH): the message is set through the plugin settings' );
		// Parsed here, so a read that is not clean JSON fails before anything is written.
		saved = JSON.parse( wpEval( 'echo wp_json_encode( get_option( "bfconsent_settings", null ) );' ) );
	} );
	// Runs whether or not the tests passed: puts the settings back as they were.
	test.afterAll( () => {
		if ( undefined === saved ) {
			return;
		}
		wpEval( 'if ( null === $in ) { delete_option( "bfconsent_settings" ); } else { update_option( "bfconsent_settings", $in ); }', saved );
	} );

	for ( const phone of PHONES ) {
		test.describe( phone.name, () => {
			test.use( { viewport: { width: phone.width, height: phone.height } } );

			test( 'with the default message the banner is at most 320px tall and every button shows without scrolling it', async ( { page } ) => {
				expect( setMessage( '' ).isDefault, 'the default message is in place' ).toBe( true );
				await page.goto( PAGE );
				await expect( page.locator( '#bfc-banner' ) ).toBeVisible();
				const g = await page.evaluate( probeBanner );
				expect( g.buttons, 'the action buttons were found' ).toBe( N_BUTTONS );
				expect( g.height ).toBeLessThanOrEqual( PHONE_CAP + 0.5 );
				expect( g.scrollTop ).toBe( 0 );
				expect( g.buttonsVisible ).toBe( true );
				expect( g.titleVisible ).toBe( true );
				expect( g.messageStartVisible ).toBe( true );
			} );

			// The CHANGELOG's promises; the planted breaks are named at the kit's P-c.
			test( 'text is 13px or larger (the opened Cookie list too), the title 16px, the message and buttons 13px, every button at least 36px tall', async ( { page } ) => {
				expect( setMessage( '' ).isDefault ).toBe( true );
				await page.goto( PAGE );
				await expect( page.locator( '#bfc-banner' ) ).toBeVisible();
				await page.locator( '#bfc-banner details.bfc-cookies summary' ).click();
				const c = await page.evaluate( probeCompact );
				expect( c.texts ).toBe( 3 + N_BUTTONS );
				expect( c.buttons ).toBe( N_BUTTONS );
				expect( c.cookiesOpen, 'the Cookie list is open' ).toBe( true );
				expect( c.cells, 'the Cookie list table was found' ).toBeGreaterThanOrEqual( 10 );
				expect( c.cellsShown ).toBe( c.cells );
				expect( c.minFont ).toBeGreaterThanOrEqual( 13 );
				expect( c.minCellFont, 'the opened Cookie list is 13px or larger' ).toBeGreaterThanOrEqual( 13 );
				expect( c.titleFont ).toBe( 16 );
				expect( c.messageFont ).toBe( 13 );
				expect( c.maxButtonFont ).toBe( 13 );
				expect( c.minButtonWidth ).toBeGreaterThanOrEqual( 24 );
				expect( c.minButtonHeight ).toBeGreaterThanOrEqual( 36 );
			} );

			// Passes with or without the phone layout: it guards the buttons against the banner's own scroll.
			test( 'with a 600-character message every button shows in full without scrolling the banner (with or without the phone layout)', async ( { page } ) => {
				expect( setMessage( LONG_MESSAGE ).message, 'the long message saved' ).toBe( LONG_MESSAGE );
				await page.goto( PAGE );
				await expect( page.locator( '#bfc-banner' ) ).toBeVisible();
				const c = await page.evaluate( probeCompact );
				expect( c.messageLength, 'the whole long message is in the banner' ).toBeGreaterThanOrEqual( 600 );
				const g = await page.evaluate( probeBanner );
				expect( g.buttons ).toBe( N_BUTTONS );
				expect( g.height ).toBeLessThanOrEqual( capFor( phone.height, phone.width ) + 0.5 );
				expect( g.scrollTop ).toBe( 0 );
				expect( g.buttonsVisible ).toBe( true );
				expect( g.messageStartVisible ).toBe( true );
			} );
		} );
	}
} );
