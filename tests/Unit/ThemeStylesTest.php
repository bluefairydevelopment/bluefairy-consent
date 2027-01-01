<?php
/**
 * The plugin's look on themes that style every button (WPMAP-680, WPMAP-683).
 *
 * @package BlueFairy\Consent
 */

declare(strict_types=1);

namespace BlueFairy\Consent\Tests\Unit;

use BlueFairy\Consent\Tests\TestCase;
use BlueFairy\Consent\ThemeStyles;

final class ThemeStylesTest extends TestCase {

	public function test_it_runs_after_the_theme_has_registered_its_stylesheet(): void {
		ThemeStyles::register();
		$this->assertSame( 100, has_action( 'wp_enqueue_scripts', [ ThemeStyles::class, 'add' ] ) );
	}

	public function test_the_rules_go_to_the_stylesheet_of_the_theme_that_is_there_and_to_no_other(): void {
		wp_register_style( 'twenty-twenty-one-style', 'style.css' );
		ThemeStyles::add();
		$this->assertSame( [ 'style:twenty-twenty-one-style' ], array_keys( $GLOBALS['bfct']['inline'] ?? [] ) );
		$this->assertStringContainsString( 'button.bfc-btn.bfc-btn.bfc-btn{', $GLOBALS['bfct']['inline']['style:twenty-twenty-one-style'] );
		$this->assertStringContainsString( '.has-background button.bfc-settings-link.bfc-settings-link.bfc-settings-link{color:inherit;', $GLOBALS['bfct']['inline']['style:twenty-twenty-one-style'] );
		wp_register_style( 'hello-elementor', 'reset.css' );
		ThemeStyles::add();
		$this->assertStringContainsString( '.bfc-btn{padding:10px 14px;', $GLOBALS['bfct']['inline']['style:hello-elementor'] );
		$this->assertStringContainsString( '.bfc-settings-link{padding:0;font:inherit;color:inherit;', $GLOBALS['bfct']['inline']['style:hello-elementor'] );
	}

	public function test_on_any_other_theme_nothing_is_added(): void {
		wp_register_style( 'astra-theme-css', 'style.css' );
		ThemeStyles::add();
		$this->assertSame( [], $GLOBALS['bfct']['inline'] ?? [] );
	}
}
