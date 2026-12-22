=== SnipTidy ===
Contributors: onuproy01
Tags: snippets, custom css, header footer, html, code
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.1.0-beta.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Safe, versioned CSS, HTML and text snippets with drafts, private preview, placement rules and one-click Emergency Stop.

== Description ==

SnipTidy gives you one tidy place for the small changes every site needs: a style fix, a notice bar, a tracking-free embed or a line of text in the footer. Every change starts as a draft, gets checked before it can go live, and keeps a full version history.

SnipTidy is built for safety first. It never runs your code as PHP or JavaScript. Each snippet is checked against a strict allow-list before it can be published, so a typo cannot break your site.

= Snippet types =

* **CSS** – modern CSS with media queries, custom properties, grid, flexbox, animations and @font-face. Dangerous constructs such as @import, script breakouts and expressions are blocked.
* **HTML** – common content markup, images, tables, YouTube and Vimeo embeds. Scripts and event handlers are never allowed.
* **Text** – plain text that is always shown exactly as written.
* **PHP text output** – a small, safe interpreter for simple text output such as the site name or a formatted line. PHP code is never executed.
* **DOM actions** – simple page changes such as setting text, toggling a class or changing a colour, written as short action lines. Your text is turned into data for a fixed, built-in script.
* **XML** – draft-only storage with syntax checking.

= Drafts, preview and versions =

* Save drafts at any time. Saving never changes your live site.
* Publish when you are ready. The live version stays in place until you publish a new one.
* Preview any draft privately in a sandboxed window at desktop, tablet and mobile size.
* Compare any two versions and restore an older one as a new draft, with or without its settings.
* A private recovery copy keeps unsaved edits if your browser closes.
* Two people editing the same snippet cannot overwrite each other.

= Placement and conditions =

* Insert in the page head, after the body opens, in the footer, before or after the content, after a chosen paragraph, or with a shortcode.
* Show on the whole site, the front page or a chosen page or post.
* Show on all screens, desktop only or mobile only, with your own breakpoint.
* Show to everyone, logged-in users only or guests only.
* Limit to pages or posts, exclude chosen IDs and schedule a start and end time in your site's time zone.
* Clear warnings when rules can never match.

= Safety tools =

* **Emergency Stop** pauses all snippet output across the site with one click. Resume brings it back.
* Add `define( 'SNIPTIDY_SAFE_MODE', true );` to wp-config.php to pause all output without logging in.
* Archive and Trash keep old snippets out of the way without losing them.
* Import and export snippets as JSON files. Imported snippets start inactive.

= Who can use it =

Only administrators who can edit plugins (`manage_options` and `edit_plugins`) can create, edit or publish snippets. If your site sets `DISALLOW_FILE_EDIT`, SnipTidy shows a notice and editing is disabled.

= Privacy =

SnipTidy itself does not contact any external service, does not track you and does not add credit links to your site. Images, fonts and video embeds that you add to HTML or CSS snippets load from the addresses you enter, so use HTTPS sources you trust. It clears the LiteSpeed Cache automatically when that plugin is active, so visitors see your changes right away.

== Installation ==

1. In your WordPress admin, go to Plugins > Add New and search for "SnipTidy", or upload the plugin ZIP file.
2. Activate SnipTidy. On multisite, activate it on each site separately.
3. Go to SnipTidy > Add New, choose a language and write your snippet.
4. Choose where and when it should appear, preview it, and click Publish Draft.

== Frequently Asked Questions ==

= Does SnipTidy run my PHP or JavaScript code? =

No. SnipTidy never executes code you type. "PHP text output" snippets are read by a small built-in interpreter that only understands echo, print, quoted text, simple variables and a few text functions, and the result is always escaped. "DOM actions" are converted to data and run by a fixed script that ships with the plugin. If you need to run real PHP hooks or custom JavaScript, use a plugin built for that purpose.

= Does saving a draft change my live site? =

No. Your visitors keep seeing the live version until you publish the draft.

= A snippet broke my layout. How do I recover? =

Click Emergency Stop at the top of any SnipTidy screen to pause all output, then fix or switch off the snippet and click Resume. If you cannot reach the admin area, add `define( 'SNIPTIDY_SAFE_MODE', true );` to wp-config.php.

= Why does my snippet not appear on a page? =

Check the rules summary under the snippet title and any warnings in the Live Output panel. Some themes or page templates do not run the WordPress hooks that a position needs. Block themes, for example, do not run the "Before Theme Footer" and "Before Sidebar" positions.

= I use a page cache. Will visitors see my changes? =

SnipTidy purges LiteSpeed Cache automatically. For other caching plugins, clear the cache after publishing. Audience and schedule rules depend on fresh pages, so avoid long cache times for pages that use them.

= What happens when I deactivate or delete the plugin? =

Deactivating pauses all snippet output and keeps your snippets. When you activate the plugin again, a notice on the Plugins screen reminds you to press Resume. Deleting the plugin (Plugins > Delete) removes its seven database tables, settings and scheduled tasks.

= Does it work with multisite? =

Yes, but activate it on each site separately. Network activation is not supported.

= Where is the source of the minified files? =

Every minified file ships with its readable source in the assets folder. editor.min.js is built from admin.js, review.js and autosave.js. To rebuild, run `npm install` and then `npm run build` (or `node build.js`) in the plugin folder.

== Screenshots ==

1. The snippet library with status tabs, language filter and bulk actions.
2. The editor with live checks, version history and the Live Output panel.
3. Placement, screen width, audience, content type and schedule rules.
4. Private preview at desktop, tablet and mobile size.
5. Compare two versions before restoring an older draft.

== Changelog ==

= 0.1.0-beta.1 =
* Feature freeze release candidate track. See CHANGELOG.md in the source repository for the full list.
* Added uninstall cleanup, direct-access guards, input sanitizing and a single version constant.
* Security: closed an inline-style url() entity bypass, blocked CSS attribute-selector data leaks and framework directive attributes.
* Performance: validation verdicts and rendered output are cached per revision.
* Usability: clearer error messages, a visible resume notice, a dismissible Dashboard panel and a better mobile editor order.

= 0.1.0-alpha.14.6.7 =
* Corrected PHP text cache eligibility and added staging documentation.

== Upgrade Notice ==

= 0.1.0-beta.1 =
Beta release. Back up your database before updating.
