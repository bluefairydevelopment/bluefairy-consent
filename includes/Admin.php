<?php
/**
 * Settings screen: Settings > Consent.
 *
 * @package BlueFairy\Consent
 */

declare(strict_types=1);

namespace BlueFairy\Consent;

/**
 * Admin page.
 */
final class Admin {

	public const PAGE = 'bluefairy-consent';

	/**
	 * Register admin hooks.
	 */
	public static function register(): void {
		add_action( 'admin_init', [ self::class, 'register_setting' ] );
		add_action( 'admin_menu', [ self::class, 'menu' ] );
		add_action( 'admin_enqueue_scripts', [ self::class, 'enqueue' ] );
		add_filter( 'plugin_action_links_' . plugin_basename( BFCONSENT_FILE ), [ self::class, 'action_links' ] );
	}

	/**
	 * Register the option with its sanitiser.
	 */
	public static function register_setting(): void {
		register_setting(
			'bfconsent',
			Settings::OPTION,
			[
				'type'              => 'array',
				'sanitize_callback' => [ Settings::class, 'sanitize' ],
				'default'           => Settings::defaults(),
			]
		);
	}

	/**
	 * Add the menu entry.
	 */
	public static function menu(): void {
		add_options_page(
			__( 'Consent', 'bluefairy-consent' ),
			__( 'Consent', 'bluefairy-consent' ),
			'manage_options',
			self::PAGE,
			[ self::class, 'render' ]
		);
	}

	/**
	 * Load the script of Settings > Consent, with WordPress's colour picker, on
	 * that screen only.
	 *
	 * @param mixed $hook Admin page hook suffix.
	 */
	public static function enqueue( mixed $hook ): void {
		if ( 'settings_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'bfconsent-settings', BFCONSENT_URL . Assets::path( 'assets/js/settings-screen.js' ), [ 'wp-color-picker' ], BFCONSENT_VERSION, [ 'in_footer' => true ] );
	}

	/**
	 * A Settings link in front of the plugin's links on the Plugins screen.
	 *
	 * @param mixed $links Links WordPress and other plugins put there.
	 * @return array<int|string, mixed>
	 */
	public static function action_links( mixed $links ): array {
		$links = is_array( $links ) ? $links : [];
		if ( current_user_can( 'manage_options' ) ) {
			array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'bluefairy-consent' ) . '</a>' );
		}
		return $links;
	}

	/**
	 * Render the settings page.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		self::register_fields();
		echo '<div class="wrap"><h1>' . esc_html__( 'Consent', 'bluefairy-consent' ) . '</h1>';
		echo '<p>' . esc_html__( 'The default wording is a template. Review it, and your privacy policy, with your own legal adviser; it is not legal advice.', 'bluefairy-consent' ) . '</p>';
		self::cookie_list_hint();
		self::way_back_warning();
		echo '<form method="post" action="options.php">';
		settings_fields( 'bfconsent' );
		do_settings_sections( self::PAGE );
		ob_start();
		/**
		 * Table rows for add-ons that do not use bfconsent_settings_fields
		 * (BlueFairy Consent Pro before 1.4.1).
		 */
		do_action( 'bfconsent_settings_rows' );
		$rows = (string) ob_get_clean();
		if ( '' !== trim( $rows ) ) {
			echo '<h2>' . esc_html__( 'Add-on settings', 'bluefairy-consent' ) . '</h2><table class="form-table" role="presentation">' . $rows . '</table>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- printed by the add-on, which escapes its own rows.
		}
		if ( ! OrderAttribution::woocommerce_active() && Settings::get( 'disable_wc_order_attribution' ) ) {
			// Keep the saved choice while WooCommerce is inactive: the row is hidden.
			echo '<input type="hidden" name="' . esc_attr( Settings::OPTION . '[disable_wc_order_attribution]' ) . '" value="1">';
		}
		submit_button();
		echo '</form></div>';
	}

	/**
	 * The stored settings.
	 *
	 * @return array<string, mixed>
	 */
	private static function saved(): array {
		$saved = get_option( Settings::OPTION, [] );
		return is_array( $saved ) ? $saved : [];
	}

	/**
	 * Until the owner has saved a cookie list of their own or said that the
	 * default one is complete.
	 */
	private static function cookie_list_hint(): void {
		if ( Settings::has_own_list( self::saved() ) || Settings::get( 'cookie_list_complete' ) ) {
			return;
		}
		/* translators: %s: "Cookie list", the name of a setting, as a link to it */
		echo '<div class="notice notice-info inline"><p>' . sprintf( esc_html__( 'Fill in the %s with every cookie your site sets: the banner tells visitors that it lists them all. This hint goes once you have saved a list of your own, or have ticked the box below the list to say that nothing is missing.', 'bluefairy-consent' ), '<a href="#bfc-cookie_list">' . esc_html__( 'Cookie list', 'bluefairy-consent' ) . '</a>' ) . '</p></div>';
	}

	/**
	 * While the floating button is off: a hidden warning. settings-screen.js
	 * shows it when the pages it reads, the home page and a privacy policy page
	 * on this site, have no other way back to the banner.
	 */
	private static function way_back_warning(): void {
		if ( Settings::get( 'reopen_button' ) ) {
			return;
		}
		$pages = array_values( array_unique( array_filter( [ home_url( '/' ), (string) Settings::get( 'privacy_url' ) ], [ self::class, 'on_this_site' ] ) ) );
		$found = 1 === count( $pages )
			? __( 'The floating settings button is off, and we found no other way back to the banner on your home page.', 'bluefairy-consent' )
			: __( 'The floating settings button is off, and we found no other way back to the banner on your home page or your privacy policy page.', 'bluefairy-consent' );
		echo '<div role="status"><div class="notice notice-warning inline" id="bfc-no-way-back" data-bfc-home="' . esc_url( home_url( '/' ) ) . '" data-bfc-pages="' . esc_attr( (string) wp_json_encode( $pages ) ) . '" hidden><p>' . esc_html( $found ) . ' ' . esc_html__( 'Visitors need one to change their choice. Turn the button on, or add the [bluefairy_consent_settings] shortcode or a link to #bfc-settings where every visitor can find it, for example in the footer. If visitors can find one on another page, you can leave this as it is.', 'bluefairy-consent' ) . '</p></div></div>';
	}

	/**
	 * Whether an address is on this site's host.
	 *
	 * @param string $url Address.
	 */
	private static function on_this_site( string $url ): bool {
		return wp_parse_url( $url, PHP_URL_HOST ) === wp_parse_url( home_url( '/' ), PHP_URL_HOST );
	}

	/**
	 * Register the groups of the settings page and their fields, then let
	 * add-ons add theirs.
	 */
	private static function register_fields(): void {
		foreach ( [
			'bfconsent_banner'  => [ __( 'Banner', 'bluefairy-consent' ), self::banner_fields() ],
			'bfconsent_google'  => [ __( 'Google', 'bluefairy-consent' ), self::google_fields() ],
			'bfconsent_cookies' => [ __( 'Cookies', 'bluefairy-consent' ), self::cookie_fields() ],
		] as $section => [ $title, $fields ] ) {
			// WordPress prints the titles as they are.
			add_settings_section( $section, esc_html( $title ), '__return_null', self::PAGE );
			foreach ( $fields as $key => [ $label, $control ] ) {
				add_settings_field(
					'bfc-' . $key,
					esc_html( $label ),
					[ self::class, 'print_control' ],
					self::PAGE,
					$section,
					[
						'label_for' => 'bfc-' . $key,
						'control'   => $control,
					]
				);
			}
		}
		/**
		 * Fires when the groups and fields of Settings > Consent are
		 * registered: add your own with add_settings_section() and
		 * add_settings_field(). The groups are bfconsent_banner,
		 * bfconsent_google and bfconsent_cookies.
		 *
		 * @param string $page The page to pass to those functions.
		 */
		do_action( 'bfconsent_settings_fields', self::PAGE );
	}

	/**
	 * Print one field: its control, escaped where it was built.
	 *
	 * @param array<string, mixed> $args Field arguments.
	 */
	public static function print_control( array $args ): void {
		echo (string) ( $args['control'] ?? '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
	}

	/**
	 * What the banner says, how it looks and when it asks again.
	 *
	 * @return array<string, array{string, string}> Label and escaped control, by setting.
	 */
	private static function banner_fields(): array {
		$s       = Settings::all();
		$empty   = __( 'Empty the box and save to go back to the default.', 'bluefairy-consent' );
		$options = '';
		foreach ( [
			'bottom-left'  => __( 'Bottom left corner', 'bluefairy-consent' ),
			'bottom-right' => __( 'Bottom right corner', 'bluefairy-consent' ),
			'bottom'       => __( 'Across the bottom', 'bluefairy-consent' ),
		] as $position => $label ) {
			$options .= '<option value="' . esc_attr( $position ) . '"' . selected( $s['position'], $position, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return [
			'title'          => [ __( 'Banner title', 'bluefairy-consent' ), self::input( 'title', (string) $s['title'], $empty ) ],
			'message'        => [ __( 'Message', 'bluefairy-consent' ), '<textarea class="large-text" rows="4"' . self::attributes( 'message', true ) . '>' . esc_textarea( (string) $s['message'] ) . '</textarea>' . self::help( 'message', __( 'The default follows your other settings: the names of your buttons, the categories you offer, and Google only while a Google ID is set. Once you change the text, it stays as you wrote it, so check it when you change those settings. Empty the box and save to go back to the default. Links and bold text are allowed (HTML).', 'bluefairy-consent' ), 'p' ) ],
			'privacy_url'    => [ __( 'Privacy policy URL', 'bluefairy-consent' ), self::privacy_url( (string) $s['privacy_url'] ) ],
			'accept_label'   => [ __( 'Accept button', 'bluefairy-consent' ), self::input( 'accept_label', (string) $s['accept_label'], $empty ) ],
			'reject_label'   => [ __( 'Reject button', 'bluefairy-consent' ), self::input( 'reject_label', (string) $s['reject_label'], $empty ) ],
			'reopen_button'  => [ __( 'Floating settings button', 'bluefairy-consent' ), self::checkbox( 'reopen_button', (bool) $s['reopen_button'], __( 'Show a small button that reopens the banner. You can also use the [bluefairy_consent_settings] shortcode or a link to #bfc-settings.', 'bluefairy-consent' ), true ) . self::help( 'reopen_button', __( 'If you turn it off, add one of these two where every visitor can find it: without a way back to the banner they cannot change their choice.', 'bluefairy-consent' ), 'p' ) ],
			'settings_label' => [ __( 'Settings link text', 'bluefairy-consent' ), self::input( 'settings_label', (string) $s['settings_label'], __( 'The words on the floating button (a screen reader reads them, and they show under the mouse) and on the button of the [bluefairy_consent_settings] shortcode. The default message names them too.', 'bluefairy-consent' ) . ' ' . $empty ) ],
			'position'       => [ __( 'Position', 'bluefairy-consent' ), '<select' . self::attributes( 'position' ) . '>' . $options . '</select>' ],
			'accent_color'   => [ __( 'Accent colour', 'bluefairy-consent' ), '<input type="text"' . self::attributes( 'accent_color', true ) . ' data-default-color="' . esc_attr( (string) Settings::defaults()['accent_color'] ) . '" value="' . esc_attr( (string) $s['accent_color'] ) . '"> ' . self::help( 'accent_color', __( 'The background of the Accept and Reject buttons, whose text is white, and the colour of the links in the banner and of the floating button. Choose a dark colour, so that the text can be read.', 'bluefairy-consent' ), 'p' ) ],
			'cookie_days'    => [ __( 'Remember choice for (days)', 'bluefairy-consent' ), self::number( 'cookie_days', (int) $s['cookie_days'] ) ],
			'policy_version' => [ __( 'Policy version', 'bluefairy-consent' ), self::number( 'policy_version', (int) $s['policy_version'], true ) . ' ' . self::help( 'policy_version', __( 'Raise it to ask every visitor again. Then clear your page cache, if you have one: pages it holds from before the change do not ask again.', 'bluefairy-consent' ) ) ],
			'respect_gpc'    => [ __( 'Global Privacy Control', 'bluefairy-consent' ), self::checkbox( 'respect_gpc', (bool) $s['respect_gpc'], __( 'Treat a browser GPC signal as Reject All.', 'bluefairy-consent' ) ) ],
		];
	}

	/**
	 * The two Google IDs.
	 *
	 * @return array<string, array{string, string}> Label and escaped control, by setting.
	 */
	private static function google_fields(): array {
		$s = Settings::all();
		return [
			'ga4_id' => [ __( 'Google Analytics 4 ID', 'bluefairy-consent' ), '<input type="text" placeholder="G-XXXXXXX"' . self::attributes( 'ga4_id', true ) . ' value="' . esc_attr( (string) $s['ga4_id'] ) . '"> ' . self::help( 'ga4_id', __( 'Loaded only after the visitor allows Analytics.', 'bluefairy-consent' ) ) ],
			'gtm_id' => [ __( 'Tag Manager ID', 'bluefairy-consent' ), '<input type="text" placeholder="GTM-XXXXXX"' . self::attributes( 'gtm_id', true ) . ' value="' . esc_attr( (string) $s['gtm_id'] ) . '"> ' . self::help( 'gtm_id', __( 'Loaded only after the visitor allows at least one optional category.', 'bluefairy-consent' ) ) ],
		];
	}

	/**
	 * The cookies the site sets.
	 *
	 * @return array<string, array{string, string}> Label and escaped control, by setting.
	 */
	private static function cookie_fields(): array {
		$s      = Settings::all();
		$fields = [];
		if ( OrderAttribution::woocommerce_active() ) {
			$fields['disable_wc_order_attribution'] = [
				__( 'WooCommerce order attribution', 'bluefairy-consent' ),
				self::checkbox( 'disable_wc_order_attribution', (bool) $s['disable_wc_order_attribution'], __( 'Turn off WooCommerce order attribution.', 'bluefairy-consent' ), true ) . self::help( 'disable_wc_order_attribution', __( 'WooCommerce order attribution sets sbjs_* cookies on the first page view, before the visitor has chosen. Tick this to stop it for every visitor, including those who accept: no attribution script, no sbjs_* cookies, and new orders carry no Origin. Checkout is not affected. While this is ticked, WooCommerce > Settings > Advanced > Features shows Order Attribution as off. If you leave attribution on, add the sbjs_* cookies to the Cookie list.', 'bluefairy-consent' ), 'p' ),
			];
		}
		/* translators: %s: the category words, for example necessary, analytics */
		$words = sprintf( __( 'Category words you can use: %s.', 'bluefairy-consent' ), implode( ', ', array_keys( Categories::all() ) ) );
		$hint  = Settings::lists_google_without_id( $s ) ? __( 'The list names Google Analytics’ cookies (_ga), and no Google ID is set above. If your site does not use Google Analytics, delete those lines. If it loads Google Analytics in another way, keep them.', 'bluefairy-consent' ) . ' ' : '';
		$saved = self::saved();
		// A list that is not stored is shown as visitors read it: once the owner adds a line, all of it is stored.
		$list                  = '' === trim( (string) ( $saved['cookie_list'] ?? '' ) ) ? Settings::site_cookie_list( $s ) : (string) $s['cookie_list'];
		$fields['cookie_list'] = [
			__( 'Cookie list', 'bluefairy-consent' ),
			'<textarea class="large-text code" rows="6"' . self::attributes( 'cookie_list', true ) . '>' . esc_textarea( $list ) . '</textarea>' . self::help( 'cookie_list', $hint . __( 'Every cookie your site sets, one per line: name | category | provider | purpose | duration. Shown under Cookie list in the banner and by the [bluefairy_consent_cookie_list] shortcode. The consent cookie is listed automatically. Do not use | inside a field. Keep this list complete: the banner tells visitors it lists all cookies. Empty the box and save to go back to the default list: Google Analytics’ cookies while a Google ID is set, and no others.', 'bluefairy-consent' ) . ' ' . $words, 'p' ),
		];
		if ( ! Settings::has_own_list( $saved ) ) {
			// Google's cookies without a Google ID, from an older version or typed: that list is stored.
			$stays                          = '' !== $hint ? __( 'Tick this if you have nothing to add: the hint at the top of this screen goes. The list stays as it is.', 'bluefairy-consent' ) : __( 'Tick this if you have nothing to add: the hint at the top of this screen goes. The list is not fixed by it; it goes on following your Google IDs and the language of your site.', 'bluefairy-consent' );
			$fields['cookie_list_complete'] = [
				__( 'Nothing is missing', 'bluefairy-consent' ),
				self::checkbox( 'cookie_list_complete', (bool) $s['cookie_list_complete'], __( 'The Cookie list as it is now names every cookie my site sets.', 'bluefairy-consent' ), true ) . self::help( 'cookie_list_complete', $stays, 'p' ),
			];
		}
		return $fields;
	}

	/**
	 * The privacy policy field. Until the owner has saved it once, it is
	 * filled in with the privacy policy page WordPress knows.
	 *
	 * @param string $url The address in use.
	 */
	private static function privacy_url( string $url ): string {
		$saved = get_option( Settings::OPTION, [] );
		$found = is_array( $saved ) && array_key_exists( 'privacy_url', $saved ) ? '' : get_privacy_policy_url();
		$input = '<input type="url" class="regular-text"' . self::attributes( 'privacy_url', '' !== $found ) . ' value="' . esc_attr( '' !== $found ? $found : $url ) . '">';
		return '' === $found ? $input : $input . self::help( 'privacy_url', __( 'Filled in from your site’s privacy policy page. The banner links to it once you press Save Changes.', 'bluefairy-consent' ), 'p' );
	}

	/**
	 * A one-line text box.
	 *
	 * @param string $key   Setting key.
	 * @param string $value Value.
	 * @param string $help  Help text below it, if any.
	 */
	private static function input( string $key, string $value, string $help = '' ): string {
		return '<input type="text" class="regular-text"' . self::attributes( $key, '' !== $help ) . ' value="' . esc_attr( $value ) . '">' . ( '' === $help ? '' : self::help( $key, $help, 'p' ) );
	}

	/**
	 * A box for a whole number.
	 *
	 * @param string $key   Setting key.
	 * @param int    $value Value.
	 * @param bool   $help  The field has a help text (see help()).
	 * @phpstan-param key-of<Settings::NUMBERS> $key
	 */
	private static function number( string $key, int $value, bool $help = false ): string {
		[ $min, $max ] = Settings::NUMBERS[ $key ];
		return '<input type="number" min="' . $min . '" max="' . $max . '"' . self::attributes( $key, $help ) . ' value="' . $value . '">';
	}

	/**
	 * A checkbox with its text.
	 *
	 * @param string $key  Setting key.
	 * @param bool   $on   Ticked.
	 * @param string $text Text beside it.
	 * @param bool   $help The field has a help text (see help()).
	 */
	private static function checkbox( string $key, bool $on, string $text, bool $help = false ): string {
		return '<label><input type="checkbox"' . self::attributes( $key, $help ) . ' value="1"' . checked( $on, true, false ) . '> ' . esc_html( $text ) . '</label>';
	}

	/**
	 * The id and name of a control and, when it has one, the link to its help
	 * text, which a screen reader then reads with the field.
	 *
	 * @param string $key  Setting key.
	 * @param bool   $help The field has a help text (see help()).
	 */
	private static function attributes( string $key, bool $help = false ): string {
		return ( $help ? ' aria-describedby="' . esc_attr( 'bfc-' . $key . '-help' ) . '"' : '' ) . ' id="' . esc_attr( 'bfc-' . $key ) . '" name="' . esc_attr( Settings::OPTION . '[' . $key . ']' ) . '"';
	}

	/**
	 * The help text of a field.
	 *
	 * @param string $key  Setting key.
	 * @param string $text Help text.
	 * @param string $tag  p (below the control) or span (beside it).
	 */
	private static function help( string $key, string $text, string $tag = 'span' ): string {
		return '<' . $tag . ' class="description" id="' . esc_attr( 'bfc-' . $key . '-help' ) . '">' . esc_html( $text ) . '</' . $tag . '>';
	}
}
