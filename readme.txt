=== BlueFairy Consent ===
Contributors: bluefairydevelopment
Tags: cookie consent, gdpr, consent mode, global privacy control, cookies
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: 1.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Cookie banner with equal Accept and Reject buttons, Google Consent Mode v2, Global Privacy Control, and Google Analytics only after consent.

== Description ==

BlueFairy Consent shows a small banner the first time someone visits. **Accept All** and **Reject All** look the same and sit side by side, so neither is pushed.

* **The choice is remembered** in a first-party cookie, `bfc_consent`, for 182 days (six months) by default (1 to 395). On a network with sites in subdirectories each site but the main one has its own, `bfc_consent_` and the site's number, so a choice on one site does not count on another. Raise the policy version in the settings to ask everyone again; an emptied box never does.
* **Reopen at any time** from the small floating button, the `[bluefairy_consent_settings]` shortcode, or any link to `#bfc-settings`. The floating button keeps page links clear: a link a keyboard user tabs to under it is scrolled clear, it moves up above a bar pinned to the bottom of the screen in its corner (not above a box taller than half the screen; the open banner does the same, up to a third of the screen, or half of a very low one), and a link at the very end of the page in its corner gets the room it needs to be scrolled above it (up to 68px, more while the button is moved up above a bar).
* **Google Consent Mode v2.** Every signal starts `denied` (only `security_storage` is granted) before any tag runs, and is updated the moment the visitor chooses. A returning visitor's stored choice is applied in the same first script.
* **Global Privacy Control.** A browser that sends GPC is treated as Reject All, without showing the banner, including for a visitor who had accepted before turning GPC on. The visitor can still opt in from Cookie settings while GPC is on, and that explicit choice is kept. You can switch this off.
* **Analytics only after consent.** Enter your Google Analytics 4 ID and/or Tag Manager ID in the settings: neither is requested until the visitor allows Analytics (Tag Manager: any optional category).
* **Withdrawal deletes Google Analytics' cookies.** Choosing Reject deletes the cookies the plugin knows, those of Google Analytics (`_ga*`, `_gid`, `_gat*`), and stops GA4 for the rest of the page. Cookies of other services stay until they expire or the visitor deletes them.
* **Page-cache safe.** The server sends the same HTML to every visitor; the browser decides what to show and load. Cloudflare and caching plugins can cache the page.
* **No account, and no CDN for the plugin's own files.** The banner's script, stylesheet and texts come from your own site. Google's scripts load from Google, only if you enter an ID and only after consent: see External services.
* **Cookie list.** The banner has a Cookie list that shows every cookie you declare under **Settings → Consent → Cookie list** (name, category, provider, purpose, duration), plus the consent cookie itself. Put the same table on your privacy policy page with `[bluefairy_consent_cookie_list]`; on a phone it shows each cookie as a block, so nobody scrolls sideways. Keep the list complete: the default message tells visitors it lists all cookies.
* **WooCommerce order attribution off-switch.** WooCommerce's Order Attribution sets `sbjs_*` cookies on the first page view, before the visitor has chosen. On a shop, **Settings → Consent → WooCommerce order attribution** turns it off: no attribution script, no `sbjs_*` cookies, and new orders carry no Origin. It applies to every visitor, including those who accept. This plugin does not write WooCommerce's own setting; unticking the box hands the decision back to it. Off by default (attribution keeps working until you tick it); the row appears only while WooCommerce is active.
* **Translations.** German, French and Spanish are included for the banner, buttons, categories, cookie table headings and the default Cookie list (lines you wrote are shown as you wrote them), also for sites in another kind of them, such as Austrian German or Canadian French; a `.pot` template in `languages/` lets you add others. On a new install, or once you save the settings with a default text unchanged, that text follows the site language.
* **Hold your own scripts.** Write `<script type="text/plain" data-bfc-category="analytics">…</script>` (or `data-bfc-src="…"` for an external file) and it runs only once that category is allowed.

The default wording is a template for you to review with your own legal adviser. It is not legal advice. The plugin is provided as is, without warranty; to the extent the law allows, Blue Fairy Development is not liable for any loss arising from its use, including any regulatory finding about your site's consent practices.

**BlueFairy Consent Pro** adds category toggles (Analytics, Functional, Marketing), automatic script and embed blocking, region rules, a cookie scanner, and a consent log with CSV export.

== External services ==

The plugin itself contacts no outside service. It loads Google's scripts into your visitors' browsers if you enter a Google ID under **Settings → Consent**. With both ID boxes empty, it loads nothing from Google.

= Google Analytics 4 =

Measures how visitors use your site. If you enter a Google Analytics 4 ID, the visitor's browser loads `https://www.googletagmanager.com/gtag/js` from Google once that visitor has allowed Analytics, and again on each page they visit while Analytics stays allowed. Google then receives your ID, the address of the page, the visitor's IP address, details of their browser and device, the consent choices as Google Consent Mode signals, and what Google Analytics measures on the page. Google Analytics sets the `_ga` and `_ga_*` cookies on your site.

[Google Analytics Terms of Service](https://marketingplatform.google.com/about/analytics/terms/us/), [Google Privacy Policy](https://policies.google.com/privacy), [how Google uses information from sites that use its services](https://policies.google.com/technologies/partner-sites).

= Google Tag Manager =

Loads the tags you set up in your own Tag Manager account. If you enter a Tag Manager ID, the visitor's browser loads `https://www.googletagmanager.com/gtm.js` from Google once that visitor has allowed at least one optional category, and again on each page they visit while one stays allowed. Google then receives your ID, the address of the page, the visitor's IP address and details of their browser. The tags in your container may send more data, to Google or to others: list them in your privacy policy.

[Google Tag Manager Use Policy](https://marketingplatform.google.com/about/analytics/tag-manager/use-policy/), [Google Terms of Service](https://policies.google.com/terms), [Google Privacy Policy](https://policies.google.com/privacy).

An add-on can count a category as allowed before the visitor chooses: BlueFairy Consent Pro does so for visitors from the countries you list, if you switch its region rules on.

== Installation ==

1. Upload the `bluefairy-consent` folder to `/wp-content/plugins/`, or install the zip from **Plugins → Add New → Upload Plugin**.
2. Activate it.
3. Go to **Settings → Consent**, review the wording, and add your privacy policy URL and (optionally) your GA4 or Tag Manager ID.
4. Fill in the **Cookie list** there with every cookie your site sets: the banner tells visitors that it lists them all.

== Frequently Asked Questions ==

= Does it work with a page cache? =

Yes. Nothing on the server depends on the visitor's cookie.

= I already add Google Analytics with another plugin. =

Remove it there and enter the ID here, or wrap that plugin's tag in `type="text/plain" data-bfc-category="analytics"`. Otherwise it loads before consent.

= My shop sets sbjs_ cookies before anyone has chosen. =

That is WooCommerce's Order Attribution. Tick **Turn off WooCommerce order attribution** under Settings → Consent, or, if you keep attribution, list the `sbjs_*` cookies in the Cookie list.

= How do I find out which cookies my site sets? =

1. Open your site in a private window, so that the cookies of your own sign-in are not among them, and choose Accept All.
2. Press F12 (on a Mac Option + Command + I) and open **Application → Cookies** in Chrome or Edge, **Storage → Cookies** in Firefox, and there the address of your site.
3. Visit a few kinds of pages, for example one with a form or a video and the cart, and compare the names with your Cookie list.

= Which cookies are deleted when a visitor chooses Reject All? =

Those the plugin knows: Google Analytics' `_ga*`, `_gid` and `_gat*` (BlueFairy Consent Pro adds those of Meta and Google Ads). Cookies of any other service stay in the visitor's browser until they expire or the visitor deletes them.

= What is deleted when I delete the plugin? =

Its settings: your banner texts, IDs, Cookie list and every other choice under Settings → Consent, on a network for every site. Deactivating keeps them. The choices of your visitors are kept in their own browsers, in the cookie `bfc_consent`, until it expires.

= Which versions is it tested on? =

Version 1.4.0 was tested in a real browser on WordPress 7.2 with WooCommerce 11.4.2, on PHP 8.3 and 8.5: the full test suite on each.

The browsers are Chromium, the engine of Chrome and Edge, for every test, and WebKit, the engine of Safari, for most of what visitors see: the banner, its buttons and links, phones and small windows, the keyboard, and what loads before and after a choice. In Chromium only: the translations, the words of the default message, Windows high contrast, a raised policy version, WooCommerce order attribution and Google's own tag. The plugin needs WordPress 6.6 and PHP 8.3 or later; WooCommerce is optional. Versions that are not in this list were not tested with this release.

= Where is the readable source of the minified files? =

In the plugin, beside each one: `assets/js/consent.js` for `consent.min.js`, `assets/js/consent-mode.js` for `consent-mode.min.js` and `assets/css/consent.css` for `consent.min.css`. They are made with esbuild. Set `SCRIPT_DEBUG` to `true` in `wp-config.php` to have your site send the readable files.

== Screenshots ==

1. The banner: Accept All and Reject All side by side, same size and colour (Customize appears with Pro).

== Changelog ==

= 1.4.0 =
* Needs PHP 8.3 or later. A site on PHP 8.1 or 8.2 keeps the version it has until it moves to PHP 8.3.
* Clear your page cache (also LiteSpeed Cache) once after updating. If you use BlueFairy Consent Pro, update both plugins together.
* Settings > Consent: a hint at the top until you have saved a Cookie list of your own, or have ticked Nothing is missing because the list is complete. Also for a default list that an earlier version stored. An emptied Cookie list box brings the default list back.
* Settings > Consent: with the floating button off, a warning when we find no other way back to the banner on your home page and your privacy policy page. Any link to this site that ends in #bfc-settings counts.
* Settings > Consent: the Cookie list box is in the language of your site, as visitors read it, also when your own profile is in another language.
* The readme and the guide say how to find out which cookies your site sets, and which cookies Reject All deletes.
* Settings > Consent: the accent colour has WordPress's colour picker, and the floating button, its text and the accent colour say what they are for.
* A choice made in another tab now counts on a page that is still open as soon as the visitor comes back to it. Before, Google Analytics went on measuring there until the page was loaded again. So does Global Privacy Control when the visitor switches it on meanwhile.
* Every Reject All deletes the cookies the plugin knows (Google Analytics' `_ga*`, `_gid`, `_gat*`; with BlueFairy Consent Pro those of Meta and Google Ads too), also when the visitor had refused before. Cookies of other services stay until they expire or the visitor deletes them.
* A press on "Cookie settings" that comes before the plugin's script is there is remembered, and the banner then opens. A dashed line that moves under its words shows that it was heard.
* Speed plugins: when one runs the plugin's script before its settings, the script now waits for them, so Accept All works on that page too.
* Speed plugins and the region rules of BlueFairy Consent Pro: the banner waits until the visitor's region is known, also when Pro's script runs last. Before, every visitor got the opt-in banner then.
* Hello Elementor and Twenty Twenty-One: the banner's buttons, Close and the floating button now have your accent colour and the plugin's look also when nobody touches them, unless you have set button styles in Elementor's Site Settings or in CSS of your own. Before, these themes gave them their own colours until the mouse was on them. If you liked the theme's colours better, set the accent colour or add CSS of your own. The "Cookie settings" button of the shortcode now looks like a link in your text there, as on other themes, no longer like a button of the theme.
* Screen readers: when a choice is made in a modal dialog, such as a lightbox with a video, the words that say it was saved are now put in that dialog.
* "Cookie settings" pressed in a modal dialog now opens the banner on top of that dialog, where it can be used, not behind it. The dialog stays open.
* Accept All and Reject All are now side by side and exactly as large as each other, in every language and on every screen. On a phone with much larger text, where a long word would be split, each button has a row of its own, all of the same width. If you have CSS of your own for the banner's buttons, check it: Reject All and Accept All now stand in a box of their own. Before, on phones the one with the longer words was a little wider, and with large text they could stand one above the other. With BlueFairy Consent Pro, Customize now comes before them, and with Customize open there are two rows of two buttons, all four as wide.
* The open banner now stands above a bar, a chat button or a "Call us" button that your theme or a plugin keeps at the bottom of the screen. Before, it covered them. With a browser zoomed to 400% the banner is lower there, so that page stays in view above it.
* Sites in Austrian, Swiss or formal German, Canadian French, Mexican Spanish and the like now get the German, French or Spanish texts. Before, they got the English ones. A translation of your own still wins. German addresses visitors with Sie.
* The default Cookie list says in the site language what Google Analytics' cookies are for and how long they stay. Before, those words were English.
* A cookie table that is wider than its column can be scrolled with the keyboard in Safari too.
* Less work for the visitor's browser while the page scrolls.
* A known cookie that a running script writes again after a visitor has rejected is now deleted on the next page.
* With the region rules of BlueFairy Consent Pro, what a visitor refused before you raised the Policy version stays off until they answer again.
* For add-on developers: new `BFConsent.lastChange`, the event `bfconsent:follow` and the filter `bfconsent_banner_labels`. `bfconsent_banner_actions` now prints before Reject All.
* A link to #bfc-settings now works each time, also when it is written with the full address of the page. Before, such a link worked once on a page, and loading the page again opened the banner again.

= 1.3.1 =
* Clear your page cache after updating: pages it holds from before the update still work the old way.
* Short windows and zoom: the banner now takes at most half of a short browser window (a phone held sideways, or a browser zoomed to 400%), and on taller windows always leaves room for the page above it; the rest of the banner scrolls. While it is open, links you reach with the Tab key are scrolled clear of it.
* Phones held upright: the banner is more compact (smaller margins and text, buttons side by side while they fit), so its buttons show without scrolling inside it. The message is never cut short.
* The floating settings button keeps page links clear: a link you tab to under it is scrolled clear, a link at the very end of the page gets just enough room to be scrolled above it, and the button moves up above a bar pinned to the bottom of the screen.
* On themes that scroll smoothly, a link or field you tab to is now kept clear of the settings button and the cookie banner even when you press Tab quickly or the page takes a while to scroll. If you then scroll with the wheel, touch or keyboard, the page is not pulled back.
* Right-to-left sites (Arabic, Hebrew and others): the Cookie list reads from the right. The position you choose still names a screen corner.
* Settings > Consent now tells you when something you typed was not saved (an ID, the accent colour, a Cookie list line) and why. Category words may be typed in capitals.
* The `[bluefairy_consent_settings]` button shows an outline when a visitor tabs to it, on light and dark backgrounds.
* The default message now points to Cookie list for the list of cookies (it said Cookie settings) and says you can change your mind from the floating button, by its label, in all four languages; with the floating button off that sentence is left out. A saved message that is word for word the old default is updated once; one you edited is kept.
* German, French and Spanish sites that saved their settings before 1.3.0: the banner title, the buttons and the Settings link text now follow the site language if you never changed them. A text you edited is kept.
* In English the default message now puts the floating button's name in quotation marks, as the other languages do.
* A visitor's choice now counts at once for the scripts you hold for consent: choosing Reject All while one of them is still loading stops the ones waiting behind it, and choosing Accept All twice no longer runs a script twice. A script that does not answer no longer holds up the others for good.
* Keyboard and screen reader visitors: after a choice, focus goes back to the link or button that opened the banner, or to the floating button, and a screen reader says that the choice was saved. A banner that opens by itself no longer takes focus from a field the visitor is typing in.
* The outline that shows keyboard focus on the floating button can now be seen on dark pages as well as light ones.
* After you raise the policy version, a visitor who has chosen again is no longer asked once more on pages your page cache still holds from before the change.
* A visitor who has already chosen and opens the banner again now sees what they allow and a Close button, so they can read it without choosing again. It is not shown before a choice is made.
* The cookie table on a page (`[bluefairy_consent_cookie_list]`) has a caption and lines, and on a phone shows each cookie as a block, so nobody scrolls sideways.
* With a Windows high contrast theme the banner has no light bands behind its text.
* This readme now says what loads from Google, when, and what Google receives (External services).
* Checked in Safari's engine (WebKit) as well as Chrome's before release.
* Settings > Consent is arranged in groups, names the banner's positions in words, reads its help texts out with the fields, and is linked from the Plugins screen. Your saved settings stay as they are.
* A message warns you when the accent colour is too light for the white text on the buttons.
* The default message speaks of Google only while a Google ID is set, and names the buttons by the labels you gave them. A message you edited is kept.
* The privacy policy URL is filled in for you from your site's privacy policy page until you save the settings for the first time.
* Pages load faster: the plugin's scripts and stylesheet are sent in minified copies. The readable files are in the plugin too.
* Only the banner's own buttons store a choice. A link or button in a post can no longer accept cookies for the visitor.
* The Policy version setting reminds you to clear your page cache after you raise it. If you save a lower number, a message says which visitors are not asked again.
* A Global Privacy Control signal the visitor switches on after accepting counts from the first moment of the next page.
* With the floating button off, keyboard focus goes to the page's content after a choice instead of being lost, also when the page has hidden headings. In Safari focus also goes back after a mouse click on a banner button.
* Networks with sites in subfolders: each site now keeps its own choice. Visitors of those sites, except the main one, are asked once more after this update.
* A visitor who changes their choice on an older cached page is not asked again on the next page.
* Scripts you hold for consent also work on a site with a content security policy (nonce), keep their own onload and onerror, and load faster when there are several, without slowing the page's own content. A held file marked `nomodule` no longer holds up the scripts behind it.
* An emptied number box can no longer shorten how long a choice is remembered to one day or ask every visitor again. Remember choice for (days) goes back to 182, Policy version keeps its number, and a message says what was saved.
* When Accept All allows more than analytics cookies, for example Marketing with BlueFairy Consent Pro, the default message now says optional cookies. A message you edited is kept.
* The default Cookie list names Google Analytics' cookies only while a Google ID is set. Earlier versions stored the default list when you saved the settings. A stored list is kept; if it names Google Analytics' cookies and no Google ID is set, the settings screen tells you, so you can delete those lines.
* Percent signs followed by two letters or digits, as in `a%20b`, are kept in the Cookie list, the title and the button labels.
* Help text for the Message box: when the text follows your other settings, and how to get the default back.
* The banner opens as it should on a page whose content has a copy of the banner's id.
* The buttons stay easy to read under the mouse, with keyboard focus and while pressed, also when your theme gives buttons other colours then. Links in the banner show a clear focus outline, and with a Windows high contrast theme you can see that there is more to scroll to.

= 1.3.0 =
* Translations: German, French and Spanish for what visitors see (banner, buttons, categories, cookie table headings; the lines of your Cookie list are shown as you wrote them), plus a `.pot` template for other languages. On a new install, or once you save the settings with a default text unchanged, that text follows the site language; texts you have customised are kept as you wrote them.
* For add-ons (BlueFairy Consent Pro 1.3.0 region rules and cookie scanner): `BFConsent.applyDefault()` and a cancelable `bfconsent:first-visit` browser event.

= 1.2.0 =
* New setting, shown when WooCommerce is active: **Turn off WooCommerce order attribution**. It stops WooCommerce's Sourcebuster script and its `sbjs_*` cookies, which otherwise appear before consent. Off by default. It applies to every visitor, including those who accept. Checkout is unaffected; new orders have no Origin while it is on.

= 1.1.0 =
* Consent is remembered for 182 days (six months) by default; the range stays 1 to 395.
* Cookie list: declare your cookies under Settings → Consent; the banner shows them under Cookie list, and `[bluefairy_consent_cookie_list]` prints the table on any page.
* Default message mentions Google Consent Mode and the cookie list. The Necessary description says these cookies do not require consent under GDPR.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.4.0 =
Needs PHP 8.3 (on 8.1 or 8.2 you keep your version until you move). Update BlueFairy Consent Pro at the same time, then clear your page cache once, LiteSpeed Cache too. Hello Elementor and Twenty Twenty-One: the buttons now have your accent colour.

= 1.3.1 =
Clear your page cache after updating. On networks with sites in subfolders each site now has its own choice, so visitors of those sites, except the main one, are asked once more. The banner fits short windows, zoom and phones, and an unedited default message is updated.

= 1.3.0 =
Bundled German, French and Spanish translations. BlueFairy Consent Pro 1.3.0 needs this version for region rules and the cookie scanner.

= 1.2.0 =
WooCommerce shops: a new setting turns off WooCommerce order attribution and its sbjs_* cookies. Nothing changes until you tick it.

= 1.1.0 =
New defaults (six-month consent, new wording) apply only to settings you have not saved. Review Settings → Consent after updating and fill in the Cookie list.
