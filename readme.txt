=== FastLayer – Page Cache, Speed Optimization & WebP ===
Contributors: kanhajatthap
Tags: cache, performance, page speed, core web vitals, lazy load
Requires at least: 6.0
Tested up to: 7.2
Stable tag: 2.2.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Requires PHP: 7.4

Speed up WordPress with page cache, CSS/JS minify, WebP, lazy load and database cleanup. Better Core Web Vitals and PageSpeed scores, all free.

== Description ==

**FastLayer makes your WordPress site load faster.** It combines page caching, CSS/JS optimization, WebP images, lazy loading and database cleanup in one free plugin.

Faster pages improve Core Web Vitals and PageSpeed measurements; your final result also depends on your theme, hosting and third-party scripts. FastLayer suits blogs, business sites, WooCommerce stores and page-builder sites.

* **One plugin:** page cache, minify, critical CSS, unused CSS removal, WebP, lazy loading, CDN and database cleanup.
* **Works on activation:** the safe optimizations switch on by themselves; anything that could change your layout stays off until you choose it.
* **Easy switching:** the Smart Conflict Detector finds competing cache, minify and lazy-load plugins and can fix them in one click.
* **Free and private:** no pro version, account or API key. External Services lists every outside request.
* **Developer ready:** helper functions, actions, filters, constants, WP-CLI commands and an admin-only REST API.

> **New installs start with safe defaults:** page cache, cache warming, compression, browser caching, image lazy loading and main-image priority. Updating keeps your saved settings.

== Highlights ==

* **Page caching** with static HTML, automatic background preloading and an optional logged-in user cache.
* **CSS and JavaScript:** minify, combine, defer, delay until interaction, critical CSS and unused CSS removal.
* **Images:** WebP conversion, responsive sizes, lazy loading, blur-up placeholders and Smart LCP.
* **Database cleanup:** revisions, spam, transients and orphaned metadata, with counts before deletion.
* **CDN and optional ImageKit:** rewrite assets and images to a host you control; no API keys are stored.
* **Smart Conflict Detector** with one-click fixes for competing plugins.
* **Developer API:** helpers, hooks, filters, constants, WP-CLI commands and a `fastlayer/v1` REST API.

== Features ==

Settings live on four tabs: **Overview**, **Speed boosts**, **Rules & exclusions** and **Database & tools**.

= Page caching and cache preloading =

Caches pages as static HTML and warms them after a clear.

* **Cache lifetime:** 1 to 720 hours, cleared automatically.
* **Automatic preloading:** after a clear, pages are warmed in background batches with batch and time limits.
* **Page discovery:** reads the WordPress core, Yoast SEO or All in One SEO XML sitemap, with limits so a slow sitemap cannot stall the job; can also be started manually.
* **Manual control:** clear everything from the admin bar or the Overview tab.
* **Logged-in cache (optional):** caches pages for eligible logged-in users only when the server executes PHP in the cache directory. Users with editing capabilities and non-cacheable session requests are excluded.
* **Never cached:** admin, AJAX, REST, previews, 404s, search, POST/HEAD requests and responses marked not to be stored.

= HTML, CSS and JavaScript optimization =

Reduces page weight and render-blocking requests; each option is separate.

* **HTML:** removes comments and extra whitespace, with an option to keep Gutenberg block comments.
* **Minify:** shrinks CSS and JavaScript files and can remove comments.
* **Combine:** merges stylesheets and scripts while preserving media-specific styles.
* **CSS delivery:** non-blocking styles, custom critical CSS with a sample generator, Smart Gutenberg CSS and `display=swap` for Google Fonts.
* **JavaScript loading:** defer and/or async eligible scripts.
* **Smart JS Delay:** runs non-critical scripts on first interaction and restores them after a configurable timeout.
* **Safety controls:** Safe Mode plus exclusions by handle, keyword or pattern.

= Image optimization, WebP and lazy loading =

Generates lighter images and defers off-screen media.

* **WebP conversion:** converts JPEG and PNG uploads automatically or in resumable batches.
* **Responsive delivery:** serves optimized sizes and WebP variants.
* **Lazy loading:** defers images, iframes (YouTube, Vimeo and others) and HTML5 videos.
* **LQIP:** blur-up placeholders with width, quality, blur and fade controls.
* **Smart LCP:** prioritizes one above-the-fold hero image or background without disabling lazy loading everywhere, with optional preload hints and debug logging.

= CDN and optional ImageKit integration =

Serves assets and images from a host you configure, or keeps everything on your domain.

* **Custom CDN:** rewrites internal asset URLs to your CDN hostname.
* **ImageKit:** optional image delivery using only your saved endpoint; no API keys are requested or stored. See External Services.

= Database cleanup =

Removes unused rows and optimizes tables, with counts before deletion.

* **Tables:** optimizes database tables.
* **Posts:** removes revisions, trashed posts, spam comments and auto-drafts.
* **Transients and cache:** removes expired or all transients and oEmbed cache rows.
* **Orphaned data:** removes duplicate or orphaned post, comment, user and term metadata.
* **Safety:** counts are shown first; Clean All selects every option.

= Exclusions and diagnostics =

Keeps FastLayer away from anything that must stay untouched and explains cache decisions.

* **Cache exclusions:** URLs, cookies and user agents.
* **Asset exclusions:** CSS and JS files by path, pattern or external domain.
* **Cache debug log:** records hits, misses and exact skip reasons. Off by default, so it adds no database write per view.
* **Admin-bar actions:** Clear All Cache, Clear CSS/JS Cache and Preload Cache.

= For developers and agencies =

A small, stable API:

* **Helpers:** `fastlayer_clean_domain()`, `fastlayer_clean_post()`, `fastlayer_clean_url()`, `fastlayer_get_option()`, `fastlayer_is_cacheable()` and `fastlayer_is_optimization_disabled()`.
* **Actions:** before/after purge hooks, `fastlayer_after_purge_cache`, `fastlayer_preload_started` and `fastlayer_preload_completed`.
* **Filters:** `fastlayer_post_purge_urls`, `fastlayer_cache_reject_uri`, `fastlayer_cache_reject_cookies`, `fastlayer_delay_js_exclusions`, `fastlayer_rucss_safelist`, `fastlayer_cdn_reject_files`, `fastlayer_buffer` and more.
* **Constants:** `DONOTCACHEPAGE`, `FASTLAYER_DONOTOPTIMIZE`, `FASTLAYER_DISABLE_RUCSS`, `FASTLAYER_WHITE_LABEL` and `FASTLAYER_CACHE_DIR`.
* **REST API:** admin-only `fastlayer/v1` routes: `POST /purge` (one of `url`, `post_id`, `all`; foreign URLs rejected), `POST /preload` and `GET /status`.
* **WP-CLI:** `status`, cache flush/preload/purge-url/stats, WebP convert, `rucss clear`, `ccss regenerate`, and settings `get` / `set` / `export` / `import` through the admin sanitizer.

== Installation ==

FastLayer installs like any other WordPress plugin.

> On activation, FastLayer installs its `advanced-cache.php` drop-in and adds `define( 'WP_CACHE', true );` to `wp-config.php` so page caching can work. If another cache plugin is active, it leaves both alone and tells you. Both changes are undone automatically when you deactivate the plugin.

1. In your WordPress admin, open Plugins > Add New, search for "FastLayer", then click Install Now and Activate.
2. To install manually, upload the `fastlayer` folder to `/wp-content/plugins/` and activate the plugin from the Plugins screen.
3. Open **FastLayer** in the admin menu. The **Overview** tab shows your cache status, the optimizations that are already on, and quick actions.

= Recommended configuration =

You do not need to configure anything to start. New installs already have the safe optimizations on, and the **Overview** tab lists them. If you updated from an older version, click **Turn on all safe optimizations** there. If page caching is off, for example because another cache plugin was active, the same tab has a **Turn on** button for it.

**For a higher score, open FastLayer > Speed boosts.** Turn on one option at a time and check the front end after each change:

1. **Options marked Safe**, such as **Minify CSS** and **WebP conversion**, suit almost every site. WebP covers new uploads; convert existing images from **Media delivery > More settings**.
2. **Options marked Test first** give the biggest gains but can affect layout or scripts: **Delay JavaScript**, **Remove unused CSS** and **Async CSS delivery**. Check your menus, sliders, forms and checkout afterwards.
3. **Combine CSS files** and **Combine JavaScript** rarely help on HTTP/2 and conflict with some page builders. Leave them off unless you measured a gain.
4. **Use a CDN** and **ImageKit delivery** move assets to another host. See External Services before you enable ImageKit.

If a page breaks, turn off the last option you enabled.

= Verify it is working =

1. **Page cache:** open a front-end page in a private or logged-out browser window. A cached response includes the `X-Cache-Status: HIT` response header.
2. **Overview:** the **FastLayer > Overview** tab reports cache status and offers quick actions to clear or warm the cache.
3. **Media:** **FastLayer > Speed boosts > Media delivery** reports whether the server supports WebP, and bulk generation reports how many images converted, failed or remain.
4. **Assets:** with combination enabled, check that combined CSS and JS files are served from `wp-content/uploads/wp-fastlayer-min/`.

= Requirements =

* WordPress 6.0 or newer and PHP 7.4 or newer.
* WebP conversion needs the GD library with WebP support, or Imagick with WebP support. **FastLayer > Speed boosts > Media delivery** reports what your server supports.
* FastLayer writes to `wp-config.php` and, for compression, browser caching and WebP rules, to the site root `.htaccess`. Both files must be writable by WordPress for FastLayer to add its rules automatically.

== Compatibility ==

Built to sit alongside the plugins and themes you already run.

> **Run one page-cache engine and one minify engine per site.** Two plugins doing the same job can conflict.

* **Page builders and e-commerce:** Smart JS Delay keeps critical dependencies, Elementor, WooCommerce cart/checkout and navigation scripts running immediately; exclusions and Safe Mode cover the rest.
* **Servers:** Apache and LiteSpeed use `.htaccess` directly; nginx needs a manual server-level WebP rule. Page caching and asset optimization work on nginx, with admin guidance when nginx is detected.
* **Multisite:** not currently supported.

== Frequently Asked Questions ==

Answers to the questions that come up most often.

= Is FastLayer really free? =

Yes. Every feature is included, with no pro version, no license key and no account. FastLayer is GPLv2 licensed.

= Will FastLayer improve my PageSpeed Insights score? =

On most sites, yes. Page caching cuts server response time, and minification, critical CSS, WebP and lazy loading reduce what the browser has to download before the first paint. Your final score also depends on your theme, hosting and third-party scripts, so measure before and after each change.

= Does it work with WooCommerce? =

Yes. Cart, checkout and account pages are never cached, WooCommerce session cookies prevent caching for that visitor, and Smart JS Delay keeps cart and checkout scripts running immediately.

= Does it work with Elementor, Divi and other page builders? =

Yes. Page caching, minification, WebP and lazy loading work with page builders. If a layout breaks after enabling Combine or Smart JS Delay, add the affected file to the exclusion list or turn on Safe Mode.

= I already use another caching plugin. Can I switch? =

Yes. Run only one page cache at a time. FastLayer's Smart Conflict Detector lists competing cache, minify and lazy-load plugins and can deactivate them for you with one click, then installs its own cache drop-in.

= My host already has server caching. Do I still need FastLayer? =

Server caching only covers the HTML page. FastLayer also optimizes CSS, JavaScript and images, and cleans the database, which server caching does not do. Both can run together; after a design change, clear the host's cache as well.

= Does FastLayer work on nginx? =

Yes. Page caching and asset optimization work on nginx. Only the automatic WebP rewrite needs a manual server rule, and FastLayer shows the guidance in an admin notice.

= Does FastLayer change WordPress core files? =

No. FastLayer never edits files in `wp-includes/` or `wp-admin/`. Like most caching plugins, it creates and manages its own files outside the plugin folder:

* On activation, unless another cache plugin is active, it installs `wp-content/advanced-cache.php`.
* At the same time it adds `define( 'WP_CACHE', true );` to `wp-config.php`, above the "That's all, stop editing!" line. `wp-config.php` is backed up outside the web root first, and the line is removed again only when it carries FastLayer's own ownership marker.
* On servers that use `.htaccess`, it adds marked blocks to the one in your WordPress root: compression and browser caching (on for new installs), and `WP FastLayer WebP` when WebP is enabled.

See Uninstall and data removal for what happens when you deactivate or delete the plugin.

= How do I clear the cache? =

Use the **FastLayer** menu in the admin bar to **Clear All Cache**, **Clear CSS/JS Cache** or **Preload Cache**. You can also clear and warm the cache from the **Overview** tab.

= How do I exclude a URL, cookie or script? =

Open **FastLayer > Rules & exclusions** to exclude URLs, cookies, user agents, and CSS or JS files. Exclusions for **Delay JavaScript** and **Remove unused CSS** sit under those options on the **Speed boosts** tab.

= Does FastLayer have a REST API or WP-CLI commands? =

Yes. Administrators can use the authenticated `fastlayer/v1` REST routes to purge a URL, purge a post, purge all cache, queue preload, or read status. WP-CLI includes cache, WebP, RUCSS, Critical CSS and settings commands, including settings export/import through the same sanitizer as the admin.

= Do I need an ImageKit account? =

No. ImageKit is optional and off by default, and FastLayer works fully without it. See External Services for exactly what is sent if you enable it.

= Which files and folders does FastLayer create? =

* Page cache, configuration and the cache `.htaccess`: `wp-content/cache/wp-fastlayer/`
* Combined and minified CSS/JS: `wp-content/uploads/wp-fastlayer-min/`
* WebP files are generated next to the original images in your uploads folder.

= What happens when I deactivate or delete FastLayer? =

Deactivating removes the drop-in, the `wp-config.php` line, the FastLayer `.htaccess` blocks and the cached files, and keeps your settings. Deleting removes the plugin's options, transients, cron jobs and cache files. See Uninstall and data removal for the full details.

= Is any data sent to a third party? =

Your server sends nothing to a third party by default. If your theme or a plugin already loads Google Fonts, FastLayer makes visitors' browsers connect to Google a little earlier. PageSpeed audits, Cloudflare, ImageKit, YouTube previews and self-hosted Google Fonts make requests only when you use them. See External Services for exactly what is sent, and by whom.

= Does FastLayer add any public URLs or endpoints? =

No public purge or settings endpoint is exposed to anonymous visitors. REST routes under `fastlayer/v1` require the `manage_options` capability. Every admin setting, cache action, bulk job and debug endpoint also requires `manage_options` plus a per-action nonce. The only thing a visitor can trigger is the WebP fallback, and that one only ever serves a WebP file that already exists next to a real image inside your uploads folder.

= What happens if a database cleanup is already running? =

FastLayer takes a per-user lock before it deletes anything. A second click, a double-submitted form or a reloaded page reports that a cleanup is already running instead of starting a second one.

= Why are some pages not cached? =

FastLayer stores only responses that are safe for every visitor. Logged-in users, POST/HEAD, AJAX, REST, cron, previews, search and 404 requests are skipped, as are URLs, cookies or user agents you exclude. Unknown query parameters are not cached so crawlers cannot fill the disk; campaign parameters (`utm_*`, `fbclid`, `gclid`, `msclkid`) are ignored in the cache key. Responses that are not `200`, are marked `private` / `no-store`, or set login/session cookies are also skipped. Turn on **Cache debug log** under **FastLayer > Database & tools > Diagnostics** for the exact reason.

= Do cached pages keep headers set by other plugins? =

No. A cache hit is served by the `advanced-cache.php` drop-in before WordPress loads, so headers such as CSP, `X-Frame-Options`, `X-Robots-Tag` and `Link` preload hints are not sent. Set those rules at the server level.

= Where can I report a bug or ask for help? =

Please open a topic in the support forum: https://wordpress.org/support/plugin/fastlayer/

= How can I support FastLayer? =

If FastLayer made your site faster, please leave a review on WordPress.org. It helps other site owners find the plugin.

== Troubleshooting ==

Start here, change one option at a time, and see the FAQ for full steps.

= Changes are not showing on the front end =

Clear the FastLayer cache from the admin bar, then clear any server or CDN cache. See the FAQ.

= Styles or scripts break after optimization =

Turn off the last **Speed boosts** option you enabled, or add the file under **Rules & exclusions**. See the FAQ.

= WebP conversion is unavailable =

Check GD/Imagick WebP support under **Speed boosts > Media delivery**.

= Some images were not converted =

Check the bulk-job logs for skipped or unwritable files.

= .htaccess changes are blocked =

Add the WebP rule at server level; page caching still works. See the FAQ.

= Some pages are never cached =

Turn on **Cache debug log** under **Database & tools > Diagnostics** and read the exact reason. See the FAQ.

= The debug panel is empty =

Turn on **Cache debug log** (or `WP_DEBUG`) and load the front end once.

= Cached pages miss headers from other plugins =

A cache hit is served before WordPress loads, so set those headers at the server level. See the FAQ.

== External Services ==

FastLayer needs no outside service to cache or optimize your site. These notes list each third party it can contact, when, and what is sent.

= Google PageSpeed Insights =

Only when an administrator runs a speed audit on the **Overview** tab, your server sends your home page address, the device type (mobile or desktop) and the FastLayer version to `www.googleapis.com`. Google then loads that page. No audit runs by itself. If you define `FASTLAYER_PAGESPEED_API_KEY` in `wp-config.php`, that Google API key is sent with the request; it is never saved in the database. [Terms](https://developers.google.com/terms), [privacy](https://policies.google.com/privacy).

= Google Fonts =

* **Preconnect (on by default):** on pages where your theme or a plugin already loads Google Fonts, FastLayer asks the visitor's browser to connect early to `fonts.googleapis.com` and `fonts.gstatic.com`, so Google receives the visitor's IP address. Other pages get no hint, and neither do sites that self-host their Google Fonts.
* **Self-hosted fonts (off by default):** your server downloads the font files your pages use from those hosts, and visitors then load them from your site.

[Terms](https://developers.google.com/terms), [privacy](https://policies.google.com/privacy).

= YouTube =

With **YouTube previews** on (off by default), the visitor's browser loads the video thumbnail from `i.ytimg.com`, and the player only after a click. [Terms](https://www.youtube.com/t/terms), [privacy](https://policies.google.com/privacy).

= Cloudflare =

With the Cloudflare add-on set up (off by default), your server sends your Zone ID, your API token and any URLs to purge to `api.cloudflare.com` when the cache is cleared, when you change Development Mode, or when you test the connection. The token is read from `wp-config.php` and never stored in the database. [Terms](https://www.cloudflare.com/terms/), [privacy](https://www.cloudflare.com/privacypolicy/).

= ImageKit =

ImageKit is a third-party image optimization and delivery service operated by ImageKit (https://imagekit.io/). It is not operated by, affiliated with, or endorsed by FastLayer. By enabling it you are choosing to have your site contact a service outside of your own hosting, so you should review ImageKit's terms of service and privacy policy on their own website before enabling it.

* **Is it on by default?** No. Image delivery stays off until you turn on the "ImageKit delivery" toggle under **FastLayer > Speed boosts > Media delivery**. FastLayer only rewrites your image URLs to ImageKit while that toggle is on and an endpoint is saved. Be aware that FastLayer still contacts your endpoint from the admin screen even when the toggle is off: once an endpoint is saved, opening the **FastLayer > Speed boosts** tab, or clicking the connection test, sends the server-side request described below before you enable the toggle.
* **What does FastLayer ask you for?** Only your ImageKit URL endpoint. FastLayer does not ask for, store, or transmit an ImageKit public key, private key, auth key, or any other account credential. Authentication and billing remain entirely between you and ImageKit.
* **What does FastLayer itself send, and when?** Only from your admin screen, and only when you act: when you click the plugin's ImageKit connection test, and when an administrator opens the **FastLayer > Speed boosts** tab. On each of those actions your WordPress server requests one image URL at the endpoint you configured. That request contains:
  * the uploads path of one of your own images (with your site's scheme and domain removed);
  * an image transformation string in the `tr` query parameter that asks ImageKit to choose the output format and quality automatically and to return a specific display width.
  FastLayer never uploads the contents of your image files to ImageKit, and these server-side requests carry no visitor or user data: no IP addresses, user agents, cookies, referrer data, WordPress user names, or e-mail addresses.
* **What happens once the toggle is on (visitors' browsers)?** When the toggle is on and an endpoint is saved, FastLayer rewrites the image URLs in your front-end pages to that endpoint. The images are then loaded by each visitor's own browser directly from ImageKit, not through your WordPress server. ImageKit therefore receives those requests straight from the browser, including the requested image path and transformation and standard request data such as the visitor's IP address and user agent (and the referring page). FastLayer does not send that data; the browser does, and ImageKit handles it under ImageKit's own privacy policy. This affects front-end page views only, never admin, AJAX, cron or REST requests.
* **How is it protected?** For the requests FastLayer itself makes, FastLayer restricts the host to ImageKit's own hosts (`imagekit.io` and its subdomains) and rejects requests to any other host, to IP addresses, and to URLs containing embedded credentials. If you enter an endpoint without a scheme, FastLayer adds `https://`. If you enter one that explicitly begins with `http://`, FastLayer will use it as written, so enter your `https://` endpoint to keep that connection encrypted. Front-end image URLs are built from whichever endpoint you save, so the same advice applies there.
* **What is stored locally?** The endpoint you enter is saved in your WordPress options and is also written into a JSON configuration file FastLayer generates at `wp-content/cache/wp-fastlayer/config.json` (or `sites/{blog_id}.json` on multisite networks). This value is deleted when you uninstall the plugin.

== Uninstall and data removal ==

* **Deactivate:** removes the `advanced-cache.php` drop-in, the `define( 'WP_CACHE', true );` line in `wp-config.php`, the marked FastLayer blocks in `.htaccess`, and the cached files. Your settings are kept.
* **Delete:** removes the plugin's options, transients, cron jobs and generated cache files, including the saved ImageKit endpoint, which is stored in your options and in the generated `wp-content/cache/wp-fastlayer/config.json` (or per-site JSON files).
* **Not removed:** WebP image files created next to your uploads are left in place.

== Screenshots ==

1. Overview: speed score, page cache status, and the safe optimizations running automatically.
2. Speed boosts: one tab per topic, with Safe, Recommended and Test first labels on each option.
3. Media delivery: CDN, ImageKit, video previews, lazy loading and WebP conversion.
4. Rules & exclusions: URLs, cookies, CSS and JavaScript that FastLayer should skip.
5. Database & tools: clean revisions, drafts, spam and transients in one place.

== Changelog ==

= 2.2.5 =
* Fix: with Minify JavaScript on, excluding a script from Delay, Defer or Async by its file path had no effect. Path, full URL and regex exclusions now work.
* Fix: cache warming could stop early, such as "7 of 25", when the cache was cleared while pages were being warmed. The new warm-up now runs to the end.

= 2.2.4 =
* Fix: Combine CSS could move a stylesheet ahead of styles that should load before it, which changed how a page looked. Files are now combined only when they load one after another.
* Fix: Combine CSS could apply print styles on screen.
* Fix: Combine JavaScript could break a script whose file did not end with a semicolon, or that had comment marks inside its text.
* Fix: when a minified or combined file cannot be saved, the original file is used. Before, it could go missing from the page.
* Fix: with ImageKit on, Elementor background slideshow images were not served from ImageKit, and a PHP warning was logged.
* Fix: Smart LCP could change unrelated class names on the main image, such as "lazyblock-hero", and break its styling.

= 2.2.3 =
* Fix: the plugin website and support links opened a page that does not exist. They now go to WordPress.org.
* Fix: with Smart Delay and Defer both on, scripts that are not delayed are now deferred, so they no longer hold up the page.
* Fix: with Async and Combine JavaScript both on, a combined file could run after a script that needs it.
* Fix: with Combine CSS or Combine JavaScript on, the homepage scan left out the combined files. It now lists each one.
* Fix: the preload hint for the main image now always asks the browser for high priority.
* Improved: when Google's shared PageSpeed limit is used up, the audit shows the steps to add your own free key and a button to the full report.

= 2.2.2 =
* Fix: with Smart LCP on, a logo or an image far down the page could be preloaded as the main image. Only the real main image is preloaded now.
* Fix: the cache warming panel stopped updating after its first check, and a paused job was labelled "never run".
* Fix: cache warming could finish with a wrong count, such as "6 of 25", when the server cut a batch short.
* Fix: the homepage scan for scripts and styles reported "0 found" as a success. It now asks for the page the same way cache warming does, and shows a warning when nothing is found.
* Fix: the critical CSS button gave no message. It now says whether the CSS was generated and what to check when it was not.
* Fix: a font embedded in a stylesheet could fill the generated critical CSS and push out the page's own rules.
* Fix: critical CSS could contain shortened selectors, mobile rules without their media query, and a last rule cut in half. Only complete rules are used now.
* Fix: Async JavaScript and Combine JavaScript turned themselves off after saving when Delay or Defer was on. The switches are now locked and say why.

= 2.2.1 =
* Fix: when Google's shared daily PageSpeed limit is used up, the speed audit now shows a clear message and a link to PageSpeed Insights instead of Google's raw quota error.
* New: define `FASTLAYER_PAGESPEED_API_KEY` in `wp-config.php` to run speed audits with your own free Google API key. The key is never saved in the database.
* Fix: Delay JavaScript could break Elementor and Backbone scripts that were added late on the page, with "Cannot read properties of undefined" errors in the browser console.
* Fix: the Clear & rebuild cache and Run first audit buttons did nothing outside the Speed boosts tab.
* Fix: the Page cache card no longer breaks its labels or pushes the Warm cache button out of the card on narrow screens, and shows why cache warming stopped.
* Fix: Warm cache and Clear & rebuild cache stopped after a few pages on hosts where WP-Cron does not run. The open admin page now keeps warming going.
* Fix: the Database tab showed an overdue automatic cleanup as "Next automated run in 2 months". It now says the run is overdue because WP-Cron is not running.
* Fix: Import settings rejected every exported settings file with "invalid file type".
* Fix: Combine JavaScript files did nothing, because footer scripts were never eligible. Scripts that load one after another are now combined, and a script that cannot be combined keeps its own place in the page.
* Fix: Combine Google Fonts now also merges the older fonts.googleapis.com/css links that Elementor prints.
* Fix: The Google Fonts preconnect hint was missing when the fonts were added late in the page, as Elementor does.
* Fix: Self-hosted Google Fonts are downloaded even when WP-Cron does not run (on PHP-FPM and LiteSpeed hosts), and cached pages are refreshed once they are.
* Fix: the Tools tab had no button to scan the homepage for scripts and styles, so the Script manager lists could not be filled.
* Fix: the Quick Setup popup said "All set" even when applying the preset failed. It now shows the error instead.
* Improved: redesigned the Quick Setup popup and the Tools tab.
* Fix: the cache warming stop message told you to click "Re-warm now", a button the Overview card does not have; both buttons now read "Warm cache".
* Fix: the "Remove HTML Whitespace" switch was ignored; with HTML minify on, whitespace was always removed. Turning it off now keeps the page's whitespace.
* Improved: the YouTube and Vimeo preview script now loads only on pages that have a video.
* Improved: "Cache for signed-in visitors" now says that editors and admins always get live pages.
* Fix: changing a setting such as "Disable oEmbeds", "Disable emojis" or "Minify JS" did not clear the page cache, so visitors kept getting the old page. Every setting that changes the page now clears it.
* Fix: if a site migration left out the cache warming table, warming failed forever; the table is now rebuilt on the next attempt.
* Improved: "Limit browser permissions" now says that it needs "Send security headers" to be on.
* Fix: with a CDN hostname set, responsive image sizes, WebP images and background images were still loaded from your own server. They now use the CDN too.
* Fix: with a CDN hostname set, the main image lost its preload and could be lazy-loaded.
* Fix: the main image was preloaded as JPG while the page showed the WebP version, so browsers downloaded it twice.
* Fix: the Script Manager ignored scripts and styles with capital letters or dots in their name, such as "jquery.fancybox".
* Fix: Async JS no longer changes scripts that other scripts or inline code depend on, which could run them in the wrong order.
* Fix: deleting an image from the Media Library left its generated WebP and placeholder files on the server. They are now deleted too.
* Fix: a WebP image you uploaded yourself could be overwritten when you later uploaded a JPG or PNG with the same name.

= 2.2.0 =
* New safe defaults: a new install starts with page cache, cache warming, compression, browser caching, native lazy loading, main-image priority and emoji script removal already on. Page caching stays off, with the reason shown, when another cache plugin is active or the needed files cannot be written. Updating keeps your saved settings.
* Changed defaults for new installs: HTML whitespace removal, Heartbeat changes, WooCommerce script changes and the WordPress hardening options (XML-RPC, security headers, query blocking, user enumeration, application passwords) now start off.
* Admin: redesigned settings with four tabs: Overview, Speed boosts, Rules & exclusions, and Database & tools. Old FastLayer admin URLs redirect to the matching tab.
* Admin: Speed boosts has one tab per topic (JavaScript, CSS, Caching choices, Media delivery, Fonts, WooCommerce), with labels such as Safe and Test first on each option.
* Admin: the Overview tab lists the optimizations that are on, lets existing sites turn on the safe ones with one click, and keeps a history of PageSpeed audit scores.
* Cache: warming runs from a background queue in limited batches. The new `fastlayer_preload_batch_size` filter changes the batch size.
* Cache: added an optional cache for signed-in visitors, off by default, with purging on logout, password or profile changes. Turn it on only when your server executes PHP files in the cache directory.
* WooCommerce: cart, checkout and account pages with translated or custom addresses are never cached.
* Fix: the Purge All Cache and Warm Cache buttons no longer end on "The link you followed has expired" when they fall back to a normal form submit.
* Privacy: the Google Fonts preconnect hint is now added only on pages that load Google Fonts, not on every page.
* Developer: added `fastlayer/v1` REST routes for administrators: `POST /purge` (url, post_id, or all), `POST /preload` and `GET /status`.
* Developer: added WP-CLI commands `rucss clear`, `ccss regenerate` and settings `get` / `set` / `export` / `import`.
* Admin: added a review notice on FastLayer screens.
* Readme: External Services now lists every third party FastLayer can contact, including Google PageSpeed Insights, Google Fonts, YouTube and Cloudflare.

= 2.1.0 =
* Developer API: added public helper functions `fastlayer_clean_domain()`, `fastlayer_clean_post()`, `fastlayer_clean_url()`, `fastlayer_get_option()`, `fastlayer_is_cacheable()` and `fastlayer_is_optimization_disabled()` (`includes/functions.php`, each `function_exists`-guarded).
* Developer API: added actions `fastlayer_before_clean_domain` / `fastlayer_after_clean_domain`, `fastlayer_before_clean_post` / `fastlayer_after_clean_post`, `fastlayer_before_clean_url` / `fastlayer_after_clean_url`, `fastlayer_after_purge_cache`, `fastlayer_preload_started` and `fastlayer_preload_completed`, and filters `fastlayer_post_purge_urls`, `fastlayer_override_donotcachepage`, `fastlayer_buffer`, `fastlayer_cache_reject_uri`, `fastlayer_cache_reject_cookies`, `fastlayer_delay_js_exclusions`, `fastlayer_rucss_safelist` and `fastlayer_cdn_reject_files`. Filters fall back to safe defaults when a callback returns the wrong type.
* Developer API: added constants `FASTLAYER_DISABLE_RUCSS` and `FASTLAYER_WHITE_LABEL`; `FASTLAYER_CACHE_DIR` can now be defined in `wp-config.php` (a value outside `wp-content/` is ignored and reported in an admin notice).
* Cache: honours `DONOTCACHEPAGE` (page cache) and `FASTLAYER_DONOTOPTIMIZE` (front-end optimization), so pages flagged by other plugins, such as checkout or membership pages, are never cached or optimized.
* Cache: added "Always Purge URLs" (wildcards supported) and "Cache Query Strings" settings, with matching cache keys in the drop-in and in the plugin.
* Admin: added a Smart Conflict Detector that warns about competing cache, minify and lazy-load plugins, a leftover foreign `advanced-cache.php`, a disabled `WP_CACHE`, PHP sessions or `no-store` headers that block caching, and contradictory settings, with one-click fixes (nonce and capability checked). Added an "Allow caching when plugins start PHP sessions" option.
* Media: the LCP image preload is now injected even after the LCP `<img>` is marked, and real `src`/`srcset` are restored when another lazy-loader left a placeholder.
* Reliability: the `advanced-cache.php` drop-in no longer calls WordPress functions that are not loaded yet at that stage, and `$_SERVER['REQUEST_URI']` is unslashed and sanitized before use.

= 2.0.0 =
* Cache Engine: added `ETag` and `Last-Modified` conditional `304 Not Modified` responses in `advanced-cache.php` (gzip-aware) and added a copyable Nginx cache directory protection & `gzip_static` snippet on the Cache screen.
* Media: added Vimeo Preview Facade (`enable_vimeo_facade`) alongside YouTube Facade for zero-request player embeds before user click.
* Fonts: added 1-click **Scan Homepage Fonts** discovery (`preload_fonts_list`) plus self-hosted Google Fonts cache stats, immediate sync, and clear actions.
* Script Manager & Bloat Cleanup: added **Scan Homepage Assets** visual handle checklist (`fastlayer_discovered_assets`) and optional WordPress bloat cleanup toggles (Disable Emojis, Disable oEmbeds, Remove Frontend jQuery Migrate, Clean `<head>` Meta Links).
* Security & Diagnostics: added Add-ons Cloudflare/Varnish Test Connection probes, RUCSS cache stats & cleanup, Dashboard Cache Engine Details card, `handle_legacy_min_asset_fallback()` self-healing fix, `JSON_HEX_TAG` speculation rules escaping, and client-side JS URL scheme/host guards.

= 1.9.0 =
* Add-ons: added dedicated Add-ons screen (`FastLayer > Add-ons`) with Cloudflare automatic cache purge sync (API token read strictly from `FASTLAYER_CF_API_TOKEN` in `wp-config.php`, never stored in the database; non-blocking 30-URL batching; optional 3-hour Development Mode toggle) and local Varnish HTTP `PURGE` proxy sync.
* Performance: added native browser Speculation Rules API support (`prefetch` conservative default, opt-in `prerender`), integrating seamlessly with WordPress 6.8+ core speculation filters while automatically stepping Instant Click aside to prevent duplicate prefetching.
* UX: added 3-step Quick Setup Onboarding Modal on first Dashboard visit (Safe Mode, Recommended Mode, or Skip) with a direct homepage verification link.
* Fix: resolved Cache Analytics purge button calling the wrong AJAX action (`fastlayer_clear_cache_ajax`), fixed Health Card CSS toggle writing a legacy font option key (`enable_local_font_display_swap`), fixed Beginner View navigation selector (`.wpfl-page-navigation`), made ImageKit respect `imagekit_auto_quality`, and added PageSpeed audit & onboarding options to `uninstall.php`.

= 1.8.0 =
* Core Web Vitals: introduced `Media_Optimizer` for full-page Native Browser Lazy Loading (keeping `src` intact for LCP/SEO, skipping the first N above-the-fold images, logos, VPI, and LCP candidates) plus legacy JS mode with full `srcset`/`sizes` deferral.
* Media: implemented runtime Iframe and HTML5 Video lazy loading (wiring previously inactive toggles), added optional YouTube Preview Facade (thumbnail + play button, zero iframe requests before click), CSS background-image lazy loading (skipping LCP hero backgrounds), and Auto Missing Image Dimensions (zero-I/O `-WxH` + bounded local file lookup, zero transients) for zero CLS.
* JavaScript: upgraded Smart JS Delay to v2 (`assets/js/delay-js.js`) with optional raw HTML `<script>` delay for analytics/marketing scripts, hard GDPR cookie-consent and `document.write()` protection, scoped `DOMContentLoaded`/`load` listener replay for delayed scripts only, and safe first non-link click replay; protected `fastlayer-instant-click`, `fastlayer-youtube-facade`, and `fastlayer-lazyload` as runtime handles.
* Fonts: added non-blocking background Self-Hosted Google Fonts (`uploads/wp-fastlayer-fonts/` via WP-Cron with `.woff2` download and `font-display: swap`), implemented Google Fonts CSS2 combining, wired Elementor eicons `font-display: swap`, and added custom `dns-prefetch` domain hints.
* CSS: upgraded Auto Critical CSS to per-template caching (`front`, `home`, `page`, `single`, `archive`, `product`, `search`) with concurrent-generation locks, fixed `>` child combinator preservation when generating sample Critical CSS, and added optional conservative RUCSS pruning for local external stylesheets (`uploads/wp-fastlayer-min/rucss/`, 500-file cap, 7-day daily GC).

= 1.7.0 =
* Performance: added optional pre-compressed Gzip page cache (`.html.gz`) written atomically alongside `.html` files and streamed directly by `advanced-cache.php` with `Content-Encoding: gzip`, `Content-Length`, and double-compression guards (`zlib.output_compression` / `ob_gzhandler`).
* Performance: added optional Separate Mobile Cache (matching `wp_is_mobile()` device detection in both the drop-in and runtime) with proxy-safe `Vary: User-Agent` and `s-maxage=0` headers, automatically active whenever ImageKit CDN is enabled.
* Performance: added optional Apache/LiteSpeed `.htaccess` Browser Caching (`mod_expires` + `Cache-Control`) and Gzip/Brotli compression (`mod_deflate` + `mod_brotli`) rules under `# BEGIN FastLayer Browser Cache`, backed up before writes, guarded on multisite subsites, removed cleanly on deactivation/uninstall, with a copyable Nginx snippet on non-Apache servers.
* Reliability: introduced a request-level Smart Purge Aggregator (deduplicates hooks per request, collapses above 100 unique URLs to a single full purge), expanded post purge scope to taxonomy terms, author archives, posts page, and pages 2–3, added menu/customizer/widget/comment-status/WooCommerce stock hooks, and added targeted re-warming of only the purged URLs.
* Fix: resolved trashed/deleted posts skipping partial cache purge, stopped plugin deactivation from re-scheduling preload batches, aligned Admin Bar single-URL purge with `Page_Cache::clear_cache_by_url()`, and ensured full cache clears remove `.html.gz` artifacts alongside `.html`.
* CLI: added `wp fastlayer cache purge-url <url>` and `wp fastlayer cache stats`.

= 1.6.0 =
* UI/UX: completely redesigned Nginx WebP delivery notice into a clean, collapsible card restricted exclusively to the Media settings screen, eliminating intrusive raw configuration code blocks across admin pages.
* Reliability: added dual-layer dismissal support (AJAX + fallback admin-post action) ensuring Nginx notices remain permanently dismissed once closed.
* Enhancement: enabled full-page HTML WebP rewriting for header logos, navbar icons, and template images outside the main post content.
* Reliability: added fail-safe deactivation cleanup — automatically purges page caches, purges host edge caches (WP Engine, SiteGround, Kinsta, LiteSpeed), removes static JSON configs, cleans minified bundles, and unlinks advanced-cache.php so deactivating never leaves a site with broken layout.
* Compatibility: built-in safe exclusions for CSS and JS combine, defer, and async optimizations — automatically protects core jQuery, Elementor frontend/page CSS, and WooCommerce checkout assets from script timing and styling breakage.

= 1.5.9 =
* Fix: restored Dark Mode / Light Mode theme switcher in admin header — resolves issue where clicking the colour scheme button failed to switch to the white/light theme.
* Enhancement: one-click instant theme toggle between Dark and Light schemes with immediate DOM synchronization and browser localStorage persistence.

= 1.5.8 =
* Fix: eliminated 504 Gateway Time-out caused by recursive asynchronous preload loopbacks exhausting PHP-FPM workers on shared hosting (e.g. SiteGround Nginx/PHP-FPM pools).
* Reliability: converted background cache warming to rely solely on safe WP-Cron scheduling and user-driven dashboard updates, preventing server worker deadlocks and ensuring administrative settings remain fast and accessible.
* Performance: reset default preload batch size to 2 URLs with a 20-second wall clock budget to prevent server load spikes and memory contention.

= 1.5.7 =
* Enhancement: Multi-Builder Auto Critical CSS Engine — expanded automatic above-the-fold critical CSS extraction to natively support all major page builders and layout frameworks: Gutenberg / Block Editor (FSE), Elementor (including Flexbox/Grid containers .e-con), Divi (.et_pb_*), WPBakery / Visual Composer (.vc_row, .vc_column, .vc_custom_*), Beaver Builder (.fl-*), Bricks (.brx-*), Oxygen (.ct-*), Spectra (.uagb-*), Kadence (.kt-*), GenerateBlocks (.gb-*), and Astra/theme layouts.
* Performance: Increased critical CSS rule extraction cap to 120 rules (up to 35 KB) to preserve full layout integrity and ensure 0 CLS and 0ms First Contentful Paint (FCP) across any active page builder.
* Enhancement: Multi-Builder LCP Hero Background image preloading — detects background images in hero sections built with Divi, Elementor containers, Beaver Builder, Bricks, Oxygen, Spectra, Kadence, and WPBakery, injecting high-priority preload hints into <head>.

= 1.5.6 =
* Enhancement: Auto-linked "Remove Unused CSS" and "Smart Unused CSS Engine (RUCSS)" directly with Non-Blocking CSS Delivery and Auto Critical CSS generation, eliminating render-blocking CSS delays and reducing unused CSS warnings in Google PageSpeed Insights.
* Performance: Enhanced Auto Critical CSS generator with WPBakery Page Builder (.vc_row, .vc_column, .vc_custom_*) and primary layout containers for instant above-the-fold paints without FOUC.
* Enhancement: Activated Non-Blocking CSS Delivery by default in the Recommended (Aggressive) performance preset.
* Reliability: Automatically invalidates and refreshes the cached critical CSS transient whenever minification or page cache is purged.

= 1.5.5 =
* Fix: Comprehensive settings JSON export and import synchronization — resolved an issue where preloaded font URLs (`preload_fonts_list`), RUCSS exclusion rules (`rucss_exclusions`), asset cleanup script/style handles (`disabled_scripts_list`, `disabled_styles_list`), typography toggles, and WordPress Heartbeat configurations were not restored during a JSON snapshot import.
* Fix: Corrected float precision handling for `imagekit_max_oversize_ratio` during settings import to prevent decimal ratio truncation.
* Enhancement: Standardized import response redirects and status notifications directly on the Import / Export hub page.

= 1.5.4 =
* Performance: overhauled CSS combine engine to safely bundle theme and builder stylesheets containing pseudo-elements and inline extras into unified cached bundles, eliminating up to 15+ render-blocking HTTP requests.
* New: Smart LCP Hero Background detector for WPBakery Page Builder and top hero containers, automatically injecting high-priority preload hints (`<link rel="preload" as="image" fetchpriority="high">`) directly into the document `<head>`.
* Enhancement: automatic `font-display: swap` enforcement on all external minified and combined stylesheets to eliminate webfont render-blocking delays.
* Enhancement: updated autonomous cache preloader with modern `Accept: image/webp` headers to ensure WebP variants are warmed for upstream CDN and reverse-proxy caches.
* New: automatic cache warming restart on cache purge/clear — whenever cache is cleared from the admin bar, settings, or dashboard, the background preloader immediately resumes warming all discovered public pages.

= 1.5.3 =
* Fix: enforce HTTPS scheme resolution on reverse-proxy and Cloudflare environments to eliminate browser Mixed Content security blocking.
* Fix: repair unquoted relative url() and @import rebasing in minified and combined stylesheets so font icons and background images load reliably.
* New: automatic background cache warming starts immediately whenever page caching or a performance preset is enabled.
* New: interactive pagination (10, 25, 50, 100 per page) and real-time search filter synchronization in the Discovered URLs inspection table.
* Enhancement: gated debug trace script output to debug mode only.
* i18n: updated translation catalog covering all current UI strings.

= 1.5.2 =
* New: dedicated Cache Analytics & Real-Time Warming dashboard (NitroPack style) with real-time coverage progress bar, KPI metrics, and live discovered URLs inspection table.
* New: real-time sequential AJAX background queue advancement so warming completes to 100% reliably without depending on WP-Cron loopback.
* New: dynamic taxonomy (categories/tags) and WooCommerce products discovery in preloader queue.
* New: fast-path for already-cached pages preventing local server loopback deadlocks.
* New: command-line control for sites that prefer the terminal. `wp fastlayer status` reports the cache, preload and WebP state; `wp fastlayer cache flush` clears the cache, the minified assets and the preload queue; `wp fastlayer cache preload` queues a warm-up; and `wp fastlayer webp convert` converts existing images in batches. The commands reuse the same code paths as the admin screens, so they cannot drift from them.
* New: a single-command regression runner (`php tests/run-all.php`) for the plugin's test suite, with WordPress-dependent tests skipped - not failed - when no WordPress install is available.
* New: a reproducible release build (`php bin/build.php`) that assembles the production archive from an explicit file list, refuses to build when the three version numbers disagree, and can verify that an archive matches the working copy byte for byte.
* Developer: page caching, cache purging, preload and WebP generation are unchanged in this release and were re-verified end to end on WordPress 7.2 with the plugin installed from the built archive.

= 1.5.1 =
* Fixed WebP images served through the PHP fallback arriving empty on PHP-FPM: the request was finished before the image body was written.
* Fixed the Smart Unused CSS (RUCSS) engine so it actually runs, and rewrote its pruning to be conservative. Stylesheets are no longer damaged: rules inside `@media`/`@supports`/`@keyframes` are kept intact, and element, attribute and combinator selectors are never dropped.
* Fixed combined stylesheets losing their images and fonts when "Combine CSS" was enabled without "Minify CSS": relative `url()` references are now always rebased for the bundle.
* Fixed cache files being written non-atomically, which could serve a half-written page to a visitor during a cache miss.
* Cache entries are only created for a fully successful `200` response that does not send `private`/`no-store` headers or a login/session cookie. Ordinary cookies such as WooCommerce's `woocommerce_recently_viewed` do not stop a page from being cached.
* The cache decision trace is no longer written to the database on every page view. It is recorded only while Debug Mode (or `WP_DEBUG`) is on.
* URLs carrying query parameters FastLayer does not recognise are no longer cached, which stops unbounded cache growth from crawlers appending arbitrary parameters. Campaign parameters (`utm_*`, `fbclid`, `gclid`, ...) are ignored when the cache key is built, so they now share one cache entry.
* HTML minification no longer removes the whitespace between two adjacent tags, which could join inline elements together.
* Minification no longer blanks a page when a processor returns an error (for example on invalid UTF-8).
* Fixed the plugin's `WP_CACHE` line never being removed on delete, and a commented-out `define( 'WP_CACHE', ... )` in `wp-config.php` now raises an admin notice instead of silently disabling page caching.
* Hardened the cache, minified-asset and WebP path checks so a sibling directory cannot match the base directory.
* The `advanced-cache.php` drop-in is now refreshed automatically after an update instead of staying on the version that was installed at activation. It is staged and renamed into place, so a concurrent request never includes a half-written file.
* Admin interface: dark mode now works. It follows your operating-system setting, changes live when the system theme changes, and can be cycled (auto / dark / light) with the new button in the plugin header.
* Admin interface: text and controls meet the WCAG AA contrast minimum. White text on the success, warning, danger and primary colours was between 2.15:1 and 4.47:1 and is now above 4.5:1, and form-field borders are visible instead of near-white on white.
* Admin interface: every custom control (toggle switches, buttons, the page list, preset cards) shows a keyboard focus ring, and heading order is correct for screen readers.
* Admin interface: the plugin screens are usable on a phone or tablet — the page list becomes a scrolling strip and wide tables scroll instead of overflowing.
* Admin interface: tab switches and buttons respect "reduce motion", and the stylesheet no longer needs hundreds of `!important` overrides to win the cascade.

= 1.5.0 =
* Added Smart Unused CSS (RUCSS) Engine: real-time HTML analysis that prunes up to 80% of unused styles for lightning-fast paints.
* Added WordPress Heartbeat Control: manage Heartbeat API frequency (60s interval or complete frontend deregistration) to reduce server CPU spikes.
* Added Asset CleanUp & Script Manager: selectively dequeue bloated scripts and styles by handle on public pages.
* Added WooCommerce Turbo Engine: eliminates cart fragments AJAX requests on non-shop pages and defers eCommerce assets.
* Enhanced Live In-Dashboard Google PageSpeed Insights Audit widget with instantaneous official REST API checks.

= 1.4.0 =
* Added Speculative Loading / Instant Click Engine with 0ms internal page navigation on pointer hover and mobile touchstart.
* Added Instant Click toggle in Cache Settings with built-in exclusion safety for admin, cart, checkout, logout, and media links.
* Added Auto Critical CSS Generator for Lighthouse 100/100, automatically isolating above-the-fold layout styles and rendering non-blocking CSS.
* Enhanced homepage critical CSS extractor with intelligent selector isolation for core headers, navigation, hero banners, and Gutenberg/Elementor blocks.

= 1.3.0 =
* Added a dedicated Fonts & Typography optimization hub for custom webfonts.
* Added Critical Webfonts Preload Hub (`<link rel="preload" as="font">`) to eliminate Lighthouse 1,100ms+ webfont delays on mobile and desktop.
* Added automatic `font-display: swap` injection for Elementor Font Awesome icons (Solid, Brands, Regular) and eicons (`fa-solid-900.woff2`, `fa-brands-400.woff2`).
* Added global `font-display: swap` enforcement across all custom `@font-face` blocks in themes and plugins.
* Added preconnect resource hints for Google Fonts (`fonts.googleapis.com` and `fonts.gstatic.com`).
* Added 1-click quick preset buttons to instantly preload Elementor Font Awesome and Eicons.
* Added optional Dashicons cleanup for non-logged-in public visitors.

= 1.2.0 =
* Added interactive visual feedback for cache actions: animated trash chomp and dynamic vacuum suction progress for Purge Cache, and turbo-charge electric energy pulse for Warm Cache (Preload).
* Added dedicated parallel AJAX endpoints for cache purging and background cache warming with real-time status updates.
* Completely redesigned all sub-pages (Cache, HTML, CSS, JS, Media, CDN, Database, and Advanced) with modern SaaS card-row layouts and iOS-style toggle controls.
* Fully overhauled CDN & ImageKit integration with step-by-step setup guide, live interactive URL preview transformer, and diagnostic cards.
* Added compact floating sticky save toolbar with frosted backdrop blur and 15px bottom margin for seamless editing across tall settings screens.
* Redesigned One-Click Performance Presets modal dialog with FastLayer-themed interactive buttons, success indicators, and direct close control.
* Modernized standalone Import/Export settings view and streamlined dashboard navigation.
* Improved accessibility with larger typography, crisp icons, and enhanced high-contrast Dark Mode across all interactive widgets.

= 1.1.0 =
* Renamed all plugin-prefixed identifiers (options, cron hooks, transients, asset handles, constants and classes) to the `fastlayer_*` naming scheme required by the WordPress.org plugin directory.
* Added automatic migration for existing installs: settings, scheduled preload jobs, transient keys and cache drop-in ownership are carried over safely, with no manual steps required.
* Combined CSS and JavaScript files are now registered through the WordPress core style and script printing APIs.
* Added extra safety checks for cache and minified-asset file writes.
* WebP rewrite directives are now cleared from the root `.htaccess` when the plugin is deactivated or uninstalled.
* Uninstall now fully removes plugin options, transients, cron jobs and cache files.

= 1.0.0 =
* Initial release.
* Added page cache, cache preload, minify options, lazy load, WebP conversion, and database optimization.

== Upgrade Notice ==

= 2.2.5 =
Fixes script exclusions by file path when Minify JavaScript is on, and cache warming that stopped early after a cache clear. No settings change.

= 2.2.4 =
Fixes pages that looked wrong or lost a script with Combine CSS or Combine JavaScript on, and ImageKit with Elementor backgrounds. No settings change.

= 2.2.3 =
Fixes the plugin's website and support links, script loading with Smart Delay and Defer, and the homepage scan when files are combined. No settings change.

= 2.2.2 =
Fixes the wrong image being preloaded, cache warming progress and counts, the homepage scan, and critical CSS generation. No settings change.

= 2.2.1 =
Fixes Delay JavaScript breaking late-loaded Elementor scripts, settings import, Combine JavaScript, Google Fonts with Elementor, admin buttons that did nothing, and cache warming that stopped on hosts without WP-Cron. Speed audits explain Google's daily limit and can use your own API key.

= 2.2.0 =
Redesigned, simpler settings, and safe optimizations that switch on by themselves for new installs. Your saved settings are kept; open the Overview tab to turn on the new safe defaults.

= 2.1.0 =
Developer release: helper functions, purge/preload hooks, cache filters, new constants, DONOTCACHEPAGE support, cache controls, and conflict detector. No settings change.

= 2.0.0 =
Major upgrade: adds 304 Not Modified ETag cache responses, Nginx static cache snippets, Vimeo preview facades, 1-click homepage font & asset scanners, WP bloat cleanup toggles, Add-ons connection tests, and security hardening.

= 1.9.0 =
Adds Cloudflare (constant-token) & Varnish cache sync add-ons, browser Speculation Rules API with WordPress 6.8+ core integration, 3-step Quick Setup onboarding modal, and 6 admin/CDN/uninstall reliability fixes.

= 1.8.0 =
Core Web Vitals upgrade: adds native lazy loading, iframe/video/bg lazy-load, YouTube facade, auto image dimensions, Delay JS v2 with click replay, local Google Fonts, DNS prefetch, per-template Critical CSS, and external RUCSS with GC.

= 1.7.0 =
Cache engine upgrade: adds optional `.html.gz` pre-compressed cache, separate mobile cache, `.htaccess` browser caching & Gzip/Brotli rules, smart partial purging with targeted re-warming, and WP-CLI cache commands. All new options default to off.

= 1.6.0 =
UI, reliability and performance update: cleaner Nginx WebP notice, full-page WebP rewriting, safer jQuery/Elementor exclusions, and fail-safe deactivation cleanup.

= 1.5.9 =
UI bugfix: restores Dark / Light theme switcher functionality in the admin settings header.

= 1.5.8 =
Critical stability fix: resolves 504 Gateway Time-out errors on shared hosting by eliminating recursive background loopback worker spawning and restoring safe WP-Cron preload scheduling.

= 1.5.7 =
Recommended update: Multi-Builder Auto Critical CSS support for Gutenberg, Elementor, Divi, WPBakery, Beaver Builder, Bricks, Oxygen, and Spectra for instant 0ms FCP and 0 CLS.

= 1.5.6 =
Performance & Core Web Vitals update: automatically pairs Unused CSS / RUCSS toggles with Auto Critical CSS and non-blocking delivery to eliminate PageSpeed Insights render-blocking stylesheet warnings.

= 1.5.5 =
Important bugfix: fixes settings restoration when importing JSON configuration snapshots, ensuring preloaded font URLs, RUCSS rules, typography settings, and Heartbeat controls are fully preserved and synchronized.

= 1.5.4 =
Major Core Web Vitals update: unblocks CSS combination across themes, adds automatic WPBakery hero background LCP preloading with WebP delivery, and enforces font-display swap on all external stylesheets.

= 1.5.3 =
Critical bugfix release: resolves HTTPS mixed content blocking on reverse proxies, repairs relative stylesheet url() rebasing, adds automatic background cache warming, and introduces table pagination.

= 1.5.2 =
Adds dedicated Cache Analytics & Real-Time Warming dashboard, NitroPack-style sequential background queue progression, taxonomy preloading, and command-line control (WP-CLI).

= 1.5.1 =
Recommended update: fixes WebP delivery on PHP-FPM, makes the unused-CSS engine safe to enable, repairs combined stylesheets, stops non-atomic cache writes and per-view database writes, and adds dark mode plus accessibility fixes to the admin UI.

= 1.5.0 =
Adds Smart Unused CSS (RUCSS), WordPress Heartbeat API Control, Asset CleanUp & Script Manager, and WooCommerce Turbo Engine.

= 1.4.0 =
Adds Speculative Loading / Instant Click for 0ms page navigation and Auto Critical CSS Generator for eliminating render-blocking stylesheets.

= 1.3.0 =
Adds dedicated Fonts & Typography optimization hub, webfont preloading, and automatic font-display: swap for Elementor, Font Awesome, and custom webfonts.

= 1.2.0 =
Major UI/UX and interactivity upgrade: adds real-time visual progress animations for cache purge and preload, completely redesigned settings sub-pages, interactive CDN & ImageKit preview, floating action bar, and performance preset enhancements.

= 1.1.0 =
This release renames the plugin's internal identifiers to meet the WordPress.org plugin directory requirements. Your settings, preload schedules and cached content are migrated automatically, so you can update normally with no manual steps.
