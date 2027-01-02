<?php
/**
 * Front end: Consent Mode defaults in <head>, the banner markup, the script,
 * and the [bluefairy_consent_settings] shortcode.
 *
 * Nothing here reads the visitor's cookie. Every visitor receives the same
 * HTML, so a page cache (Cloudflare, a caching plugin) can serve it to anyone;
 * the browser script decides whether to show the banner and what to load.
 *
 * @package BlueFairy\Consent
 */

declare(strict_types=1);

namespace BlueFairy\Consent;

/**
 * Front-end output.
 */
final class Frontend {

	/**
	 * The choice cookie's name, and how the name of every site's own cookie
	 * starts (see cookie_name()).
	 */
	public const COOKIE = 'bfc_consent';

	/**
	 * Register front-end hooks.
	 */
	public static function register(): void {
		add_action( 'wp_head', [ self::class, 'print_head' ], 1 );
		add_action( 'wp_enqueue_scripts', [ self::class, 'enqueue' ] );
		add_action( 'wp_footer', [ self::class, 'print_banner' ], 5 );
		add_shortcode( 'bluefairy_consent_settings', [ self::class, 'shortcode' ] );
		add_shortcode( 'bluefairy_consent_cookie_list', [ self::class, 'cookie_list_shortcode' ] );
	}

	/**
	 * The name of this site's choice cookie. The sites of a subdirectory network
	 * share one address, so a browser would send them all the same cookie: each
	 * site but the main one has its number in the name.
	 */
	public static function cookie_name(): string {
		if ( is_multisite() && ! is_subdomain_install() && ! is_main_site() ) {
			return self::COOKIE . '_' . get_current_blog_id();
		}
		return self::COOKIE;
	}

	/**
	 * The configuration handed to the browser.
	 *
	 * @return array<string, mixed>
	 */
	public static function config(): array {
		$settings   = Settings::all();
		$categories = [];
		foreach ( Categories::all() as $slug => $category ) {
			$categories[ $slug ] = [
				'required' => $category['required'],
				'signals'  => $category['signals'],
				'cookies'  => $category['cookies'],
			];
		}
		$config = [
			'cookie'     => self::cookie_name(),
			'days'       => (int) $settings['cookie_days'],
			'version'    => (int) $settings['policy_version'],
			'gpc'        => (bool) $settings['respect_gpc'],
			'ga4'        => (string) $settings['ga4_id'],
			'gtm'        => (string) $settings['gtm_id'],
			'categories' => $categories,
		];
		/**
		 * Filter the browser configuration.
		 *
		 * @param array<string, mixed> $config Configuration.
		 */
		$filtered = apply_filters( 'bfconsent_config', $config );
		return is_array( $filtered ) ? $filtered : $config;
	}

	/**
	 * Print the config and the Consent Mode default as the first scripts in
	 * <head>, before any tag can read consent state.
	 */
	public static function print_head(): void {
		$json = wp_json_encode( self::config() );
		$mode = (string) file_get_contents( BFCONSENT_DIR . Assets::path( 'assets/js/consent-mode.js' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		wp_print_inline_script_tag(
			'window.bfconsentConfig=' . $json . ";\n" . $mode,
			[ 'id' => 'bfconsent-mode' ]
		);
	}

	/**
	 * Enqueue the banner script and stylesheet.
	 */
	public static function enqueue(): void {
		$css = Assets::path( 'assets/css/consent.css' );
		wp_enqueue_style( 'bfconsent', BFCONSENT_URL . $css, [], BFCONSENT_VERSION );
		// The file's place on the server: WordPress may then print a small stylesheet in the page instead of a request for it.
		wp_style_add_data( 'bfconsent', 'path', BFCONSENT_DIR . $css );
		wp_add_inline_style( 'bfconsent', '.bfc{--bfc-accent:' . (string) Settings::get( 'accent_color' ) . '}' );
		wp_enqueue_script(
			'bfconsent',
			BFCONSENT_URL . Assets::path( 'assets/js/consent.js' ),
			[],
			BFCONSENT_VERSION,
			[
				'in_footer' => true,
				'strategy'  => 'defer',
			]
		);
	}

	/**
	 * The banner markup. Hidden until the script decides it is needed.
	 */
	public static function print_banner(): void {
		echo self::banner_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while built.
	}

	/**
	 * Build the banner markup.
	 */
	public static function banner_html(): string {
		$s        = Settings::all();
		$position = sanitize_html_class( (string) $s['position'] );
		$privacy  = '';
		if ( '' !== $s['privacy_url'] ) {
			$privacy = ' <a class="bfc-privacy" href="' . esc_url( (string) $s['privacy_url'] ) . '">' . esc_html__( 'Privacy policy', 'bluefairy-consent' ) . '</a>';
		}

		ob_start();
		/**
		 * Extra content inside the banner, after the message (Pro: category preferences).
		 */
		do_action( 'bfconsent_banner_body' );
		$body = (string) ob_get_clean();

		$reject = (string) $s['reject_label'];
		$accept = (string) $s['accept_label'];
		/**
		 * Filter the labels of the buttons that stand together in the banner. An
		 * add-on with buttons of its own adds theirs: all get a row of their own
		 * where two columns would split a word of any (see consent.css).
		 *
		 * @param list<string> $labels Labels, as plain text.
		 */
		$labels = apply_filters( 'bfconsent_banner_labels', [ $reject, $accept ] );
		$words  = implode( "\n", is_array( $labels ) ? array_map( 'strval', $labels ) : [ $reject, $accept ] );

		ob_start();
		/**
		 * Extra buttons, before Reject and Accept (Pro: Customize, Save).
		 *
		 * @param string $words The labels of all buttons, a line each, for the data-bfc-words attribute of each button.
		 */
		do_action( 'bfconsent_banner_actions', $words );
		$actions = (string) ob_get_clean();

		$html  = '<div id="bfc-banner" class="bfc bfc--' . esc_attr( $position ) . '" role="region" aria-labelledby="bfc-title" hidden>';
		$html .= '<h2 id="bfc-title" class="bfc-title" tabindex="-1">' . esc_html( (string) $s['title'] ) . '</h2>';
		$html .= self::current_choice_html();
		$html .= '<p class="bfc-message">' . wp_kses( (string) $s['message'], Settings::allowed_html() ) . $privacy . '</p>';
		$html .= '<details class="bfc-cookies"><summary>' . esc_html__( 'Cookie list', 'bluefairy-consent' ) . '</summary>' . self::cookie_table() . '</details>';
		$html .= $body;
		// Reject and Accept in a box of their own, as large as each other: the stylesheet measures both by the two labels.
		$html .= '<div class="bfc-actions">' . $actions . '<div class="bfc-choice">';
		$html .= self::choice_button( 'reject', $reject, $accept, $words );
		$html .= self::choice_button( 'accept', $accept, $reject, $words );
		$html .= '</div></div></div>';

		if ( $s['reopen_button'] ) {
			$html .= '<button type="button" class="bfc bfc-reopen bfc--' . esc_attr( $position ) . '" data-bfc-open hidden aria-label="' . esc_attr( (string) $s['settings_label'] ) . '" title="' . esc_attr( (string) $s['settings_label'] ) . '">'
				. '<svg aria-hidden="true" focusable="false" width="22" height="22" viewBox="0 0 24 24"><path fill="currentColor" d="M12 2a10 10 0 1 0 10 10 4 4 0 0 1-5-5 4 4 0 0 1-5-5zm-3.5 7a1.5 1.5 0 1 1 0 3 1.5 1.5 0 0 1 0-3zm2 6a1.5 1.5 0 1 1 0 3 1.5 1.5 0 0 1 0-3zm5 0a1 1 0 1 1 0 2 1 1 0 0 1 0-2z"/></svg>'
				. '</button>';
		}
		// Empty until the script puts the words in after a choice: a screen reader reads out a status when it changes.
		/* translators: Read out by screen readers right after the visitor presses Accept, Reject or Save. */
		$html .= '<div class="bfc-status" role="status" data-bfc-saved="' . esc_attr__( 'Your cookie choice was saved.', 'bluefairy-consent' ) . '"></div>';
		return $html;
	}

	/**
	 * Reject or Accept.
	 *
	 * @param string $action reject or accept.
	 * @param string $label  Its label.
	 * @param string $other  The label of the other one.
	 * @param string $words  The labels of all buttons, a line each.
	 */
	private static function choice_button( string $action, string $label, string $other, string $words ): string {
		return '<button type="button" class="bfc-btn" data-bfc-action="' . esc_attr( $action ) . '" data-bfc-pair="' . esc_attr( $label . "\n" . $other ) . '" data-bfc-words="' . esc_attr( $words ) . '"><span data-bfc-other="' . esc_attr( $other ) . '"><span>' . esc_html( $label ) . '</span></span></button>';
	}

	/**
	 * The row for a visitor who has already chosen: what they allow now, and a
	 * Close button. Printed hidden and without a choice, the same for everyone;
	 * the script fills it in and shows it.
	 */
	private static function current_choice_html(): string {
		/* translators: Shown to a visitor who reopens the cookie banner. %s: the categories they allow now, separated by commas, for example "Necessary, Analytics". */
		$some = __( 'You allow these cookies: %s.', 'bluefairy-consent' );
		$html = '<div class="bfc-now" hidden><p class="bfc-now__text" data-bfc-some="' . esc_attr( $some ) . '"'
			. ' data-bfc-none="' . esc_attr__( 'You allow only the necessary cookies.', 'bluefairy-consent' ) . '"'
			. ' data-bfc-separator="' . esc_attr( wp_get_list_item_separator() ) . '"';
		foreach ( Categories::all() as $slug => $category ) {
			$html .= ' data-bfc-label-' . esc_attr( $slug ) . '="' . esc_attr( $category['label'] ) . '"';
		}
		/* translators: Button that closes the cookie banner and leaves the visitor's choice as it is. */
		return $html . '></p><button type="button" class="bfc-close" data-bfc-action="close">' . esc_html__( 'Close', 'bluefairy-consent' ) . '</button></div>';
	}

	/**
	 * [bluefairy_consent_settings label="..."] — a button that reopens the banner.
	 *
	 * @param mixed $atts Shortcode attributes.
	 */
	public static function shortcode( mixed $atts ): string {
		$atts = shortcode_atts( [ 'label' => (string) Settings::get( 'settings_label' ) ], is_array( $atts ) ? $atts : [], 'bluefairy_consent_settings' );
		return '<button type="button" class="bfc-settings-link" data-bfc-open>' . esc_html( (string) $atts['label'] ) . '</button>';
	}

	/**
	 * Every cookie the site declares, as rows: the consent cookie first (with
	 * the configured lifetime), then the cookie list setting, keeping only
	 * categories that exist (an add-on's category disappears with it).
	 *
	 * @return list<array{name: string, category: string, provider: string, purpose: string, duration: string}>
	 */
	public static function cookies(): array {
		$days       = (int) Settings::get( 'cookie_days' );
		$categories = Categories::all();
		$rows       = [
			[
				'name'     => self::cookie_name(),
				'category' => 'necessary',
				'provider' => __( 'This site', 'bluefairy-consent' ),
				'purpose'  => __( 'Remembers your cookie choice', 'bluefairy-consent' ),
				/* translators: %d: number of days */
				'duration' => sprintf( _n( '%d day', '%d days', $days, 'bluefairy-consent' ), $days ),
			],
		];
		foreach ( Settings::parse_cookies( (string) Settings::get( 'cookie_list' ) ) as $cookie ) {
			if ( isset( $categories[ $cookie['category'] ] ) ) {
				$rows[] = $cookie;
			}
		}
		return $rows;
	}

	/**
	 * The cookie table (banner and shortcode).
	 *
	 * On a page the table has a caption, and on a phone each cookie is a block
	 * with one line per column. Browsers stop treating a table laid out that
	 * way as a table, so its parts say what they are (role), and each cell
	 * carries its column's name for the stylesheet to show.
	 *
	 * @param string $caption Caption, for the table on a page; '' for the one in the banner.
	 */
	public static function cookie_table( string $caption = '' ): string {
		$categories = Categories::all();
		$heads      = [ __( 'Cookie', 'bluefairy-consent' ), __( 'Category', 'bluefairy-consent' ), __( 'Provider', 'bluefairy-consent' ), __( 'Purpose', 'bluefairy-consent' ), __( 'Duration', 'bluefairy-consent' ) ];
		$on_page    = '' !== $caption;
		$role       = static fn( string $name ): string => $on_page ? ' role="' . $name . '"' : '';

		$html  = '<table class="bfc-cookie-table"' . $role( 'table' ) . '>' . ( $on_page ? '<caption>' . esc_html( $caption ) . '</caption>' : '' );
		$html .= '<thead' . $role( 'rowgroup' ) . '><tr' . $role( 'row' ) . '>';
		foreach ( $heads as $head ) {
			$html .= '<th scope="col"' . $role( 'columnheader' ) . '>' . esc_html( $head ) . '</th>';
		}
		$html .= '</tr></thead><tbody' . $role( 'rowgroup' ) . '>';
		foreach ( self::cookies() as $c ) {
			$label = $categories[ $c['category'] ]['label'] ?? $c['category'];
			$cells = [ '<code>' . esc_html( $c['name'] ) . '</code>', esc_html( $label ), esc_html( $c['provider'] ), esc_html( $c['purpose'] ), esc_html( $c['duration'] ) ];
			$html .= '<tr' . $role( 'row' ) . '>';
			foreach ( $cells as $i => $cell ) {
				$html .= '<td' . $role( 'cell' ) . ( $on_page ? ' data-bfc-head="' . esc_attr( $heads[ $i ] ) . '"' : '' ) . '>' . $cell . '</td>';
			}
			$html .= '</tr>';
		}
		return $html . '</tbody></table>';
	}

	/**
	 * [bluefairy_consent_cookie_list] — the cookie table, for a privacy policy page.
	 */
	public static function cookie_list_shortcode(): string {
		/* translators: Caption of the cookie table on a page, for example the privacy policy. */
		return '<div class="bfc-cookie-list">' . self::cookie_table( __( 'Cookies used on this site', 'bluefairy-consent' ) ) . '</div>';
	}
}
