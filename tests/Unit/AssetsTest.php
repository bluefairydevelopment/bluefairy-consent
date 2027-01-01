<?php
/**
 * Which copy of a script or stylesheet is served, and that every minified copy
 * is made from the present source (WPMAP-595).
 *
 * @package BlueFairy\Consent
 */

declare(strict_types=1);

namespace BlueFairy\Consent\Tests\Unit;

use BlueFairy\Consent\Assets;
use BlueFairy\Consent\Frontend;
use BlueFairy\Consent\Tests\TestCase;

final class AssetsTest extends TestCase {

	/** Planted break: in Assets::path() put `''` for `wp_scripts_get_suffix()` and "the minified copy" goes red. */
	public function test_the_minified_copy_is_chosen(): void {
		$GLOBALS['bfct']['suffix'] = '.min';
		$this->assertSame( 'assets/js/consent.min.js', Assets::path( 'assets/js/consent.js' ), 'the minified copy of a script' );
		$this->assertSame( 'assets/css/consent.min.css', Assets::path( 'assets/css/consent.css' ), 'the minified copy of a stylesheet' );
	}

	/** Planted break: in Assets::path() put `'.min'` for `wp_scripts_get_suffix()` and "the source" goes red. */
	public function test_script_debug_serves_the_source(): void {
		$GLOBALS['bfct']['suffix'] = '';
		$this->assertSame( 'assets/js/consent.js', Assets::path( 'assets/js/consent.js' ), 'the source' );
	}

	/** Planted break: in Assets::path() put `true` for `is_readable( BFCONSENT_DIR . $minified )` and "no copy: the source" goes red. */
	public function test_a_missing_copy_does_not_break_the_page(): void {
		$GLOBALS['bfct']['suffix'] = '.min';
		$this->assertSame( 'assets/js/no-copy.js', Assets::path( 'assets/js/no-copy.js' ), 'no copy: the source' );
	}

	/** Planted break: in Frontend::enqueue() put the plain path for `Assets::path( 'assets/js/consent.js' )` and "the script" goes red. */
	public function test_the_page_gets_the_minified_files_under_the_same_handles(): void {
		$GLOBALS['bfct']['suffix'] = '.min';
		Frontend::enqueue();
		$script = $GLOBALS['bfct']['scripts']['bfconsent'];
		$this->assertSame( BFCONSENT_URL . 'assets/js/consent.min.js', $script['src'], 'the script' );
		$this->assertSame( 'defer', $script['args']['strategy'] );
		$this->assertSame( BFCONSENT_URL . 'assets/css/consent.min.css', $GLOBALS['bfct']['styles']['bfconsent']['src'], 'the stylesheet' );
		$this->assertSame( BFCONSENT_DIR . 'assets/css/consent.min.css', $GLOBALS['bfct']['style_data']['bfconsent']['path'], 'WordPress knows where the served stylesheet is' );
		$this->assertArrayHasKey( 'style:bfconsent', $GLOBALS['bfct']['inline'], 'the accent colour goes with it' );
		$mode = (string) file_get_contents( BFCONSENT_DIR . 'assets/js/consent-mode.min.js' );
		$this->assertNotSame( '', $mode );
		$this->assertStringContainsString( ";\n" . $mode . '</script>', $this->capture( [ Frontend::class, 'print_head' ] ), 'the first script in the head' );
	}

	/**
	 * Planted break: change one character in any source without building again
	 * (bin/build-assets.sh) and "made from the present source" goes red.
	 */
	public function test_every_source_has_a_minified_copy_made_from_it(): void {
		$files   = array_map( static fn( string $file ): string => substr( $file, strlen( BFCONSENT_DIR ) ), array_merge( (array) glob( BFCONSENT_DIR . 'assets/js/*.js' ), (array) glob( BFCONSENT_DIR . 'assets/css/*.css' ) ) );
		$copies  = array_values( array_filter( $files, static fn( string $file ): bool => str_contains( $file, '.min.' ) ) );
		$sources = array_values( array_diff( $files, $copies ) );
		$this->assertCount( 4, $sources, 'every source was looked at' );
		$this->assertCount( 4, $copies, 'one minified copy for each source: run bin/build-assets.sh' );
		foreach ( $sources as $source ) {
			$copy = (string) preg_replace( '/\.(js|css)$/D', '.min.$1', $source );
			$this->assertContains( $copy, $copies );
			$head = '/*! BlueFairy Consent | GPL-2.0-or-later | ' . $source . ' ' . substr( (string) hash_file( 'sha256', BFCONSENT_DIR . $source ), 0, 12 ) . ' */';
			$this->assertStringStartsWith( $head, (string) file_get_contents( BFCONSENT_DIR . $copy ), $copy . ': made from the present source' );
		}
	}
}
