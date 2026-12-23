=== SnipTidy ===
Contributors: onuproy01
Tags: snippets, custom css, header footer, html, code
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.1.0-beta.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add CSS, HTML and text snippets without the risk. Drafts, private preview, version history, smart placement and a one-click Emergency Stop.

== Description ==

**Small site changes should not break your site.** SnipTidy gives you one tidy place for the little things every WordPress site needs: a style fix, a notice bar, a video embed, a line in the footer. Every change starts as a draft. It is checked before it can go live. And every version is kept, so you can always go back.

= Why SnipTidy =

* **Safe by design.** SnipTidy never runs the code you type as PHP or JavaScript. Every snippet is checked against a strict allow-list before it can be published.
* **Draft first, publish later.** Saving never touches your live site. Visitors keep seeing the live version until you publish.
* **Every version kept.** Compare any two versions line by line and restore an old one in one click.
* **One-click Emergency Stop.** Pause every snippet on the site at once, from any SnipTidy screen or the Dashboard.
* **Automatic recovery.** If published output fails on the server, SnipTidy restores the last working version or pauses that snippet, and logs it.
* **Built for WordPress.** Native admin look, works with block and classic themes, clears LiteSpeed Cache for you, and is fully translatable.

= Snippet types =

* **CSS** – modern CSS with media queries, custom properties, grid, flexbox, animations and @font-face. Risky rules such as @import, script breakouts and expressions are blocked.
* **HTML** – content markup, images, tables, YouTube and Vimeo embeds. Scripts and event handlers are never allowed.
* **Plain text** – shown exactly as written.
* **PHP text output** – a small, safe interpreter for simple dynamic text such as the site name or a copyright line. Your PHP is read, never executed.
* **JavaScript DOM actions** – simple page changes such as setting text, toggling a class or changing a colour, one action per line. Your lines become data for a fixed, built-in script.
* **XML** – draft-only storage with syntax checks.

= A smart editor =

* Syntax highlighting, line numbers and live error checks as you type, with the exact line and a plain-language fix.
* Suggestions (Ctrl + Space) for CSS properties and values.
* Undo, redo and Save Draft keyboard shortcuts.
* A private recovery copy keeps unsaved edits if your browser closes.
* Two people editing the same snippet cannot overwrite each other.

= Private preview and version history =

* Preview any draft privately in a sandboxed window at desktop, tablet and mobile size. Your site is not changed.
* Compare the live version, the editor and any saved version side by side, settings and code.
* Restore an older version as a new draft, or copy the live version back to the editor.

= Placement and conditional logic =

* **Insert At:** Site Head (<head>), after the body opens, footer, before or after the post content, after a chosen paragraph, theme footer and sidebar hooks, or anywhere with the [sniptidy] shortcode.
* **Show On:** the whole site, the front page, or one chosen page or post.
* **Screen Width:** all screens, desktop only or mobile only, with your own breakpoint.
* **Audience:** everyone, logged-in users or guests.
* **Content Type:** pages only or posts only, and exclude chosen pages or posts.
* **Schedule:** start and end date and time in your site time zone.
* Clear warnings when a rule can never match, so nothing fails silently.

= Organise and move =

* Library with status tabs (Draft, Active, Inactive, Archived, Trash), search, language filter and sort.
* Folders and tags for each snippet, plus Duplicate.
* Bulk Turn Off, Archive and Trash.
* Export any snippet as JSON and import it on another site. Imported snippets start as drafts and stay off until you publish them.

= Safety tools =

* **Emergency Stop** on every SnipTidy screen and as a Dashboard widget. Resume brings everything back.
* **Safe mode without logging in:** add `define( 'SNIPTIDY_SAFE_MODE', true );` to wp-config.php.
* **Recovery Log** lists every automatic restore or pause.
* Archive and Trash keep old snippets out of the way without losing them.

= Coming next =

SnipTidy 1.0 focuses on safe snippets. These are planned for later versions:

* Advanced PHP snippets for hooks and functions, with error protection.
* Advanced JavaScript beyond DOM actions.
* More HTML elements and CSS features.
* More conditional logic rules, such as user role, URL and post category.

Have an idea? Post it in the support forum.

= Who can use it =

Only administrators who can edit plugins (`manage_options` and `edit_plugins`) can create, edit or publish snippets. Publishing CSS also needs the `edit_css` or `unfiltered_html` capability. If your site sets `DISALLOW_FILE_EDIT`, SnipTidy shows a notice and editing is disabled.

= Privacy =

SnipTidy itself does not contact any external service, does not track you and does not add credit links to your site. Images, fonts and video embeds that you add to HTML or CSS snippets load from the addresses you enter, so use HTTPS sources you trust. When LiteSpeed Cache is active, SnipTidy clears its cache after you publish, so visitors see your changes right away.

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

1. Snippet library with status tabs, filters, folders, tags and bulk actions.
2. Smart editor with live error checks, Live Output panel and placement rules.
3. Conditional logic: screen width, audience, content type and schedule.
4. Private preview at desktop, tablet and mobile size. Your site is not changed.
5. Compare versions, settings and code, before you restore or publish.

== Changelog ==

= 0.1.0-beta.2 =
* Security: CSS that pairs attribute-value selectors with url() is now refused across the whole stylesheet, including @keyframes and @container. unicode-range only works with fonts on your own site. More script-library data attributes are blocked.
* Turning a snippet back on restores its last live version. A newer draft stays a draft until you publish it.
* Import shows a clear, specific error on the Import page.
* PHP checks list every unsupported line, not only the first, and blocked functions are shown in red.
* JavaScript actions that find no supported element now say so in the browser console.
* Before Theme Footer and Before Sidebar stay disabled on block themes.

= 0.1.0-beta.1 =
* Feature freeze release candidate track. See CHANGELOG-beta1.md in the source repository for the full list.
* Added uninstall cleanup, direct-access guards, input sanitizing and a single version constant.
* Security: closed an inline-style url() entity bypass, blocked CSS attribute-selector data leaks and framework directive attributes.
* Performance: validation verdicts and rendered output are cached per revision.
* Usability: clearer error messages, a visible resume notice, an Emergency Stop Dashboard widget you can hide, and a better mobile editor order.

= 0.1.0-alpha.14.6.7 =
* Corrected PHP text cache eligibility and added staging documentation.

== Upgrade Notice ==

= 0.1.0-beta.2 =
Security and usability fixes from live release testing.

= 0.1.0-beta.1 =
Beta release. Back up your database before updating.
