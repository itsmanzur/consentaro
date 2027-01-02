=== Consentaro - Cookie Consent & Google Consent Mode for WooCommerce ===
Contributors: itsmanzur, readscope
Tags: consent mode, cookies, gdpr, woocommerce, privacy
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Cookie banner that works from the first minute: finds your trackers, makes them wait for consent, and speaks Google Consent Mode v2.

== Description ==

Consentaro asks your visitors for a clear cookie choice, remembers it, keeps trackers waiting until then, and tells Google what is allowed. It works as soon as you activate it, with no account.

**The first minute**

Activate it and you see the banner on your own site, the way a visitor from Europe gets it. Pick a style (one of them uses your theme's own colors), see which trackers your site runs, and save.

**For your visitors**

* A clear banner with "Accept all" and "Reject all" side by side, in the same style
* Plain questions (Statistics, Marketing, Personal touches) instead of technical terms
* A small "Cookie settings" button to change their mind later
* Videos and maps they can load with one click
* Works with the keyboard, on phones and in right-to-left languages

**For you**

* **Home** tells you what needs your attention and how visitors answered
* **Services** scans up to six of your pages and lists the trackers, videos and maps it finds. Choose for each one: wait for consent, or always load
* **Banner** changes texts, colors, shape and position with a live preview
* **Records** shows anonymous daily counts, and can keep a consent log for audits (off by default, no IP addresses, CSV export)

**What waits for consent**

* Google Analytics and Google Ads tags through Consent Mode v2 (they set no cookies until allowed; you can also make them wait completely)
* Meta Pixel, TikTok, LinkedIn, Hotjar, Klaviyo, HubSpot, Mailchimp, Omnisend and more
* YouTube, Vimeo, Google Maps and social embeds
* Google Tag Manager, when you enter your container ID

**Also included**

* WooCommerce events (view item, add to cart, purchase) sent only with consent
* Banner for everyone, or only for visitors from Europe, the UK and Switzerland
* Works behind page caches: every visitor gets the same cached page, and the browser finds out who needs the banner
* WP Consent API, WPML and Polylang support
* Settings import from Complianz
* Documented filters and actions for developers

**What it does not do**

* It is not legal advice
* It does not write a privacy policy or replace a lawyer's review for your region

== Installation ==

1. Upload the `consentaro` folder to `/wp-content/plugins/`, or install the ZIP via **Plugins → Add New → Upload Plugin**.
2. Activate **Consentaro** through the **Plugins** screen.
3. Open **Consentaro** in the admin menu.
4. Look at the preview, pick a style and press **Save and finish**.
5. If **Home** says a service needs your answer, answer it.
6. (Optional) Enter your Google Tag Manager ID under **Settings**, for example `GTM-XXXXXXX`.

== Frequently Asked Questions ==

= Do I need Google Tag Manager? =

No. The banner and Consent Mode defaults work without GTM. Add a GTM ID when you are ready to load tags after consent.

= Why don’t I see the banner? =

Most likely you are outside Europe: at first the banner is shown only to visitors from Europe, the UK and Switzerland. **Home** tells you so and has a link to see the page as they do. You can show it to everyone under **Settings**. If you made a choice before, use a private window.

= How can visitors change their cookie choice later? =

New installs show a small "Cookie settings" button on every page once a visitor has chosen. Sites updated from 1.x can switch it on from **Home**. You can also add the shortcode [consentaro_settings] to a footer, menu or page. It shows a "Cookie settings" button (change the text with label="Manage cookies") that reopens the preferences dialog with the visitor's saved choice. Any element with data-consentaro-action="reopen" does the same once the shortcode is on the page. If a visitor switches a category off, the page reloads so scripts that already ran are not left running.

= Will this slow my site down? =

Consentaro is built to stay light. Front-end assets are small and load only when needed.

= Does it work with WooCommerce? =

Yes. Shop events are sent to the data layer only when the visitor’s consent allows them.

= What is Google Consent Mode v2, and does Consentaro support it? =

Consent Mode v2 is how Google tags learn whether a visitor agreed to analytics and advertising storage. Consentaro sets the Consent Mode defaults to denied before any Google tag runs, then updates them when the visitor makes a choice. Google Tag Manager is loaded only after a choice.

= What do url_passthrough and ads_data_redaction do? =

Both are optional Google Consent Mode settings under Consentaro → Settings → Consent Mode, and both are off by default. **url_passthrough** lets Google keep ad-click information in page URLs while ad storage is denied, so conversions can still be measured without cookies. **ads_data_redaction** removes ad-click identifiers from requests sent to Google while ad storage is denied. Turning either on changes what is sent to Google, so check it fits your privacy policy.

= Can I allow tracking outside the EU? =

Technically yes, but think carefully first. Under Consent Mode you can choose "Deny only in EU/EEA/UK/CH, allow elsewhere". This is a legal decision: some US states (for example California) and other regions also have consent rules, so ask a qualified professional which laws apply to your visitors. The option works only while the geo-based banner is on. If Consentaro can't tell where a visitor is, it keeps everything denied.

= How do I check Consent Mode is working? =

Go to Consentaro → Settings → Consent Mode and press "Run check". Consentaro loads your home page from your own server (nothing is sent to a third party) and reports whether its default command is present, comes before any Google tag, is the only one on the page, and includes all four Consent Mode v2 signals. Some hosts block this kind of request; the result then says "unknown", and you can use View Source on your site and search for data-consentaro-consent instead.

= Does Consentaro work with the WP Consent API? =

Yes. If the WP Consent API plugin is active, Consentaro passes the visitor's choice on to it, so other compatible plugins can respect it. Analytics maps to "statistics", personalization to "preferences", and "marketing" is allowed only when all three advertising options are allowed. Nothing changes if that plugin is not installed.

= Does it work with page caching? =

Yes. When Consentaro sees a page cache, it builds one page for everyone, with trackers waiting and the banner hidden. The visitor's browser then asks your server whether this visitor needs the banner. Tested with WP Super Cache and W3 Total Cache. If your pages are cached by something WordPress cannot see, such as a CDN that stores HTML, add `add_filter( 'consentaro_shared_pages', '__return_true' );` to your site. The cache is cleared when you save settings; clear a CDN yourself.

= Does the scan find everything? =

It reads up to six of your pages the way a first-time visitor gets them, from your own server. It finds scripts and embeds in those pages. It cannot see what a Google Tag Manager container adds later, or something that is only on another page. Scripts it does not know are listed so that you can say what they are for.

= What happens to YouTube videos and maps? =

Until the visitor allows them, they see a box with a button that loads the video or map. If you do not want that, set the service to "Needed for the site" under **Services**.

= Is Consentaro free? =

Yes. The plugin on WordPress.org is free, with no account or subscription needed.

= Can I show the banner only to visitors in the EU? =

Yes, optionally. The geo setting focuses the banner on EU/EEA-style visitors. If a visitor's location cannot be determined, the banner is shown to be safe. Which laws apply to your site depends on your visitors and business, so check with a qualified professional.

= Will script blocking break scripts I actually need? =

It's built to be conservative: only scripts matching a known tracker signature (Meta Pixel, TikTok Pixel, Klaviyo, and similar) are held back, and only until the matching consent category is granted. Anything Consentaro doesn't recognize — including your theme, page builder, and WooCommerce scripts — is left alone until you say otherwise. Under **Services** you can change what happens to each one.

= Is this a complete GDPR solution by itself? =

Consentaro helps with Consent Mode and a clear visitor choice. Rules differ by country and business. This plugin does not replace legal advice.

= Does Consentaro track individual visitors? =

No. **Records** only stores anonymous daily aggregate counts (how many visitors accepted, rejected or chose some happened each day). No per-visitor data, IP addresses, cookie IDs, or timestamp-level records are ever stored.

= Can Consentaro keep a record of individual consent decisions? =

Yes, optionally — it is off by default. Turn the consent log on under **Records** and Consentaro stores, per decision: a timestamp, which categories were granted/denied, a random non-identifying token (so you can tell a returning browser changed its choice later, without knowing who they are), the consent policy version, and — only when geo detection is on — the visitor's country code. It never stores an IP address, user agent, or any other personal identifier. Records are exportable as CSV and are automatically pruned after the retention period you choose (1–24 months, default 12).

= Does Consentaro work with WPML or Polylang? =

Yes. The banner text can be set per language from WPML's String Translation or Polylang's String Translation page. Every other label already works through WordPress's standard translation system, which WPML and Polylang both respect automatically — no extra setup needed for those.

= Can I import my settings from Complianz or CookieYes? =

From Complianz, yes — on a best-effort basis. If Complianz is active, the Help page shows an Import card: Preview shows a before/after comparison, and nothing is changed until you click Apply. Only banner text, position, and colors are imported; it does not migrate your full Complianz configuration (cookie scanning, legal pages, categories, etc.), and you should review the result on the Banner page afterward. CookieYes is detected but not yet supported for import — its free version stores banner content in a format that cannot be reliably read, so you'll need to configure your banner manually in Consentaro. Either way, Consentaro never deactivates the other plugin for you — do that yourself once you've confirmed your banner looks right, so visitors don't see two banners at once.

== Translations ==

Consentaro is translation-ready (text domain: `consentaro`). If this plugin is hosted on WordPress.org, you can contribute a translation at [translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/consentaro/) — no local setup needed.

For local development, a starter `languages/consentaro.pot` is included. Regenerate it after changing any translatable string with WP-CLI:

`wp i18n make-pot . languages/consentaro.pot --exclude=assets/src,node_modules,vendor`

== Developers ==

Consentaro exposes a set of filters and actions for customizing its behavior (consent defaults, geo detection, script categorization, WooCommerce event tracking, and more) without editing plugin code. See the [hooks reference](https://github.com/itsmanzur/consentaro/blob/main/docs/hooks.md) on GitHub.

== Screenshots ==

1. First screen: the banner on your own site, ready-made styles, and what was found
2. Services: every tracker, video and map, and what happens to it
3. The banner your visitors see
4. Home: what needs your attention and how visitors answered
5. The choices behind "Choose what to allow"

== Credits ==

Consentaro is developed and maintained by itsmanzur. All code, design, and assets in this plugin are original work created specifically for Consentaro.

Source code: https://github.com/itsmanzur/consentaro

== External services ==

This plugin can connect to the following third-party services. Both are optional and only activate based on your own configuration; they are not used to track visitors on Consentaro's behalf.

**Google Tag Manager (Google LLC)**
If you enter your own Google Tag Manager (GTM) container ID in the plugin settings, Consentaro loads the standard GTM container script from Google's servers (googletagmanager.com) so that your GTM tags can run. The script is only loaded in the visitor's browser after a consent decision has been recorded (or immediately, with Google Consent Mode v2 default/denied state, if you have not required a banner), consistent with Google Consent Mode v2. No data is sent to Consentaro or to us; any data transmitted to Google is governed by your own GTM/Google Analytics configuration and Google's terms.
This service is provided by Google LLC: [Terms of Service](https://marketingplatform.google.com/about/analytics/terms/us/), [Privacy Policy](https://policies.google.com/privacy).

**ip-api.com (geolocation, optional)**
If geo-targeting is enabled in the plugin settings and the visitor's country cannot be determined from your hosting provider (e.g. a Cloudflare header) or server-level GeoIP data, Consentaro sends the visitor's IP address, server-side, to ip-api.com to determine their country. This is only used to decide whether the consent banner should be displayed (e.g. to EU/EEA/UK/CH visitors) and is not stored beyond a short server-side cache. No personal data is sent other than the IP address already present in the request.
This service is provided by ip-api.com: [Terms of Service](https://ip-api.com/docs/legal), [Privacy Policy](https://ip-api.com/docs/legal).

== Changelog ==

= 2.0.0 =
* New: first screen after activation, with the banner on your own site, ready-made styles (one uses your theme's colors) and what a scan found
* New: Home, with what needs your attention, visitors' answers over 14 days and one-click fixes
* New: Services. Scan your site for trackers, videos and maps, and choose for each one whether it waits for consent
* New: YouTube, Vimeo, Google Maps and social embeds wait for consent behind a click-to-load box
* New: Klaviyo, HubSpot, Mailchimp and Omnisend scripts wait for consent
* New: banner look with a heading, equal "Accept all" and "Reject all" buttons, simpler choices, a bottom-left position and a floating "Cookie settings" button. Updated sites keep their colors and position; switch the rest on from Home
* New: a notice when you are browsing from a country where the banner is not shown, with a link to see it as visitors do
* Fixed: behind a page cache, a page made for a visitor who needs no banner could be shown to visitors from Europe, without a banner and with trackers running. Pages are now safe to cache
* Fixed: after a visitor accepts, held scripts start in the order the page had them
* Fixed: the banner no longer takes keyboard focus when it does not cover the page
* Fixed: the WP-CLI command that ran right after activating Consentaro could stop without doing anything
* Changed: default button texts are now "Accept all", "Reject all" and "Choose what to allow". Texts you wrote yourself stay
* Developers: new filters consentaro_services, consentaro_shared_pages, consentaro_scan_urls, consentaro_scan_quiet_hosts, consentaro_known_cookies and consentaro_pro_url

= 1.9.2 =
* Fixed: on phones, and in the bottom-right and modal layouts, the banner no longer shows a tall empty gap below its text.
* Tested with WordPress 7.2.

= 1.9.1 =
* Fixed: when a filter on the default consent states (for example from an add-on) started some visitors as "granted", their "Deny All" was saved as granted too. "Deny All" now always denies everything optional.
* Added: `consentaro_cookie_domain` and `consentaro_cookie_expire_domains` filters, so a visitor's choice can be shared across subdomains.

= 1.9.0 =
* Added: WP Consent API integration — the visitor's choice is shared with compatible plugins when the WP Consent API plugin is active. Analytics maps to "statistics", personalization to "preferences", and "marketing" is allowed only when all three advertising signals are granted. Nothing changes if that plugin is not installed

= 1.8.0 =
* Added: Consent Mode card on the General tab with optional url_passthrough and ads_data_redaction settings and a "Wait for update" setting (0–2000 ms), all matching earlier behaviour while untouched
* Added: optional regional defaults — deny only in EU/EEA/UK/CH and allow elsewhere. Only active while the geo-based banner is on and the visitor's country is known; otherwise everything stays denied
* Added: "Run check" Consent Mode Check that inspects your home page for a missing or late default command, duplicate defaults from other scripts and missing v2 signals
* Fixed: a visitor who denied some categories (e.g. analytics) now keeps those trackers blocked on every following page, not only on the page where they chose
* Added: Consent Log rows now also record the consent policy version and the visitor's country code (never an IP address); new Consent Log summary data for add-ons
* Added: a polite, dismissible review request on Consentaro's own admin screens after 14 days
* Developers: new filters consentaro_consent_mode_regions, consentaro_consent_log_summary, consentaro_policy_version and consentaro_consent_log_retention_months; consentaro_wait_for_update_ms now receives the saved setting as its default

= 1.7.0 =
* Added: "Cookie settings" link. Use the [consentaro_settings] shortcode (or any element with data-consentaro-action="reopen") in a footer, menu or page. It reopens the preferences dialog with the visitor's saved choice ticked; switching a category off reloads the page so scripts that already ran are not left running
* Added: "Preview as EU visitor" in wp-admin. An admin-only, nonce-protected front-end preview of the banner that never records a decision or changes a setting
* Added: setup checklist (GTM container ID, banner text, privacy policy link, test in a private window)
* Added: editable banner text and Accept / Deny / Customize button labels, plus a privacy policy page picker (or a custom URL) linked from the banner
* Added: colour contrast check in the Design tab, flagging banner colours below the WCAG AA ratio of 4.5:1
* Improved: Insights shows the accept rate and, when the Consent Log is on, compares its totals over the same date range; saved Consent Log rows stay visible after logging is switched off
* Improved: admin screens reorganised, with an unsaved-changes indicator and clearer tab copy
* Developers: new filters consentaro_consent_log_query and consentaro_consent_log_admin_url for add-ons; the [consentaro_settings] shortcode is documented in docs/hooks.md

= 1.6.0 =
* Added: best-effort settings import from Complianz — detects an active Complianz installation, previews a mapping of banner text/position/colors into Consentaro, and only applies it on explicit confirmation; CookieYes is detected but not yet supported (its free version stores banner styling as pre-rendered HTML, not structured settings)
* Added: developer hooks reference (docs/hooks.md on GitHub) documenting all filters and actions for customizing Consentaro's behavior
* Improved: verified script-blocking performance on large pages (500+ script tags), confirmed the Insights log stays bounded under high-traffic simulation, and audited options for persistent object-cache (Redis/Memcached) compatibility

= 1.5.1 =
* Added: WPML and Polylang compatibility — banner text can now be translated per language via each plugin's String Translation screen; all other UI strings already work through WordPress's standard translation system

= 1.5.0 =
* Added: optional Consent Log (off by default) — records anonymized proof-of-consent (timestamp, category choices, a random non-identifying token) for sites that need an audit trail; includes a configurable retention period and CSV export
* Added: full translation support for the admin interface via wp_set_script_translations() — all admin UI strings are now translatable, not just PHP-side text
* Fixed: consent banner is now fully keyboard-accessible — focus moves into the banner and Customize dialog automatically, Tab is trapped inside the dialog while open, Escape closes it, and focus returns to the triggering button
* Fixed: aria-modal was incorrectly applied to non-modal banner positions (top/bottom/corner bars); only the true modal position and the Customize dialog now use it
* Improved: visible focus outline on all banner buttons and checkboxes across every theme preset
* Added: PHPUnit + CI test suite covering tracker categorization, consent-state sanitization, Insights aggregation, and the Consent Log's off-by-default guarantee

= 1.4.0 =
* Changed: admin UI fully re-themed with Consentaro's brand colors (previously used WordPress's default blue throughout)
* Added: live preview in the Design tab — desktop/mobile toggle, clickable Accept/Deny/Customize buttons that simulate the real consent flow
* Added: border-radius, button layout (inline/stacked), button alignment, and font-size controls for the banner
* Added: four one-click theme presets (Consentaro, Minimal, Dark, Warm)
* Added: **Insights** tab — anonymous daily consent-decision counts (Accept/Deny/Customize) with a 7/30/90-day chart; no per-visitor data, IP addresses, or individual records are stored
* Improved: category dropdown in the Scripts tab now uses a fully brand-styled listbox
* Improved: setup checklist in the Guide tab shows a success state at 100% completion
* Improved: save confirmation now fades in/out smoothly

= 1.3.0 =
* Added: script blocking — recognized third-party trackers (Google Analytics, Meta Pixel, TikTok Pixel, LinkedIn Insight, Hotjar, and more) are automatically held inert in the page until the visitor grants the matching consent category, both for tags loaded from an external file and for inline snippets pasted directly into the theme
* Added: **Scripts** tab under Consentaro settings — review every third-party script detected on the site, see its auto-assigned category, and override it per script
* Added: `consentaro_tracker_signatures` and `consentaro_tracker_content_signatures` filters so developers can extend or correct auto-detection
* Added: unrecognized scripts (theme, page builder, WooCommerce, payment scripts) are never touched — detection is conservative by design

= 1.2.0 =
* Security: Cloudflare-supplied geo/IP headers (CF-IPCountry, CF-Connecting-IP) are no longer trusted by default, since a site not actually proxied through Cloudflare could have these headers spoofed to force incorrect country detection and bypass the consent banner
* Added: "This site is behind Cloudflare" toggle on the General tab — enable only if your site genuinely proxies traffic through Cloudflare, to restore the faster header-based geo detection

= 1.1.0 =
* Security: the WooCommerce dataLayer event script now uses hex-escaped JSON output, closing a stored-XSS path where a product/order field containing "</script>" could break out of the inline script tag
* Fixed: uninstall cleanup was matching a stale transient prefix and never removed cached geolocation lookups from the database
* Fixed: all internal CSS classes, data attributes, and inline-script markers now consistently use the "consentaro-" prefix instead of a leftover "cf-" shorthand from an earlier plugin name, avoiding collisions with other plugins/services using that prefix
* Fixed: raised the declared minimum WordPress version to 6.6 — the admin bundle depends on the `react-jsx-runtime` script handle, which core only registers from 6.6 onward; on 6.4/6.5 the settings page's React app failed to mount
* Fixed: the settings-updated hook now receives the actual previous settings instead of a duplicate of the new ones
* Fixed: switching admin tabs before saving could silently discard unsaved General/Design edits
* Fixed: an invalid GTM Container ID was silently dropped on save with no warning
* Fixed: the Guide tab's "enabled" checklist item could show a false state, disconnected from the real toggle
* Fixed: added the standard direct-file-access guard to all class files flagged by Plugin Check
* Fixed: silenced a Plugin Check nonce-verification warning in the activation handler with justification (only an isset() check on a WP-core-set flag, no user input is trusted)
* Added: unsaved-changes warning when leaving the admin page
* Added: inline validation message on the GTM Container ID field
* Added: one-time redirect to the Guide tab right after activation
* Added: Active / Disabled status badge in the admin header
* Added: "Reset to defaults" button on the Design tab

= 1.0.0 =
* Initial public release
* Google Consent Mode v2 defaults and updates
* Cookie banner with Accept / Deny / Customize
* Conditional Google Tag Manager loading
* Geo helper for banner display
* WooCommerce event gating (view_item, add_to_cart, purchase)
* Cache compatibility for WP Rocket, LiteSpeed Cache, and W3 Total Cache
* React admin: Guide, General, and Design tabs

== Upgrade Notice ==

= 2.0.0 =
Important if you use a page cache: visitors from Europe could get a page without the banner. Also new: site scan, a simpler admin, and YouTube, Maps, Klaviyo and HubSpot now wait for consent. After updating, open Consentaro and look at Home.

= 1.9.2 =
Removes a tall empty gap in the banner on phones and in the bottom-right and modal layouts. Tested with WordPress 7.2.

= 1.9.1 =
Fixes "Deny All" being saved as granted when a filter changes the default consent states, for example Consentaro Pro opt-out regions.

= 1.9.0 =
Shares the visitor's consent choice with compatible plugins through the WP Consent API. Nothing changes if that plugin is not installed.

= 1.8.0 =
Adds optional Consent Mode settings and a Consent Mode Check, keeps denied categories blocked after a visitor's first page, and records policy version and country in the optional Consent Log.

= 1.7.0 =
Adds a "Cookie settings" link ([consentaro_settings]) so visitors can change their choice, an admin preview as an EU visitor, a setup checklist and editable banner labels. After updating, open Consentaro → Design once to review the banner text and labels.

= 1.2.0 =
Security hardening: Cloudflare geo/IP headers are now ignored unless you explicitly confirm your site is behind Cloudflare (new toggle on the General tab). If your site is behind Cloudflare, enable the toggle after updating to keep fast geo detection.

= 1.1.0 =
Includes a security fix (stored-XSS in the WooCommerce dataLayer event output — update recommended for all WooCommerce sites), plus admin usability improvements: no more lost edits when switching settings tabs, clearer GTM ID validation, and a guided first-activation experience.

= 1.0.0 =
First public release of Consentaro.
