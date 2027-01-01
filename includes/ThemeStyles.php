<?php
/**
 * The plugin's look on themes that style every button.
 *
 * @package BlueFairy\Consent
 */

declare(strict_types=1);

namespace BlueFairy\Consent;

/**
 * Two themes style every button of a page, at rest with rules that reach the plugin's own.
 *
 * What these rules take from the plugin's stylesheet is said once more, in the page, right after the theme's own file and
 * only when that file is on the page. Each selector weighs exactly as much as the theme's (its weight is why a class is
 * written more than once), so whatever outweighs or follows the theme's rule, such as the owner's own CSS in a child theme
 * or in the Customizer, still wins.
 */
final class ThemeStyles {

	/** The CSS, by the handle of the theme's stylesheet. */
	private const CSS = [
		// Hello Elementor: the rule for buttons by their type attribute in its reset.css.
		'hello-elementor'         => [
			'.bfc-btn,.bfc-close,.bfc-reopen,.bfc-settings-link{transition:none;white-space:normal}',
			'.bfc-btn{padding:10px 14px;font:inherit;font-weight:600;color:#fff;background-color:var(--bfc-accent);border:2px solid var(--bfc-accent);border-radius:6px}',
			'.bfc-close{padding:6px 12px;font:inherit;font-weight:400;color:var(--bfc-fg);background-color:transparent;border:1px solid var(--bfc-muted);border-radius:6px}',
			'.bfc-btn:hover,.bfc-close:hover,.bfc-settings-link:hover,.bfc-settings-link:focus{text-decoration:underline}',
			'.bfc-reopen{display:grid;width:44px;padding:revert;font-size:15px;color:var(--bfc-accent);background-color:var(--bfc-bg);border:1px solid var(--bfc-line);border-radius:50%}',
			// The shortcode's button stands in the page's text and looks like a link in it.
			'.bfc-settings-link{padding:0;font:inherit;color:inherit;background-color:transparent;border:0;border-radius:0}',
		],
		// Twenty Twenty-One (style.css): button:not(:hover):not(:active):not(.has-text-color){...}, the same for the background, both also in a coloured block.
		'twenty-twenty-one-style' => [
			'button.bfc-btn.bfc-btn.bfc-btn{color:#fff;background-color:var(--bfc-accent)}',
			'button.bfc-close.bfc-close.bfc-close{color:var(--bfc-fg);background-color:transparent}',
			'button.bfc-reopen.bfc-reopen.bfc-reopen{color:var(--bfc-accent);background-color:var(--bfc-bg)}',
			'.bfc-reopen{padding:revert}',
			'button.bfc-settings-link.bfc-settings-link.bfc-settings-link,.has-background button.bfc-settings-link.bfc-settings-link.bfc-settings-link{color:inherit;background-color:transparent}',
		],
	];

	/**
	 * Hook into WordPress.
	 */
	public static function register(): void {
		// Late: a theme registers its stylesheet at 10.
		add_action( 'wp_enqueue_scripts', [ self::class, 'add' ], 100 );
	}

	/**
	 * Add the CSS to the theme's stylesheet. WordPress ignores a handle that is not registered.
	 */
	public static function add(): void {
		foreach ( self::CSS as $handle => $rules ) {
			wp_add_inline_style( $handle, implode( '', $rules ) );
		}
	}
}
