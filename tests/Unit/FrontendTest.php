<?php
/**
 * Front-end output, categories, boot and uninstall.
 *
 * @package BlueFairy\Consent
 */

declare(strict_types=1);

namespace BlueFairy\Consent\Tests\Unit;

use BlueFairy\Consent\Admin;
use BlueFairy\Consent\Categories;
use BlueFairy\Consent\Frontend;
use BlueFairy\Consent\Plugin;
use BlueFairy\Consent\Settings;
use BlueFairy\Consent\Tests\TestCase;

final class FrontendTest extends TestCase {

	public function test_boot_registers_hooks_and_fires_loaded(): void {
		Plugin::boot();
		$this->assertSame( 1, has_action( 'wp_head', [ Frontend::class, 'print_head' ] ) );
		$this->assertNotFalse( has_action( 'wp_footer', [ Frontend::class, 'print_banner' ] ) );
		$this->assertNotFalse( has_action( 'admin_menu', [ Admin::class, 'menu' ] ) );
		$this->assertArrayHasKey( 'bluefairy_consent_settings', $GLOBALS['bfct']['shortcodes'] );
		$this->assertContains( 'bfconsent_loaded', $GLOBALS['bfct']['actions'] );
		$this->assertNotFalse( has_action( 'init', [ Plugin::class, 'load_textdomain' ] ) );
		$this->assertNotFalse( has_filter( 'load_textdomain_mofile', [ Plugin::class, 'nearest_language' ] ) );
	}

	public function test_boot_runs_the_settings_upgrade_first(): void {
		update_option( Settings::OPTION, [ 'message' => Settings::OLD_MESSAGES[0] ] );
		Plugin::boot();
		$this->assertSame( Settings::DB_VERSION, get_option( Settings::DB_VERSION_OPTION ) );
		$this->assertSame( [], get_option( Settings::OPTION ) );
	}

	public function test_load_textdomain_points_at_the_bundled_languages_folder(): void {
		Plugin::load_textdomain();
		$this->assertSame( basename( BFCONSENT_DIR ) . '/languages', $GLOBALS['bfct']['textdomains']['bluefairy-consent'] );
	}

	/**
	 * Planted breaks, in Plugin::nearest_language(): drop `self::translated( $file ) ||` and "its own file wins" goes red; put
	 * `false` for `self::translated( $own )` and "the owner's near file before the bundled one" does.
	 */
	public function test_a_language_without_a_file_gets_the_nearest_one(): void {
		$own = WP_LANG_DIR . '/plugins/';
		if ( ! is_dir( $own ) ) {
			mkdir( $own, 0777, true );
		}
		$bundled = BFCONSENT_DIR . 'languages/';
		$near    = static fn( string $locale, string $dir = '' ): mixed => Plugin::nearest_language( ( $dir ?: $bundled ) . 'bluefairy-consent-' . $locale . '.mo', 'bluefairy-consent' );
		foreach ( [ 'de_AT' => 'de_DE', 'de_DE_formal' => 'de_DE', 'de' => 'de_DE', 'fr_CA' => 'fr_FR', 'es_MX' => 'es_ES' ] as $locale => $file ) {
			$this->assertSame( $bundled . 'bluefairy-consent-' . $file . '.mo', $near( $locale ), $locale );
			$this->assertSame( $bundled . 'bluefairy-consent-' . $file . '.mo', $near( $locale, $own ), $locale . ', looked for among the owner\'s' );
		}
		foreach ( [ 'de_DE', 'it_IT', 'den', 'en_US' ] as $locale ) {
			$this->assertSame( $bundled . 'bluefairy-consent-' . $locale . '.mo', $near( $locale ), $locale . ' is left alone' );
		}
		$other = $bundled . 'another-plugin-de_AT.mo';
		$this->assertSame( $other, Plugin::nearest_language( $other, 'another-plugin' ), 'another plugin' );
		$this->assertNull( Plugin::nearest_language( null, 'bluefairy-consent' ), 'another plugin has filtered the file away' );
		try {
			touch( $own . 'bluefairy-consent-de_DE.l10n.php' );
			$this->assertSame( $own . 'bluefairy-consent-de_DE.mo', $near( 'de_AT' ), 'the owner\'s near file before the bundled one' );
			touch( $own . 'bluefairy-consent-de_AT.mo' );
			$this->assertSame( $own . 'bluefairy-consent-de_AT.mo', $near( 'de_AT', $own ), 'its own file wins' );
		} finally {
			@unlink( $own . 'bluefairy-consent-de_DE.l10n.php' );
			@unlink( $own . 'bluefairy-consent-de_AT.mo' );
		}
	}

	public function test_categories_default_to_necessary_and_analytics(): void {
		$cats = Categories::all();
		$this->assertSame( [ 'necessary', 'analytics' ], array_keys( $cats ) );
		$this->assertTrue( $cats['necessary']['required'] );
		$this->assertSame( [ 'analytics_storage' ], $cats['analytics']['signals'] );
	}

	public function test_categories_filter_is_cleaned(): void {
		add_filter(
			'bfconsent_categories',
			static function ( array $c ): array {
				$c['marketing'] = [ 'label' => 'M', 'signals' => [ 'ad_storage', 'made_up' ], 'cookies' => [ '^_fbp' ] ];
				$c['Bad Slug']  = [ 'label' => 'x' ];
				$c['notarray']  = 'x';
				return $c;
			}
		);
		$cats = Categories::all();
		$this->assertSame( [ 'ad_storage' ], $cats['marketing']['signals'] );
		$this->assertFalse( $cats['marketing']['required'] );
		$this->assertArrayNotHasKey( 'Bad Slug', $cats );
		$this->assertArrayNotHasKey( 'notarray', $cats );
	}

	public function test_categories_filter_returning_garbage_falls_back(): void {
		add_filter( 'bfconsent_categories', static fn() => 'nope' );
		$this->assertArrayHasKey( 'analytics', Categories::all() );
	}

	public function test_config_carries_settings_and_category_signals(): void {
		update_option( Settings::OPTION, [ 'ga4_id' => 'G-TEST1234', 'policy_version' => 3 ] );
		$config = Frontend::config();
		$this->assertSame( 'bfc_consent', $config['cookie'] );
		$this->assertSame( 3, $config['version'] );
		$this->assertSame( 'G-TEST1234', $config['ga4'] );
		$this->assertSame( [ 'analytics_storage' ], $config['categories']['analytics']['signals'] );
		$this->assertArrayNotHasKey( 'label', $config['categories']['analytics'] );
	}

	/**
	 * Planted break: in cookie_name() put `return self::COOKIE;` first; "a
	 * subsite has its own" goes red.
	 */
	public function test_each_site_of_a_subdirectory_network_has_its_own_choice_cookie(): void {
		$this->assertSame( 'bfc_consent', Frontend::cookie_name(), 'a single site' );
		$GLOBALS['bfct']['multisite'] = true;
		$this->assertSame( 'bfc_consent', Frontend::cookie_name(), 'the main site' );
		switch_to_blog( 7 );
		$this->assertSame( 'bfc_consent_7', Frontend::cookie_name(), 'a subsite has its own' );
		$this->assertSame( 'bfc_consent_7', Frontend::config()['cookie'], 'the scripts use it' );
		$this->assertSame( 'bfc_consent_7', Frontend::cookies()[0]['name'], 'the Cookie list names it' );
		$GLOBALS['bfct']['subdomains'] = true;
		$this->assertSame( 'bfc_consent', Frontend::cookie_name(), 'a site with an address of its own' );
	}

	public function test_config_filter_garbage_falls_back(): void {
		add_filter( 'bfconsent_config', static fn() => null );
		$this->assertSame( 'bfc_consent', Frontend::config()['cookie'] );
	}

	public function test_head_prints_config_then_consent_mode_default_denied(): void {
		$out = $this->capture( [ Frontend::class, 'print_head' ] );
		$this->assertStringContainsString( 'id="bfconsent-mode"', $out );
		$this->assertStringContainsString( 'window.bfconsentConfig={', $out );
		$this->assertStringContainsString( "analytics_storage: 'denied'", $out );
		$this->assertLessThan( strpos( $out, "'consent', 'default'" ), strpos( $out, 'bfconsentConfig' ) );
	}

	public function test_enqueue_registers_deferred_footer_script_and_accent(): void {
		update_option( Settings::OPTION, [ 'accent_color' => '#112233' ] );
		Frontend::enqueue();
		$this->assertSame( 'defer', $GLOBALS['bfct']['scripts']['bfconsent']['args']['strategy'] );
		$this->assertTrue( $GLOBALS['bfct']['scripts']['bfconsent']['args']['in_footer'] );
		$this->assertStringContainsString( '#112233', $GLOBALS['bfct']['inline']['style:bfconsent'] );
	}

	public function test_banner_has_equal_weight_buttons_and_is_hidden_until_script_runs(): void {
		$html = $this->capture( [ Frontend::class, 'print_banner' ] );
		$this->assertMatchesRegularExpression( '/<div id="bfc-banner"[^>]* hidden>/', $html );
		$this->assertStringContainsString( '<button type="button" class="bfc-btn" data-bfc-action="reject" data-bfc-pair="Reject All' . "\n" . 'Accept All" data-bfc-words="Reject All' . "\n" . 'Accept All"><span data-bfc-other="Accept All"><span>Reject All</span></span></button>', $html );
		$this->assertStringContainsString( '<button type="button" class="bfc-btn" data-bfc-action="accept" data-bfc-pair="Accept All' . "\n" . 'Reject All" data-bfc-words="Reject All' . "\n" . 'Accept All"><span data-bfc-other="Reject All"><span>Accept All</span></span></button>', $html );
		$this->assertStringContainsString( 'class="bfc bfc-reopen', $html );
		$this->assertStringNotContainsString( 'bfc-privacy', $html );
	}

	public function test_banner_is_identical_whatever_cookie_the_visitor_sends(): void {
		$before                    = Frontend::banner_html();
		$_COOKIE['bfc_consent']    = rawurlencode( '{"v":1,"c":{"analytics":true}}' );
		$after                     = Frontend::banner_html();
		unset( $_COOKIE['bfc_consent'] );
		$this->assertSame( $before, $after );
	}

	/**
	 * Planted breaks: in Frontend::choice_button() put $label for $other and "the label of the other one" goes red; in
	 * banner_html() take `$words` out of the do_action() call and "the add-on gets them too" does.
	 */
	public function test_each_button_knows_the_words_of_all_so_the_stylesheet_can_keep_them_whole(): void {
		update_option( Settings::OPTION, [ 'reject_label' => 'No "thanks"', 'accept_label' => 'Yes & go' ] );
		$got = null;
		add_filter( 'bfconsent_banner_labels', static fn( array $labels ): array => array_merge( [ 'Let me <pick>' ], $labels ) );
		add_action( 'bfconsent_banner_actions', static function ( $words ) use ( &$got ): void { $got = $words; } );
		$html = Frontend::banner_html();
		$all  = "Let me <pick>\nNo \"thanks\"\nYes & go";
		$this->assertSame( $all, $got, 'the add-on gets them too' );
		foreach ( [ [ 'reject', 'No "thanks"', 'Yes & go' ], [ 'accept', 'Yes & go', 'No "thanks"' ] ] as [ $action, $label, $other ] ) {
			$this->assertStringContainsString( 'data-bfc-action="' . $action . '" data-bfc-pair="' . esc_attr( $label . "\n" . $other ) . '" data-bfc-words="' . esc_attr( $all ) . '"><span data-bfc-other="' . esc_attr( $other ) . '"><span>' . esc_html( $label ) . '</span></span></button>', $html, 'the label of the other one, and of all: ' . $action );
		}
		remove_all_filters( 'bfconsent_banner_labels' );
		add_filter( 'bfconsent_banner_labels', static fn() => 'nope' );
		$this->assertStringContainsString( 'data-bfc-words="' . esc_attr( "No \"thanks\"\nYes & go" ) . '"', Frontend::banner_html(), 'a filter that gives no list' );
	}

	public function test_banner_includes_privacy_link_hooks_and_honours_reopen_off(): void {
		update_option( Settings::OPTION, [ 'privacy_url' => 'https://example.com/privacy', 'reopen_button' => false, 'position' => 'bottom' ] );
		add_action( 'bfconsent_banner_body', static function () { echo '<div id="body-hook"></div>'; } );
		add_action( 'bfconsent_banner_actions', static function () { echo '<button id="action-hook"></button>'; } );
		$html = Frontend::banner_html();
		$this->assertStringContainsString( 'href="https://example.com/privacy"', $html );
		$this->assertStringContainsString( 'body-hook', $html );
		$this->assertMatchesRegularExpression( '#<div class="bfc-actions"><button id="action-hook"></button><div class="bfc-choice"><button [^>]*data-bfc-action="reject"[^>]*><span [^>]*><span>[^<]*</span></span></button><button [^>]*data-bfc-action="accept"[^>]*><span [^>]*><span>[^<]*</span></span></button></div></div>#', $html, 'the extra buttons first, then Reject and Accept in a box of their own' );
		$this->assertStringNotContainsString( 'bfc-reopen', $html );
		$this->assertStringContainsString( 'bfc--bottom"', $html );
	}

	/**
	 * Planted break: in current_choice_html() take ` hidden` off the row; the
	 * first assertion goes red.
	 */
	public function test_banner_has_a_hidden_row_with_the_current_choice_and_a_close_button(): void {
		add_filter( 'bfconsent_test_gettext', static fn( string $t ): string => 'Close' === $t ? 'Zu & weg' : $t );
		add_filter(
			'bfconsent_categories',
			static function ( array $c ): array {
				$c['marketing'] = [ 'label' => 'Ads "and" more' ];
				return $c;
			}
		);
		$html = Frontend::banner_html();
		$this->assertStringContainsString( '</h2><div class="bfc-now" hidden><p class="bfc-now__text" data-bfc-some="You allow these cookies: %s."', $html );
		$this->assertStringContainsString( ' data-bfc-none="You allow only the necessary cookies."', $html );
		$this->assertStringContainsString( ' data-bfc-separator=", "', $html );
		$this->assertStringContainsString( ' data-bfc-label-necessary="Necessary" data-bfc-label-analytics="Analytics" data-bfc-label-marketing="Ads &quot;and&quot; more"></p>', $html );
		$this->assertStringContainsString( '<button type="button" class="bfc-close" data-bfc-action="close">Zu &amp; weg</button></div>', $html );
	}

	/**
	 * Planted break: in banner_html() delete the bfc-status line, or put the
	 * words in the element's text; the first or the second assertion goes red.
	 */
	public function test_banner_is_followed_by_an_empty_status_with_translated_words(): void {
		add_filter( 'bfconsent_test_gettext', static fn( string $t ): string => 'Your cookie choice was saved.' === $t ? 'Gespeichert "so"' : $t );
		$html = Frontend::banner_html();
		$this->assertSame( 1, substr_count( $html, 'role="status"' ) );
		$this->assertStringEndsWith( '<div class="bfc-status" role="status" data-bfc-saved="Gespeichert &quot;so&quot;"></div>', $html );
		$this->assertLessThan( strpos( $html, 'bfc-status' ), strpos( $html, 'data-bfc-action="accept"' ), 'outside the banner, which is hidden when the words go in' );
	}

	public function test_banner_escapes_the_title(): void {
		update_option( Settings::OPTION, [ 'title' => '<img src=x onerror=alert(1)>' ] );
		$this->assertStringNotContainsString( '<img', Frontend::banner_html() );
	}

	public function test_shortcode_renders_reopen_button_with_custom_label(): void {
		$this->assertSame( '<button type="button" class="bfc-settings-link" data-bfc-open>Cookie settings</button>', Frontend::shortcode( '' ) );
		$this->assertStringContainsString( '>Cookies &amp; you<', Frontend::shortcode( [ 'label' => 'Cookies & you' ] ) );
	}

	public function test_uninstall_deletes_the_option(): void {
		update_option( Settings::OPTION, [ 'title' => 'x' ] );
		update_option( Settings::DB_VERSION_OPTION, Settings::DB_VERSION );
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', true );
		}
		require dirname( __DIR__, 2 ) . '/uninstall.php';
		$this->assertFalse( get_option( Settings::OPTION ) );
		$this->assertFalse( get_option( Settings::DB_VERSION_OPTION ) );
	}

	public function test_uninstall_on_multisite_cleans_every_site(): void {
		$GLOBALS['bfct']['multisite'] = true;
		$GLOBALS['bfct']['sites']     = [
			1 => [ Settings::OPTION => [ 'title' => 'one' ], Settings::DB_VERSION_OPTION => '1.3.1', 'other' => 'keep' ],
			2 => [ Settings::OPTION => [ 'title' => 'two' ], Settings::DB_VERSION_OPTION => '1.3.1' ],
			3 => [ Settings::OPTION => [ 'title' => 'three' ], Settings::DB_VERSION_OPTION => '1.3.1' ],
		];
		$GLOBALS['bfct']['options'] = $GLOBALS['bfct']['sites'][1];
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', true );
		}
		require dirname( __DIR__, 2 ) . '/uninstall.php';
		bfconsent_test_select_blog( 1 ); // Flush site 1's live store into the per-site map.
		foreach ( [ 1, 2, 3 ] as $id ) {
			$this->assertArrayNotHasKey( Settings::OPTION, $GLOBALS['bfct']['sites'][ $id ], 'site ' . $id );
			$this->assertArrayNotHasKey( Settings::DB_VERSION_OPTION, $GLOBALS['bfct']['sites'][ $id ], 'site ' . $id . ' version' );
		}
		$this->assertSame( 'keep', $GLOBALS['bfct']['sites'][1]['other'] );
		$this->assertSame( 0, $GLOBALS['bfct']['get_sites_args']['number'] );
		$this->assertSame( [], $GLOBALS['bfct']['blogstack'], 'every switch_to_blog restored' );
		$this->assertSame( 1, $GLOBALS['bfct']['blog'] );
	}

	public function test_uninstall_on_single_site_does_not_switch(): void {
		update_option( Settings::OPTION, [ 'title' => 'x' ] );
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', true );
		}
		require dirname( __DIR__, 2 ) . '/uninstall.php';
		$this->assertFalse( get_option( Settings::OPTION ) );
		$this->assertSame( [], $GLOBALS['bfct']['switches'] );
	}

	public function test_entry_file_defines_constants_and_hooks_boot(): void {
		$src = (string) file_get_contents( dirname( __DIR__, 2 ) . '/bluefairy-consent.php' );
		$this->assertStringContainsString( "define( 'BFCONSENT_VERSION', '1.3.1' );", $src );
		$this->assertStringContainsString( 'Version:           1.3.1', $src );
		$this->assertStringContainsString( "add_action( 'plugins_loaded', [ BlueFairy\\Consent\\Plugin::class, 'boot' ] );", $src );
	}

	public function test_no_forbidden_words_in_shipped_files(): void {
		$root  = dirname( __DIR__, 2 );
		$files = array_merge( glob( $root . '/includes/*.php' ), glob( $root . '/assets/js/*.js' ), [ $root . '/readme.txt', $root . '/bluefairy-consent.php' ] );
		$this->assertGreaterThanOrEqual( 8, count( $files ) );
		foreach ( $files as $file ) {
			$text = strtolower( (string) file_get_contents( $file ) );
			$this->assertStringNotContainsString( 'partnership', $text, $file );
			$this->assertStringNotContainsString( 'freemius', $text, $file );
		}
	}

	public function test_boot_registers_the_cookie_list_shortcode(): void {
		Plugin::boot();
		$this->assertSame( [ Frontend::class, 'cookie_list_shortcode' ], $GLOBALS['bfct']['shortcodes']['bluefairy_consent_cookie_list'] );
	}

	public function test_necessary_description_says_no_consent_needed_under_gdpr(): void {
		$this->assertStringContainsString( 'These cookies do not require your consent under GDPR.', Categories::all()['necessary']['description'] );
	}

	public function test_cookies_start_with_the_consent_cookie_at_the_configured_lifetime_and_drop_unknown_categories(): void {
		update_option( Settings::OPTION, [ 'cookie_days' => 30, 'cookie_list' => "_ga|analytics|Google|Visitors|2 years\n_fbp|marketing|Meta|Ads|3 months" ] );
		$rows = Frontend::cookies();
		$this->assertSame( 'bfc_consent', $rows[0]['name'] );
		$this->assertSame( 'necessary', $rows[0]['category'] );
		$this->assertSame( '30 days', $rows[0]['duration'] );
		$this->assertSame( [ 'bfc_consent', '_ga' ], array_column( $rows, 'name' ) );
		update_option( Settings::OPTION, [ 'cookie_days' => 1 ] );
		$this->assertSame( '1 day', Frontend::cookies()[0]['duration'] );
	}

	public function test_cookie_table_escapes_and_labels_categories(): void {
		update_option( Settings::OPTION, [ 'cookie_list' => '_ga|analytics|Google|Visitors & "sessions"|2 years' ] );
		$html = Frontend::cookie_table();
		$this->assertStringContainsString( '<th scope="col">Duration</th>', $html );
		$this->assertStringContainsString( '<td><code>_ga</code></td><td>Analytics</td><td>Google</td>', $html );
		$this->assertStringContainsString( 'Visitors &amp; &quot;sessions&quot;', $html );
		$this->assertStringContainsString( '<td><code>bfc_consent</code></td><td>Necessary</td>', $html );
	}

	/**
	 * Planted break: in cookie_list_shortcode() call cookie_table() without a
	 * caption; the first assertion goes red.
	 */
	public function test_cookie_list_shortcode_has_a_caption_roles_and_the_column_name_in_each_cell(): void {
		add_filter( 'bfconsent_test_gettext', static fn( string $t ): string => 'Cookies used on this site' === $t ? 'Unsere <Cookies>' : ( 'Purpose' === $t ? 'Zweck "so"' : $t ) );
		update_option( Settings::OPTION, [ 'cookie_list' => '_ga|analytics|Google|Counts visitors|2 years' ] );
		$html = Frontend::cookie_list_shortcode();
		$this->assertStringStartsWith( '<div class="bfc-cookie-list"><table class="bfc-cookie-table" role="table"><caption>Unsere &lt;Cookies&gt;</caption><thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader">Cookie</th>', $html );
		$this->assertStringContainsString( '</tr></thead><tbody role="rowgroup"><tr role="row"><td role="cell" data-bfc-head="Cookie"><code>bfc_consent</code></td>', $html );
		$this->assertStringContainsString( '<td role="cell" data-bfc-head="Cookie"><code>_ga</code></td><td role="cell" data-bfc-head="Category">Analytics</td><td role="cell" data-bfc-head="Provider">Google</td><td role="cell" data-bfc-head="Zweck &quot;so&quot;">Counts visitors</td><td role="cell" data-bfc-head="Duration">2 years</td></tr></tbody></table></div>', $html );
	}

	public function test_banner_contains_the_cookie_list_disclosure(): void {
		$html = Frontend::banner_html();
		$this->assertStringContainsString( '<details class="bfc-cookies"><summary>Cookie list</summary><table class="bfc-cookie-table"><thead><tr><th scope="col">Cookie</th>', $html );
		$this->assertLessThan( strpos( $html, 'bfc-actions' ), strpos( $html, 'bfc-cookies' ) );
	}
}

