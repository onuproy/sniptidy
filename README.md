# SnipTidy

A free, open-source WordPress code snippet manager in development.

## Alpha 10 — snippet IDs, direct editing and CSS priority

On a disposable single-site WordPress installation, activate SnipTidy and open **SnipTidy** in wp-admin. Administrators with both manage_options and edit_plugins can save PHP, CSS, JavaScript, HTML, XML and plain text drafts. Pick an earlier revision to restore it as a new draft. An outdated save is rejected so another editor’s changes are not silently overwritten.

**Saving never publishes a revision.** Search the library by title or language. The editor offers local suggestions, undo and redo, plus advisory syntax diagnostics for PHP, XML, CSS, JavaScript and HTML. These checks can miss errors or flag newer syntax. CSS, PHP and XML checks send the current text to your own WordPress server. After a two-second pause, the editor requests a private recovery copy on this site. Wait for confirmation before closing. Reopen the same snippet or New draft, then choose Recover or Discard. Unsaved new snippets share one recovery slot per user and site. Stale edits recover as a new copy. Copies expire after seven days and are removed on next access.

## Review before publishing

Preview checks the editor contents against the publication rules and displays a static sample without loading the theme or third-party resources. It never writes a revision. The sample includes .article-title, .intro, .button and #wpadminbar. Test the actual page separately. Compare shows the last loaded live revision against the editor, including differences in placement and screen width. A stale publication request requires a refresh.

## Publication and recovery

- In All Snippets or the editor, switch on after saving. Use Publish draft to replace a revision that is already live. A new draft leaves the active revision untouched. Publication rechecks the saved revision server-side. Deactivate stops output. Archive and Trash also stop output and retain history. Restore returns an inactive snippet.
- CSS defaults to the header with optional footer output. Try `p { color: #125e56; }`. A single trailing `!important` is supported on allowed declarations and remains in the rendered CSS. Only simple tag, class, ID and descendant selectors with a small set of formatting properties are supported. No external URLs or at-rules. See src/Runtime.php for the exact grammar.
- Text is escaped. Body-start or footer HTML supports only strong, em, b, i, span, code, small, p and br with no attributes. The theme needs wp_head and the selected wp_body_open or wp_footer hook. PHP, JS and XML remain draft-only.
- Placement belongs to each revision. Choose all public pages, the front page or a single post or page ID. Mobile and desktop use CSS media queries at 768px. Hidden HTML remains in the page source. These settings do not control access.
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
