=== ArtPress ===

Contributors: Maksym Rutkovskyi
Requires at least: 6.1
Tested up to: 6.7
Requires PHP: 8.0
Stable tag: 1.6.1
License: GNU General Public License v2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A modern blog-focused WordPress theme with a clean, minimal design.

== Description ==

ArtPress is a lightweight WordPress theme designed for blogs and creative content. It features a clean layout with a focus on readability and performance.

= Features =

* Fully responsive design for mobile, tablet, and desktop
* Responsive header with mobile navigation menu
* Blog listing with sidebar layout
* Single post template with featured images
* Newsletter subscribe section
* Sidebar with Categories and Tag Cloud widgets
* Pagination support
* Ad slots between posts on the home page, archives and search (Advanced Ads shortcodes or any ad code)
* Custom code snippets (analytics, CSS/JS fixes) at the start/end of <head> or <body>
* Translation-ready

== Installation ==

1. In your WordPress admin, go to "Appearance > Themes > Add New".
2. Click "Upload Theme" and select the `artpress.zip` file.
3. Click "Install Now", then activate the theme.

Alternatively, extract the `artpress` folder into `/wp-content/themes/` and activate it from "Appearance > Themes".

== Frequently Asked Questions ==

= Does this theme support menus? =

Yes. The theme supports 4 menu locations:

* Primary Menu — main header navigation
* Footer Menu — footer links
* Footer Categories — footer category links
* Footer Legal — footer legal/policy links

Go to "Appearance > Menus" to create and assign menus to these locations.

= Does this theme support widgets? =

Yes. The theme includes a sidebar widget area. Go to "Appearance > Widgets" to add widgets such as categories or tag cloud.

= How do I add a newsletter subscribe section? =

The newsletter subscribe section is included in the footer by default. Submissions are handled by the theme and delivered to the site owner's admin email.

== Changelog ==

= 1.6.1 =
* WebMCP: search and newsletter forms work as agent tools (subscribing still needs the reader's click)
* Origin trial token setting enables WebMCP for Chrome visitors and Lighthouse audits

= 1.6.0 =
* WebMCP: read-only tools for in-browser AI agents (search, latest articles, categories, read article), off by default

= 1.5.0 =
* New ArtPress → Custom Code settings: add separate JS, CSS or HTML snippets (analytics, quick fixes)
* Each snippet can be placed at the start or end of <head> or <body> and switched on or off

= 1.4.1 =
* Fix empty ad slots between posts (AdSense "No slot size for availableWidth=0")

= 1.4.0 =
* Ad slots between posts on the home page, category and tag archives (optionally author/date archives and search)
* New ArtPress → Ads settings: page types, every N posts, max slots per page and ad code
* Works with Advanced Ads Manual Placement shortcodes, AdSense or any HTML/JS

= 1.3.0 =
* Added author byline and updated date
* Added breadcrumbs
* Faster first image on category pages

= 1.2.2 =
* Translated reading time "min" (Ukrainian: хв)

= 1.2.1 =
* Fixed reading time always showing 1 min for Ukrainian posts

= 1.2.0 =
* Added theme updates from GitHub Releases
* Fixed YouTube embeds overflowing on mobile

= 1.0.5 =
* Added Ukrainian and Spanish translations
* Added Node.js-based i18n build scripts (wp-pot, gettext-parser)

= 1.0.4 =
* Added reading progress bar
* Added share buttons with admin toggle

= 1.0.3 =
* Added search widget styling
* Disabled Gutenberg per-block inline styles
* Dynamic page titles for search, category, tag, and archive pages

= 1.0.2 =
* Improved accessibility
* Added support for title tag
* Added theme screenshot
* Updated license to GPL-2.0-or-later

= 1.0.1 =
* Added header navigation with mobile menu
* Added single post template with featured images
* Added sidebar with category and tag widgets
* Added pagination
* Added newsletter subscribe section
* Fixed footer contrast
* Added index page title

= 1.0.0 =
* Initial release

== Copyright ==

ArtPress WordPress Theme, Copyright 2026 Maksym Rutkovskyi.
ArtPress is distributed under the terms of the GNU GPL v2 or later.

= Resources =

* Roboto font, Copyright Christian Robertson, licensed under the Apache License Version 2.0.
* Font Awesome Free, Copyright Fonticons Inc., licensed under the SIL Open Font License 1.1 (icons) and MIT License (code).
