# Changelog

## 1.3.1 - unreleased

- Right-to-left sites (WPMAP-589): the Cookie list's cells are aligned to the reading start (`text-align: start`, was `left`), so on a site in Arabic, Hebrew or another right-to-left language they read from the right. The banner's Position keeps naming a screen corner: bottom-left stays at the left.
- Short windows and zoom (WPMAP-543): the banner's height is now capped at half the browser window when the window is 480px tall or less, and at the window's height less 240px above that, so the page stays visible above it (in a landscape window taller than 480px, at least 224px of it, the banner sitting 16px from the bottom). A portrait window taller than 480px (a phone held upright) caps it at the window's height less 64px, and less the theme's `scroll-padding-top` (up to 120px) when it sets one for a sticky header, so at least 48px of page shows below that header. Before, it could grow to all but 32px of the window's height, covering the page at 400% zoom of a 1280 x 1024 window or on a phone held sideways. What does not fit scrolls inside the banner: a line in the accent colour along its bottom edge shows while there is more below, and a soft shadow at either edge. In a window 480px tall or less the banner's margins and title are smaller. While the banner is open, a link or field on the page that a keyboard user tabs to is scrolled clear of it: the root element's `scroll-padding-bottom` covers it (a larger value the theme sets is kept), a spacer at the end of the page adds only the room the page lacks to scroll its last content above it, and a focused element still under the banner (in a browser that ignores `scroll-padding` for focus, or inside a scrolling box) is scrolled clear (the window first, then a scrolling box around it for what is left), below any `scroll-padding-top` the theme sets, after a smooth scroll has finished. All of it is removed when the banner closes. The Cookie list toggle's focus ring is drawn inside it, so the box's scrolling cannot clip it.
- Phones held upright (WPMAP-543): in a portrait window up to 480px wide the banner is compact, so with the default message it is at most 320px tall at 360 x 640 and 375 x 667 and its buttons are not left below an inner scroll (a theme that caps the banner at 320px, as some do on phones, no longer hides them). Its margins and padding are smaller, the title is 16px, the message 13px, the buttons 13px and at least 36px tall (WCAG 2.5.8 asks for 24), and the opened Cookie list 13px (12px elsewhere). The buttons share a row while they fit, in their reading order; one that does not fit takes the next row. The message is never cut short: a longer one makes the banner taller, up to its portrait cap.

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
