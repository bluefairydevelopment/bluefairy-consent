# Changelog

## Unreleased

- Short screens and zoom (WPMAP-543): on a screen 800px tall or less the banner takes at most half its height, so the page stays visible above it (before, it could grow to all but 32px of the screen's height, covering the page at 400% zoom of a 1280 x 1024 window, or on a phone held sideways). What does not fit scrolls inside the banner, with a shadow at the edge while there is more; on a screen 480px tall or less the banner's margins and title are smaller. On taller screens its height is capped at 400px less than the screen's. While the banner is open, a link or field on the page that a keyboard user tabs to is scrolled clear of it (the root element's `scroll-padding-bottom`, plus a spacer of the same height at the end of the page so the last links can be scrolled above it); both are removed when the banner closes. Controls inside the banner keep their focus outline clear of its edge when scrolled into view.

## 1.3.0 - 2026-11-10

- Translations (WPMAP-324): `Domain Path: /languages`, `load_plugin_textdomain()` on `init`, `languages/bluefairy-consent.pot`, and `de_DE`, `fr_FR`, `es_ES` (`.po`, `.mo`, `.l10n.php`) covering the visitor-facing strings; admin screens stay English in this release. Banner texts equal to their default (title, message, Accept, Reject, Cookie settings) are no longer stored on save, so they keep following the site language; customised texts are stored as before.
- Browser API for add-ons (WPMAP-323, used by Pro 1.3.0 region rules and cookie scanner): `BFConsent.applyDefault(choices, force)` applies choices for the page view without storing them (`granted()` reads them; a stored choice clears them; ignored while a stored choice or a GPC signal exists unless `force`); if an add-on cancels `bfconsent:first-visit` and has not opened the banner or applied a default within 5 seconds, the banner opens, event `bfconsent:default`, and a cancelable `bfconsent:first-visit` fired when there is no stored choice and no GPC signal.

## 1.2.0 - 2026-11-10

- Setting `disable_wc_order_attribution` (Settings > Consent, shown only while WooCommerce is active): answers WooCommerce's `woocommerce_feature_order_attribution_enabled` feature check with `no` through `pre_option_`, so WooCommerce registers no Sourcebuster script, no `sbjs_*` cookies and no attribution checkout fields. WooCommerce's stored option is never written. Off by default. (WPMAP-143)

## 1.1.0 - 2026-11-10

- Consent remembered 182 days (six months) by default. (WPMAP-328 decision 5)
- Cookie list setting, banner Cookie list and `[bluefairy_consent_cookie_list]` shortcode. (WPMAP-325)
- Default message discloses Google Consent Mode and the cookie list; Necessary description restores "These cookies do not require your consent under GDPR". (WPMAP-328 decisions 2, 7, 9)
- readme: limitation-of-liability line. (WPMAP-328 decision 13)

## 1.0.0 - 2026-11-09

- First release: equal-weight Accept/Reject banner, first-party choice cookie, reopen button/shortcode/#bfc-settings link, Google Consent Mode v2 defaults and updates, Global Privacy Control as Reject, GA4/GTM loaded only after consent, analytics cookies deleted on withdrawal, held `text/plain` scripts released per category. (WPMAP-143)
