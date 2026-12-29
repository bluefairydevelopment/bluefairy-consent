<?php
/**
 * Which copy of a script or stylesheet is served.
 *
 * Each file in assets/ has a minified copy beside it (consent.js,
 * consent.min.js), made from it by bin/build-assets.sh in the repository.
 *
 * @package BlueFairy\Consent
 */

declare(strict_types=1);

namespace BlueFairy\Consent;

/**
 * Asset files.
 */
final class Assets {

	/**
	 * The minified copy of a file or, with SCRIPT_DEBUG on or when the copy is
	 * missing, the file itself.
	 *
	 * @param string $source Path in the plugin's folder, for example "assets/js/consent.js".
	 * @return string Path in the plugin's folder.
	 */
	public static function path( string $source ): string {
		$dot      = (int) strrpos( $source, '.' );
		$minified = substr( $source, 0, $dot ) . wp_scripts_get_suffix() . substr( $source, $dot );
		return is_readable( BFCONSENT_DIR . $minified ) ? $minified : $source;
	}
}
