=== Lumena Starter ===
Tags: starter sites, demo import, block theme, site editor, onboarding
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.3.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

One-click starter sites for the Lumena theme, with a clean undo, and export of any site as a new starter.

== Description ==

Lumena Starter adds Appearance > Starter Sites. Pick a starter and click Import: the plugin creates the pages, the images, the navigation menu, sets the home page and the posts page, applies the starter colors (a theme style variation) and installs its fonts.

* Existing content is never edited or deleted: a starter only adds new items.
* Every changed setting is saved first, so "Remove starter" can put it back.
* Remove moves the starter pages and menu to the trash and deletes its images from the media library. Pages you edited after the import, and images used elsewhere, are kept.
* Fonts are installed in the WordPress Font Library and served from the site (no requests to external font services). They are activated for headings and body text, and removed with the starter.
* Pages are built from theme patterns and plain block markup, so they are fully editable blocks.
* Optional plugins: sections that need a plugin (for example the hero slider of Lumena Blocks) can fall back to a simpler pattern when the plugin is not active.

= Export a site as a starter =

Prepare a site, then open Appearance > Starter Sites > "Export this site as a starter". Choose the pages (the pages in the current menu, the home page and the posts page are preselected) and download a zip with:

* the pages, with their templates and featured images, as block markup;
* optionally the latest blog posts, with date, excerpt, categories, tags and featured image;
* the images they use, copied into `media/`;
* the menu (links to exported pages), the home page and the posts page;
* optionally the global styles (`styles.json`), the installed fonts they use (`fonts/`) and the site tagline.

IDs and URLs are replaced with tokens, so the starter works on any site. Unzip the folder into a `starters/` folder and it appears in the list. Add a 1200x900 `screenshot.png` for the preview; `export-notes.txt` lists what to check. Only export images and fonts whose license allows redistribution. Comments, forms and content from other plugins are not exported, and only page links of the menu are kept.

= WP-CLI =

    wp lumena-starter list
    wp lumena-starter import studio
    wp lumena-starter remove
    wp lumena-starter export --title="Bakery" --dir=wp-content/plugins/lumena-starter/starters [--pages=12,14] [--posts=10] [--no-styles] [--no-tagline] [--zip]

== Starter format ==

Each starter is a folder inside `starters/` (other plugins can add folders with the `lumena_starter_directories` filter):

    starters/<slug>/starter.json    definition
    starters/<slug>/screenshot.png  preview, 1200x900
    starters/<slug>/content/*.html  block markup used by the pages
    starters/<slug>/media/*         images imported into the media library
    starters/<slug>/fonts/*.woff2   font files installed into the Font Library
    starters/<slug>/styles.json     optional global styles (title, settings, styles)

`starter.json` fields:

* `title`, `description`, `order`
* `theme` – theme slug required to import (default `lumena`)
* `plugins` – recommended plugin files, shown as a hint when inactive
* `styleVariation` – file name in the theme `styles/` folder, `default` for the theme defaults, or omit to leave the colors unchanged
* `styles` – name of a global styles file in the starter folder; it replaces `styleVariation`
* `fonts` – list of `{ "name", "slug", "fallback", "use", "faces" }`. `use` is `headings`, `body` or empty (installed only); `faces` is a list of `{ "file", "weight", "style" }`, with `weight` like `400` or `100 900` for variable fonts
* `media` – list of `{ "key", "file", "title", "alt" }`
* `pages` – list of `{ "key", "title", "slug", "template", "featuredImage", "content" }`. `content` entries are `"pattern:<name>"`, `"file:<name>.html"` or `{ "pattern": "<name>", "fallback": "<name>" }`
* `posts` – list of `{ "key", "title", "slug", "date", "excerpt", "categories", "tags", "featuredImage", "content" }`. Missing categories and tags are created (and deleted on removal when no longer used). A post that already exists with the same slug and title, such as "Hello world!", is not duplicated
* `frontPage`, `postsPage` – page keys
* `menu` – page keys, in order
* `options` – `blogdescription` and `posts_per_page` only

Tokens available in content files: `{{media:<key>}}` (URL), `{{media-id:<key>}}`, `{{page:<key>}}` (URL), `{{page-id:<key>}}`, `{{post:<key>}}` (URL), `{{post-id:<key>}}`, `{{site-name}}`.

== Changelog ==

= 1.3.1 =
* Changed: the Studio starter needs the Lumena Blocks plugin, which replaces Lumena Slider.

= 1.3.0 =
* New: blog posts in starters and in the export, with date, excerpt, categories, tags and featured image.
* New: featured images of pages are exported and imported.

= 1.2.0 =
* New: export the current site as a starter (zip download or `wp lumena-starter export`), with pages, images, menu, global styles, fonts and tagline.
* New: starters can include their own global styles file (`styles`).

= 1.1.0 =
* New: starters can install fonts into the Font Library and use them for headings and body text. The Atelier starter uses Vollkorn and Ysabeau Office.

= 1.0.0 =
* Initial release with the Studio and Atelier starters.

== Resources ==

The Studio artwork image (starters/studio/media/studio-artwork.jpg) and the starter screenshots were created by the plugin authors and are released under the GPLv2 or later.

Vollkorn Font (starters/atelier/fonts)
Copyright (c) 2005-2018, Friedrich Althausen
License: SIL Open Font License, 1.1, https://opensource.org/licenses/OFL-1.1
Reference: https://github.com/FAlthausen/Vollkorn-Typeface
Source: https://fonts.google.com/specimen/Vollkorn

Ysabeau Office Font (starters/atelier/fonts)
Copyright The Ysabeau Project Authors
License: SIL Open Font License, 1.1, https://opensource.org/licenses/OFL-1.1
Reference: https://github.com/CatharsisFonts/Ysabeau
Source: https://fonts.google.com/specimen/Ysabeau+Office
