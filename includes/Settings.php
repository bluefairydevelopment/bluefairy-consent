<?php
/**
 * Settings: one option, defaults, sanitising.
 *
 * @package BlueFairy\Consent
 */

declare(strict_types=1);

namespace BlueFairy\Consent;

/**
 * Reads and sanitises the bfconsent_settings option.
 */
final class Settings {

	public const OPTION = 'bfconsent_settings';

	/**
	 * Visitor-facing texts that have a translated default. A saved value equal
	 * to the default is not stored, so the default keeps following the site
	 * language.
	 */
	public const TRANSLATED = [ 'title', 'message', 'accept_label', 'reject_label', 'settings_label' ];

	/**
	 * Option holding the settings layout this site has been brought up to.
	 * Each site of a network has its own.
	 */
	public const DB_VERSION_OPTION = 'bfconsent_db_version';

	/**
	 * The layout upgrade() brings a site up to.
	 */
	public const DB_VERSION = '1.3.1';

	/**
	 * Stored with a message the owner saved as their own although it reads
	 * like the default without the "change your mind" sentence: they deleted
	 * that sentence. all() then shows the message exactly as written instead
	 * of adding the sentence back.
	 */
	public const MESSAGE_AS_WRITTEN = 'message_as_written';

	/**
	 * The default messages older versions stored on save, word for word: the
	 * one of 1.1.0 to 1.3.0, in English and in the German, French and Spanish
	 * shipped with 1.3.0, then the one of 1.0.0 (English only). They sent
	 * visitors to Cookie settings whatever the floating button is called.
	 */
	public const OLD_MESSAGES = [
		'We use cookies to run this site and, with your permission, to measure how it is used. We use Google Consent Mode, which tells Google tags what you have chosen. Choose Accept All to allow analytics cookies or Reject All to decline everything that is not essential. A list of all the cookies we use is available in Cookie settings, where you can change your mind at any time.',
		'Wir verwenden Cookies, um diese Website zu betreiben und, mit Ihrer Erlaubnis, um zu messen, wie sie genutzt wird. Wir verwenden den Google Consent Mode, der Google-Tags mitteilt, was Sie gewählt haben. Wählen Sie „Alle akzeptieren“, um Analyse-Cookies zu erlauben, oder „Alle ablehnen“, um alles abzulehnen, was nicht unbedingt erforderlich ist. Eine Liste aller Cookies, die wir verwenden, finden Sie in den Cookie-Einstellungen, wo Sie Ihre Entscheidung jederzeit ändern können.',
		'Nous utilisons des cookies pour faire fonctionner ce site et, avec votre permission, pour mesurer son utilisation. Nous utilisons Google Consent Mode, qui indique aux balises Google ce que vous avez choisi. Choisissez « Tout accepter » pour autoriser les cookies d’analyse ou « Tout refuser » pour refuser tout ce qui n’est pas essentiel. La liste de tous les cookies que nous utilisons est disponible dans les Paramètres des cookies, où vous pouvez changer d’avis à tout moment.',
		'Usamos cookies para que este sitio funcione y, con tu permiso, para medir cómo se usa. Usamos Google Consent Mode, que comunica a las etiquetas de Google lo que has elegido. Elige «Aceptar todo» para permitir las cookies de análisis o «Rechazar todo» para rechazar todo lo que no sea esencial. En la Configuración de cookies tienes una lista de todas las cookies que usamos, y allí puedes cambiar de opinión en cualquier momento.',
		'We use cookies to run this site and, with your permission, to measure how it is used. Choose Accept All to allow analytics cookies or Reject All to decline everything that is not essential. You can change your mind at any time from Cookie settings.',
	];

	/**
	 * The default texts older versions stored on save, word for word, by
	 * setting. 1.0.0 to 1.2.x stored every text, edited or not, and shipped no
	 * translations, so the title and the labels are English only.
	 */
	public const OLD_TEXTS = [
		'title'          => [ 'We respect your privacy' ],
		'message'        => self::OLD_MESSAGES,
		'accept_label'   => [ 'Accept All' ],
		'reject_label'   => [ 'Reject All' ],
		'settings_label' => [ 'Cookie settings' ],
	];

	/**
	 * Default settings. Wording is a template for the site owner to review with
	 * their own legal adviser; it is not legal advice.
	 *
	 * @return array<string, string|int|bool>
	 */
	public static function defaults(): array {
		return [
			'title'                        => __( 'We respect your privacy', 'bluefairy-consent' ),
			/* translators: "Cookie list" is the label of the banner control that opens the list of cookies: use the same translation as that label. While the floating button is on, the sentence "You can change your mind at any time from “%s”." follows this message. */
			'message'                      => __( 'We use cookies to run this site and, with your permission, to measure how it is used. We use Google Consent Mode, which tells Google tags what you have chosen. Choose Accept All to allow analytics cookies or Reject All to decline everything that is not essential. A list of all the cookies we use is available under Cookie list.', 'bluefairy-consent' ),
			'accept_label'                 => __( 'Accept All', 'bluefairy-consent' ),
			'reject_label'                 => __( 'Reject All', 'bluefairy-consent' ),
			'settings_label'               => __( 'Cookie settings', 'bluefairy-consent' ),
			'privacy_url'                  => '',
			'position'                     => 'bottom-left',
			'ga4_id'                       => '',
			'gtm_id'                       => '',
			'cookie_days'                  => 182,
			'policy_version'               => 1,
			'reopen_button'                => true,
			'respect_gpc'                  => true,
			'accent_color'                 => '#1863dc',
			'cookie_list'                  => self::default_cookie_list(),
			'disable_wc_order_attribution' => false,
		];
	}

	/**
	 * Saved settings merged over the defaults.
	 *
	 * @return array<string, string|int|bool>
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, [] );
		if ( ! is_array( $saved ) ) {
			$saved = [];
		}
		$defaults = self::defaults();
		$all      = array_merge( $defaults, array_intersect_key( $saved, $defaults ) );
		if ( $all['message'] === $defaults['message'] && empty( $saved[ self::MESSAGE_AS_WRITTEN ] ) ) {
			$all['message'] = self::with_reopen_sentence( (string) $defaults['message'], $all );
		}
		return $all;
	}

	/**
	 * The default message as these settings show it: the translated message,
	 * then, while the floating button is on, a sentence naming the button by
	 * its label. With the button off the sentence is left out, so the message
	 * never names a control that is not there.
	 *
	 * @param array<string, mixed> $s Settings (reopen_button, settings_label).
	 */
	public static function default_message( array $s ): string {
		return self::with_reopen_sentence( (string) self::defaults()['message'], $s );
	}

	/**
	 * The sentence that names the floating button by its label.
	 *
	 * @param string $label The button's label (settings_label).
	 */
	public static function reopen_sentence( string $label ): string {
		/* translators: %s: the label of the floating button that reopens the banner, as the site owner set it ("Cookie settings" by default). Put it in the quotation marks this language uses around labels. */
		return sprintf( __( 'You can change your mind at any time from “%s”.', 'bluefairy-consent' ), $label );
	}

	/**
	 * A message followed by the reopen sentence when the button is on.
	 *
	 * @param string               $message The message without the sentence.
	 * @param array<string, mixed> $s       Settings (reopen_button, settings_label).
	 */
	private static function with_reopen_sentence( string $message, array $s ): string {
		$label = trim( (string) ( $s['settings_label'] ?? '' ) );
		if ( empty( $s['reopen_button'] ) || '' === $label ) {
			return $message;
		}
		return $message . ' ' . self::reopen_sentence( $label );
	}

	/**
	 * Once per site, on the first request after an update to 1.3.1: every
	 * stored text that is exactly one of OLD_TEXTS is removed from the option,
	 * so the current default shows, in the site language, as for any text
	 * left unchanged since 1.3.0. A text that differs by even one character
	 * is kept. Writes no output and asks for no translation. Runs on
	 * plugins_loaded, before the settings screen registers its sanitiser.
	 */
	public static function upgrade(): void {
		$done = get_option( self::DB_VERSION_OPTION, '' );
		if ( is_string( $done ) && '' !== $done && version_compare( $done, self::DB_VERSION, '>=' ) ) {
			return;
		}
		$saved = get_option( self::OPTION, null );
		if ( is_array( $saved ) ) {
			$kept = $saved;
			foreach ( self::OLD_TEXTS as $key => $old ) {
				if ( isset( $kept[ $key ] ) && in_array( $kept[ $key ], $old, true ) ) {
					unset( $kept[ $key ] );
				}
			}
			if ( $kept !== $saved ) {
				update_option( self::OPTION, $kept );
			}
		}
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 */
	public static function get( string $key ): string|int|bool {
		$all = self::all();
		return $all[ $key ] ?? '';
	}

	/**
	 * Sanitise a submitted settings array. Unknown keys are dropped.
	 *
	 * @param mixed $input Raw input.
	 * @return array<string, string|int|bool>
	 */
	public static function sanitize( mixed $input ): array {
		$input = is_array( $input ) ? $input : [];
		// What the settings screen showed before this save, for the default message check below.
		$before = self::all();
		$stored = get_option( self::OPTION, [] );
		$stored = is_array( $stored ) ? $stored : [];
		$out    = self::defaults();
		foreach ( [ 'title', 'accept_label', 'reject_label', 'settings_label' ] as $key ) {
			if ( isset( $input[ $key ] ) && '' !== trim( (string) $input[ $key ] ) ) {
				$out[ $key ] = sanitize_text_field( (string) $input[ $key ] );
			}
		}
		if ( isset( $input['message'] ) && '' !== trim( (string) $input['message'] ) ) {
			$out['message'] = wp_kses( (string) $input['message'], self::allowed_html() );
		}
		$out['privacy_url']    = isset( $input['privacy_url'] ) ? esc_url_raw( (string) $input['privacy_url'] ) : '';
		$out['position']       = in_array( $input['position'] ?? '', [ 'bottom-left', 'bottom-right', 'bottom' ], true ) ? (string) $input['position'] : 'bottom-left';
		$out['ga4_id']         = self::match_id( $input['ga4_id'] ?? '', '/^G-[A-Z0-9]{4,16}$/' );
		$out['gtm_id']         = self::match_id( $input['gtm_id'] ?? '', '/^GTM-[A-Z0-9]{4,12}$/' );
		$out['cookie_days']    = max( 1, min( 395, (int) ( $input['cookie_days'] ?? 182 ) ) );
		$out['policy_version'] = max( 1, (int) ( $input['policy_version'] ?? 1 ) );
		$out['reopen_button']  = ! empty( $input['reopen_button'] );
		$out['respect_gpc']    = ! empty( $input['respect_gpc'] );
		$color                 = sanitize_hex_color( trim( (string) ( $input['accent_color'] ?? '' ) ) );
		$out['accent_color']   = $color ? $color : '#1863dc';
		$out['cookie_list']    = isset( $input['cookie_list'] ) ? self::cookies_to_text( self::parse_cookies( (string) $input['cookie_list'] ) ) : (string) $out['cookie_list'];
		if ( SaveMessages::wanted() ) {
			self::report_values( $input, $out );
			self::report_cookie_list( (string) ( $input['cookie_list'] ?? '' ) );
		}

		$out['disable_wc_order_attribution'] = ! empty( $input['disable_wc_order_attribution'] );
		$defaults                            = self::defaults();
		$submitted                           = isset( $input['message'] ) && '' !== trim( (string) $input['message'] );
		$bare                                = wp_kses( (string) $defaults['message'], self::allowed_html() );
		// The owner's own message, shown as written even though it reads like
		// the default: either the bare default (without the "change your mind"
		// sentence) is saved while the settings before the save would add that
		// sentence (button on, a label), as when the owner deletes only that
		// sentence, or the message was already kept that way and is saved
		// unchanged. A deleted sentence stays deleted (WPMAP-543 cure 3, M-1).
		$as_written = $submitted && (
			( $out['message'] === $bare && self::with_reopen_sentence( (string) $defaults['message'], $before ) !== (string) $defaults['message'] )
			|| ( ! empty( $stored[ self::MESSAGE_AS_WRITTEN ] ) && isset( $stored['message'] ) && wp_kses( (string) $stored['message'], self::allowed_html() ) === $out['message'] )
		);
		if ( $as_written ) {
			$out[ self::MESSAGE_AS_WRITTEN ] = true;
		} else {
			// The default message as the screen showed it, or as it reads with the
			// button and label just saved, is still the default: not stored, so it
			// keeps following the site language, the label and the button.
			foreach ( [ $before, $out ] as $shown ) {
				if ( wp_kses( self::with_reopen_sentence( (string) $defaults['message'], $shown ), self::allowed_html() ) === $out['message'] ) {
					$out['message'] = $defaults['message'];
				}
			}
		}
		foreach ( self::TRANSLATED as $key ) {
			if ( 'message' === $key && $as_written ) {
				continue;
			}
			if ( $out[ $key ] === $defaults[ $key ] ) {
				unset( $out[ $key ] );
			}
		}
		return $out;
	}

	/**
	 * Tags allowed in the banner message.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function allowed_html(): array {
		return [
			'a'      => [
				'href'   => true,
				'target' => true,
				'rel'    => true,
			],
			'b'      => [],
			'strong' => [],
			'em'     => [],
			'br'     => [],
		];
	}

	/**
	 * The default cookie list: one line per cookie,
	 * "name|category|provider|purpose|duration". Add-ons extend it through the
	 * bfconsent_default_cookie_list filter. The consent cookie itself is not
	 * listed here: Frontend adds it with the configured lifetime.
	 */
	public static function default_cookie_list(): string {
		$lines = [
			'_ga|analytics|Google Analytics|Distinguishes visitors|2 years',
			'_ga_*|analytics|Google Analytics|Keeps the visit (session) state|2 years',
		];
		/**
		 * Filter the default cookie list lines.
		 *
		 * @param list<string> $lines "name|category|provider|purpose|duration" lines.
		 */
		$filtered = apply_filters( 'bfconsent_default_cookie_list', $lines );
		return self::cookies_to_text( self::parse_cookies( implode( "\n", is_array( $filtered ) ? array_map( 'strval', $filtered ) : $lines ) ) );
	}

	/**
	 * Tell the owner which single values were not saved as typed. A field left
	 * empty is not reported: it means none, or the default.
	 *
	 * @param array<string, mixed>           $input Submitted settings.
	 * @param array<string, string|int|bool> $out   Sanitised settings.
	 */
	private static function report_values( array $input, array $out ): void {
		$typed = static fn( string $key ): string => trim( (string) ( $input[ $key ] ?? '' ) );
		if ( '' !== $typed( 'ga4_id' ) && '' === $out['ga4_id'] ) {
			/* translators: %s: what the site owner typed, in quotation marks */
			SaveMessages::add( 'bfconsent_ga4_id', sprintf( __( 'Google Analytics 4 ID: %s was not saved, and no ID is set now. An ID is G- followed by 4 to 16 letters and digits, for example G-ABC1234567.', 'bluefairy-consent' ), SaveMessages::quote( [ $typed( 'ga4_id' ) ] ) ) );
		}
		if ( '' !== $typed( 'gtm_id' ) && '' === $out['gtm_id'] ) {
			/* translators: %s: what the site owner typed, in quotation marks */
			SaveMessages::add( 'bfconsent_gtm_id', sprintf( __( 'Tag Manager ID: %s was not saved, and no ID is set now. An ID is GTM- followed by 4 to 12 letters and digits, for example GTM-ABC1234.', 'bluefairy-consent' ), SaveMessages::quote( [ $typed( 'gtm_id' ) ] ) ) );
		}
		if ( '' !== $typed( 'accent_color' ) && ! sanitize_hex_color( $typed( 'accent_color' ) ) ) {
			/* translators: 1: what the site owner typed, in quotation marks, 2: the colour used instead */
			SaveMessages::add( 'bfconsent_accent_color', sprintf( __( 'Accent colour: %1$s was not saved, and the colour is %2$s now. A colour is # followed by 3 or 6 of the characters 0-9 and a-f.', 'bluefairy-consent' ), SaveMessages::quote( [ $typed( 'accent_color' ) ] ), (string) $out['accent_color'] ) );
		}
	}

	/**
	 * Tell the owner which cookie-list lines were not saved, and why, and
	 * which were saved for a category this site does not have.
	 *
	 * @param string $text Cookie list as typed.
	 */
	private static function report_cookie_list( string $text ): void {
		/**
		 * Filter the category words the settings being saved allow. An add-on
		 * whose own switches in the same form add or remove a category
		 * corrects the list here, because its option may not be saved yet.
		 *
		 * @param list<string> $words Category words.
		 */
		$filtered = apply_filters( 'bfconsent_valid_categories', array_keys( Categories::all() ) );
		$words    = is_array( $filtered ) ? array_map( 'strval', $filtered ) : array_keys( Categories::all() );
		$found    = [
			'parts'    => [],
			'category' => [],
			'unknown'  => [],
		];
		foreach ( self::lines( $text ) as $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			$cookie = self::parse_cookie( $line );
			if ( is_string( $cookie ) ) {
				$found[ $cookie ][] = $line;
			} elseif ( ! in_array( $cookie['category'], $words, true ) ) {
				$found['unknown'][] = $line;
			}
		}
		$list = implode( ', ', $words );
		if ( [] !== $found['parts'] ) {
			/* translators: %s: the lines, each in quotation marks. Keep the | signs. */
			SaveMessages::add( 'bfconsent_cookie_list_parts', sprintf( __( 'Cookie list: not saved, because a line needs a cookie name and exactly five parts, name | category | provider | purpose | duration: %s', 'bluefairy-consent' ), SaveMessages::quote( $found['parts'] ) ) );
		}
		if ( [] !== $found['category'] ) {
			/* translators: 1: the category words, for example necessary, analytics, 2: the lines, each in quotation marks */
			SaveMessages::add( 'bfconsent_cookie_list_category', sprintf( __( 'Cookie list: not saved, because the second part must be a category word (%1$s): %2$s', 'bluefairy-consent' ), $list, SaveMessages::quote( $found['category'] ) ) );
		}
		if ( [] !== $found['unknown'] ) {
			/* translators: 1: the category words, for example necessary, analytics, 2: the lines, each in quotation marks */
			SaveMessages::add( 'bfconsent_cookie_list_unknown', sprintf( __( 'Cookie list: saved, but not shown to visitors, because this site has no such category (it has %1$s): %2$s', 'bluefairy-consent' ), $list, SaveMessages::quote( $found['unknown'] ) ), 'warning' );
		}
	}

	/**
	 * The lines of a text box. Only real line ends count: \R would also split
	 * at the byte 0x85, which is part of letters such as "Å".
	 *
	 * @param string $text Text.
	 * @return list<string>
	 */
	private static function lines( string $text ): array {
		return explode( "\n", str_replace( [ "\r\n", "\r" ], "\n", $text ) );
	}

	/**
	 * Parse cookie-list lines. Lines without five fields, a name and a valid
	 * category slug are dropped.
	 *
	 * @param string $text Cookie list text.
	 * @return list<array{name: string, category: string, provider: string, purpose: string, duration: string}>
	 */
	public static function parse_cookies( string $text ): array {
		$cookies = [];
		foreach ( self::lines( $text ) as $line ) {
			$cookie = self::parse_cookie( $line );
			if ( is_array( $cookie ) ) {
				$cookies[] = $cookie;
			}
		}
		return $cookies;
	}

	/**
	 * One cookie-list line. The category may be typed in capitals.
	 *
	 * @param string $line Line.
	 * @return array{name: string, category: string, provider: string, purpose: string, duration: string}|'parts'|'category' The cookie, or what is wrong with the line.
	 */
	private static function parse_cookie( string $line ): array|string {
		$parts = array_map( 'trim', explode( '|', $line ) );
		$name  = sanitize_text_field( $parts[0] );
		if ( 5 !== count( $parts ) || '' === $name ) {
			return 'parts';
		}
		$category = strtolower( $parts[1] );
		if ( 1 !== preg_match( '/^[a-z][a-z0-9_]{0,31}$/', $category ) ) {
			return 'category';
		}
		return [
			'name'     => $name,
			'category' => $category,
			'provider' => sanitize_text_field( $parts[2] ),
			'purpose'  => sanitize_text_field( $parts[3] ),
			'duration' => sanitize_text_field( $parts[4] ),
		];
	}

	/**
	 * Cookie list back to text.
	 *
	 * @param list<array{name: string, category: string, provider: string, purpose: string, duration: string}> $cookies Cookies.
	 */
	public static function cookies_to_text( array $cookies ): string {
		return implode( "\n", array_map( static fn( array $c ): string => implode( '|', [ $c['name'], $c['category'], $c['provider'], $c['purpose'], $c['duration'] ] ), $cookies ) );
	}

	/**
	 * Upper-cased ID when it matches the pattern, else empty.
	 *
	 * @param mixed  $value   Raw value.
	 * @param string $pattern Regex.
	 */
	private static function match_id( mixed $value, string $pattern ): string {
		$value = strtoupper( trim( (string) $value ) );
		return 1 === preg_match( $pattern, $value ) ? $value : '';
	}
}
