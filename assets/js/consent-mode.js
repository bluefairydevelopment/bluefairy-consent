/**
 * BlueFairy Consent: Google Consent Mode v2 defaults.
 *
 * Printed inline as the first script in <head>, after window.bfconsentConfig.
 * Every signal starts denied (security_storage granted). If the visitor already
 * chose, for this page's policy version or a newer one (the page can come from
 * a cache filled before the version was raised), the stored choice is applied at once
 * so tags that load later see it.
 */
( function () {
	'use strict';
	var cfg = window.bfconsentConfig || {};
	// A press on "Cookie settings" before consent.js is there: remembered, and carried out once by its init(). Until then it is
	// marked as busy (consent.css), for 10 seconds at most: the script may never come.
	document.addEventListener( 'click', function ( e ) {
		var t = cfg.early !== null && e.isTrusted && e.target.closest && e.target.closest( '[data-bfc-open],a[href$="#bfc-settings"]' );
		// A link with the full address of this page too, not one to another page.
		if ( t && ( t.hasAttribute( 'data-bfc-open' ) || t.getAttribute( 'href' ).charAt( 0 ) === '#' || String( t.href ).split( '#' )[ 0 ] === location.href.split( '#' )[ 0 ] ) ) {
			if ( cfg.early ) {
				cfg.early.removeAttribute( 'aria-busy' );
			}
			cfg.early = t;
			e.preventDefault();
			t.setAttribute( 'aria-busy', 'true' );
			setTimeout( function () {
				t.removeAttribute( 'aria-busy' );
			}, 10000 );
		}
	} );
	window.dataLayer = window.dataLayer || [];
	window.gtag = window.gtag || function () {
		window.dataLayer.push( arguments );
	};
	window.gtag( 'consent', 'default', {
		ad_storage: 'denied',
		ad_user_data: 'denied',
		ad_personalization: 'denied',
		analytics_storage: 'denied',
		functionality_storage: 'denied',
		personalization_storage: 'denied',
		security_storage: 'granted',
		wait_for_update: 500
	} );
	window.gtag( 'set', 'ads_data_redaction', true );

	var match = document.cookie.match( new RegExp( '(?:^|; )' + ( cfg.cookie || 'bfc_consent' ) + '=([^;]*)' ) );
	if ( ! match ) {
		return;
	}
	var stored;
	try {
		stored = JSON.parse( decodeURIComponent( match[ 1 ] ) );
	} catch ( e ) {
		return;
	}
	if ( ! stored || ! ( stored.v >= cfg.version ) || ! stored.c ) {
		return;
	}
	// GPC switched on after an opt-in made without it: stay denied (consent.js records the reject).
	if ( cfg.gpc && navigator.globalPrivacyControl === true && ! stored.g ) {
		return;
	}
	var update = {};
	var cats = cfg.categories || {};
	Object.keys( cats ).forEach( function ( slug ) {
		var granted = cats[ slug ].required || stored.c[ slug ] === true;
		( cats[ slug ].signals || [] ).forEach( function ( signal ) {
			if ( granted ) {
				update[ signal ] = 'granted';
			} else if ( ! update[ signal ] ) {
				update[ signal ] = 'denied';
			}
		} );
	} );
	window.gtag( 'consent', 'update', update );
}() );
