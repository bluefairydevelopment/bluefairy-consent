<?php
/**
 * Boot: wires the front end, the shortcode and the settings screen.
 *
 * @package BlueFairy\Consent
 */

declare(strict_types=1);

namespace BlueFairy\Consent;

/**
 * Entry point.
 */
final class Plugin {

	/**
	 * Register hooks. Fires bfconsent_loaded so add-ons can attach.
	 */
	public static function boot(): void {
		// First: what follows can need a translated text.
		add_filter( 'load_textdomain_mofile', [ self::class, 'nearest_language' ], 10, 2 );
		Settings::upgrade();
		Frontend::register();
		ThemeStyles::register();
		Admin::register();
		OrderAttribution::register();
		add_action( 'init', [ self::class, 'load_textdomain' ] );
		/**
		 * Fires once the free plugin has registered its hooks.
		 */
		do_action( 'bfconsent_loaded' );
	}

	/**
	 * Load the bundled translations from languages/. A translation installed
	 * in wp-content/languages/plugins takes precedence (WordPress loads it
	 * first).
	 */
	public static function load_textdomain(): void {
		load_plugin_textdomain( 'bluefairy-consent', false, dirname( plugin_basename( BFCONSENT_FILE ) ) . '/languages' );
	}

	/**
	 * German, French and Spanish are bundled once each. A site in another kind of
	 * them (de_AT, de_DE_formal, fr_CA, es_MX) gets that one when there is no file
	 * for its own: the owner's in wp-content/languages/plugins, else the bundled one.
	 * WordPress reads the .l10n.php beside the .mo first, so either counts as there.
	 *
	 * @param mixed $file   The .mo file WordPress is about to load.
	 * @param mixed $domain The text domain it is for.
	 */
	public static function nearest_language( mixed $file, mixed $domain ): mixed {
		$near = [
			'de' => 'de_DE',
			'fr' => 'fr_FR',
			'es' => 'es_ES',
		];
		if ( 'bluefairy-consent' !== $domain || ! is_string( $file ) || self::translated( $file ) || 1 !== preg_match( '/^bluefairy-consent-(de|fr|es)(?:_\w+)?\.mo$/', basename( $file ), $found ) ) {
			return $file;
		}
		foreach ( [ WP_LANG_DIR . '/plugins/', BFCONSENT_DIR . 'languages/' ] as $dir ) {
			$other = $dir . 'bluefairy-consent-' . $near[ $found[1] ] . '.mo';
			if ( self::translated( $other ) ) {
				return $other;
			}
		}
		return $file;
	}

	/**
	 * Whether a translation is there, as the .mo file or as the .l10n.php beside it.
	 *
	 * @param string $mo Path of the .mo file.
	 */
	private static function translated( string $mo ): bool {
		return is_readable( $mo ) || is_readable( substr( $mo, 0, -3 ) . '.l10n.php' );
	}
}
