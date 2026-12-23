# BlueFairy Consent - features

| Feature | Where |
| :--- | :--- |
| Banner, Accept and Reject with identical styling | `includes/Frontend.php`, `assets/css/consent.css` |
| Choice cookie `bfc_consent` (`{v, c, id, t, s}`), policy version re-prompt | `assets/js/consent.js` |
| Consent Mode v2 default denied, stored choice applied in the first head script | `assets/js/consent-mode.js` |
| GPC treated as Reject All | `assets/js/consent.js` |
| GA4 / GTM requested only after consent | `assets/js/consent.js` |
| Analytics cookies deleted on withdrawal | `assets/js/consent.js` |
| Reopen: floating button, `[bluefairy_consent_settings]`, `#bfc-settings` | `includes/Frontend.php`, `assets/js/consent.js` |
| Page controls kept clear of the floating button: a control focused from the keyboard under it is scrolled clear (`reveal()`, `byKeyboard`); the button is lifted 8px above a bar pinned in its corner, never for a box taller than half the window (`updateLift`); `.bfc-reopen-room` at the end of the page adds the room a last visible control in its column lacks, at most the button's footprint where it actually sits plus 8px (68px, plus the lift while lifted; at most half the window plus 60px), kept only if that control stays put, recounted when the lift changes (`updateRoom`); `reveal()` brings the lift and the room up to date before it measures, so a keyboard jump to the last link is scrolled clear (`flushReserve`); a pinned bar added to body later is picked up in the next frame (`bodyChanged`, a MutationObserver on body's children); once a frame, nothing watched while the button is hidden (WPMAP-588) | `assets/js/consent.js` (`obstacle`, `startReserve`, `stopReserve`, `updateLift`, `updateRoom`, `lastControl`), `assets/css/consent.css` |
| Held scripts (`type="text/plain" data-bfc-category`) | `assets/js/consent.js` |
| Cookie list (setting `cookie_list`, banner `<details class="bfc-cookies">`, `[bluefairy_consent_cookie_list]`) | `includes/Settings.php`, `includes/Frontend.php` |
| Right-to-left sites: cookie table cells `text-align: start`; positions `bfc--bottom-left` / `bfc--bottom-right` stay physical (screen corners) (WPMAP-589) | `assets/css/consent.css` |
| WooCommerce order attribution off-switch (setting `disable_wc_order_attribution`, filter `pre_option_woocommerce_feature_order_attribution_enabled`) | `includes/OrderAttribution.php` |
| Translations: `languages/` (`.pot`, `de_DE`, `fr_FR`, `es_ES`), texts equal to the default not stored (`Settings::TRANSLATED`) | `includes/Plugin.php`, `includes/Settings.php`, `languages/` |
| Default message follows the floating button: `Settings::all()` shows the translated message plus `reopen_sentence( settings_label )` while `reopen_button` is on, the message alone while it is off; a saved message equal to the default as shown before the save or as it reads after it is not stored (`sanitize`) (WPMAP-543, a11y N-4) | `includes/Settings.php` (`all`, `default_message`, `reopen_sentence`, `with_reopen_sentence`, `sanitize`) |
| A deleted "change your mind" sentence stays deleted: the default message without the sentence, submitted while the settings before the save composed it with the sentence (button on, a label), or a message already so marked saved unchanged, is stored with `message_as_written` (`Settings::MESSAGE_AS_WRITTEN`) and `all()` shows it as written (WPMAP-543 cure 3, review M-1) | `includes/Settings.php` (`all`, `sanitize`) |
| Update to 1.3.1: a stored message exactly equal to the old default (`Settings::OLD_MESSAGES`, English and the 1.3.0 de/fr/es) is removed once per site, version in option `bfconsent_db_version` (WPMAP-591) | `includes/Settings.php` (`upgrade`), `includes/Plugin.php` (`boot`), `uninstall.php` |
| Add-on browser API: `BFConsent.applyDefault()`, events `bfconsent:default`, `bfconsent:first-visit` (cancelable) | `assets/js/consent.js` |
| Settings > Consent | `includes/Admin.php`, `includes/Settings.php` |
| Hooks for add-ons: `bfconsent_loaded`, `bfconsent_categories`, `bfconsent_config`, `bfconsent_banner_body`, `bfconsent_banner_actions`, `bfconsent_settings_rows`; JS `window.BFConsent`, events `bfconsent:change`, `bfconsent:open`, `bfconsent:default`, `bfconsent:first-visit` | |
