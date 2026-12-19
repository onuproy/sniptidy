# SnipTidy

A free, open-source code snippet manager for WordPress. Early development only. There is no installable plugin yet.

## First milestone

Saving a draft must never run it. An invalid edit must leave the last published revision unchanged. The initial PHP model holds revisions in memory. It does not parse or execute code.

Run the model checks with `php tests/drafts.php`. The example validator is a test fixture only.

Next, connect persistent revisions to a WordPress editor, validate CSS on the server, and verify page-specific output, pause and restore. A fresh login and dashboard access after repeated invalid saves are release requirements.

Contributions are welcome through issues and pull requests. Include a regression test for behavior changes. Keep all examples free of credentials and private site data.

Licensed under the GNU General Public License, version 2 or later. See [LICENSE](LICENSE).
