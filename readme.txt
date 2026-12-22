=== SnipTidy ===
Tags: snippets, css, shortcode, code editor
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.1.0-alpha.14.6.7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Save snippet drafts, compare revisions and publish validated output to selected WordPress pages.

== Description ==

SnipTidy keeps the version visitors see separate from your draft. Choose a placement and audience, compare revisions and publish when ready. Use a shortcode to place supported output inside a post.

This alpha is intended for staging. Back up your database before testing.

* CSS and HTML use restricted syntax. Text is escaped.
* PHP mode interprets a small set of text expressions. It does not run arbitrary PHP.
* JavaScript mode converts supported statements to predefined browser actions. XML is draft only.
* The isolated preview uses sample content and blocks external images and fonts. Verify theme hooks and cached pages separately.

== Installation ==

1. Upload the sniptidy directory to wp-content/plugins or use Plugins > Add New > Upload Plugin.
2. Activate SnipTidy on a staging site. Open SnipTidy > Add New with an account that has manage_options and edit_plugins.
3. Choose CSS and enter `p { color: #075e54; }`. Set the target to a test page.
4. Save Draft, preview, then enable Live Output. Check the page in a separate browser. Turn off the snippet when done.

== Frequently Asked Questions ==

= Why do visitors still see my old code? =

Saving a draft leaves the live revision unchanged. Publish the saved draft or turn off Live Output. Clear any external page cache and check again.

= What happens during recovery? =

Emergency Stop suspends output. Review the Recovery Log and disable affected snippets before resuming. To force safe mode, add `define( 'SNIPTIDY_SAFE_MODE', true );` in wp-config.php before WordPress loads. Automatic recovery handles certain server output failures. It cannot detect visual mistakes or browser errors.

= What data is stored? =

Drafts, recovery copies, revisions, labels, settings and incident records are stored on your site. Avoid secrets. Deactivation and deletion retain stored data. Review JSON exports before sharing. Screen targeting controls visibility and does not protect private content.

= How do I rebuild the bundled assets? =

The assets directory contains unminified sources. With Node.js and esbuild available, run `node build.js` in the plugin directory. The build script lists source files in bundle order.

== Changelog ==

= 0.1.0-alpha.14.6.7 =
* Corrected PHP text cache eligibility and added staging documentation.

= 0.1.0-alpha.14.6.6 =
* Added section navigation, improved error positions and shared CSS compaction with preview.
