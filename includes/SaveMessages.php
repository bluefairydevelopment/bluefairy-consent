<?php
/**
 * Messages on Settings > Consent about values that were not saved as typed.
 *
 * @package BlueFairy\Consent
 */

declare(strict_types=1);

namespace BlueFairy\Consent;

/**
 * Adds settings messages while the settings form is being saved, and at no
 * other time: an update routine, WP-CLI or another plugin that writes the
 * option goes through the same sanitiser and must stay silent.
 */
final class SaveMessages {

	/**
	 * The longest piece of a rejected value a message repeats.
	 */
	private const LONGEST = 200;

	/**
	 * Whether this request is the settings form being saved.
	 */
	public static function wanted(): bool {
		return function_exists( 'add_settings_error' ) && isset( $_POST['option_page'] ) && 'bfconsent' === $_POST['option_page']; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- options.php checks the nonce before it saves; the value is only compared.
	}

	/**
	 * Add one message. WordPress runs a sanitiser twice when an option is
	 * saved for the first time, so a message already there is not added again.
	 * WordPress says "Settings saved." only when there is no other message;
	 * the first message therefore brings that news along.
	 *
	 * @param string $code    Message code, one for each setting and reason.
	 * @param string $message Plain text; escaped here, because WordPress prints it as it is.
	 * @param string $type    'error' (not saved as typed) or 'warning' (saved, but check it).
	 */
	public static function add( string $code, string $message, string $type = 'error' ): void {
		if ( ! self::wanted() ) {
			return;
		}
		$codes = array_column( get_settings_errors(), 'code' );
		if ( in_array( $code, $codes, true ) ) {
			return;
		}
		if ( ! in_array( 'settings_updated', $codes, true ) ) {
			add_settings_error( 'general', 'settings_updated', esc_html__( 'Settings saved, except where a message here says otherwise.', 'bluefairy-consent' ), 'success' );
		}
		add_settings_error( Settings::OPTION, $code, esc_html( $message ), $type );
	}

	/**
	 * Rejected values in quotation marks, long ones cut short.
	 *
	 * @param string[] $values Values as typed.
	 */
	public static function quote( array $values ): string {
		$quoted = [];
		foreach ( $values as $value ) {
			$value    = trim( $value );
			$short    = mb_substr( $value, 0, self::LONGEST );
			$quoted[] = '“' . $short . ( $short === $value ? '' : '…' ) . '”';
		}
		return implode( ', ', $quoted );
	}
}
