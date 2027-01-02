# BlueFairy Consent — Installation and Usage Guide

BlueFairy Consent shows a small cookie banner the first time someone visits your site. **Accept All** and **Reject All** look the same and sit side by side, so neither choice is pushed. Google Analytics 4 and Google Tag Manager are requested only after the visitor allows them, Google Consent Mode v2 is set before any tag runs, and a browser's Global Privacy Control signal is honoured.

The default wording is a template for you to review with your own legal adviser. It is not legal advice. The plugin is provided as is, without warranty; to the extent the law allows, Blue Fairy Development is not liable for any loss arising from its use.

## Requirements

- WordPress 6.6 or later
- PHP 8.1 or later
- No account. The plugin's own files are served from your own site, not from a CDN. Google's scripts load from Google, only if you enter an ID and only after the visitor allows them.

## Installation

1. In WordPress go to **Plugins → Add New → Upload Plugin**, choose `bluefairy-consent.zip` and click **Install Now**.
2. Click **Activate**.
3. Go to **Settings → Consent** (or press **Settings** beside the plugin on the Plugins screen), review the wording, check the privacy policy URL and, if you use them, add your GA4 ID and/or Tag Manager ID.
4. On the same screen fill in the **Cookie list** with every cookie your site sets (see *Cookie list* below). The banner tells visitors that it lists them all. A hint at the top of the screen reminds you until you have saved a list of your own. If the list the plugin made is already complete, tick **Nothing is missing** below it and save: the hint goes.

## The banner

The banner appears on the first visit and stays until the visitor chooses. Its title, message, button labels and accent colour are all editable, and it can sit bottom-left, bottom-right or across the bottom.

- **The choice is remembered** in a first-party cookie, `bfc_consent`, for 182 days (six months) by default (you can set 1 to 395). On a network with sites in subdirectories each site but the main one has its own, `bfc_consent_` and the site's number, so a choice on one site does not count on another.
- **Raise the policy version** in the settings to ask every visitor again, for example after you change your privacy policy. Then clear your page cache: a page cached before the change does not ask again. A visitor who has chosen on a new page is not asked again on an older cached one.
- **Reopen at any time** from the small floating button, the `[bluefairy_consent_settings]` shortcode (its words are the **Settings link text**; for others on one page write `[bluefairy_consent_settings label="Change my cookies"]`), or any link to `#bfc-settings` (for example a "Cookie settings" link in your footer). You may write the link with the full address of a page too: on that page it opens the banner, from another page it goes there and opens it.
- **Slow connections.** A press on a "Cookie settings" link or button before the plugin's script is there is remembered, and the banner opens as soon as it is.
- **Only the visitor chooses.** Only the buttons in the banner store a choice. A link or button in a post or comment cannot do it, whatever attributes its author gives it. A developer who wants a button of the theme's own calls `BFConsent.acceptAll()` or `BFConsent.rejectAll()` from the theme's script.
- **Close, for a visitor who has already chosen.** When they open the banner again, a line under the title says what they allow now, for example "You allow these cookies: Necessary, Analytics.", with a **Close** button beside it. Closing changes nothing. A visitor who has not chosen yet sees neither, so there is no way round the choice.
- **The floating button keeps page links clear.** It moves up above a bar pinned in its corner, and a link a keyboard user reaches under it is scrolled clear. See *The floating button and your page* below.
- **Right-to-left languages.** On a site in a language written right to left, such as Arabic or Hebrew, the Cookie list reads from the right: each cell's text starts at its right edge. The position you choose still names a corner of the screen: bottom-left stays at the left.

## The floating button and your page

- **Links under the button.** A link or form field that a keyboard user reaches with the Tab key under the floating button is scrolled clear of it. One that is clicked or tapped is left where it is, so the click lands on it.
- **A bar pinned in the button's corner,** such as a theme's phone footer bar, a "Call us" bar or a chat button: the button moves up to sit 8px above it, and moves back down when the bar is hidden or scrolled away. This also holds for a bar that scrolls with your theme's page and only sticks to the bottom (`position: sticky`), and for a fixed bar inside a page wrapper to which your theme applies a CSS `transform`.
- **A box taller than half the screen,** such as a phone menu drawer, does not move the button: the button stays over that box.
- **A link near the very end of the page, in the button's corner.** The plugin adds just enough empty space after it for it to be scrolled above the button and clicked: at most 68px (the button's 60px plus 8px), or while the button is moved up above a bar fixed to the screen, 68px plus the distance it moved up (never more than half the screen plus 60px). Pages whose last links are clear of the corner, and pages where the button is turned off, are not changed.
- **A link just above a bar that only sticks to the bottom.** The space added at the end of the page (at most 68px) lets visitors scroll the bar above the button's usual place: the button moves back down and the link can be clicked.
- **Jumping straight to such a link** with the keyboard, for example with Shift+Tab from the top of a long page, or with Tab out of an embedded video or the browser's address bar, scrolls it clear too.
- **A footer your theme attaches to the bottom of the page** (or pushes to the bottom of a short page) moves down with any space added after it, so no space is added for it. Choose the other corner if a link sits there.

## Small windows, zoom and phones

The banner never covers the whole page, however small the window or however far the visitor zooms in.

- **Short windows and zoom.** In a window 480px tall or less (a phone held sideways, or a desktop browser zoomed to 400%) the banner takes at most half the window's height, with smaller margins and a smaller title. In a taller window that is wider than it is tall, it always leaves at least 240px of the window's height free, so the page stays in view above it.
- **Phones held upright.** In an upright window up to 480px wide, such as a phone, the banner is compact: smaller margins, a 16px title, and the message, the buttons and the opened Cookie list in 13px text. **Reject All** and **Accept All** stand side by side and are always as large as each other, and every button is at least 36px tall. With BlueFairy Consent Pro, **Customize** stands on the same row where there is room, else on a row above them; while it is open there are two rows of two buttons, all four as wide. For a visitor whose phone shows much larger text, two columns can be too narrow for a long word: then every button has a row of its own, all as wide, so that no word is split. The message is never cut short: a longer one makes the banner taller. How tall the banner is with the default message depends on the language, the phone and your settings: a Google ID makes the message longer, a privacy policy link adds to it. The tallest we measured, with both, on phones from 360px × 640px to 412px × 915px: 288px in English, 326px in Spanish, 344px in French and 363px in German; with BlueFairy Consent Pro's **Customize** button 307px, 386px, 405px and 424px. All the buttons showed at once in each. In an upright window taller than 480px it reaches no higher than 64px below the top of the screen, and stays lower still if your theme has a sticky header that sets `scroll-padding-top`, so a strip of the page always shows.
- **What does not fit scrolls inside the banner.** While there is more to read below, a line in your accent colour runs along the banner's bottom edge, and a soft shadow shows at the edge with more to scroll to.
- **Links are not hidden behind it.** While the banner is open, a link or form field that a keyboard user reaches with the Tab key is scrolled clear of the banner, and below your theme's sticky header if the theme declares one with `scroll-padding-top`. The page goes back to normal when the banner closes.
- **A bar at the bottom of the screen stays free.** When your theme or a plugin keeps a bar, a "Call us" button or a chat button at the bottom of the screen where the banner is, the open banner stands 8px above it, and comes back down when it is hidden. Only for what reaches no higher than a third of the screen: a taller box, such as a menu drawer, does not move the banner. In a very low window (at most 480px, for example a browser zoomed to 400%) it may be half the window, and the banner is then lower, so that page stays in view above it.

## Keyboard and screen readers

- **After a choice, focus goes back to where the visitor was.** It returns to the link or button that opened the banner. If the banner opened by itself, or that link is no longer on the page, it goes to the floating settings button. With the floating button off it goes to the page's main content, or to the first heading that can be seen, so the next press of Tab continues there. This is also so for a visitor who uses a mouse, in every browser. A screen reader says "Your cookie choice was saved." When the choice is made in a modal dialog of your page, such as a lightbox with a video, those words are put in that dialog.
- **The banner does not interrupt typing.** When it opens by itself, a form field the visitor is typing in keeps focus. If nothing on the page has focus, the first press of Tab goes to the banner.
- **"Cookie settings" works in a modal dialog of your page.** When a visitor presses that link or button in a dialog, such as a sign-up form, the banner opens on top of it, and all of it works with a mouse, by touch and with the keyboard. The dialog stays open behind it and can be used again when the banner has closed; focus is then back on the link. Escape closes the banner, and only the next press the dialog. Before a first choice Escape puts the banner back behind the dialog, where it goes on waiting. A banner that opens by itself does not cover a dialog of your page: the visitor can answer it when the dialog has closed, or press "Cookie settings" in the dialog if you put it there. This is for dialogs that the browser itself keeps on top (the HTML `dialog` element opened with `showModal()`), not for pop-ups made in another way.
- **The floating button's focus ring shows on any page.** It is dark and light, so it can be seen on light and dark designs.
- **Buttons stay easy to read.** A theme that gives all buttons other colours under the mouse, with keyboard focus or while they are pressed does not change the colours of this plugin's buttons. Hello Elementor and Twenty Twenty-One also give every button their own look when nobody touches it; there too the banner's buttons, **Close** and the floating button keep this plugin's look and your accent colour, unless you have set button styles in Elementor under **Site Settings → Buttons**: those are your own choice and win while nobody touches the button, and the button of `[bluefairy_consent_settings]` looks like a link in your page's text. CSS of your own for these buttons, in a child theme or under **Appearance → Customize → Additional CSS**, still counts.
- **Windows high contrast.** With a high contrast theme the banner is drawn in the visitor's own colours and every button has an edge.

## Cookie list

The default message names your Accept and Reject buttons by the labels you gave them, and speaks of Google Consent Mode only while a Google Analytics 4 ID or Tag Manager ID is set. With an ID it says that **Accept All** allows analytics cookies while Analytics is the only optional category, and optional cookies as soon as you offer another one, for example Marketing with BlueFairy Consent Pro. If you add Google Analytics in another way, say so in the message yourself. It also tells visitors that a list of all cookies is available under **Cookie list** in the banner, and that they can change their mind at any time from the floating button, named by its label (**Cookie settings** unless you change **Settings link text**). If you turn the floating button off, the default message leaves that sentence out, so it never points to a button that is not there; if you add your own link instead, add a sentence naming it to the message. A message you have edited is always shown exactly as you wrote it. That includes deleting only the sentence about changing your mind while the floating button is on: the message is then kept without it, even if you later rename the button or turn it off and on again. Like any message you have edited, it stays in the words you saved and no longer follows the site language. To go back to the default, clear the box and save. Keep the cookie list complete. Under **Settings → Consent → Cookie list** enter one cookie per line:

```
name | category | provider | purpose | duration
_ga|analytics|Google Analytics|Distinguishes visitors|2 years
```

Until you save a list of your own, the box holds Google Analytics' cookies while a Google Analytics 4 ID or Tag Manager ID is set, and is empty without one. The box shows it in the language of your site, as visitors read it. If it names every cookie your site sets as it is, tick **Nothing is missing** below the box: the hint at the top of the screen goes, and the list goes on following your Google IDs and the site language. To go back to this list later, empty the box and save. A list of your own is never changed: if you add or remove an ID later, update the list yourself. Versions before 1.3.1 stored the default list, with Google Analytics' cookies in it, each time you saved the settings. That stored list is kept when you update, and the hint at the top of the screen asks you to look at it. With a Google ID here it follows the ID again once you save. If it names Google Analytics' cookies and you have no ID here, a hint below the box says so: delete those lines if your site does not use Google Analytics, and keep them if it loads Google Analytics in another way. If you have no ID here and add Google Analytics in another way, enter its cookies (`_ga` and `_ga_*`) in the list yourself.

**How to find the cookies your site sets:**

1. Open your site in a private window, so that the cookies of your own sign-in are not among them, and choose **Accept All**.
2. Press F12 (on a Mac Option + Command + I) and open **Application → Cookies** in Chrome or Edge, **Storage → Cookies** in Firefox, and there the address of your site.
3. Visit a few kinds of pages, for example one with a form or a video and the cart, and compare the names with your list.

The banner shows the list under **Cookie list**, with the consent cookie (`bfc_consent`, or this site's own name for it on a network) added automatically at the lifetime you chose. The category is one of the words listed under the box (`necessary` and `analytics`; BlueFairy Consent Pro adds `functional` and `marketing`). When you save, a message names each line that was not saved and why, and each line whose category does not exist on your site: such a line is kept but not shown. Put the same table on your privacy policy page with the shortcode `[bluefairy_consent_cookie_list]`. There it has the caption "Cookies used on this site" and lines in the colour of your text. On a phone each cookie is shown as a block with one line per column, so nobody has to scroll sideways.

## Google Analytics, Tag Manager and Consent Mode v2

- Enter your **Google Analytics 4 ID** (`G-…`) and it is loaded only after the visitor allows Analytics.
- Enter your **Tag Manager ID** (`GTM-…`) and it is loaded only after the visitor allows at least one optional category.
- **Consent Mode v2:** every signal starts `denied` (only `security_storage` is granted) before any tag runs, and is updated the moment the visitor chooses. A returning visitor's stored choice is applied in the same first script.
- **Withdrawal deletes Google Analytics' cookies:** choosing Reject deletes the cookies the plugin knows, `_ga*`, `_gid` and `_gat*`, and stops GA4 for the rest of the page. If a script that still runs writes one again, it is deleted on the next page. Cookies of any other service stay in the visitor's browser until they expire or the visitor deletes them. BlueFairy Consent Pro adds the cookies of Meta and Google Ads.
- **Pages open in other tabs follow:** when the visitor comes back to a page that was open while they chose in another tab, or goes back to it, that page goes by the new choice at once, without loading again. Until they come back to it, it goes by the choice it had. Global Privacy Control switched on meanwhile counts there in the same way.

If another plugin already adds Google Analytics, remove it there and enter the ID here, or it will load before consent.

**What Google receives.** Both scripts load from Google (`www.googletagmanager.com`), not from your site. Once they are allowed, Google receives your ID, the address of the page, the visitor's IP address and details of their browser, and whatever your Analytics property or your Tag Manager container measures. Say so in your privacy policy. Google's terms and policies: [Google Analytics Terms of Service](https://marketingplatform.google.com/about/analytics/terms/us/), [Google Tag Manager Use Policy](https://marketingplatform.google.com/about/analytics/tag-manager/use-policy/), [Google Privacy Policy](https://policies.google.com/privacy). With both ID boxes empty the plugin loads nothing from Google.

## Global Privacy Control

A browser that sends Global Privacy Control is treated as Reject All, without showing the banner, including for a visitor who had accepted before turning GPC on. The visitor can still opt in from Cookie settings while GPC is on, and that explicit choice is kept. You can switch this off under **Settings → Consent**.

## Page caches

The server sends the same HTML to every visitor; the browser decides what to show and what to load. Cloudflare and caching plugins can cache your pages as usual.

The plugin sends its scripts and stylesheet in minified copies, so they load faster (`consent.min.js` beside `consent.js`). The readable files are in the plugin too. If a copy is missing, the readable file is sent; developers get the readable ones with `SCRIPT_DEBUG` on. After you update the plugin, clear your page cache: pages it holds from before the update still work the old way.

**Speed plugins.** Some delay scripts until the visitor's first movement and then run them in an order of their own. When the plugin's script (`bfconsent`) runs before its settings (`bfconsent-mode`), it waits for them: until they are there nothing loads and the banner does not show, and then both work as usual. The banner still comes later than on other pages, because it comes only after the visitor's first movement. With the region rules of BlueFairy Consent Pro it also waits for Pro's script, for at most 5 seconds. It is better to leave both scripts out of the delay.

**Networks with sites in subfolders.** From version 1.3.1 each site of such a network (`example.com/shop/`, `example.com/blog/`) has its own choice. Before, a choice made on one site counted on all of them. Visitors of those sites, except the main one, are asked once more after the update.

**Two separate WordPress sites on one domain.** When `example.com` and `example.com/shop` are two installations of WordPress and not one network, both use the cookie `bfc_consent`, and the browser sends it to both. So they share one choice: a visitor who has answered the banner on one is not asked on the other. Offer the same categories on both, and raise the **Policy version** on both together. To ask on each, give one of them a name of its own, such as `shop.example.com`. A refusal on one of them still deletes the Google (with BlueFairy Consent Pro also Meta) cookies that are shared with the others.

## WooCommerce shops: order attribution

WooCommerce's Order Attribution feature loads a script (Sourcebuster) that sets `sbjs_*` cookies on the first page view, before the visitor has chosen anything. To stop it, tick **Turn off WooCommerce order attribution** under **Settings → Consent**. WooCommerce then loads no attribution script and sets no `sbjs_*` cookies; checkout works as before, and new orders show no Origin. It applies to every visitor, including those who accept. This plugin does not write WooCommerce's own Features setting: while the box is ticked, WooCommerce → Settings → Advanced → Features shows Order Attribution as off and changes made there have no effect; unticking the box hands the decision back to that setting.

The row appears only while WooCommerce is active, and is off by default. If you keep attribution on, add the `sbjs_*` cookies to your Cookie list.

## Languages

Everything visitors see (the banner title and message, the buttons, the category names, the cookie table headings, the consent cookie's row and the default lines about Google Analytics' cookies) is translated into **German, French and Spanish** and appears in the language set under **Settings → General → Site Language**. A site in another kind of these languages, such as formal, Austrian or Swiss German, Canadian French or Mexican Spanish, gets the same translation. The German one addresses visitors with *Sie*. The categories are named in the Cookie list; their descriptions show only in the preferences panel of BlueFairy Consent Pro. A default text follows that language; a text you have changed is shown exactly as you wrote it. Versions before 1.3.0 stored the English texts when you saved the settings, even if you had not changed them. When you update to 1.3.1, a stored title, button label, **Settings link text** or message that is word for word an old default is replaced once by the current default in the site language. A text you edited, even by one character, is kept. The settings screens are in English.

For another language, translate `languages/bluefairy-consent.pot` (for example with Poedit) and save the result as `wp-content/languages/plugins/bluefairy-consent-<locale>.mo`. A translation placed there replaces the bundled one as a whole: a text that your file leaves out appears in English. To change only some words of the German, French or Spanish translation, start from the `.po` file of that language in the plugin's `languages` folder and keep all the others.

The bundled translations follow the English template wording. Review them with your own legal adviser, as you would the English text.

## Holding your own scripts

Any script can wait for consent. Write it as

```
<script type="text/plain" data-bfc-category="analytics">…</script>
```

or, for an external file, `<script type="text/plain" data-bfc-category="analytics" data-bfc-src="https://…"></script>`. It runs only once that category is allowed. A script's `nonce`, `onload` and `onerror` are kept.

Held scripts run one at a time, in the order they have on the page, each at most once. An external file is waited for before the next one runs, unless you add `async` to it; a file that does not answer is waited for 10 seconds. A file marked `nomodule`, meant for old browsers only, holds nothing up in a current one. While one file loads, the browser already fetches the allowed ones behind it, after the page's own content. The visitor's choice counts at once: if they choose **Reject All** while one file is still loading, the scripts waiting behind it do not run.

**For developers.** An add-on can apply a default for one page view with `BFConsent.applyDefault( { analytics: true } )`. It returns `true` when the default is applied. It returns `false`, and nothing is switched on, when the visitor has made a choice, when their browser sends Global Privacy Control, or when they refused something before the Policy version was raised and have not answered again.

## Settings reference

The settings are in three groups: **Banner**, **Google** and **Cookies**. BlueFairy Consent Pro adds its own.

| Setting | What it does |
| :--- | :--- |
| Banner title, Message | The banner text. The message may contain links and bold text. The default message follows your other settings (button names, categories, Google ID, floating button). Once you change it, it stays as you wrote it; empty the box and save to go back to the default. |
| Accept / Reject button, Settings link text | Button and link labels. Empty a box and save to go back to the default; the same goes for the Banner title. |
| Privacy policy URL | Shown as a link in the banner when set. Until you have saved the settings once, the field is filled in from your site’s privacy policy page; press **Save Changes** to use it. |
| Position | Bottom left corner, bottom right corner, or across the bottom. |
| Google Analytics 4 ID, Tag Manager ID | Loaded only after consent. |
| Remember choice for (days) | 1 to 395; default 182 (six months). If you empty the box, 182 is saved, and a message says so. |
| Cookie list | Every cookie your site sets, shown in the banner and by `[bluefairy_consent_cookie_list]`. The default names Google Analytics' cookies while a Google ID is set, in the site language. Empty the box and save to go back to it. |
| Nothing is missing | Tick it when the default Cookie list names every cookie your site sets: the hint at the top of the screen goes. The box is there until you save a list of your own. |
| Policy version | A whole number. Raise it to ask everyone again. If you empty the box, the number it had is kept, and a message says so. If you save a lower number, a message says that visitors who chose under the higher one are asked again only when the number is above it. After raising it clear your page cache, if you have one: pages it holds from before the change do not ask again. |
| Accent colour | The background of the Accept and Reject buttons, the colour of the links in the banner and of the floating button, and with BlueFairy Consent Pro of the switches and the Allow and load button on held embeds. Press the button to open WordPress's colour picker, or type the colour there, for example `#1863dc`; **Default** goes back to ours. The buttons' text is white: if the colour is too light to read it, a message says so when you save. |
| Floating settings button | Shows the small reopen button. |
| Global Privacy Control | Treat GPC as Reject All (on by default). |
| WooCommerce order attribution | Shown only with WooCommerce. Turns off WooCommerce order attribution and its `sbjs_*` cookies (off by default). |

## Troubleshooting

- **Google Analytics loads before consent:** another plugin or your theme is adding it. Remove it there and use the GA4 ID setting here.
- **Something you typed is gone after Save Changes:** read the messages at the top of the screen. They name each ID, colour or Cookie list line that was not saved and say why.
- **A warning says that visitors have no way back to the banner:** the floating settings button is off, and the screen found neither the `[bluefairy_consent_settings]` shortcode nor a link to `#bfc-settings` (with or without the address of a page of this site before it) on your home page, nor on your privacy policy page if you have entered one. Turn the button on, or add one of the two, for example to your footer. The warning names the pages that were read. If visitors can find a way back on another page, or a script adds it, you can leave the warning.
- **The banner does not appear:** you have already chosen on this browser. Use the Cookie settings link, or open the site in a private window.
- **Visitors are not asked again after a policy change:** raise the Policy version, then clear your page cache. If the number was higher at some time, raise it above that.

## Deactivating and deleting the plugin

- **Deactivate** it and the banner goes; your settings are kept for when you activate it again. Scripts you hold for consent do not run while the plugin is off.
- **Delete** it on the Plugins screen and its settings are deleted too: your banner texts, IDs, Cookie list and every other choice under **Settings → Consent**, on a network for every site. Copy what you want to keep first. The choices of your visitors are kept in their own browsers, in the cookie `bfc_consent`, until it expires.

## Upgrade to BlueFairy Consent Pro

You already have an honest banner. Pro turns it into a full consent manager: visitors choose category by category, third-party scripts you did not write wait for consent automatically, and you keep a record of every choice you can hand over as a CSV.

| Feature | Consent Pro | Consent (free) |
| :--- | :--- | :--- |
| Equal-weight Accept / Reject banner | Yes | Yes |
| Google Consent Mode v2, GA4 and Tag Manager after consent | Yes | Yes |
| Global Privacy Control | Yes | Yes |
| Works behind page caches | Yes | Yes |
| Hold your own scripts with `data-bfc-category` | Yes | Yes |
| Cookie list in the banner and `[bluefairy_consent_cookie_list]` | Yes | Yes |
| Customize: Necessary, Functional, Analytics, Marketing switches | Yes | No |
| Automatic blocking of Google, Meta, Hotjar, Clarity, LinkedIn and DoubleClick scripts, with editable rules | Yes | No |
| Consent log (time, policy version, choices, source, user agent, hashed visitor id; no IP address), purged after 6 months by default | Yes | No |
| CSV export of the log | Yes | No |
| One-click CookieAdmin importer, plus WP-CLI | Yes | No |
| YouTube, Vimeo and Google Maps embeds wait behind a placeholder until consent | Yes | No |
| Region rules: an opt-out notice for the countries you choose (for example the US), opt-in everywhere else | Yes | No |
| Cookie scanner that proposes Cookie list lines for you to review | Yes | No |
| 12 months of updates and support | Yes | — |

Without Pro, a visitor who wants analytics but not advertising has no way to say so, and Meta or Hotjar tags added by other plugins run before anyone has chosen.

**Get BlueFairy Consent Pro:** https://wordpress.bluefairydevelopment.com/product/bluefairy-consent-pro/

## Support

Documentation and the FAQ: https://wordpress.bluefairydevelopment.com/bluefairy-consent/
