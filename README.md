# SnipTidy

Add CSS, HTML and text snippets to WordPress without the risk. Drafts, private preview, version history, smart placement and a one-click Emergency Stop.

- **Safe by design:** SnipTidy never runs the code you type as PHP or JavaScript. Every snippet is checked against a strict allow-list before it can be published.
- **Draft first:** saving never touches your live site until you publish.
- **Every version kept:** compare versions line by line and restore an old one in one click.
- **Emergency Stop:** pause every snippet on the site at once.
- **Automatic recovery:** failed output falls back to the last working version or pauses that snippet.

Snippet types: CSS, HTML, plain text, PHP text output (read, never executed), JavaScript DOM actions and XML (draft only).

## Requirements

WordPress 6.8 or later, PHP 8.2 or later.

## Install

Download the plugin zip, then go to Plugins > Add New > Upload Plugin in WordPress. See `readme.txt` for the full description, FAQ and changelog.

## Build

Minified admin files in `assets/` are built from the readable sources in the same folder:

```
npm install
npm run build
```

## License

GPLv2 or later. See `LICENSE`.
