=== SnipTidy ===
Contributors: onuproy01
Tags: custom css, header footer, notice bar, html, revisions
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Custom CSS and safe HTML blocks with drafts, private preview, version history, placement rules and a one-click Emergency Stop.

== Description ==

**Small site changes should not break your site.** SnipTidy gives you one tidy place for the small style and content changes every WordPress site needs: a style fix, a notice bar, a video embed, a line in the footer. Every change starts as a draft. It is checked before it can go live. And every version is kept, so you can always go back.

SnipTidy does not run PHP or JavaScript. It only adds styles, filtered HTML and plain text to your pages.

= Why SnipTidy =

* **Safe by design.** No PHP, no JavaScript. CSS is checked against a strict allow-list, HTML is filtered with wp_kses, and plain text is escaped.
* **Draft first, publish later.** Saving never touches your live site. Visitors keep seeing the live version until you publish.
* **Every version kept.** Compare any two versions line by line and restore an old one in one click.
* **One-click Emergency Stop.** Pause every item on the site at once, from any SnipTidy screen or the Dashboard.
* **Automatic recovery.** If published output fails on the server, SnipTidy restores the last working version or pauses that item, and logs it.
* **Built for WordPress.** Native admin look, works with block and classic themes, clears LiteSpeed Cache for you, and is fully translatable.

= What you can add =

* **CSS** – modern CSS with media queries, custom properties, grid, flexbox, animations and @font-face. Risky rules such as @import, script breakouts and expressions are blocked.
* **HTML** – content markup, images, tables, YouTube and Vimeo embeds, filtered with the WordPress allowed-HTML list. Scripts, event handlers and PHP tags are never allowed.
* **Plain text** – shown exactly as written, always escaped.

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

= Who can use it =

Only administrators who can edit plugins (`manage_options` and `edit_plugins`) can create, edit or publish items. Publishing CSS also needs the `edit_css` or `unfiltered_html` capability. If your site sets `DISALLOW_FILE_EDIT`, SnipTidy shows a notice and editing is disabled.

= Privacy =

SnipTidy itself does not contact any external service, does not track you and does not add credit links to your site. Images, fonts and video embeds that you add to HTML or CSS snippets load from the addresses you enter, so use HTTPS sources you trust. When LiteSpeed Cache is active, SnipTidy clears its cache after you publish, so visitors see your changes right away.

== Installation ==

1. In your WordPress admin, go to Plugins > Add New and search for "SnipTidy", or upload the plugin ZIP file.
2. Activate SnipTidy. On multisite, activate it on each site separately.
3. Go to SnipTidy > Add New, choose a language and write your snippet.
4. Choose where and when it should appear, preview it, and click Publish Draft.

== Frequently Asked Questions ==

= Can I add PHP or JavaScript? =

No. SnipTidy only outputs CSS, filtered HTML and escaped plain text. Script tags, event handlers and PHP tags are rejected before anything is published.

= I used an earlier version with PHP or JavaScript items. What happens to them? =

They stay in your library, marked "Unsupported", and they are no longer added to your pages. You can copy their content or move them to Trash.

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

= 0.2.0 =
* PHP text output, JavaScript DOM actions and XML were removed. SnipTidy now handles CSS, HTML and plain text only.
* Items saved in a removed type are kept, marked "Unsupported" and no longer shown on the site.

= 0.1.0 =
* First release on GitHub.
* Drafts, private preview at desktop, tablet and mobile size, and full version history with line-by-line compare.
* Placement rules, page conditions, schedules, folders and tags.
* Automatic recovery, Emergency Stop and a Recovery Log.
* JSON import and export of drafts.

== Upgrade Notice ==

= 0.2.0 =
PHP, JavaScript and XML items are no longer output. CSS, HTML and plain text work as before.
