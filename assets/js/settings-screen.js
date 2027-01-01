/**
 * BlueFairy Consent: Settings > Consent (WPMAP-688).
 *
 * The accent colour gets WordPress's colour picker. While the floating button
 * is off, the pages named in the hidden warning are read as a visitor gets
 * them, and the warning shows when none of them has another way back to the
 * banner. A page that cannot be read proves nothing: then it stays hidden.
 */
( function ( $ ) {
	'use strict';

	var colour = document.getElementById( 'bfc-accent_color' );
	if ( colour && $ && $.fn.wpColorPicker ) {
		var label = document.querySelector( 'label[for="bfc-accent_color"]' );
		$( colour ).wpColorPicker();
		// The picker's button says only "Select Color".
		var open = $( colour ).closest( '.wp-picker-container' ).find( '.wp-color-result' );
		open.attr( 'aria-label', label.textContent + ': ' + open.text() );
		open.attr( 'aria-describedby', colour.getAttribute( 'aria-describedby' ) );
	}

	var warning = document.getElementById( 'bfc-no-way-back' );
	if ( ! warning ) {
		return;
	}

	// What consent.js opens the banner for.
	function hasWayBack( html ) {
		return !! new DOMParser().parseFromString( html, 'text/html' ).querySelector( '[data-bfc-open], a[href="#bfc-settings"]' );
	}

	function read( address ) {
		var url = new URL( address, window.location.href );
		url.hash = '';
		// Past a page cache: the setting may have changed a moment ago.
		url.searchParams.set( 'bfc-look', String( Date.now() ) );
		return window.fetch( url.href, { credentials: 'omit' } ).then( function ( response ) {
			return response.ok ? response.text() : Promise.reject();
		} ).then( hasWayBack );
	}

	Promise.all( JSON.parse( warning.getAttribute( 'data-bfc-pages' ) ).map( read ) ).then( function ( found ) {
		warning.hidden = found.indexOf( true ) !== -1;
	}, function () {} );
}( window.jQuery ) );
