# SnipTidy

A free, open-source WordPress code snippet manager in development.

## Alpha 14.6 — Recovery, theme hooks and portable drafts

Open Recovery Log and Settings from the SnipTidy menu. Review the latest 20 incidents, choose automatic rollback or pause, and set the desktop breakpoint. Duplicate or transfer a saved draft as SnipTidy JSON. Imported drafts require manual review and publication. JSON transfers can include folders and tags. Revision history and active status stay local.

For text, HTML and restricted PHP output, themes calling get_footer or get_sidebar can display a snippet before that theme area. PHP helpers now include get_bloginfo("name"), home_url(), ucfirst, lcfirst, ucwords, ltrim, rtrim and strlen. No arbitrary PHP execution.

The JavaScript interpreter can bind a selector to a const, attach a click callback or delay one supported action for up to 30 seconds. Network calls, arbitrary code, and jQuery are unsupported.

## Alpha 14.5 — JavaScript actions

Added class changes, typography, getElementById and console messages. See the examples below.

## Alpha 14.4 — Automatic recovery

On a failed live validation or caught server rendering exception, SnipTidy skips that output. The next render can use the immediately preceding valid publication if language and settings match. Otherwise the snippet pauses. Drafts remain editable. Version History records the last incident. Check cached pages separately. Browser JavaScript errors, visual mistakes, process termination and unrelated plugin errors are outside this protection.

## Alpha 14.3 — Editor and publishing QA

On a disposable single-site WordPress installation, activate SnipTidy and open **SnipTidy** in wp-admin. Administrators with both manage_options and edit_plugins can save PHP, CSS, JavaScript, HTML, XML and plain text drafts. Pick an earlier revision to restore it as a new draft. An outdated save is rejected so another editor’s changes are not silently overwritten.

**Saving never publishes a revision.** Search the library by title or language. The editor offers local suggestions, undo and redo, plus advisory syntax diagnostics for PHP, XML, CSS, JavaScript and HTML. These checks can miss errors or flag newer syntax. CSS, PHP, JS and XML checks send the current text to your own WordPress server. After a short pause, the editor requests a private recovery copy on this site. Wait for confirmation before closing. Reopen the same snippet or New draft, then choose Recover or Discard. New snippets use tab-local recovery. Save a draft before closing the tab. Stale edits recover as a new copy. Copies expire after seven days and are removed on next access.

## Review before publishing

Preview checks the editor contents against the publication rules and displays a static sample without loading the theme or third-party resources. It never writes a revision. The sample includes .article-title, .intro, .button and #wpadminbar. Test the actual page separately. Compare shows the last loaded live revision against the editor, including differences in placement and screen width. A stale publication request requires a refresh.

## Publication and recovery

- In All Snippets or the editor, switch on after saving. Use Publish draft to replace a revision that is already live. A new draft leaves the active revision untouched. Publication rechecks the saved revision server-side. Deactivate stops output. Archive and Trash also stop output and retain history. Restore returns an inactive snippet.
- CSS defaults to the header with optional footer output. Try `p { color: #125e56; }`. A single trailing `!important` is supported on allowed declarations and remains in the rendered CSS. Only validated selectors, declarations, media rules and supported resource URLs can be published. See src/Runtime.php for the exact grammar.
- Text is escaped. HTML accepts matched semantic containers, headings, lists, formatting, details and links. Use quoted class, title, aria-label, lang and dir attributes. Links accept HTTP(S), root-relative paths and fragments. Scripts, styles and event attributes are blocked. Body and footer markup requires the corresponding theme hook. Unrestricted PHP, XML and general JavaScript remain draft-only. Limited JavaScript DOM actions are supported.
- Placement belongs to each revision. Choose all public pages, the front page or a single post or page ID. Mobile and desktop use CSS media queries at a configurable breakpoint (768px by default). Hidden HTML remains in the page source. These settings do not control access.
- **Emergency stop** on the WordPress Dashboard or SnipTidy screen suspends all output. Use Deactivate on the affected record before resuming. Plugin deactivation also enables safe mode. A host can force it with `define( 'SNIPTIDY_SAFE_MODE', true );` in wp-config.php. Clear external full-page caches separately. Emergency stop affects subsequent uncached requests and does not undo changes made outside the plugin.
 Keep backups. Deactivating or deleting the plugin retains its seven per-site tables and schema option. Do not store secrets in drafts.

Target environment: WordPress 6.8+, PHP 8.2+, transactional InnoDB. Tested locally on WordPress 7.2, PHP 8.3 and MySQL 8.0. Network activation is disabled.

## Development

Run `php tests/drafts.php` for the standalone in-memory model. The plugin uses database storage independently of this model. For integration checks use a disposable WordPress install with the plugin activated. The tests create sample users, drafts and revisions, including a simulated active record.

```php
<?php
// Run from the repository root with PHP CLI only.
define( 'SNIPTIDY_TESTING', true );
require '/path/to/test-wordpress/wp-load.php';
wp_set_current_user( 1 ); // Replace with the test administrator ID.
require 'tests/integration.php';
require 'tests/history.php';
require 'tests/lifecycle.php';
require 'tests/autosave.php';
require 'tests/runtime.php';
```

Contributions are welcome. Submit a focused pull request with a regression test and omit private data. Run php tests/diagnostics.php for parser checks.

Licensed under the GNU General Public License, version 2 or later. See [LICENSE](LICENSE).

## Alpha 12 usage

For text or basic HTML, select Shortcode, save and copy the generated tag (for example, [sniptidy id="12"]). Activate separately. Alternatively, insert before or after the main content or after a numbered paragraph (1–999). No matching paragraph means no insertion. Use a standalone shortcode block for HTML.

Conditional Logic combines all selected rules. Choose audience, post type, excluded IDs and an optional time window in the site time zone. Start is inclusive, end exclusive. Keep private data out of snippets. Shared caches can serve a prior audience or schedule. Configure cache variations or bypass caching for affected pages. Publishing requests LiteSpeed invalidation of the homepage or specific permalink. It does not clear all site caches.

For HTML templates missing standard theme hooks, CSS fallback is limited to complete, uncompressed, non-streamed WordPress HTML responses below 2 MiB with recognizable head and body closing tags. It cannot alter static pages served outside WordPress. Test on staging before deploying.
## JavaScript DOM actions

Select JS, use Footer or Body Start, and test the private preview. Save and activate separately. Example for the sample article:

```js
document.querySelector(".article-title").textContent = "Hello";
document.querySelector(".article-title").style.color = "#075e54";
```

Alpha 14.5 supports document.querySelector(".intro") and document.getElementById("headline"). Use classList.add/remove/toggle with a single class token or assign style.fontSize (1–200px), style.fontWeight (100–900 in hundreds) and style.textAlign (left, right, center, start, end). Full-line // comments are ignored. console.log accepts one double-quoted message visible to visitors in their browser console. Do not include secrets.

Example for Private Preview:

```js
document.querySelector(".intro").style.fontSize = "18px";
document.querySelector(".intro").style.fontWeight = "700";
document.querySelector(".intro").classList.add("highlight");
```

SnipTidy parses up to 20 actions, one per line (1024 bytes each). Use double-quoted JSON strings. It renders fixed JS with the parsed data, never the raw draft. Only a single class or ID is supported. The first matching heading, p, span, strong, em, small, li, div, section or article is eligible. Nested elements block text replacement. HTML is literal text. Color and backgroundColor on style accept #RRGGBB. Missing targets, admin bar, forms and editable regions are skipped. Device width is checked once when the DOM is ready. Changes on a loaded page require reloading. The theme must call the chosen hook and site policies must allow the generated inline script. General JS programs and XML stay draft-only. PHP supports limited text output. The sample is sandboxed without same-origin access.
## Alpha 14

XML remains draft-only. PHP checks parse syntax and flag some duplicate names without executing the code. A failed PHP check offers a previously checked revision when available. Restore copies that revision into a new draft. This does not recover runtime crashes. For legacy drafts only the most recent three eligible pending revisions are inspected. Copy Live to Draft also preserves the previous draft in history.

The sample preview supports Fit, Desktop, Tablet and Mobile. Original resets the sample to its default appearance, not the production site. CSS, JS, HTML, PHP and XML diagnostics send draft content to this WordPress installation.

## Alpha 14.2 — Limited PHP output

Try `<?php echo "Hello World";` in Private PHP Test. It renders an isolated sample before publication. The sample ignores audience, date and page filters. Test those on staging. Save Draft, then enable Live Output separately. The text interpreter accepts quoted strings, local assignments, concatenation, echo, print, trim, strtoupper and strtolower. Input is limited to 16 KiB and intermediate strings to a cumulative 64 KiB. Output is escaped. Arbitrary PHP, WordPress hooks and user functions cannot run. Static syntax checks alone do not establish eligibility for publication.

Use body start, footer, before or after content, after a paragraph or a shortcode. Select site, front page or a post/page ID, audience, content type, exclusions, dates and width. Screen width controls visibility only. Avoid shared page caches for audience-specific output.
Emergency shortcut for administrators: open /wp-admin/index.php#sniptidy-safe-mode and confirm Emergency Stop. Visiting the URL alone never changes site state. PHP remains a restricted interpreter.
Build from plugin root with npm install --no-save esbuild@0.25.12 then node tests/build.js.
