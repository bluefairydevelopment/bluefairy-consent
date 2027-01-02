<?php
/**
 * Settings screen.
 *
 * Planted breaks, each with the assertion it turns red:
 * - Admin::cookie_fields(): move the cookie_list row to google_fields() ->
 *   "the group of cookie_list".
 * - Admin::render(): delete the `echo '<h2>' . esc_html__( 'Add-on settings'` line -> "rows of an
 *   older add-on are still shown".
 * - Admin::attributes(): put '' for the aria-describedby part -> "the help text
 *   is linked to its field".
 * - Admin::banner_fields(): print $position for $label in the options -> "a
 *   position in words".
 * - Admin::privacy_url(): put '' for get_privacy_policy_url() -> "filled in
 *   from WordPress".
 * - Admin::privacy_url(): drop the array_key_exists() half -> "an address left
 *   empty stays empty".
 * - Admin::action_links(): delete the current_user_can() check -> "no link for
 *   a user who may not open it".
 *
 * @package BlueFairy\Consent
 */

declare(strict_types=1);

namespace BlueFairy\Consent\Tests\Unit;

use BlueFairy\Consent\Admin;
use BlueFairy\Consent\Settings;
use BlueFairy\Consent\Tests\TestCase;

final class AdminTest extends TestCase {

	public function test_register_hooks_setting_and_menu(): void {
		Admin::register();
		do_action( 'admin_init' );
		do_action( 'admin_menu' );
		$this->assertSame( [ Settings::class, 'sanitize' ], $GLOBALS['bfct']['settings'][ Settings::OPTION ]['sanitize_callback'] );
		$this->assertSame( 'manage_options', $GLOBALS['bfct']['pages'][ Admin::PAGE ]['cap'] );
	}

	public function test_render_shows_every_field_and_the_template_notice(): void {
		add_filter( 'bfconsent_woocommerce_active', static fn() => true );
		$out = $this->capture( [ Admin::class, 'render' ] );
		foreach ( array_keys( Settings::defaults() ) as $key ) {
			$this->assertSame( 1, substr_count( $out, 'id="bfc-' . $key . '" name="bfconsent_settings[' . $key . ']"' ), $key );
			$this->assertStringContainsString( '<label for="bfc-' . $key . '">', $out, $key . ' has a label' );
		}
		$this->assertStringContainsString( 'it is not legal advice', $out );
		$this->assertStringContainsString( 'value="bottom-left" selected="selected"', $out );
		$this->assertStringContainsString( 'name="bfconsent_settings[respect_gpc]" value="1" checked="checked"', $out );
	}

	/** Each group and the settings it holds, in the order of the screen. */
	public function test_every_setting_is_in_its_group(): void {
		add_filter( 'bfconsent_woocommerce_active', static fn() => true );
		$out    = $this->capture( [ Admin::class, 'render' ] );
		$groups = [
			'Banner'  => [ 'title', 'message', 'privacy_url', 'accept_label', 'reject_label', 'reopen_button', 'settings_label', 'position', 'accent_color', 'cookie_days', 'policy_version', 'respect_gpc' ],
			'Google'  => [ 'ga4_id', 'gtm_id' ],
			'Cookies' => [ 'disable_wc_order_attribution', 'cookie_list', 'cookie_list_complete' ],
		];
		$this->assertSame( array_keys( $groups ), $this->headings( $out ) );
		$parts = explode( '<h2>', $out );
		foreach ( array_values( $groups ) as $i => $keys ) {
			preg_match_all( '/name="bfconsent_settings\[(\w+)\]"/', $parts[ $i + 1 ], $found );
			$this->assertSame( $keys, $found[1], 'the group of ' . implode( ', ', $keys ) );
		}
	}

	/** @return list<string> The group headings on the screen. */
	private function headings( string $out ): array {
		preg_match_all( '#<h2>(.*?)</h2>#', $out, $found );
		return $found[1];
	}

	public function test_an_add_on_adds_fields_to_a_group_and_groups_of_its_own(): void {
		$print = static function ( array $args ): void {
			echo '<i>' . $args['label_for'] . '</i>';
		};
		add_action(
			'bfconsent_settings_fields',
			static function ( string $page ) use ( $print ): void {
				add_settings_field( 'x', 'X', $print, $page, 'bfconsent_google', [ 'label_for' => 'in-google' ] );
				add_settings_section( 'own', 'Own group', '__return_null', $page );
				add_settings_field( 'y', 'Y', $print, $page, 'own', [ 'label_for' => 'in-own' ] );
			}
		);
		$out = $this->capture( [ Admin::class, 'render' ] );
		$this->assertSame( [ 'Banner', 'Google', 'Cookies', 'Own group' ], $this->headings( $out ), 'no empty group for older add-ons' );
		$this->assertLessThan( strpos( $out, '<h2>Cookies</h2>' ), strpos( $out, '<i>in-google</i>' ) );
		$this->assertGreaterThan( strpos( $out, '<h2>Own group</h2>' ), strpos( $out, '<i>in-own</i>' ) );
	}

	public function test_rows_of_an_older_add_on_are_shown_in_a_table_inside_the_form(): void {
		add_action(
			'bfconsent_settings_rows',
			static function (): void {
				echo '<tr id="pro-row"></tr>';
			}
		);
		$out = $this->capture( [ Admin::class, 'render' ] );
		$this->assertStringContainsString( '<h2>Add-on settings</h2><table class="form-table" role="presentation"><tr id="pro-row"></tr></table>', $out, 'rows of an older add-on are still shown' );
		$this->assertLessThan( strpos( $out, '</form>' ), strpos( $out, 'pro-row' ) );
	}

	public function test_each_help_text_is_linked_to_its_field(): void {
		add_filter( 'bfconsent_woocommerce_active', static fn() => true );
		$GLOBALS['bfct']['privacy_page'] = 'https://example.com/privacy/';
		$out                             = $this->capture( [ Admin::class, 'render' ] );
		preg_match_all( '/class="description" id="bfc-(\w+)-help"/', $out, $helps );
		$this->assertSame( [ 'title', 'message', 'privacy_url', 'accept_label', 'reject_label', 'reopen_button', 'settings_label', 'accent_color', 'policy_version', 'ga4_id', 'gtm_id', 'disable_wc_order_attribution', 'cookie_list', 'cookie_list_complete' ], $helps[1] );
		$this->assertSame( substr_count( $out, 'class="description"' ), count( $helps[1] ), 'every help text can be linked' );
		foreach ( $helps[1] as $key ) {
			$this->assertStringContainsString( ' aria-describedby="bfc-' . $key . '-help" id="bfc-' . $key . '"', $out, 'the help text is linked to its field: ' . $key );
		}
		$this->assertSame( substr_count( $out, 'aria-describedby=' ), count( $helps[1] ), 'and no field points at a text that is not there' );
	}

	/** Planted break: put `max="395"` for the largest number in Admin::number() and "the largest policy version" goes red. */
	public function test_the_number_boxes_carry_their_range(): void {
		$out = $this->capture( [ Admin::class, 'render' ] );
		$this->assertStringContainsString( '<input type="number" min="1" max="395" id="bfc-cookie_days" name="bfconsent_settings[cookie_days]" value="182">', $out );
		$this->assertStringContainsString( '<input type="number" min="1" max="2147483647" aria-describedby="bfc-policy_version-help" id="bfc-policy_version" name="bfconsent_settings[policy_version]" value="1">', $out, 'the largest policy version' );
	}

	/** Planted break: in Admin::banner_fields() put '' for the help text of message and "what the box holds" goes red. */
	public function test_the_message_box_says_when_the_text_follows_the_other_settings(): void {
		$out = $this->capture( [ Admin::class, 'render' ] );
		$this->assertMatchesRegularExpression( '/id="bfc-message-help">The default follows your other settings: [^<]+ Once you change the text, it stays as you wrote it[^<]+ Empty the box and save to go back to the default\. [^<]+<\/p>/', $out, 'what the box holds' );
	}

	public function test_the_cookie_list_hints_at_googles_cookies_only_without_a_google_id(): void {
		foreach ( [ '' => 1, 'G-ABC1234' => 0 ] as $id => $times ) {
			update_option( Settings::OPTION, [ 'ga4_id' => $id, 'cookie_list' => '_ga|analytics|Google|Visitors|2 years' ] );
			$this->assertSame( $times, substr_count( $this->capture( [ Admin::class, 'render' ] ), '<p class="description" id="bfc-cookie_list-help">The list names Google Analytics’ cookies (_ga), and no Google ID is set above.' ), 'ID: ' . $id );
		}
	}

	/** Planted break: in Admin::banner_fields() end the help text of policy_version after "again." and "what to do about a page cache" goes red. */
	public function test_the_policy_version_says_to_clear_the_page_cache(): void {
		$out = $this->capture( [ Admin::class, 'render' ] );
		$this->assertStringContainsString( 'id="bfc-policy_version-help">Raise it to ask every visitor again. Then clear your page cache, if you have one: pages it holds from before the change do not ask again.</span>', $out, 'what to do about a page cache' );
	}

	public function test_the_positions_are_named_in_words_and_can_be_translated(): void {
		add_filter( 'bfconsent_test_gettext', static fn( string $t ): string => 'Bottom right corner' === $t ? 'Ecke unten rechts' : $t );
		$out = $this->capture( [ Admin::class, 'render' ] );
		$this->assertStringContainsString( '<option value="bottom-left" selected="selected">Bottom left corner</option><option value="bottom-right">Ecke unten rechts</option><option value="bottom">Across the bottom</option>', $out, 'a position in words' );
	}

	public function test_the_privacy_policy_page_is_filled_in_until_the_field_was_saved_once(): void {
		$field = static fn( string $value ): string => 'value="' . $value . '"';
		$this->assertStringNotContainsString( 'Filled in from', $this->capture( [ Admin::class, 'render' ] ), 'control: WordPress has no privacy page' );
		$GLOBALS['bfct']['privacy_page'] = 'https://example.com/privacy/';
		$out                             = $this->capture( [ Admin::class, 'render' ] );
		$this->assertStringContainsString( $field( 'https://example.com/privacy/' ), $out, 'filled in from WordPress' );
		$this->assertStringContainsString( 'once you press Save Changes', $out, 'and the owner is told' );
		$this->assertSame( '', Settings::get( 'privacy_url' ), 'the banner has no link before the owner saves' );
		update_option( Settings::OPTION, [ 'privacy_url' => '' ] );
		$this->assertStringNotContainsString( 'https://example.com/privacy/', $this->capture( [ Admin::class, 'render' ] ), 'an address left empty stays empty' );
		update_option( Settings::OPTION, [ 'privacy_url' => 'https://example.com/own/' ] );
		$out = $this->capture( [ Admin::class, 'render' ] );
		$this->assertStringContainsString( $field( 'https://example.com/own/' ), $out );
		$this->assertStringNotContainsString( 'Filled in from', $out );
	}

	public function test_the_plugins_screen_links_to_the_settings(): void {
		Admin::register();
		$hook = 'plugin_action_links_' . plugin_basename( BFCONSENT_FILE );
		$this->assertSame(
			[ '<a href="https://example.com/wp-admin/options-general.php?page=bluefairy-consent">Settings</a>', 'Deactivate' ],
			array_values( apply_filters( $hook, [ 'deactivate' => 'Deactivate' ] ) ),
			'Settings comes first'
		);
		$this->assertCount( 1, apply_filters( $hook, null ), 'a filter that returned no list' );
		$GLOBALS['bfct']['can'] = false;
		$this->assertSame( [ 'Deactivate' ], apply_filters( $hook, [ 'Deactivate' ] ), 'no link for a user who may not open it' );
	}

	/** Planted break: in Admin::cookie_list_hint() put `if ( false ) {` for the test of the stored option and "gone once a list is saved" goes red. */
	public function test_the_hint_about_the_cookie_list_goes_once_one_is_saved(): void {
		$hint = '<div class="notice notice-info inline"><p>Fill in the <a href="#bfc-cookie_list">Cookie list</a> with every cookie your site sets';
		$this->assertStringContainsString( $hint, $this->capture( [ Admin::class, 'render' ] ), 'nothing saved yet' );
		update_option( Settings::OPTION, Settings::sanitize( Settings::all() ) );
		$this->assertStringContainsString( $hint, $this->capture( [ Admin::class, 'render' ] ), 'the default list is no list of their own' );
		update_option( Settings::OPTION, Settings::sanitize( [ 'cookie_list' => 'mine|necessary|Us|Cart|1 day' ] + Settings::all() ) );
		$this->assertStringNotContainsString( 'Fill in the', $this->capture( [ Admin::class, 'render' ] ), 'gone once a list is saved' );
	}

	/**
	 * Planted breaks: in Admin::cookie_list_hint() drop the cookie_list_complete half and "gone" goes red; in
	 * Settings::sanitize() drop the array_key_exists() half and "says nothing about a list of their own" does.
	 */
	public function test_the_hint_goes_when_the_owner_says_the_default_list_is_complete(): void {
		$form = [ 'ga4_id' => 'G-ABC1234' ] + Settings::all();
		update_option( Settings::OPTION, Settings::sanitize( [ 'cookie_list_complete' => '1' ] + $form ) );
		$out = $this->capture( [ Admin::class, 'render' ] );
		$this->assertStringNotContainsString( 'Fill in the', $out, 'gone' );
		$this->assertStringContainsString( 'name="bfconsent_settings[cookie_list_complete]" value="1" checked="checked"', $out, 'the tick is shown' );
		$this->assertArrayNotHasKey( 'cookie_list', get_option( Settings::OPTION ), 'the list is still the default' );
		$this->assertStringStartsWith( '_ga|', (string) Settings::get( 'cookie_list' ), 'and follows the Google ID' );
		update_option( Settings::OPTION, Settings::sanitize( [ 'cookie_list_complete' => '' ] + Settings::all() ) ); // The screen as it is, without the tick.
		$this->assertStringContainsString( 'Fill in the', $this->capture( [ Admin::class, 'render' ] ), 'back without the tick' );
		update_option( Settings::OPTION, Settings::sanitize( [ 'cookie_list_complete' => '1', 'cookie_list' => 'mine|necessary|Us|Cart|1 day' ] + $form ) );
		$this->assertFalse( get_option( Settings::OPTION )['cookie_list_complete'], 'it says nothing about a list of their own' );
		unset( $GLOBALS['bfct']['fields'] ); // The next page load.
		$this->assertStringNotContainsString( 'cookie_list_complete', $this->capture( [ Admin::class, 'render' ] ), 'no box then' );
	}

	/** Planted break: in Admin::cookie_fields() put `$s['cookie_list']` for `$list` in the box and "as visitors read it" goes red. */
	public function test_the_cookie_list_box_is_in_the_language_of_the_site(): void {
		$words = array_column( Settings::GOOGLE_WORDS, 1, 0 );
		add_filter( 'bfconsent_test_gettext', static fn( string $t ): string => 'de_DE' === determine_locale() ? $words[ $t ] ?? $t : $t );
		$GLOBALS['bfct']['locale'] = 'de_DE'; // The profile; the site is in English.
		update_option( Settings::OPTION, [ 'ga4_id' => 'G-ABC1234' ] );
		$this->assertStringContainsString( '>_ga|analytics|Google Analytics|Distinguishes visitors|2 years', $this->capture( [ Admin::class, 'render' ] ), 'as visitors read it' );
		$own = '_ga|analytics|Google Analytics|Unterscheidet Besucher|2 Jahre' . "\n" . 'mine|necessary|Us|Cart|1 day';
		update_option( Settings::OPTION, [ 'ga4_id' => 'G-ABC1234', 'cookie_list' => $own ] );
		$this->assertStringContainsString( '>' . $own . '</textarea>', $this->capture( [ Admin::class, 'render' ] ), 'a list of their own as it is' );
	}

	/** Planted break: in Admin::cookie_fields() put the second text for both and "a list that is stored stays" goes red. */
	public function test_the_tick_says_what_it_does_with_the_list(): void {
		$old = "_ga|analytics|Google Analytics|Distinguishes visitors|2 years\n_ga_*|analytics|Google Analytics|Keeps the visit (session) state|2 years";
		update_option( Settings::OPTION, [ 'cookie_list' => $old ] );
		$out = $this->capture( [ Admin::class, 'render' ] );
		$this->assertStringContainsString( 'Fill in the', $out, 'the old default list is no list of their own' );
		$this->assertStringContainsString( 'The list stays as it is.', $out, 'a list that is stored stays' );
		update_option( Settings::OPTION, [ 'ga4_id' => 'G-ABC1234' ] );
		$this->assertStringContainsString( 'it goes on following your Google IDs', $this->capture( [ Admin::class, 'render' ] ) );
	}

	/** Planted break: in Admin::way_back_warning() put `if ( false ) {` for the test of reopen_button and "nothing while the button is on" goes red. */
	public function test_the_warning_about_no_way_back_waits_hidden_for_the_script(): void {
		$this->assertStringNotContainsString( 'bfc-no-way-back', $this->capture( [ Admin::class, 'render' ] ), 'nothing while the button is on' );
		foreach ( [ '' => '["https:\/\/example.com\/"]', 'https://example.com/' => '["https:\/\/example.com\/"]', 'https://example.com/privacy/' => '["https:\/\/example.com\/","https:\/\/example.com\/privacy\/"]', 'https://other.example/privacy/' => '["https:\/\/example.com\/"]' ] as $privacy => $pages ) {
			update_option( Settings::OPTION, [ 'reopen_button' => false, 'privacy_url' => $privacy ] );
			$this->assertStringContainsString( '<div role="status"><div class="notice notice-warning inline" id="bfc-no-way-back" data-bfc-home="https://example.com/" data-bfc-pages="' . esc_attr( $pages ) . '" hidden>', $this->capture( [ Admin::class, 'render' ] ), 'hidden, with the pages to read: ' . $privacy );
			$this->assertSame( str_contains( $pages, 'privacy' ), str_contains( $this->capture( [ Admin::class, 'render' ] ), 'on your home page or your privacy policy page.' ), 'only the pages that are read are named' );
		}
	}

	/** Planted break: in Admin::enqueue() put `if ( false ) {` for the test of the hook and "nothing on another screen" goes red. */
	public function test_the_script_and_the_colour_picker_are_for_the_settings_screen_only(): void {
		wp_register_style( 'wp-color-picker', '/wp-admin/css/color-picker.css' ); // WordPress has done so.
		Admin::enqueue( 'index.php' );
		$this->assertSame( [], $GLOBALS['bfct']['scripts'] ?? [], 'nothing on another screen' );
		Admin::enqueue( 'settings_page_bluefairy-consent' );
		$this->assertStringContainsString( 'assets/js/settings-screen', $GLOBALS['bfct']['scripts']['bfconsent-settings']['src'] );
		$this->assertSame( [ 'wp-color-picker' ], $GLOBALS['bfct']['scripts']['bfconsent-settings']['deps'] );
		$this->assertArrayHasKey( 'wp-color-picker', $GLOBALS['bfct']['styles'] );
		$this->assertStringContainsString( ' data-default-color="#1863dc" value="', $this->capture( [ Admin::class, 'render' ] ), 'the picker knows the default' );
	}

	public function test_render_refuses_without_capability(): void {
		$GLOBALS['bfct']['can'] = false;
		$this->assertSame( '', $this->capture( [ Admin::class, 'render' ] ) );
	}

	public function test_print_control_prints_the_control_of_a_field(): void {
		$this->assertSame( '<i>c</i>', $this->capture( static fn() => Admin::print_control( [ 'control' => '<i>c</i>' ] ) ) );
		$this->assertSame( '', $this->capture( static fn() => Admin::print_control( [] ) ) );
	}
}
