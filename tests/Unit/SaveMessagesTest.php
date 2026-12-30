<?php
/**
 * Settings > Consent tells the owner what was not saved as typed (WPMAP-595).
 *
 * Planted breaks, each with the assertion it turns red:
 * - SaveMessages::wanted(): `return true;` -> "nothing is said outside the form".
 * - SaveMessages::add(): delete the `in_array( $code, $codes, true )` check ->
 *   "said once when WordPress sanitises twice".
 * - SaveMessages::add(): add $message instead of esc_html( $message ) ->
 *   "no markup from the box reaches the screen".
 * - Settings::parse_cookie(): drop strtolower() -> "typed in capitals".
 * - Settings::report_values(): put `if ( false ) {` for the test of $contrast ->
 *   "a light colour is saved with a warning".
 * - Settings::lines(): preg_split( '/\R/', $text ) -> "a letter with the byte 0x85".
 *
 * @package BlueFairy\Consent
 */

declare(strict_types=1);

namespace BlueFairy\Consent\Tests\Unit;

use BlueFairy\Consent\Admin;
use BlueFairy\Consent\SaveMessages;
use BlueFairy\Consent\Settings;
use BlueFairy\Consent\Tests\TestCase;

final class SaveMessagesTest extends TestCase {

	/** The settings form is being saved. */
	private function in_the_form(): void {
		$_POST = [ 'option_page' => 'bfconsent' ];
	}

	/**
	 * The messages so far, by code.
	 *
	 * @return array<string, array{setting: string, code: string, message: string, type: string}>
	 */
	private function messages(): array {
		return array_column( get_settings_errors(), null, 'code' );
	}

	public function test_a_clean_save_says_nothing_so_wordpress_says_settings_saved(): void {
		$this->in_the_form();
		Settings::sanitize(
			[
				'ga4_id'       => 'g-abcd1234',
				'gtm_id'       => '',
				'accent_color' => ' #125 ',
				'cookie_list'  => "a|analytics|P|W|D\r\n\r\nb|necessary|P|W|D\r\n",
			]
		);
		$this->assertSame( [], get_settings_errors() );
		$this->assertSame( '#125', Settings::sanitize( [ 'accent_color' => ' #125 ' ] )['accent_color'] );
	}

	public function test_fields_left_empty_or_absent_are_not_reported(): void {
		$this->in_the_form();
		Settings::sanitize( [ 'ga4_id' => ' ', 'gtm_id' => '', 'accent_color' => '', 'cookie_list' => '' ] );
		Settings::sanitize( [] );
		$this->assertSame( [], get_settings_errors() );
	}

	public function test_ids_and_the_colour_name_the_value_and_the_reason(): void {
		$this->in_the_form();
		$out = Settings::sanitize( [ 'ga4_id' => 'UA-123', 'gtm_id' => 'GTM-1', 'accent_color' => 'red' ] );
		$this->assertSame( [ '', '', '#1863dc' ], [ $out['ga4_id'], $out['gtm_id'], $out['accent_color'] ] );
		$said = $this->messages();
		$this->assertSame( [ 'settings_updated', 'bfconsent_ga4_id', 'bfconsent_gtm_id', 'bfconsent_accent_color' ], array_keys( $said ) );
		$this->assertStringContainsString( 'Google Analytics 4 ID: “UA-123” was not saved', $said['bfconsent_ga4_id']['message'] );
		$this->assertStringContainsString( 'Tag Manager ID: “GTM-1” was not saved', $said['bfconsent_gtm_id']['message'] );
		$this->assertStringContainsString( 'Accent colour: “red” was not saved, and the colour is #1863dc now', $said['bfconsent_accent_color']['message'] );
		$this->assertSame( 'error', $said['bfconsent_ga4_id']['type'] );
		$this->assertSame( Settings::OPTION, $said['bfconsent_ga4_id']['setting'] );
		$this->assertSame( 'success', $said['settings_updated']['type'], 'the rest was saved' );
	}

	/** Planted break: delete the foreach over the two numbers in Settings::report_values() and "says what was saved" goes red. */
	public function test_a_number_that_was_not_saved_as_typed_is_named_with_the_number_that_was(): void {
		update_option( Settings::OPTION, [ 'policy_version' => 4 ] );
		$this->in_the_form();
		Settings::sanitize( Settings::sanitize( [ 'cookie_days' => '', 'policy_version' => '' ] ) );
		$said = $this->messages();
		$this->assertSame( 'Remember choice for (days): 182 was saved. Enter a whole number from 1 to 395.', $said['bfconsent_cookie_days']['message'] ?? '', 'says what was saved' );
		$this->assertSame( 'Policy version: 4 was saved. Enter a whole number from 1 to 2147483647.', $said['bfconsent_policy_version']['message'] ?? '' );
		$this->assertCount( 3, get_settings_errors(), 'once each, and that the rest was saved' );
		$GLOBALS['bfct']['settings_errors'] = [];
		Settings::sanitize( [ 'cookie_days' => ' 30 ', 'policy_version' => '5' ] );
		$this->assertSame( [], get_settings_errors(), 'control: good numbers' );
	}

	public function test_a_lower_policy_version_is_saved_with_a_warning_about_who_is_not_asked(): void {
		update_option( Settings::OPTION, [ 'policy_version' => 5 ] );
		$this->in_the_form();
		$this->assertSame( 3, Settings::sanitize( [ 'cookie_days' => '182', 'policy_version' => '3' ] )['policy_version'] );
		$said = $this->messages()['bfconsent_policy_version_lower'] ?? [ 'type' => '', 'message' => '' ];
		$this->assertSame( 'warning', $said['type'], 'the owner is warned' );
		$this->assertSame( 'Policy version: 3 was saved, and it was 5 before. Visitors who made their choice under version 5 are asked again only when the number is higher than 5.', $said['message'] );
		$this->assertCount( 2, get_settings_errors(), 'that, and that the settings were saved' );
	}

	public function test_a_policy_version_that_is_not_lower_has_no_such_warning(): void {
		$this->in_the_form();
		Settings::sanitize( Settings::sanitize( [ 'cookie_days' => '182', 'policy_version' => '1' ] ) );
		$this->assertSame( [], get_settings_errors(), 'the first save' );
		update_option( Settings::OPTION, [ 'policy_version' => 5 ] );
		foreach ( [ '5', '6' ] as $version ) {
			Settings::sanitize( [ 'cookie_days' => '182', 'policy_version' => $version ] );
			$this->assertSame( [], get_settings_errors(), 'saved: ' . $version );
		}
		Settings::sanitize( [ 'cookie_days' => '182', 'policy_version' => '' ] );
		$this->assertArrayNotHasKey( 'bfconsent_policy_version_lower', $this->messages(), 'an emptied box keeps the number' );
	}

	public function test_a_colour_too_light_for_the_white_button_text_is_saved_with_a_warning(): void {
		$this->in_the_form();
		$out = Settings::sanitize( [ 'accent_color' => '#ffcc00' ] );
		$this->assertSame( '#ffcc00', $out['accent_color'] );
		$said = $this->messages()['bfconsent_accent_contrast'] ?? [ 'type' => '', 'message' => '' ];
		$this->assertSame( 'warning', $said['type'], 'a light colour is saved with a warning' );
		$this->assertStringContainsString( 'Accent colour: #ffcc00 was saved, but the white text', $said['message'] );
		$this->assertStringContainsString( 'The contrast is 1.5 to 1, and text needs at least 4.5 to 1.', $said['message'] );
	}

	public function test_a_contrast_just_under_the_limit_is_not_rounded_up_to_it(): void {
		$this->in_the_form();
		Settings::sanitize( [ 'accent_color' => '#777777' ] );
		$this->assertStringContainsString( 'The contrast is 4.4 to 1, and text needs at least 4.5 to 1.', $this->messages()['bfconsent_accent_contrast']['message'] );
	}

	public function test_cookie_lines_are_named_with_the_reason(): void {
		$this->in_the_form();
		$out = Settings::sanitize( [ 'cookie_list' => "good|analytics|P|W|D\njust words\n|analytics|P|W|D\nx|Add to cart|P|W|D\nm|marketng|P|W|D" ] );
		$this->assertSame( "good|analytics|P|W|D\nm|marketng|P|W|D", $out['cookie_list'], 'an unknown category is kept' );
		$said = $this->messages();
		$this->assertStringEndsWith( 'duration: “just words”, “|analytics|P|W|D”', $said['bfconsent_cookie_list_parts']['message'] );
		$this->assertStringEndsWith( '(necessary, analytics): “x|Add to cart|P|W|D”', $said['bfconsent_cookie_list_category']['message'] );
		$this->assertStringEndsWith( '(it has necessary, analytics): “m|marketng|P|W|D”', $said['bfconsent_cookie_list_unknown']['message'] );
		$this->assertSame( 'warning', $said['bfconsent_cookie_list_unknown']['type'] );
		$this->assertCount( 4, get_settings_errors() );
	}

	public function test_a_category_typed_in_capitals_is_saved_in_small_letters(): void {
		$this->in_the_form();
		$this->assertSame( 'a|analytics|P|W|D', Settings::sanitize( [ 'cookie_list' => 'a|Analytics|P|W|D' ] )['cookie_list'], 'typed in capitals' );
		$this->assertSame( [], get_settings_errors() );
	}

	public function test_a_line_is_split_only_at_line_ends(): void {
		$text = "a|analytics|Århus|P|D\rb|analytics|P|W|D";
		$rows = Settings::parse_cookies( $text );
		$this->assertSame( [ 'Århus', 'P' ], array_column( $rows, 'provider' ), 'a letter with the byte 0x85' );
	}

	public function test_the_first_save_of_an_option_says_each_message_once(): void {
		$this->in_the_form();
		$input = [ 'ga4_id' => 'UA-1', 'cookie_list' => "m|marketng|P|W|D\nbad" ];
		Settings::sanitize( Settings::sanitize( $input ) );
		$codes = array_column( get_settings_errors(), 'code' );
		$this->assertSame( [ 'settings_updated', 'bfconsent_ga4_id', 'bfconsent_cookie_list_parts', 'bfconsent_cookie_list_unknown' ], $codes, 'said once when WordPress sanitises twice' );
	}

	public function test_nothing_is_said_outside_the_settings_form(): void {
		$bad = [ 'ga4_id' => 'UA-1', 'accent_color' => 'red', 'cookie_list' => 'bad' ];
		Settings::sanitize( $bad );
		$_POST = [ 'option_page' => 'general' ];
		Settings::sanitize( $bad );
		SaveMessages::add( 'x', 'y' );
		update_option( Settings::OPTION, [ 'title' => 'We respect your privacy' ] + $bad );
		$_POST = [];
		Settings::upgrade();
		$this->assertSame( [], get_settings_errors(), 'nothing is said outside the form' );
	}

	public function test_messages_are_escaped_and_long_values_cut(): void {
		$this->in_the_form();
		Settings::sanitize( [ 'cookie_list' => '<img src=x onerror=alert(1)>' . str_repeat( 'é', 300 ) ] );
		$message = $this->messages()['bfconsent_cookie_list_parts']['message'];
		$this->assertStringNotContainsString( '<img', $message, 'no markup from the box reaches the screen' );
		$this->assertStringContainsString( '&lt;img src=x', $message );
		$this->assertStringEndsWith( 'é…”', $message );
		$this->assertSame( '“a”, “b”', SaveMessages::quote( [ ' a ', 'b' ] ) );
	}

	public function test_an_add_on_can_correct_the_category_words_and_a_bad_filter_is_ignored(): void {
		$this->in_the_form();
		add_filter( 'bfconsent_valid_categories', static fn( array $w ): array => array_merge( $w, [ 'marketing' ] ) );
		Settings::sanitize( [ 'cookie_list' => 'm|marketing|P|W|D' ] );
		$this->assertSame( [], get_settings_errors() );
		remove_all_filters( 'bfconsent_valid_categories' );
		add_filter( 'bfconsent_valid_categories', static fn() => 'junk' );
		Settings::sanitize( [ 'cookie_list' => 'm|marketing|P|W|D' ] );
		$this->assertStringContainsString( '(it has necessary, analytics)', $this->messages()['bfconsent_cookie_list_unknown']['message'] );
	}

	/** Planted break: put 'analytics' for array_keys( Categories::all() ) in Admin::cookie_fields() and "the words of this site" goes red. */
	public function test_the_help_text_lists_the_category_words_of_this_site(): void {
		add_filter( 'bfconsent_categories', static fn( array $c ): array => $c + [ 'extra' => [ 'label' => 'Extra' ] ] );
		$this->assertStringContainsString( 'Category words you can use: necessary, analytics, extra.', $this->capture( [ Admin::class, 'render' ] ), 'the words of this site' );
	}
}
