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
		$defaults = Settings::defaults();
		// The default message is shown with the sentence naming the floating button (on by default).
		$defaults['message'] = Settings::default_message( $defaults );
		$this->assertSame( $defaults, Settings::all() );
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

	public function test_defaults_remember_six_months_and_the_message_names_the_cookie_list(): void {
		$d = Settings::defaults();
		$this->assertSame( 182, $d['cookie_days'] );
		// WPMAP-591: the sentence about the list names the banner control that opens it, not the reopen control.
		$this->assertStringNotContainsString( 'available in Cookie settings', (string) $d['message'] );
		// The translated message stops at the list; the sentence about the floating button is added to it (a11y N-4).
		$this->assertStringEndsWith( 'A list of all the cookies we use is available under Cookie list.', (string) $d['message'] );
		// It still says how to change your mind: from the reopen control, by its label (WPMAP-591 cure, a11y LOW).
		$this->assertStringEndsWith( 'You can change your mind at any time from “Cookie settings”.', (string) Settings::get( 'message' ) );
		$this->assertNotContains( $d['message'], Settings::OLD_MESSAGES );
		$this->assertNotContains( Settings::get( 'message' ), Settings::OLD_MESSAGES );
	}

	/*
	 * WPMAP-595: the default message says only what is true of this site.
	 * Planted breaks, in Settings::bare_message(): put `if ( false ) {` for the
	 * test of the two Google IDs and "no Google without an ID" goes red; pass
	 * __( 'Accept All', 'bluefairy-consent' ) in place of $accept and "names the renamed buttons"
	 * goes red. In sanitize() put `[ $out ]` for `[ $before, $out ]` and "an
	 * unchanged default is not stored" goes red.
	 */

	public function test_the_default_message_names_google_only_while_a_google_id_is_set(): void {
		$without = 'We use cookies to run this site and, with your permission, optional cookies as well. Choose Accept All to allow optional cookies or Reject All to decline everything that is not essential. A list of all the cookies we use is available under Cookie list. You can change your mind at any time from “Cookie settings”.';
		$with    = 'We use cookies to run this site and, with your permission, to measure how it is used. We use Google Consent Mode, which tells Google tags what you have chosen. Choose Accept All to allow analytics cookies or Reject All to decline everything that is not essential. A list of all the cookies we use is available under Cookie list. You can change your mind at any time from “Cookie settings”.';
		$this->assertSame( $without, Settings::get( 'message' ), 'no Google without an ID' );
		update_option( Settings::OPTION, [ 'ga4_id' => 'G-ABC1234' ] );
		$this->assertSame( $with, Settings::get( 'message' ), 'Google Analytics' );
		update_option( Settings::OPTION, [ 'gtm_id' => 'GTM-ABC1234' ] );
		$this->assertSame( $with, Settings::get( 'message' ), 'Tag Manager' );
	}

	public function test_the_default_message_names_the_buttons_as_the_owner_named_them(): void {
		foreach ( [ '', 'G-ABC1234' ] as $id ) {
			update_option( Settings::OPTION, [ 'ga4_id' => $id, 'accept_label' => 'Yes to 100% of it', 'reject_label' => 'No, thanks' ] );
			$message = (string) Settings::get( 'message' );
			$this->assertStringContainsString( 'Choose Yes to 100% of it to allow ', $message, 'names the renamed buttons' );
			$this->assertStringContainsString( ' or No, thanks to decline everything', $message );
			$this->assertStringNotContainsString( 'Accept All', $message );
		}
		update_option( Settings::OPTION, [ 'accept_label' => ' ', 'reject_label' => '' ] );
		$this->assertStringContainsString( 'Choose Accept All to allow optional cookies or Reject All to', (string) Settings::get( 'message' ), 'a label that is empty' );
	}

	/**
	 * The default message never says less than Accept All allows. Planted
	 * breaks, in Settings: `return false;` first in offers_more_than_analytics()
	 * and "speaks of optional cookies" goes red; delete the test of
	 * $asking_categories and the add-on that reads the settings never comes back.
	 */
	public function test_with_another_optional_category_the_default_message_speaks_of_optional_cookies(): void {
		update_option( Settings::OPTION, [ 'ga4_id' => 'G-ABC1234' ] );
		$analytics = (string) Settings::get( 'message' );
		$optional  = 'We use cookies to run this site and, with your permission, optional cookies as well, for example to measure how it is used. We use Google Consent Mode, which tells Google tags what you have chosen. Choose Accept All to allow optional cookies or Reject All to decline everything that is not essential. A list of all the cookies we use is available under Cookie list. You can change your mind at any time from “Cookie settings”.';
		$required  = true;
		// Like Consent Pro, the add-on reads these settings while it is asked for its categories.
		add_filter(
			'bfconsent_categories',
			static function ( array $c ) use ( &$required ): array {
				return $c + [ 'extra' => [ 'label' => (string) Settings::all()['title'], 'required' => $required ] ];
			}
		);
		$this->assertSame( $analytics, Settings::get( 'message' ), 'a category that is always on changes nothing' );
		$required = false;
		$this->assertSame( $optional, Settings::get( 'message' ), 'speaks of optional cookies' );
		$this->assertArrayNotHasKey( 'message', Settings::sanitize( [ 'message' => $optional, 'reopen_button' => '1', 'ga4_id' => 'G-ABC1234' ] ), 'and it is the default: not stored' );
		update_option( Settings::OPTION, [ 'ga4_id' => 'G-ABC1234', 'message' => 'Our own.' ] );
		$this->assertSame( 'Our own.', Settings::get( 'message' ), 'an edited message is kept' );
		update_option( Settings::OPTION, [ 'ga4_id' => 'G-ABC1234' ] );
		remove_all_filters( 'bfconsent_categories' );
		$this->assertSame( $analytics, Settings::get( 'message' ), 'and back, without the category' );
	}

	public function test_an_unchanged_default_message_follows_ids_and_labels_changed_in_the_same_save(): void {
		$shown = (string) Settings::get( 'message' );
		$out   = Settings::sanitize( [ 'message' => $shown, 'reopen_button' => '1', 'ga4_id' => 'G-ABC1234', 'accept_label' => 'Allow' ] );
		$this->assertArrayNotHasKey( 'message', $out, 'an unchanged default is not stored' );
		update_option( Settings::OPTION, $out );
		$shown = (string) Settings::get( 'message' );
		$this->assertStringContainsString( 'Google Consent Mode', $shown );
		$this->assertStringContainsString( 'Choose Allow to allow analytics cookies', $shown );
		// The ID is taken out again.
		$out = Settings::sanitize( [ 'message' => $shown, 'reopen_button' => '1', 'accept_label' => 'Allow' ] );
		$this->assertArrayNotHasKey( 'message', $out );
		update_option( Settings::OPTION, $out );
		$this->assertStringNotContainsString( 'Google', (string) Settings::get( 'message' ) );
	}

	public function test_a_message_the_owner_edited_stays_as_written_whatever_the_ids_and_labels(): void {
		$own = str_replace( 'We use Google Consent Mode, which', 'Google Consent Mode', Settings::default_message( [ 'ga4_id' => 'G-ABC1234' ] ) );
		update_option( Settings::OPTION, Settings::sanitize( [ 'message' => $own, 'accept_label' => 'Allow' ] ) );
		$this->assertSame( $own, Settings::get( 'message' ), 'an edited message is shown as written' );
		// The sentence about the button deleted, with an ID set: the owner's own, also when the ID goes.
		update_option( Settings::OPTION, [ 'ga4_id' => 'G-ABC1234' ] );
		$bare = Settings::default_message( [ 'ga4_id' => 'G-ABC1234' ] );
		$out  = Settings::sanitize( [ 'message' => $bare, 'reopen_button' => '1' ] );
		$this->assertTrue( $out[ Settings::MESSAGE_AS_WRITTEN ] ?? false );
		update_option( Settings::OPTION, $out );
		$this->assertSame( $bare, Settings::get( 'message' ) );
	}

	/** Planted break: put 1 for 2.4 in Settings::contrast_with_white() and "the lightest grey that passes" goes red. */
	public function test_the_contrast_of_a_colour_with_white(): void {
		$this->assertEqualsWithDelta( 21.0, Settings::contrast_with_white( '#000000' ), 0.001 );
		$this->assertEqualsWithDelta( 1.0, Settings::contrast_with_white( '#fff' ), 0.001 );
		$this->assertEqualsWithDelta( 4.54, Settings::contrast_with_white( '#767676' ), 0.01, 'the lightest grey that passes' );
		$this->assertEqualsWithDelta( 4.48, Settings::contrast_with_white( '#777' ), 0.01, 'the first that does not, in short form' );
		$this->assertGreaterThan( 4.5, Settings::contrast_with_white( (string) Settings::defaults()['accent_color'] ), 'the brand blue' );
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
		$this->assertArrayNotHasKey( 'cookie_list', Settings::sanitize( [] ), 'the default is not stored' );
	}

	/** Planted break: in Settings::plain_text() put `return sanitize_text_field( $text );` and "the sign stays" goes red (the test double removes "%20" and the like, as WordPress does). */
	public function test_percent_signs_are_saved_as_typed(): void {
		$out = Settings::sanitize(
			[
				'title'       => '100%ab <b>ours</b>',
				'cookie_list' => 'a%20b|analytics|50%ff|Q%3D1|100% of a day',
			]
		);
		$this->assertSame( '100%ab ours', $out['title'], 'the sign stays, the tag does not' );
		$this->assertSame( 'a%20b|analytics|50%ff|Q%3D1|100% of a day', $out['cookie_list'] );
		$this->assertSame( 'a%20b', Settings::parse_cookies( $out['cookie_list'] )[0]['name'], 'also when the list is shown' );
		// The stand-in for the sign is not a way to type one.
		$this->assertSame( '20', Settings::sanitize( [ 'title' => "\u{E000}20" ] )['title'] );
	}

	/*
	 * The default Cookie list names Google's cookies only while a Google ID is
	 * set, and a list the owner saved is never changed. Planted breaks, in
	 * Settings: put `self::default_cookie_list( true )` in all() and "no Google
	 * cookie without an ID" goes red; put `[ $out, $before ]` for the choice by
	 * $stored in is_default_list() and "a stored list stays stored" goes red.
	 */

	/** @return list<string> The names in the Cookie list visitors see. */
	private function listed(): array {
		return array_column( Settings::parse_cookies( (string) Settings::get( 'cookie_list' ) ), 'name' );
	}

	public function test_the_default_cookie_list_names_googles_cookies_only_while_a_google_id_is_set(): void {
		$this->assertSame( [], $this->listed(), 'no Google cookie without an ID' );
		foreach ( [ 'ga4_id' => 'G-ABC1234', 'gtm_id' => 'GTM-ABC1234' ] as $key => $id ) {
			$out = Settings::sanitize( [ $key => $id, 'cookie_list' => (string) Settings::get( 'cookie_list' ) ] );
			$this->assertArrayNotHasKey( 'cookie_list', $out, 'the default as the screen showed it is not stored' );
			update_option( Settings::OPTION, $out );
			$this->assertSame( [ '_ga', '_ga_*' ], $this->listed(), $key );
			// The first save of an option is sanitised twice.
			$this->assertSame( $out, Settings::sanitize( Settings::sanitize( [ $key => $id ] ) ) );
		}
		$out = Settings::sanitize( [ 'cookie_list' => (string) Settings::get( 'cookie_list' ) ] );
		update_option( Settings::OPTION, $out );
		$this->assertSame( [], $this->listed(), 'the ID is taken out: its cookies go' );
	}

	/**
	 * Planted breaks: change a word of Settings::GOOGLE_WORDS and "the words of the translation" goes red; take
	 * in_this_language() out of is_default_list() and "shown in German, saved in English" does.
	 */
	public function test_the_default_cookie_list_is_known_again_in_every_language(): void {
		$words = Settings::GOOGLE_WORDS;
		foreach ( [ 1 => 'de_DE', 2 => 'fr_FR', 3 => 'es_ES' ] as $i => $locale ) {
			$file = ( require dirname( __DIR__, 2 ) . '/languages/bluefairy-consent-' . $locale . '.l10n.php' )['messages'];
			foreach ( $words as $all ) {
				$this->assertSame( $all[ $i ], $file[ $all[0] ] ?? null, 'the words of the translation: ' . $locale );
			}
		}
		$shown = "_ga|analytics|Google Analytics|{$words['visitors'][1]}|{$words['years'][1]}\n_ga_*|analytics|Google Analytics|{$words['visit'][1]}|{$words['years'][1]}";
		$this->assertArrayNotHasKey( 'cookie_list', Settings::sanitize( [ 'ga4_id' => 'G-ABC1234', 'cookie_list' => $shown ] ), 'shown in German, saved in English' );
		$own = str_replace( '_ga_*', '_ga_ABC', $shown );
		$this->assertSame( $own, Settings::sanitize( [ 'ga4_id' => 'G-ABC1234', 'cookie_list' => $own ] )['cookie_list'] ?? null, 'a list of their own is stored as written' );
		add_filter( 'bfconsent_test_gettext', static fn( string $t ): string => [ $words['visitors'][0] => $words['visitors'][1], $words['visit'][0] => $words['visit'][1], $words['years'][0] => $words['years'][1] ][ $t ] ?? $t );
		$this->assertSame( $shown, Settings::default_cookie_list( true ), 'the default is in the language in use' );
		$this->assertArrayNotHasKey( 'cookie_list', Settings::sanitize( [ 'ga4_id' => 'G-ABC1234', 'cookie_list' => $shown ] ) );
	}

	public function test_a_cookie_list_the_owner_saved_is_never_changed(): void {
		foreach ( [ Settings::default_cookie_list( true ), 'own|analytics|P|W|D' ] as $list ) {
			foreach ( [ '', 'G-ABC1234' ] as $id ) {
				update_option( Settings::OPTION, [ 'ga4_id' => $id, 'cookie_list' => $list ] );
				$this->assertSame( $list, Settings::get( 'cookie_list' ), 'shown as saved' );
				// The form without an ID: the site may load Google Analytics another way.
				$this->assertSame( $list, Settings::sanitize( [ 'cookie_list' => $list ] )['cookie_list'] ?? null, 'a stored list stays stored' );
				$this->assertSame( $list, Settings::sanitize( [] )['cookie_list'] ?? null, 'also when the form had no such field' );
			}
		}
	}

	/**
	 * Planted breaks, in Settings: put `array_key_exists( 'cookie_list', $saved )` for the test of '' in all() and "emptied before
	 * the update" goes red; in is_default_list() delete the test of '' and "not stored" does.
	 */
	public function test_an_emptied_cookie_list_is_the_default_one_again(): void {
		$google = Settings::default_cookie_list( true );
		foreach ( [ '' => '', 'G-ABC1234' => $google ] as $id => $default ) {
			update_option( Settings::OPTION, [ 'ga4_id' => $id, 'cookie_list' => 'own|analytics|P|W|D' ] );
			$out = Settings::sanitize( [ 'ga4_id' => $id, 'cookie_list' => " \n" ] );
			$this->assertArrayNotHasKey( 'cookie_list', $out, 'not stored' );
			update_option( Settings::OPTION, $out );
			$this->assertSame( $default, Settings::get( 'cookie_list' ) );
			update_option( Settings::OPTION, [ 'ga4_id' => $id, 'cookie_list' => '' ] );
			$this->assertSame( $default, Settings::get( 'cookie_list' ), 'emptied before the update' );
		}
	}

	/** Planted break: in Settings::has_own_list() put `return '' !== $list;` and "what 1.0.0 to 1.3.0 stored with every save" goes red. */
	public function test_the_default_list_of_an_older_version_is_no_list_of_their_own(): void {
		$old = "_ga|analytics|Google Analytics|Distinguishes visitors|2 years\n_ga_*|analytics|Google Analytics|Keeps the visit (session) state|2 years";
		foreach ( [ 'what 1.0.0 to 1.3.0 stored with every save' => $old, 'in German' => str_replace( array_column( Settings::GOOGLE_WORDS, 0 ), array_column( Settings::GOOGLE_WORDS, 1 ), $old ), 'emptied' => '' ] as $what => $list ) {
			$this->assertFalse( Settings::has_own_list( [ 'cookie_list' => $list ] ), $what );
		}
		$this->assertFalse( Settings::has_own_list( [] ), 'never saved' );
		$this->assertTrue( Settings::has_own_list( [ 'cookie_list' => $old . "\nmine|necessary|Us|Cart|1 day" ] ), 'with a line of their own' );
		// With a Google ID it follows the ID from the next save on; without one it stays, and the owner can say it is complete.
		update_option( Settings::OPTION, [ 'ga4_id' => 'G-ABC1234', 'cookie_list' => $old ] );
		$out = Settings::sanitize( [ 'ga4_id' => 'G-ABC1234', 'cookie_list' => $old, 'cookie_list_complete' => '1' ] );
		$this->assertSame( [ false, true ], [ array_key_exists( 'cookie_list', $out ), $out['cookie_list_complete'] ] );
		update_option( Settings::OPTION, [ 'cookie_list' => $old ] );
		$out = Settings::sanitize( [ 'cookie_list' => $old, 'cookie_list_complete' => '1' ] );
		$this->assertSame( [ $old, true ], [ $out['cookie_list'] ?? null, $out['cookie_list_complete'] ] );
	}

	/** German for the language in use 'de_DE', as WordPress translates. */
	private function german(): void {
		$words = array_column( Settings::GOOGLE_WORDS, 1, 0 );
		add_filter( 'bfconsent_test_gettext', static fn( string $t ): string => 'de_DE' === determine_locale() ? $words[ $t ] ?? $t : $t );
	}

	/**
	 * Planted breaks, in Settings: take switch_to_locale() out of site_cookie_list() and "in the language of the site" goes red; in
	 * is_default_list() put `$default === $list` for the comparison and "the line of an add-on" does.
	 */
	public function test_the_default_list_is_known_again_whatever_the_language_of_the_profile(): void {
		$this->german();
		foreach ( [ [ 'en_US', 'de_DE', '2 years' ], [ 'de_DE', 'en_US', '2 Jahre' ], [ 'de_DE', 'de_DE', '2 Jahre' ] ] as [ $site, $profile, $years ] ) {
			$GLOBALS['bfct']['site_locale'] = $site;
			$GLOBALS['bfct']['locale']      = $profile;
			$shown                          = Settings::site_cookie_list( [ 'ga4_id' => 'G-ABC1234' ] );
			$this->assertStringContainsString( $years, $shown, 'in the language of the site: ' . $site );
			$this->assertSame( $profile, determine_locale(), 'and back' );
			$this->assertArrayNotHasKey( 'cookie_list', Settings::sanitize( [ 'ga4_id' => 'G-ABC1234', 'cookie_list' => $shown ] ), 'saved as shown' );
		}
		// A line of an add-on, in English on a German site, or in the language in use.
		foreach ( [ '2 years', 'its own words' ] as $own ) {
			add_filter( 'bfconsent_default_cookie_list', static fn( array $l ): array => array_merge( $l, [ 'its own words' === $own ? '_x|analytics|X|' . determine_locale() . '|D' : '_fbp|analytics|Meta|Ads|2 years' ] ) );
			foreach ( [ 'de_DE', 'en_US' ] as $profile ) {
				$GLOBALS['bfct']['locale'] = $profile;
				foreach ( [ [], [ 'cookie_list' => Settings::site_cookie_list( [ 'ga4_id' => 'G-ABC1234' ] ) ] ] as $sent ) {
					$this->assertArrayNotHasKey( 'cookie_list', Settings::sanitize( [ 'ga4_id' => 'G-ABC1234' ] + $sent ), 'the line of an add-on: ' . $own . ', ' . $profile );
				}
			}
			remove_all_filters( 'bfconsent_default_cookie_list' );
		}
	}

	/*
	 * An emptied or impossible number. Planted breaks, in Settings: put
	 * `max( $min, $days )` for the first choice in cookie_days() and "the
	 * default, not one day" goes red; put `$min` for `max( $min, $before )` in
	 * policy_version() and "the number stored before" goes red.
	 */

	public function test_an_impossible_number_never_shortens_the_choice_or_asks_everyone_again(): void {
		update_option( Settings::OPTION, [ 'policy_version' => 4, 'cookie_days' => 30 ] );
		foreach ( [ '', ' ', '0', '-3', '12.5', '1e2', 'abc' ] as $typed ) {
			$out = Settings::sanitize( [ 'cookie_days' => $typed, 'policy_version' => $typed ] );
			$this->assertSame( 182, $out['cookie_days'], 'the default, not one day: ' . $typed );
			$this->assertSame( 4, $out['policy_version'], 'the number stored before: ' . $typed );
		}
		$out = Settings::sanitize( [ 'cookie_days' => '99999999999999999999', 'policy_version' => '99999999999999999999' ] );
		$this->assertSame( [ 395, 4 ], [ $out['cookie_days'], $out['policy_version'] ], 'too large' );
		$out = Settings::sanitize( [ 'cookie_days' => ' 1 ', 'policy_version' => '5' ] );
		$this->assertSame( [ 1, 5 ], [ $out['cookie_days'], $out['policy_version'] ], 'control: good numbers' );
		$this->assertSame( 4, Settings::sanitize( [] )['policy_version'], 'a save without the field' );
		update_option( Settings::OPTION, [ 'policy_version' => 'junk' ] );
		$this->assertSame( 1, Settings::sanitize( [ 'policy_version' => '' ] )['policy_version'] );
	}

	public function test_default_cookie_list_is_filterable_and_survives_a_bad_filter(): void {
		add_filter( 'bfconsent_default_cookie_list', fn( $l ) => array_merge( $l, [ '_fbp|marketing|Meta|Ads|3 months', 'broken' ] ) );
		$this->assertStringEndsWith( '_fbp|marketing|Meta|Ads|3 months', Settings::default_cookie_list() );
		bfconsent_test_reset();
		add_filter( 'bfconsent_default_cookie_list', fn() => 'nope' );
		$this->assertStringStartsWith( '_ga|analytics', Settings::default_cookie_list( true ) );
	}

	public function test_sanitize_does_not_store_texts_equal_to_the_default_so_they_follow_the_site_language(): void {
		$defaults = Settings::defaults();
		$input    = [];
		foreach ( Settings::TRANSLATED as $key ) {
			$input[ $key ] = $defaults[ $key ];
		}
		// The message as the screen shows it: with the button on (its default)
		// that is the default WITH the "change your mind" sentence.
		$input['message']       = Settings::default_message( Settings::all() );
		$input['reopen_button'] = '1';
		$out                    = Settings::sanitize( $input );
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
	 * breaks: delete the `unset( $kept[ $key ] );` line in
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

	public function test_old_messages_are_the_shipped_defaults_word_for_word(): void {
		$this->assertCount( 5, Settings::OLD_MESSAGES );
		$this->assertStringEndsWith( 'A list of all the cookies we use is available in Cookie settings, where you can change your mind at any time.', Settings::OLD_MESSAGES[0] );
		$this->assertStringEndsWith( 'finden Sie in den Cookie-Einstellungen, wo Sie Ihre Entscheidung jederzeit ändern können.', Settings::OLD_MESSAGES[1] );
		$this->assertStringEndsWith( 'est disponible dans les Paramètres des cookies, où vous pouvez changer d’avis à tout moment.', Settings::OLD_MESSAGES[2] );
		$this->assertStringEndsWith( 'y allí puedes cambiar de opinión en cualquier momento.', Settings::OLD_MESSAGES[3] );
		// 1.0.0 had neither Consent Mode nor the cookie list in its message.
		$this->assertSame( 'We use cookies to run this site and, with your permission, to measure how it is used. Choose Accept All to allow analytics cookies or Reject All to decline everything that is not essential. You can change your mind at any time from Cookie settings.', Settings::OLD_MESSAGES[4] );
	}

	public function test_upgrade_replaces_the_exact_old_english_default_with_the_new_default(): void {
		update_option( Settings::OPTION, $this->stored_by_120( Settings::OLD_MESSAGES[0] ) );
		Settings::upgrade();
		$saved = get_option( Settings::OPTION );
		$this->assertArrayNotHasKey( 'message', $saved, 'the old default is gone' );
		$this->assertSame( Settings::default_message( Settings::all() ), Settings::get( 'message' ) );
		$this->assertStringContainsString( 'available under Cookie list. You can change your mind at any time from “Cookie settings”.', (string) Settings::get( 'message' ) );
		// Nothing else in the option changed.
		$this->assertSame( 'bottom-right', $saved['position'] );
		$this->assertSame( 'G-ABC1234', $saved['ga4_id'] );
		$this->assertSame( Settings::DB_VERSION, get_option( Settings::DB_VERSION_OPTION ) );
	}

	public function test_upgrade_replaces_the_exact_old_german_default_so_the_new_german_one_shows(): void {
		update_option( Settings::OPTION, $this->stored_by_120( Settings::OLD_MESSAGES[1] ) );
		Settings::upgrade();
		$this->assertArrayNotHasKey( 'message', get_option( Settings::OPTION ), 'the old default is gone' );
		$new_de = 'Eine Liste aller Cookies, die wir verwenden, finden Sie unter „Cookie-Liste“.';
		// The site is German: the default message comes back translated, and the
		// sentence names the button by its German label (1.2.0 stored the English one, removed too).
		add_filter(
			'bfconsent_test_gettext',
			static fn( string $t ): string => match ( true ) {
				str_starts_with( $t, 'We use cookies to run this site' ) => $new_de,
				'You can change your mind at any time from “%s”.' === $t => 'Ihre Entscheidung können Sie jederzeit unter „%s“ ändern.',
				'Cookie settings' === $t => 'Cookie-Einstellungen',
				default => $t,
			}
		);
		$this->assertSame( $new_de . ' Ihre Entscheidung können Sie jederzeit unter „Cookie-Einstellungen“ ändern.', Settings::get( 'message' ) );
	}

	/*
	 * a11y N-4, Jennifer's decision "follow the real label": the default
	 * message names the floating button by its label, and leaves the sentence
	 * out while the button is off. Planted breaks: in
	 * Settings::default_message() drop the `empty( $s['reopen_button'] )`
	 * test and "no sentence with the button off" goes red; pass
	 * __( 'Cookie settings', 'bluefairy-consent' ) instead of $label to reopen_sentence() and
	 * "names the renamed button" goes red; remove the
	 * `foreach ( [ $before, $out ] as $shown ) {` block in sanitize() and the three "not stored" assertions
	 * in test_sanitize_does_not_store_the_default_message_as_shown go red.
	 */

	public function test_default_message_names_the_floating_button_by_its_label(): void {
		update_option( Settings::OPTION, [ 'settings_label' => 'Privacy choices' ] );
		$this->assertStringEndsWith( 'available under Cookie list. You can change your mind at any time from “Privacy choices”.', (string) Settings::get( 'message' ), 'names the renamed button' );
		$this->assertStringNotContainsString( 'Cookie settings', (string) Settings::get( 'message' ) );
	}

	public function test_default_message_leaves_the_sentence_out_while_the_button_is_off(): void {
		update_option( Settings::OPTION, [ 'reopen_button' => false ] );
		$this->assertStringEndsWith( 'available under Cookie list.', (string) Settings::get( 'message' ), 'no sentence with the button off' );
		$this->assertStringNotContainsString( 'change your mind', (string) Settings::get( 'message' ) );
		$this->assertSame( Settings::defaults()['message'], Settings::get( 'message' ) );
	}

	/** Planted break: in Settings::all() drop `$all['message'] === $defaults['message'] &&` and "with the button on" goes red. */
	public function test_a_custom_message_is_never_changed_by_the_label_or_the_button(): void {
		$custom = 'Our own message. You can change your mind at any time from Cookie settings.';
		update_option( Settings::OPTION, [ 'message' => $custom, 'reopen_button' => true, 'settings_label' => 'Privacy choices' ] );
		$this->assertSame( $custom, Settings::get( 'message' ), 'with the button on' );
		update_option( Settings::OPTION, [ 'message' => $custom, 'reopen_button' => false, 'settings_label' => 'Privacy choices' ] );
		$this->assertSame( $custom, Settings::get( 'message' ) );
	}

	public function test_sanitize_does_not_store_the_default_message_as_shown(): void {
		// The screen showed the default with the button on and the default label; the owner saves it unchanged.
		$shown = (string) Settings::get( 'message' );
		$out   = Settings::sanitize( [ 'message' => $shown, 'reopen_button' => '1' ] );
		$this->assertArrayNotHasKey( 'message', $out, 'unchanged default not stored' );
		// Same save, but the button is turned off: still the default, so the sentence goes.
		$out = Settings::sanitize( [ 'message' => $shown ] );
		$this->assertArrayNotHasKey( 'message', $out, 'default not stored when the button is turned off in the same save' );
		update_option( Settings::OPTION, $out );
		$this->assertStringNotContainsString( 'change your mind', (string) Settings::get( 'message' ) );
		// The owner renames the button in the same save: the message follows the new label.
		update_option( Settings::OPTION, [] );
		$out = Settings::sanitize( [ 'message' => $shown, 'reopen_button' => '1', 'settings_label' => 'Privacy choices' ] );
		$this->assertArrayNotHasKey( 'message', $out, 'default not stored when the label changes in the same save' );
		update_option( Settings::OPTION, $out );
		$this->assertStringEndsWith( 'from “Privacy choices”.', (string) Settings::get( 'message' ) );
	}

	/**
	 * A script that saves new labels together with the default message as it
	 * reads with them: still the default. Planted break: in
	 * Settings::sanitize() replace `foreach ( [ $before, $out ] as $shown ) {`
	 * with `foreach ( [ $before ] as $shown ) {` and "the default as it reads
	 * after the save" goes red.
	 */
	public function test_sanitize_does_not_store_the_default_message_of_the_settings_being_saved(): void {
		$new     = [
			'accept_label'   => 'Allow',
			'settings_label' => 'Privacy choices',
			'ga4_id'         => 'G-ABC1234',
			'reopen_button'  => '1',
		];
		$message = Settings::default_message( array_merge( Settings::defaults(), $new ) );
		$this->assertNotSame( Settings::get( 'message' ), $message, 'control: the screen showed another text' );
		$out = Settings::sanitize( $new + [ 'message' => $message ] );
		$this->assertArrayNotHasKey( 'message', $out, 'the default as it reads after the save' );
		update_option( Settings::OPTION, $out );
		$this->assertSame( $message, Settings::get( 'message' ) );
	}

	public function test_sanitize_stores_a_message_that_names_a_control_the_screen_did_not_show(): void {
		// Button off: the screen showed the message without the sentence. The
		// owner adds their own sentence for their own link: that is theirs.
		update_option( Settings::OPTION, [ 'reopen_button' => false ] );
		$own = Settings::defaults()['message'] . ' You can change your mind at any time from “Cookie settings”.';
		$out = Settings::sanitize( [ 'message' => $own ] );
		$this->assertSame( $own, $out['message'] );
	}

	/*
	 * WPMAP-543 cure 3, M-1, Jennifer's decision "a deleted sentence stays
	 * deleted". With the button on, the screen shows the default message plus
	 * "You can change your mind at any time from “<label>”." An owner who
	 * deletes only that sentence and saves has written their own message: it
	 * is stored (with the MESSAGE_AS_WRITTEN mark) and shown exactly as
	 * written. Planted breaks, each named in the test it turns red:
	 * - in Settings::all() drop `&& empty( $saved[ self::MESSAGE_AS_WRITTEN ] )`:
	 *   "shown as written" goes red (the sentence comes back);
	 * - in Settings::sanitize() replace the first clause of the `$as_written`
	 *   condition
	 *   (`( $out['message'] === $bare && self::default_message( $before ) !== self::bare_message( $before ) )`)
	 *   with `false`:
	 *   "stored as the owner's own" goes red in the delete, rename and
	 *   button-off tests;
	 * - in that clause drop
	 *   `&& self::default_message( $before ) !== self::bare_message( $before )`:
	 *   "not stored when the screen showed no sentence" goes red;
	 * - replace the second clause (it starts
	 *   `( ! empty( $stored[ self::MESSAGE_AS_WRITTEN ] ) && isset( $stored['message'] )`)
	 *   with `false`: "still the owner's own after an unchanged save" goes
	 *   red in the button-off test (with the button on the first clause
	 *   still holds, by design);
	 * - delete the `if ( 'message' === $key && $as_written ) { continue; }`
	 *   block: "kept in the language it was written in" goes red;
	 * - drop `$submitted &&` from the `$as_written` condition: "no message
	 *   submitted" goes red (a save without a message field, e.g. from code,
	 *   would mark the default as the owner's own), and so does "an empty box
	 *   is the default again";
	 * - in the second clause replace
	 *   `wp_kses( (string) $stored['message'], self::allowed_html() ) === $out['message']`
	 *   with `true`: "the sentence put back is the default again" goes red;
	 * - replace `$as_written = $submitted && (` with
	 *   `$as_written = $submitted && [] !== $stored && (`: "kept by the second
	 *   pass of the first save" goes red.
	 */

	public function test_deleting_only_the_change_your_mind_sentence_keeps_it_deleted(): void {
		$bare = (string) Settings::defaults()['message'];
		$this->assertStringEndsWith( 'from “Cookie settings”.', (string) Settings::get( 'message' ), 'the screen shows the sentence' );
		$out = Settings::sanitize( [ 'message' => $bare, 'reopen_button' => '1' ] );
		$this->assertSame( $bare, $out['message'] ?? null, 'stored as the owner\'s own' );
		$this->assertTrue( $out[ Settings::MESSAGE_AS_WRITTEN ] ?? false );
		update_option( Settings::OPTION, $out );
		$this->assertSame( $bare, Settings::get( 'message' ), 'shown as written' );
		$this->assertStringNotContainsString( 'change your mind', (string) Settings::get( 'message' ) );
		// The next save, with the screen now showing the message without the
		// sentence and nothing changed, keeps it the owner's own.
		$out = Settings::sanitize( [ 'message' => (string) Settings::get( 'message' ), 'reopen_button' => '1' ] );
		$this->assertTrue( $out[ Settings::MESSAGE_AS_WRITTEN ] ?? false, 'still the owner\'s own after an unchanged save' );
		update_option( Settings::OPTION, $out );
		$this->assertSame( $bare, Settings::get( 'message' ) );
	}

	public function test_the_first_save_keeps_a_deleted_sentence_deleted(): void {
		// Nothing is stored yet: WordPress then sanitises the value twice
		// before it writes it, and no option exists in either pass.
		$bare = (string) Settings::defaults()['message'];
		$once = Settings::sanitize( [ 'message' => $bare, 'reopen_button' => '1' ] );
		$out  = Settings::sanitize( $once );
		$this->assertSame( $bare, $out['message'] ?? null, 'kept by the second pass of the first save' );
		$this->assertTrue( $out[ Settings::MESSAGE_AS_WRITTEN ] ?? false );
	}

	public function test_putting_the_sentence_back_makes_the_message_the_default_again(): void {
		$shown = (string) Settings::get( 'message' );
		update_option( Settings::OPTION, Settings::sanitize( [ 'message' => (string) Settings::defaults()['message'], 'reopen_button' => '1' ] ) );
		$this->assertNotSame( $shown, Settings::get( 'message' ), 'control: the sentence is deleted' );
		$out = Settings::sanitize( [ 'message' => $shown, 'reopen_button' => '1' ] );
		$this->assertArrayNotHasKey( 'message', $out, 'the sentence put back is the default again' );
		$this->assertArrayNotHasKey( Settings::MESSAGE_AS_WRITTEN, $out );
		update_option( Settings::OPTION, array_merge( $out, [ 'settings_label' => 'Privacy choices' ] ) );
		$this->assertStringEndsWith( 'from “Privacy choices”.', (string) Settings::get( 'message' ) );
	}

	public function test_emptying_the_box_makes_the_message_the_default_again(): void {
		$shown = (string) Settings::get( 'message' );
		update_option( Settings::OPTION, Settings::sanitize( [ 'message' => (string) Settings::defaults()['message'], 'reopen_button' => '1' ] ) );
		$out = Settings::sanitize( [ 'message' => '', 'reopen_button' => '1' ] );
		$this->assertArrayNotHasKey( Settings::MESSAGE_AS_WRITTEN, $out, 'an empty box is the default again' );
		$this->assertArrayNotHasKey( 'message', $out );
		update_option( Settings::OPTION, $out );
		$this->assertSame( $shown, Settings::get( 'message' ) );
	}

	public function test_a_message_kept_as_written_stays_in_the_language_it_was_written_in(): void {
		$bare = (string) Settings::defaults()['message'];
		update_option( Settings::OPTION, Settings::sanitize( [ 'message' => $bare, 'reopen_button' => '1' ] ) );
		// The site language changes later: the owner's own message is shown as written, in English.
		add_filter( 'bfconsent_test_gettext', static fn( string $t ): string => str_starts_with( $t, 'We use cookies to run this site' ) ? 'Wir verwenden Cookies.' : $t );
		$this->assertSame( $bare, Settings::get( 'message' ), 'kept in the language it was written in' );
	}

	public function test_renaming_the_button_and_deleting_the_sentence_in_one_save_keeps_it_deleted(): void {
		$bare = (string) Settings::defaults()['message'];
		$out  = Settings::sanitize( [ 'message' => $bare, 'reopen_button' => '1', 'settings_label' => 'Privacy choices' ] );
		$this->assertSame( $bare, $out['message'] ?? null, 'stored as the owner\'s own' );
		update_option( Settings::OPTION, $out );
		$this->assertSame( $bare, Settings::get( 'message' ) );
		$this->assertStringNotContainsString( 'Privacy choices', (string) Settings::get( 'message' ) );
	}

	public function test_turning_the_button_off_and_deleting_the_sentence_in_one_save_keeps_it_deleted(): void {
		$bare = (string) Settings::defaults()['message'];
		$out  = Settings::sanitize( [ 'message' => $bare ] );
		$this->assertSame( $bare, $out['message'] ?? null, 'stored as the owner\'s own' );
		$this->assertFalse( $out['reopen_button'] );
		update_option( Settings::OPTION, $out );
		$this->assertSame( $bare, Settings::get( 'message' ) );
		// Turned back on later: the deleted sentence does not come back.
		update_option( Settings::OPTION, array_merge( $out, [ 'reopen_button' => true ] ) );
		$this->assertSame( $bare, Settings::get( 'message' ) );
	}

	public function test_the_bare_default_saved_while_the_button_was_off_stays_the_default(): void {
		// Button off: the screen showed the default without the sentence. Saved unchanged, it is still the default.
		update_option( Settings::OPTION, [ 'reopen_button' => false ] );
		$out = Settings::sanitize( [ 'message' => (string) Settings::get( 'message' ) ] );
		$this->assertArrayNotHasKey( 'message', $out, 'not stored when the screen showed no sentence' );
		$this->assertArrayNotHasKey( Settings::MESSAGE_AS_WRITTEN, $out );
		// Turned on later, the default follows the button again.
		update_option( Settings::OPTION, array_merge( $out, [ 'reopen_button' => true ] ) );
		$this->assertStringEndsWith( 'from “Cookie settings”.', (string) Settings::get( 'message' ) );
	}

	public function test_a_message_kept_as_written_survives_an_unchanged_save_with_the_button_off(): void {
		$bare = (string) Settings::defaults()['message'];
		update_option( Settings::OPTION, [ 'message' => $bare, Settings::MESSAGE_AS_WRITTEN => true, 'reopen_button' => false ] );
		$out = Settings::sanitize( [ 'message' => $bare ] );
		$this->assertTrue( $out[ Settings::MESSAGE_AS_WRITTEN ] ?? false, 'still the owner\'s own after an unchanged save' );
		update_option( Settings::OPTION, array_merge( $out, [ 'reopen_button' => true ] ) );
		$this->assertSame( $bare, Settings::get( 'message' ) );
	}

	public function test_the_as_written_mark_is_not_stored_with_any_other_message(): void {
		$this->assertArrayNotHasKey( Settings::MESSAGE_AS_WRITTEN, Settings::sanitize( [ 'message' => 'Our own words.', 'reopen_button' => '1' ] ) );
		$this->assertArrayNotHasKey( Settings::MESSAGE_AS_WRITTEN, Settings::sanitize( [ 'reopen_button' => '1' ] ), 'no message submitted' );
	}

	public function test_upgrade_replaces_the_exact_old_french_and_spanish_defaults_and_the_one_of_1_0_0(): void {
		foreach ( [ 2, 3, 4 ] as $i ) {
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

	/** Planted break: delete the add_option() line in Settings::upgrade() and "an empty option" goes red. */
	public function test_upgrade_on_a_site_with_no_settings_adds_an_empty_option_and_no_message_changes_nothing(): void {
		Settings::upgrade();
		$this->assertSame( [], get_option( Settings::OPTION ), 'an empty option, so WordPress need not look for it on every request' );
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

	/*
	 * WPMAP-595: 1.0.0 to 1.2.x stored every text on save, in English, so the
	 * title and the labels of a German, French or Spanish site stayed English.
	 * The same step removes them when they are word for word the old default.
	 * Planted breaks, in Settings: delete the 'accept_label' row of OLD_TEXTS
	 * and "only the unedited texts are gone" goes red; in upgrade() put
	 * `in_array( strtolower( (string) $kept[ $key ] ), array_map( 'strtolower', $old ), true )`
	 * for the in_array() call and "accept_label edited by one character is kept" goes
	 * red.
	 */

	public function test_upgrade_removes_the_unedited_title_and_labels_so_they_follow_the_site_language(): void {
		update_option( Settings::OPTION, $this->stored_by_120( 'Our own message.' ) );
		Settings::upgrade();
		$this->assertSame(
			[
				'message'     => 'Our own message.',
				'position'    => 'bottom-right',
				'ga4_id'      => 'G-ABC1234',
				'cookie_days' => 182,
			],
			get_option( Settings::OPTION ),
			'only the unedited texts are gone'
		);
		add_filter( 'bfconsent_test_gettext', static fn( string $t ): string => 'DE ' . $t );
		foreach ( [
			'title'          => 'DE We respect your privacy',
			'accept_label'   => 'DE Accept All',
			'reject_label'   => 'DE Reject All',
			'settings_label' => 'DE Cookie settings',
		] as $key => $expected ) {
			$this->assertSame( $expected, Settings::get( $key ), $key . ' follows the site language' );
		}
	}

	public function test_upgrade_keeps_a_title_or_label_edited_by_one_character(): void {
		$edited = [
			'title'          => 'We respect your privacy.',
			'accept_label'   => 'Accept all',
			'reject_label'   => 'Reject  All',
			'settings_label' => 'Cookie setting',
		];
		update_option( Settings::OPTION, array_merge( $this->stored_by_120( Settings::OLD_MESSAGES[4] ), $edited ) );
		Settings::upgrade();
		$saved = get_option( Settings::OPTION );
		$this->assertArrayNotHasKey( 'message', $saved );
		foreach ( $edited as $key => $text ) {
			$this->assertSame( $text, $saved[ $key ] ?? null, $key . ' edited by one character is kept' );
		}
	}

	/*
	 * Up to 1.3.0 a save stored the default Cookie list too, with Google's
	 * cookies in it. The update keeps it, edited or not: only the owner knows
	 * whether the site loads Google Analytics another way.
	 */

	private const COOKIE_LIST_130 = "_ga|analytics|Google Analytics|Distinguishes visitors|2 years\n_ga_*|analytics|Google Analytics|Keeps the visit (session) state|2 years";

	public function test_upgrade_keeps_the_stored_cookie_list(): void {
		foreach ( [
			'unedited'      => self::COOKIE_LIST_130,
			'one character' => self::COOKIE_LIST_130 . '.',
			'a line more'   => self::COOKIE_LIST_130 . "\nown|necessary|P|W|D",
			'a line less'   => '_ga|analytics|Google Analytics|Distinguishes visitors|2 years',
			'emptied'       => '',
		] as $what => $list ) {
			delete_option( Settings::DB_VERSION_OPTION );
			update_option( Settings::OPTION, [ 'title' => 'We respect your privacy', 'ga4_id' => '', 'cookie_list' => $list ] );
			Settings::upgrade();
			$this->assertSame( [ 'ga4_id' => '', 'cookie_list' => $list ], get_option( Settings::OPTION ), $what . ' (control: the old default title went)' );
		}
	}

	public function test_a_list_that_names_googles_cookies_without_a_google_id_is_noticed(): void {
		$none = [ 'ga4_id' => '', 'gtm_id' => '' ];
		foreach ( [ self::COOKIE_LIST_130, "x|necessary|P|W|D\n_ga_ABC|analytics|G|W|D" ] as $list ) {
			$this->assertTrue( Settings::lists_google_without_id( [ 'cookie_list' => $list ] + $none ) );
			$this->assertFalse( Settings::lists_google_without_id( [ 'cookie_list' => $list, 'ga4_id' => 'G-ABC1234' ] + $none ), 'with an Analytics ID' );
			$this->assertFalse( Settings::lists_google_without_id( [ 'cookie_list' => $list, 'gtm_id' => 'GTM-ABC123' ] + $none ), 'with a Tag Manager ID' );
		}
		foreach ( [ '', 'my_ga|analytics|P|W|D' ] as $list ) {
			$this->assertFalse( Settings::lists_google_without_id( [ 'cookie_list' => $list ] + $none ), 'list: ' . $list );
		}
	}

	public function test_a_site_that_already_ran_the_1_3_1_step_keeps_working_with_what_it_stored(): void {
		// A test site that ran an earlier build of 1.3.1: version recorded, English texts still stored.
		$stored = $this->stored_by_120( 'Our own message.' );
		update_option( Settings::OPTION, $stored );
		update_option( Settings::DB_VERSION_OPTION, '1.3.1' );
		Settings::upgrade();
		$this->assertSame( $stored, get_option( Settings::OPTION ) );
		$this->assertSame( 'Accept All', Settings::get( 'accept_label' ) );
	}

	public function test_upgrade_asks_for_no_translation_because_it_runs_before_init(): void {
		$asked = 0;
		add_filter(
			'bfconsent_test_gettext',
			static function ( string $t ) use ( &$asked ): string {
				++$asked;
				return $t;
			}
		);
		update_option( Settings::OPTION, $this->stored_by_120( Settings::OLD_MESSAGES[0] ) );
		Settings::upgrade();
		$this->assertSame( 0, $asked );
		Settings::all();
		$this->assertGreaterThan( 0, $asked, 'the counter counts' );
	}

	/*
	 * WPMAP-595: the English sentence sets the button's label apart in
	 * quotation marks, as the German, French and Spanish ones do. Planted
	 * break: take the quotation marks out of the text in
	 * Settings::reopen_sentence() and "the label is quoted" goes red.
	 */
	public function test_the_sentence_puts_the_buttons_label_in_quotation_marks(): void {
		$this->assertSame( 'You can change your mind at any time from “Manage”.', Settings::reopen_sentence( 'Manage' ), 'the label is quoted' );
	}
}
