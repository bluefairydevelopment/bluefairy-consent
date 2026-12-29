// @ts-check
/**
 * WPMAP-324: the bundled translations reach the banner. Rig only: switches
 * the site language with wp-cli at WP_TEST_PATH and restores it.
 */
const { test, expect } = require( '@playwright/test' );
const { execFileSync } = require( 'child_process' );

const BASE = process.env.BFC_BASE || 'https://wp-testing.test';
const WP_PATH = process.env.WP_TEST_PATH || '';
const wp = ( ...a ) => execFileSync( 'wp', [ '--path=' + WP_PATH, ...a ], { encoding: 'utf8' } );
// The rig's mu-plugin fixture (tests/e2e/fixture-locale.php in the free plugin) reads bfc_test_locale.
const resetLocale = () => {
	try {
		wp( 'option', 'delete', 'bfc_test_locale' );
	} catch ( e ) {
		// Not set.
	}
};

test.beforeAll( () => {
	test.skip( ! WP_PATH || process.env.BFC_LIVE === '1', 'rig only (WP_TEST_PATH)' );
} );
test.afterAll( () => {
	if ( WP_PATH && process.env.BFC_LIVE !== '1' ) {
		resetLocale();
	}
} );

// The default message per locale, word for word from languages/*.po (WPMAP-591
// cure: wordpress H1, a11y M-3, tests M4): the translated message, then the
// translated "You can change your mind at any time from “%s”." with the floating
// button's translated label (a11y N-4). It names the Cookie list and the
// Cookie settings control by their translated labels.
// Planted break: leave the 1.3.0 compiled .mo and .l10n.php in languages/
// (today's state until the coordinator regenerates them on the rig): their key
// is the old English msgid, so WordPress finds no translation for the new one
// and the message shows in English; each locale goes red at "message in
// <locale>", and "not the old clause" stays green (it is English).
const MESSAGES = {
	de_DE: 'Wir verwenden Cookies, um diese Website zu betreiben und, mit Ihrer Erlaubnis, um zu messen, wie sie genutzt wird. Wir verwenden den Google Consent Mode, der Google-Tags mitteilt, was Sie gewählt haben. Wählen Sie „Alle akzeptieren“, um Analyse-Cookies zu erlauben, oder „Alle ablehnen“, um alles abzulehnen, was nicht unbedingt erforderlich ist. Eine Liste aller Cookies, die wir verwenden, finden Sie unter „Cookie-Liste“. Ihre Entscheidung können Sie jederzeit unter „Cookie-Einstellungen“ ändern.',
	fr_FR: 'Nous utilisons des cookies pour faire fonctionner ce site et, avec votre permission, pour mesurer son utilisation. Nous utilisons Google Consent Mode, qui indique aux balises Google ce que vous avez choisi. Choisissez « Tout accepter » pour autoriser les cookies d’analyse ou « Tout refuser » pour refuser tout ce qui n’est pas essentiel. La liste de tous les cookies que nous utilisons est disponible sous « Liste des cookies ». Vous pouvez changer d’avis à tout moment depuis « Paramètres des cookies ».',
	es_ES: 'Usamos cookies para que este sitio funcione y, con tu permiso, para medir cómo se usa. Usamos Google Consent Mode, que comunica a las etiquetas de Google lo que has elegido. Elige «Aceptar todo» para permitir las cookies de análisis o «Rechazar todo» para rechazar todo lo que no sea esencial. En «Lista de cookies» tienes una lista de todas las cookies que usamos. Puedes cambiar de opinión en cualquier momento desde «Configuración de cookies».',
};
const OLD_CLAUSE = /available in Cookie settings|Cookie-Einstellungen, wo|Paramètres des cookies, où|En la Configuración de cookies tienes/;

const CASES = [
	[ 'de_DE', 'Wir respektieren Ihre Privatsphäre', 'Alle akzeptieren', 'Alle ablehnen', 'Cookie-Liste', 'Speichert Ihre Cookie-Auswahl' ],
	[ 'fr_FR', 'Nous respectons votre vie privée', 'Tout accepter', 'Tout refuser', 'Liste des cookies', 'Mémorise votre choix concernant les cookies' ],
	[ 'es_ES', 'Respetamos tu privacidad', 'Aceptar todo', 'Rechazar todo', 'Lista de cookies', 'Recuerda tu elección sobre las cookies' ],
];

for ( const [ locale, title, accept, reject, list, purpose ] of CASES ) {
	test( `banner in ${ locale }`, async ( { page } ) => {
		wp( 'option', 'update', 'bfc_test_locale', locale );
		await page.route( /googletagmanager\.com/, ( r ) => r.fulfill( { status: 200, body: '' } ) );
		await page.goto( BASE + '/' );
		await expect( page.locator( '#bfc-title' ) ).toHaveText( title );
		await expect( page.locator( '[data-bfc-action="accept"]' ) ).toHaveText( accept );
		await expect( page.locator( '[data-bfc-action="reject"]' ) ).toHaveText( reject );
		// Soft, so the page-to-page checks below still run and show their own red.
		await expect.soft( page.locator( '.bfc-cookies summary' ) ).toHaveText( list );
		await expect( page.locator( '.bfc-cookie-table' ) ).toContainText( purpose );
		const message = page.locator( '#bfc-banner .bfc-message' );
		await expect.soft( message, `message in ${ locale }` ).toContainText( MESSAGES[ locale ] );
		// Absence check: no break of its own (an English fallback is caught above).
		await expect( message, 'not the old clause' ).not.toContainText( OLD_CLAUSE );
		// What the visitor reads: the message names the summary they see, and the
		// floating button by the name it really has (a11y N-4), by the same words.
		// Planted breaks: in Frontend::banner_html() make the summary
		// esc_html__( 'Cookie table', ... ) (no translation, so it reads "Cookie
		// table"): "names the summary" goes red (with the soft summary check). In
		// Settings::reopen_sentence() put the literal 'Cookie settings' in place
		// of $label: the German, French and Spanish button is not called that,
		// so "names the floating button" goes red in each locale (with the soft
		// "message in <locale>").
		const shown = await message.innerText();
		expect( shown, 'names the summary' ).toContain( await page.locator( '.bfc-cookies summary' ).innerText() );
		expect( shown, 'names the floating button' ).toContain( String( await page.locator( '.bfc-reopen' ).getAttribute( 'aria-label' ) ) );
	} );
}

test( 'English stays the default', async ( { page } ) => {
	resetLocale();
	await page.goto( BASE + '/' );
	await expect( page.locator( '#bfc-title' ) ).toHaveText( 'We respect your privacy' );
	await expect( page.locator( '#bfc-banner .bfc-message' ) ).toContainText( 'A list of all the cookies we use is available under Cookie list. You can change your mind at any time from “Cookie settings”.' );
} );
