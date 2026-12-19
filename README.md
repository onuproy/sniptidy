# SnipTidy

A free, open-source WordPress code snippet manager in development.

## Draft-only alpha

On a disposable single-site WordPress installation, activate SnipTidy and open **SnipTidy** in wp-admin. Administrators with both manage_options and edit_plugins can save PHP, CSS, JavaScript, HTML, XML and plain text drafts. Pick an earlier revision to restore it as a new draft. An outdated save is rejected so another editor’s changes are not silently overwritten.

**This build does not execute or publish snippets.** Search the library by title or language. The editor offers local suggestions, undo and redo, plus advisory syntax diagnostics for PHP, XML, CSS, JavaScript and HTML. These checks can miss errors or flag newer syntax. PHP and XML checks send the current text to your own WordPress server. Automatic recovery, scheduling and autosave are not yet available. Keep backups. Deactivating or deleting the plugin retains its seven per-site tables and schema option. Do not store secrets in drafts.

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
```

Contributions are welcome. Submit a focused pull request with a regression test and omit private data. Run php tests/diagnostics.php for parser checks. The next milestone covers autosave and recovery.

Licensed under the GNU General Public License, version 2 or later. See [LICENSE](LICENSE).
