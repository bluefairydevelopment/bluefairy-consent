<?php
/**
 * Settings defaults, merging and sanitising.
 *
 * @package BlueFairy\Consent
 */

declare(strict_types=1);

namespace BlueFairy\Consent\Tests\Unit;

use BlueFairy\Consent\Settings;
use BlueFairy\Consent\Tests\TestCase;

final class SettingsTest extends TestCase {

	public function test_defaults_give_equal_accept_and_reject_labels_and_respect_gpc(): void {
		$d = Settings::defaults();
		$this->assertSame( 'Accept All', $d['accept_label'] );
		$this->assertSame( 'Reject All', $d['reject_label'] );
		$this->assertTrue( $d['respect_gpc'] );
		$this->assertSame( '', $d['ga4_id'] );
	}

	public function test_all_merges_saved_over_defaults_and_drops_unknown_keys(): void {
		update_option( Settings::OPTION, [ 'title' => 'Hi', 'bogus' => 'x' ] );
		$all = Settings::all();
		$this->assertSame( 'Hi', $all['title'] );
		$this->assertArrayNotHasKey( 'bogus', $all );
		$this->assertSame( 'Accept All', $all['accept_label'] );
	}

	public function test_all_survives_a_non_array_option(): void {
		update_option( Settings::OPTION, 'garbage' );
		$this->assertSame( Settings::defaults(), Settings::all() );
	}

	public function test_get_returns_one_value_or_empty_string(): void {
		$this->assertSame( 182, Settings::get( 'cookie_days' ) );
		$this->assertSame( '', Settings::get( 'nope' ) );
	}

	public function test_sanitize_validates_ids_numbers_position_and_colour(): void {
		$out = Settings::sanitize(
			[
				'title'          => '<b>Title</b>',
				'message'        => 'Read <a href="https://x.test/p">this</a><script>bad()</script>',
				'privacy_url'    => 'javascript:alert(1)',
				'position'       => 'top',
				'ga4_id'         => ' g-abc1234 ',
				'gtm_id'         => 'GTM-1',
				'cookie_days'    => 9999,
				'policy_version' => 0,
				'reopen_button'  => '',
				'respect_gpc'    => '1',
				'accent_color'   => 'red',
			]
		);
		$this->assertSame( 'Title', $out['title'] );
		$this->assertStringContainsString( '<a href="https://x.test/p">', (string) $out['message'] );
		$this->assertStringNotContainsString( '<script>', (string) $out['message'] );
		$this->assertSame( '', $out['privacy_url'] );
		$this->assertSame( 'bottom-left', $out['position'] );
		$this->assertSame( 'G-ABC1234', $out['ga4_id'] );
		$this->assertSame( '', $out['gtm_id'] );
		$this->assertSame( 395, $out['cookie_days'] );
		$this->assertSame( 1, $out['policy_version'] );
		$this->assertFalse( $out['reopen_button'] );
		$this->assertTrue( $out['respect_gpc'] );
		$this->assertSame( '#1863dc', $out['accent_color'] );
	}

	public function test_sanitize_keeps_good_values_and_defaults_blank_labels(): void {
		$out = Settings::sanitize(
			[
				'accept_label' => '  ',
				'position'     => 'bottom-right',
				'gtm_id'       => 'gtm-ab12cd',
				'accent_color' => '#000',
				'privacy_url'  => 'https://example.com/privacy',
			]
		);
		$this->assertArrayNotHasKey( 'accept_label', $out );
		update_option( Settings::OPTION, $out );
		$this->assertSame( 'Accept All', Settings::get( 'accept_label' ) );
		$this->assertSame( 'bottom-right', $out['position'] );
		$this->assertSame( 'GTM-AB12CD', $out['gtm_id'] );
		$this->assertSame( '#000', $out['accent_color'] );
		$this->assertSame( 'https://example.com/privacy', $out['privacy_url'] );
	}

	public function test_sanitize_of_non_array_returns_defaults_with_checkboxes_off(): void {
		$out = Settings::sanitize( 'x' );
		$this->assertArrayNotHasKey( 'title', $out );
		$this->assertFalse( $out['respect_gpc'] );
	}

	public function test_allowed_html_has_no_script_or_event_attributes(): void {
		$allowed = Settings::allowed_html();
		$this->assertArrayNotHasKey( 'script', $allowed );
		$this->assertArrayNotHasKey( 'onclick', $allowed['a'] );
	}

	public function test_defaults_remember_six_months_and_disclose_consent_mode_and_the_cookie_list(): void {
		$d = Settings::defaults();
		$this->assertSame( 182, $d['cookie_days'] );
		$this->assertStringContainsString( 'Google Consent Mode', (string) $d['message'] );
		$this->assertStringContainsString( 'list of all the cookies', (string) $d['message'] );
		// WPMAP-591: the sentence about the list names the banner control that opens it, not the reopen control.
		$this->assertStringContainsString( 'A list of all the cookies we use is available under Cookie list.', (string) $d['message'] );
		$this->assertStringNotContainsString( 'available in Cookie settings', (string) $d['message'] );
		// It still says how to change your mind: from the reopen control (WPMAP-591 cure, a11y LOW).
		$this->assertStringEndsWith( 'You can change your mind at any time from Cookie settings.', (string) $d['message'] );
		$this->assertNotContains( $d['message'], Settings::OLD_MESSAGES );
		$this->assertStringContainsString( '_ga|analytics|Google Analytics', (string) $d['cookie_list'] );
		$this->assertSame( [ '_ga', '_ga_*' ], array_column( Settings::parse_cookies( (string) $d['cookie_list'] ), 'name' ) );
	}

	public function test_sanitize_without_cookie_days_defaults_to_182(): void {
		$this->assertSame( 182, Settings::sanitize( [] )['cookie_days'] );
	}

	public function test_parse_cookies_keeps_five_field_lines_with_a_valid_category(): void {
		$rows = Settings::parse_cookies( "a|analytics|P|Why|1 day\nbad line\n|analytics|P|W|D\nb|Bad Cat|P|W|D\nc|marketing|<b>Q</b>|W|D" );
		$this->assertCount( 2, $rows );
		$this->assertSame( [ 'name' => 'a', 'category' => 'analytics', 'provider' => 'P', 'purpose' => 'Why', 'duration' => '1 day' ], $rows[0] );
		$this->assertSame( 'Q', $rows[1]['provider'] );
	}

	public function test_cookies_to_text_round_trips(): void {
		$text = "a|analytics|P|Why|1 day\nc|marketing|Q|W|D";
		$this->assertSame( $text, Settings::cookies_to_text( Settings::parse_cookies( $text ) ) );
	}

	public function test_sanitize_cleans_the_cookie_list_and_keeps_the_default_when_absent(): void {
		$this->assertSame( 'x|analytics|P|W|D', Settings::sanitize( [ 'cookie_list' => "x|analytics|P|W|D\njunk" ] )['cookie_list'] );
		$this->assertSame( Settings::default_cookie_list(), Settings::sanitize( [] )['cookie_list'] );
	}

	public function test_default_cookie_list_is_filterable_and_survives_a_bad_filter(): void {
		add_filter( 'bfconsent_default_cookie_list', fn( $l ) => array_merge( $l, [ '_fbp|marketing|Meta|Ads|3 months', 'broken' ] ) );
		$this->assertStringEndsWith( '_fbp|marketing|Meta|Ads|3 months', Settings::default_cookie_list() );
		bfconsent_test_reset();
		add_filter( 'bfconsent_default_cookie_list', fn() => 'nope' );
		$this->assertStringStartsWith( '_ga|analytics', Settings::default_cookie_list() );
	}

	public function test_sanitize_does_not_store_texts_equal_to_the_default_so_they_follow_the_site_language(): void {
		$defaults = Settings::defaults();
		$input    = [];
		foreach ( Settings::TRANSLATED as $key ) {
			$input[ $key ] = $defaults[ $key ];
		}
		$out = Settings::sanitize( $input );
		foreach ( Settings::TRANSLATED as $key ) {
			$this->assertArrayNotHasKey( $key, $out, $key );
		}
		update_option( Settings::OPTION, $out );
		// The site language changes after the save: the default follows it.
		add_filter( 'bfconsent_test_gettext', static fn( string $t ): string => 'We respect your privacy' === $t ? 'Wir respektieren Ihre Privatsphäre' : $t );
		$this->assertSame( 'Wir respektieren Ihre Privatsphäre', Settings::get( 'title' ) );
	}

	public function test_sanitize_stores_customised_texts(): void {
		$out = Settings::sanitize( [ 'title' => 'Cookies on this site', 'message' => 'Custom <b>message</b>', 'settings_label' => 'Privacy choices' ] );
		$this->assertSame( 'Cookies on this site', $out['title'] );
		$this->assertSame( 'Custom <b>message</b>', $out['message'] );
		$this->assertSame( 'Privacy choices', $out['settings_label'] );
		$this->assertArrayNotHasKey( 'accept_label', $out );
	}

	/*
	 * WPMAP-591 cure (wordpress M1): on update to 1.3.1 a stored message that
	 * is exactly the old default, in English or a shipped translation, is
	 * removed so the new default shows; anything else is kept. Planted
	 * breaks: delete the `unset( $saved['message'] );` line in
	 * Settings::upgrade() and the English and German tests go red at "the old
	 * default is gone"; drop the version check at the top of upgrade() and the
	 * runs-once test goes red at "a later save is not touched".
	 */

	/** An option as 1.1.0 to 1.2.x stored it on Save: every field, the message included. */
	private function stored_by_120( string $message ): array {
		return [
			'title'          => 'We respect your privacy',
			'message'        => $message,
			'accept_label'   => 'Accept All',
			'reject_label'   => 'Reject All',
			'settings_label' => 'Cookie settings',
			'position'       => 'bottom-right',
			'ga4_id'         => 'G-ABC1234',
			'cookie_days'    => 182,
		];
	}

	public function test_old_messages_are_the_shipped_1_3_0_defaults_word_for_word(): void {
		$this->assertCount( 4, Settings::OLD_MESSAGES );
		$this->assertStringEndsWith( 'A list of all the cookies we use is available in Cookie settings, where you can change your mind at any time.', Settings::OLD_MESSAGES[0] );
		$this->assertStringEndsWith( 'finden Sie in den Cookie-Einstellungen, wo Sie Ihre Entscheidung jederzeit ändern können.', Settings::OLD_MESSAGES[1] );
		$this->assertStringEndsWith( 'est disponible dans les Paramètres des cookies, où vous pouvez changer d’avis à tout moment.', Settings::OLD_MESSAGES[2] );
		$this->assertStringEndsWith( 'y allí puedes cambiar de opinión en cualquier momento.', Settings::OLD_MESSAGES[3] );
	}

	public function test_upgrade_replaces_the_exact_old_english_default_with_the_new_default(): void {
		update_option( Settings::OPTION, $this->stored_by_120( Settings::OLD_MESSAGES[0] ) );
		Settings::upgrade();
		$saved = get_option( Settings::OPTION );
		$this->assertArrayNotHasKey( 'message', $saved, 'the old default is gone' );
		$this->assertSame( Settings::defaults()['message'], Settings::get( 'message' ) );
		$this->assertStringContainsString( 'available under Cookie list.', (string) Settings::get( 'message' ) );
		// Nothing else in the option changed.
		$this->assertSame( 'bottom-right', $saved['position'] );
		$this->assertSame( 'G-ABC1234', $saved['ga4_id'] );
		$this->assertSame( 'We respect your privacy', $saved['title'] );
		$this->assertSame( Settings::DB_VERSION, get_option( Settings::DB_VERSION_OPTION ) );
	}

	public function test_upgrade_replaces_the_exact_old_german_default_so_the_new_german_one_shows(): void {
		update_option( Settings::OPTION, $this->stored_by_120( Settings::OLD_MESSAGES[1] ) );
		Settings::upgrade();
		$this->assertArrayNotHasKey( 'message', get_option( Settings::OPTION ), 'the old default is gone' );
		$new_de = 'Eine Liste aller Cookies, die wir verwenden, finden Sie unter „Cookie-Liste“.';
		// The site is German: the default message comes back translated.
		add_filter( 'bfconsent_test_gettext', static fn( string $t ): string => str_starts_with( $t, 'We use cookies to run this site' ) ? $new_de : $t );
		$this->assertSame( $new_de, Settings::get( 'message' ) );
	}

	public function test_upgrade_replaces_the_exact_old_french_and_spanish_defaults(): void {
		foreach ( [ 2, 3 ] as $i ) {
			bfconsent_test_reset();
			update_option( Settings::OPTION, $this->stored_by_120( Settings::OLD_MESSAGES[ $i ] ) );
			Settings::upgrade();
			$this->assertArrayNotHasKey( 'message', get_option( Settings::OPTION ), 'old default ' . $i );
		}
	}

	public function test_upgrade_keeps_a_message_edited_by_one_character(): void {
		$edited = [
			Settings::OLD_MESSAGES[0] . ' ',
			substr( Settings::OLD_MESSAGES[0], 0, -1 ),
			str_replace( 'We use cookies', 'We use Cookies', Settings::OLD_MESSAGES[0] ),
			str_replace( 'Cookie-Einstellungen', 'Cookie-Einstellung', Settings::OLD_MESSAGES[1] ),
		];
		foreach ( $edited as $i => $message ) {
			bfconsent_test_reset();
			update_option( Settings::OPTION, $this->stored_by_120( $message ) );
			Settings::upgrade();
			$this->assertSame( $message, get_option( Settings::OPTION )['message'], 'edited message ' . $i . ' kept as written' );
			$this->assertSame( Settings::DB_VERSION, get_option( Settings::DB_VERSION_OPTION ) );
		}
	}

	public function test_upgrade_leaves_the_new_default_and_a_custom_message_alone(): void {
		$new = Settings::defaults()['message'];
		update_option( Settings::OPTION, $this->stored_by_120( $new ) );
		Settings::upgrade();
		$this->assertSame( $new, get_option( Settings::OPTION )['message'] );

		bfconsent_test_reset();
		update_option( Settings::OPTION, $this->stored_by_120( 'Our own <b>message</b>.' ) );
		Settings::upgrade();
		$this->assertSame( 'Our own <b>message</b>.', get_option( Settings::OPTION )['message'] );
	}

	public function test_upgrade_on_a_site_with_no_settings_or_no_message_writes_only_the_version(): void {
		Settings::upgrade();
		$this->assertFalse( get_option( Settings::OPTION ), 'no settings option is created' );
		$this->assertSame( Settings::DB_VERSION, get_option( Settings::DB_VERSION_OPTION ) );

		bfconsent_test_reset();
		update_option( Settings::OPTION, [ 'position' => 'bottom' ] );
		Settings::upgrade();
		$this->assertSame( [ 'position' => 'bottom' ], get_option( Settings::OPTION ) );

		bfconsent_test_reset();
		update_option( Settings::OPTION, 'garbage' );
		Settings::upgrade();
		$this->assertSame( 'garbage', get_option( Settings::OPTION ) );
	}

	public function test_upgrade_runs_once(): void {
		update_option( Settings::OPTION, $this->stored_by_120( Settings::OLD_MESSAGES[0] ) );
		Settings::upgrade();
		$this->assertArrayNotHasKey( 'message', get_option( Settings::OPTION ) );
		// The owner later pastes the old text back on purpose: it is theirs now.
		update_option( Settings::OPTION, $this->stored_by_120( Settings::OLD_MESSAGES[0] ) );
		Settings::upgrade();
		$this->assertSame( Settings::OLD_MESSAGES[0], get_option( Settings::OPTION )['message'], 'a later save is not touched' );
		// A newer recorded version is not run either.
		update_option( Settings::DB_VERSION_OPTION, '9.0.0' );
		Settings::upgrade();
		$this->assertSame( '9.0.0', get_option( Settings::DB_VERSION_OPTION ) );
	}

	public function test_upgrade_runs_per_site_on_a_network(): void {
		$GLOBALS['bfct']['multisite'] = true;
		$GLOBALS['bfct']['sites']     = [
			1 => [ Settings::OPTION => $this->stored_by_120( Settings::OLD_MESSAGES[0] ) ],
			2 => [ Settings::OPTION => $this->stored_by_120( Settings::OLD_MESSAGES[0] ) ],
		];
		$GLOBALS['bfct']['options']   = $GLOBALS['bfct']['sites'][1];
		// The first request to site 1 upgrades site 1 only.
		Settings::upgrade();
		$this->assertArrayNotHasKey( 'message', get_option( Settings::OPTION ) );
		switch_to_blog( 2 );
		$this->assertSame( Settings::OLD_MESSAGES[0], get_option( Settings::OPTION )['message'], 'site 2 not touched by site 1' );
		$this->assertFalse( get_option( Settings::DB_VERSION_OPTION ), 'site 2 has its own version' );
		// Site 2's own first request upgrades it.
		Settings::upgrade();
		$this->assertArrayNotHasKey( 'message', get_option( Settings::OPTION ) );
		restore_current_blog();
	}

	public function test_upgrade_writes_no_output(): void {
		update_option( Settings::OPTION, $this->stored_by_120( Settings::OLD_MESSAGES[0] ) );
		$this->assertSame( '', $this->capture( static fn() => Settings::upgrade() ) );
	}
}
