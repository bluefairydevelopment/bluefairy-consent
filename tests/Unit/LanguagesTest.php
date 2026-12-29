<?php
/**
 * Every translated sentence reaches the compiled files (WPMAP-595).
 *
 * @package BlueFairy\Consent
 */

declare(strict_types=1);

namespace BlueFairy\Consent\Tests\Unit;

use BlueFairy\Consent\Tests\TestCase;

/*
 * Planted break: in one languages/*.po file delete the blank line after a
 * translated entry and compile again (or delete one line of a msgstr): "every
 * translation is in the compiled file" goes red. Without the blank line the
 * compiler drops that translation and says nothing.
 */
final class LanguagesTest extends TestCase {

	public function test_every_translation_is_compiled(): void {
		$files = (array) glob( dirname( __DIR__, 2 ) . '/languages/*.po' );
		$this->assertCount( 3, $files, 'control: German, French and Spanish' );
		foreach ( $files as $file ) {
			$translated = $this->translated( (string) file_get_contents( (string) $file ) );
			$this->assertGreaterThan( 20, count( $translated ), 'control: the translations are read: ' . basename( (string) $file ) );
			$compiled = require substr( (string) $file, 0, -3 ) . '.l10n.php';
			$missing  = [];
			foreach ( $translated as $original => $translation ) {
				if ( ( $compiled['messages'][ $original ] ?? '' ) !== $translation ) {
					$missing[] = $original;
				}
			}
			$this->assertSame( [], $missing, 'every translation is in the compiled file: ' . basename( (string) $file ) );
		}
	}

	/**
	 * The translated texts of a .po file, read line by line, so that a missing
	 * blank line hides nothing here.
	 *
	 * @param string $po The file.
	 * @return array<string, string> Translation by original; plural forms joined as the compiler does.
	 */
	private function translated( string $po ): array {
		$entries = [];
		$entry   = -1;
		$field   = '';
		foreach ( explode( "\n", $po ) as $line ) {
			if ( 1 === preg_match( '/^(msgid|msgid_plural|msgstr(?:\[\d\])?) "(.*)"$/', $line, $m ) ) {
				$entry                       += 'msgid' === $m[1] ? 1 : 0;
				$field                        = $m[1];
				$entries[ $entry ][ $field ]  = stripcslashes( $m[2] );
			} elseif ( '' !== $field && 1 === preg_match( '/^"(.*)"$/', $line, $m ) ) {
				$entries[ $entry ][ $field ] .= stripcslashes( $m[1] );
			}
		}
		$out = [];
		foreach ( $entries as $texts ) {
			$original = $texts['msgid'];
			unset( $texts['msgid'], $texts['msgid_plural'] );
			if ( '' !== $original && '' !== implode( '', $texts ) ) {
				$out[ $original ] = implode( "\0", $texts );
			}
		}
		return $out;
	}
}
