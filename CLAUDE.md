# CLAUDE.md

Guidance for Claude Code when working in this repository. Human-oriented docs live in `README.md`.

## Project Overview

ArtPress is a classic (non-block) WordPress theme for blogs. Vite bundles assets, Tailwind CSS v4 styles them, and front-end code is TypeScript. Minimum targets: **WordPress 6.1, PHP 8.0** — don't use PHP 8.1+ syntax (enums, readonly, `never`, first-class callables, `new` in initializers) in theme code.

Release version lives **only** in the `Version:` header of `style.css` (zip name, asset `?ver=`, release tag all read it). `package.json` has no version.

## Commands

| Task | Command |
|---|---|
| Dev server (HMR) | `npm run dev` (deletes `dist/.vite/manifest.json` → theme switches to dev mode) |
| Production build | `npm run build` |
| TS type-check | `npm run typecheck` |
| PHP lint (WPCS security) | `composer lint` / `vendor/bin/phpcs` (`composer lint:fix` for phpcbf) |
| PHP tests | `composer test` / `vendor/bin/phpunit` (single: `vendor/bin/phpunit --filter SearchHookTest`) |
| All checks | `make check` |
| Theme zip | `make zip` → `artpress-<version>.zip` |
| Translations | `npm run i18n` (pot → sync po → compile mo) |

**This machine has no host PHP/Composer/make/zip.** Run PHP tooling via Docker:

```bash
docker run --rm -u $(id -u):$(id -g) -v "$PWD":/app -w /app -e COMPOSER_HOME=/tmp/c composer:2 install
docker run --rm -u $(id -u):$(id -g) -v "$PWD":/app -w /app php:8.3-cli vendor/bin/phpcs
docker run --rm -u $(id -u):$(id -g) -v "$PWD":/app -w /app php:8.3-cli vendor/bin/phpunit
```

Use `php:8.0-cli` to verify the minimum PHP version. For `make zip`, use a `node:22` container and `apt-get install zip make`.

**Before finishing any change, run:** phpcs + phpunit (if PHP touched), `npm run typecheck` + `npm run build` (if TS/CSS touched). CI runs all of them.

## Architecture

### Bootstrapping
`functions.php` only `require_once`s modules from `inc/`. Root templates (`header.php`, `footer.php`, `index.php`, `singular.php`) only call `get_template_part()` into `template-parts/`. Template parts execute inside `load_template()`, so their top-level variables are **function-local** (this is why PHPCS's PrefixAllGlobals variable rule is excluded for `template-parts/`).

### inc/ modules
- `setup.php` — theme supports, 4 nav menus (`primary`, `footer`, `footer_categories`, `footer_legal`), `sidebar-1`, `artpress_reading_time()` (Unicode-aware `artpress_count_words()` — never `str_word_count()`, it ignores Cyrillic; 200 wpm via filter `artpress_reading_time_wpm`, min 1).
- `assets.php` — dual-mode Vite loading (see below). Localizes `artpressInfinite` onto the main script on single posts when infinite article is on.
- `cleanup.php` — removes emoji, generator, block-library CSS, jQuery, etc.
- `queries.php` — `ARTPRESS_HERO_COUNT = 9`; `artpress_setup_home_query()` **intentionally replaces `$GLOBALS['wp_query']`** with an offset query (so `the_posts_pagination()` works), `artpress_restore_query()` puts it back. Offset = `9 + (paged-1) * posts_per_page`; `found_posts` is reduced by 9.
- `template-helpers.php` — `artpress_post_meta()` (options `author` byline, `updated` date shown when modified ≥ 1 day after publishing — filter `artpress_updated_threshold`), `artpress_post_author()` (linked only if author archives exist: Rank Math `titles.disable_author_archives`, filter `artpress_author_archives_enabled`), `artpress_breadcrumbs()` (Rank Math / Yoast breadcrumbs if the plugin has them enabled; they output BreadcrumbList schema; styled in `components/breadcrumbs.css`), `artpress_post_thumbnail()` (`priority` → no lazy + `fetchpriority=high`; `template-parts/index.php` sets it on the first card of archives — the LCP image; on the home page the hero gets it from core). Home page H1 is visually hidden site name + tagline.
- `category-layout.php` — per-category archive layout stored in term meta `artpress_layout` (`list` default, `grid`, `list-text`, `grid-text`; `-text` = no thumbnails). Select on category add/edit screens (nonce `artpress_category_layout`, cap `edit_term`; default is saved as *no meta*), "Layout" column on the categories list. `artpress_current_archive_layout()` (filter `artpress_archive_layout`) is used by `template-parts/index.php`; the home page always uses `grid`. `template-parts/post-card.php` takes `$args['layout']`; wrapper classes come from `artpress_layout_wrapper_class()`. Add a layout by extending `artpress_category_layouts()`, the REST enum, the wrapper class switch and post-card.
- `subscribe.php` — `wp_ajax(_nopriv)_artpress_subscribe` → nonce `artpress_subscribe` (field `nonce`), emails admin.
- `infinite-article.php` — next post = next **older** published post (`artpress_infinite_next_post_id`, filterable via `artpress_infinite_next_post_id`, statically cached per post). The partial is served by requesting the permalink with `?artpress_infinite=1`; a `template_redirect` hook at priority 20 renders `template-parts/single/infinite-article.php` in a real loop and `exit`s, sets `DONOTCACHEPAGE` and `noindex`. This keeps singular context so ad plugins (Advanced Ads) inject into content as on normal page views — don't move this to admin-ajax/REST.
- `ads-compat.php` — workarounds for Advanced Ads 2.0.29 bugs (`<insclass=` missing space; ads.txt reading the wrong store key). Both are idempotent so they stay harmless once the plugin is fixed.
- `archive-ads.php` — ad slots between post cards on home/archives/search. `template-parts/index.php` calls `artpress_archive_ad($layout)` after each card; it uses the global `$wp_query` position (the home offset query on the home page). Slot after every `every` cards, at most `max` per page, never after the last card. Context (`artpress_archive_ad_context()`, filter of the same name) must be in the saved `contexts`. Code is run through `do_shortcode()` (Advanced Ads `[the_ad_placement id="…"]` from a Manual Placement) and printed unescaped; empty output → no wrapper. Filter `artpress_archive_ad_code` ($code, $slot, $context) for per-slot ads.
- `custom-code.php` — prints snippets from the Custom Code tab. Locations: `head_start` (action `artpress_head_start`, fired in `template-parts/header.php` right after charset/viewport, before `wp_head()`), `head_end` (`wp_head` @ `PHP_INT_MAX`), `body_start` (`wp_body_open` @ 1), `body_end` (`wp_footer` @ `PHP_INT_MAX`). Types: `html` raw, `js`/`css` wrapped in `<script>`/`<style>` unless the code already starts with that tag. Filter `artpress_custom_code_snippets` ($snippets, $location). Not printed in the infinite-article partial (no `wp_head`/`wp_footer` there).
- `webmcp.php` — read-only REST routes under `artpress/v1` (`/articles` search/latest with `search|category|tag|after|before|limit` ≤20, `/article?id=|url=` full plain-text article, `/related?id=`, `/categories`) for the WebMCP browser tools in `resources/scripts/modules/webmcp.ts` (`document.modelContext.registerTool`; `get_current_article`/`get_related_articles` only on single posts, current post = the infinite article in view). Only published, non-password posts; content is raw `post_content` → plain text (no `the_content`, so no injected ads). Gated by `artpress_general[webmcp]` (default off, filter `artpress_webmcp_enabled`); `artpressWebMcp` {restUrl, postId} is localized only then. `artpress_reading_minutes()` (setup.php) gives the integer reading time. Declarative WebMCP: `artpress_webmcp_form_attrs()` / `artpress_webmcp_param_attr()` print `toolname`/`tooldescription`(/`toolautosubmit`) and `toolparamdescription` (escaped, '' when off); the search form (`core/search` `render_block` + `get_search_form`) becomes `search_site` (autosubmit → results page), the footer subscribe form `subscribe_newsletter` (no autosubmit — the user presses Subscribe; `subscribe.ts` answers via `SubmitEvent.respondWith` when `agentInvoked`). Origin-trial token (`webmcp_origin_trial`, base64 only) is printed as `<meta http-equiv="origin-trial">` at `wp_head` priority 1 — without it, Chrome visitors and Lighthouse/PSI don't have WebMCP and the Agentic Browsing WebMCP audits show N/A.
- `updater.php` — updates from GitHub Releases. `pre_set_site_transient_update_themes` reads `https://github.com/<repo>/releases/latest/download/info.json` (repo `ARTPRESS_UPDATE_REPO`, filter `artpress_update_repo`; cached in site transient `artpress_update_info` 12h, 1h after failures, bypassed by "Check again" `force-check`) and adds `response` (newer) or `no_update` (needed for the auto-update toggle) entries. Package must be a `.zip` under `https://github.com/<repo>/releases/download/`. Removes `artpress` from the wordpress.org update-check request. Details link → `admin-ajax.php?action=artpress_update_details` (GitHub can't be iframed). Slug is `artpress`: the zip's root folder must stay `artpress/`.
- `admin/` — "ArtPress" admin menu. Each settings group has `options.php` (register_setting + `*_sanitize`), `fields.php` (render) and sometimes `hooks.php` (frontend effect):
  - `artpress_general`: `subscribe_section`, `share_buttons`, `share_facebook|x|linkedin`, `infinite_article`, `infinite_article_limit` (1–20, default 5), `webmcp`, `webmcp_origin_trial`. Defaults when unset are **true** for subscribe/share, **false** for infinite and webmcp.
  - `artpress_ads` ("Ads" tab): `enabled` (default false), `contexts` (`home|category|tag|archive|search`, default home/category/tag), `every` (1–20, default 4), `max` (1–10, default 3), `code` (kept raw only with `unfiltered_html`, else `wp_kses_post`). Read via `artpress_ads_options()` (defaults merged).
  - `artpress_custom_code` ("Custom Code" tab): `snippets` list of `{label, location, type, enabled, code}`, max `ARTPRESS_CUSTOM_CODE_MAX` (50), code stored verbatim. Saving requires `unfiltered_html`; otherwise the old value is kept. Rows are added/removed by inline JS in `fields.php` (`<template>` with `__i__` index placeholder). Read via `artpress_custom_code_snippets()`.
  - `artpress_smtp`: hooks `phpmailer_init`. Password stored as plain text in options (known limitation).
  - `artpress_widgets`: `render_block` overrides for `core/categories` / `core/tag-cloud` (limit, orderby name|count), and `posts_search` override restricting search columns (`post_title|post_content|post_name`, whitelist only).

### Asset loading (`inc/assets.php`)
- **Production**: `dist/.vite/manifest.json` exists → every `.css`/`.js` entry in the manifest is enqueued with handle `vite-` + `sanitize_title(<manifest key>)` (main script handle is `vite-resources-scripts-scripts-ts`), versioned by `style.css` Version.
- **Development**: no manifest → loads `@vite/client`, `resources/scripts/scripts.ts`, `resources/styles/styles.css` from `http://localhost:5173/wp-content/themes/<theme>/…`.
- All Vite JS handles get `type="module"`.
- If you rename/move an entry point, update **both** `vite.config.mjs` `rollupOptions.input` and the two paths in `assets.php`.

### Front-end (TypeScript, `resources/scripts/`)
- `scripts.ts` imports all modules; each module self-guards on the presence of its DOM elements.
- `types/globals.d.ts` declares `window.artpressInfinite`, `window.adsbygoogle`, `window.advads`, and the `artpress:article-loaded` CustomEvent (dispatched on `document` with `{ article, postId }` after each infinite article is activated — use it to init per-article behaviour).
- `tsconfig.json` is strict with `noUnusedLocals/Parameters`; Vite transpiles, `tsc` only type-checks (`noEmit`).
- `infinite-article.ts` re-executes scripts from fetched articles in order (marker comments), skips already-loaded `src` scripts and non-executable types, guards `adsbygoogle.push` against TagErrors, and decodes Advanced Ads consent placeholders. Read its comments before changing ad-related logic.

## Security & Lint Rules (`phpcs.xml.dist`)

PHPCS enforces WPCS `WordPress.Security`, `WordPress.DB`, i18n, discouraged/deprecated APIs, prefixing and PHPCompatibilityWP — **not** whitespace style. When writing PHP:
- Escape at output: `esc_html`, `esc_attr`, `esc_url`, `wp_kses_post`. Build full URLs first, then `esc_url()` the whole thing.
- Input: `sanitize_*( wp_unslash( $_POST['x'] ?? '' ) )`; verify nonces on state-changing requests; check capabilities in admin pages.
- SQL: `$wpdb->prepare()`; any non-placeholder fragment (e.g. column names) must come from a hard-coded whitelist.
- i18n: text domain `artpress`, `/* translators: */` comment above strings with placeholders, ordered placeholders (`%1$s`) when more than one. Changing a msgid means updating `languages/*.po` (+ `npm run i18n:mo`).
- Use `wp_date()`/`gmdate()` rather than `date()`.
- Prefix all globals/functions/constants/hooks with `artpress` (`ARTPRESS_` for constants).
- Suppress a sniff only for genuinely intentional code: `// phpcs:ignore Sniff.Name -- reason`.

Note that admin settings screen labels are currently hard-coded English (not translated).

## Tests (`tests/`)

- PHPUnit 9.6 + Brain Monkey + Yoast polyfills; **no WordPress install needed**. Bootstrap: `tests/bootstrap.php`; fakes for `WP_Query` (records args in `WP_Query::$created`, returns results queued in `WP_Query::$queue`), `WP_Post`, `WP_Term`, `$wpdb`, PHPMailer and a `wp_send_json_*` exception in `tests/stubs.php`.
- `tests/TestCase.php`: use `set_up()`/`tear_down()` (snake_case, polyfills). `requireTheme('inc/x.php')` loads function files once per process; `captureHook('inc/.../hooks.php', 'hook_name', 'filter'|'action')` re-includes a hook-only file and returns the closure it registered.
- Because function files are `require_once`d, hooks they add are only seen by the first test. Test hook *registration* with `@runInSeparateProcess` + `@preserveGlobalState disabled`. Same for anything depending on a function **not** existing (Brain Monkey-defined functions persist).
- Mock WP functions with `Brain\Monkey\Functions\when()/expect()/stubs()`; `stubEscapeFunctions()` / `stubTranslationFunctions()` are available.
- New PHP logic should get a test in `tests/Unit/*Test.php`. Prefer extracting logic into named `artpress_*` functions over anonymous closures so it can be unit-tested.

## Styling Rules

**Always prefer Tailwind utility classes directly in PHP templates.** Only use CSS component files (`resources/styles/components/`) with `@apply` when styling markup that WordPress generates and you cannot control — such as `wp_nav_menu()` output, `the_category()` links, widget internals, or JS-driven state toggles (e.g. `.open`, `.menu-open`). If you can add classes to the HTML element in a template, use Tailwind classes there instead of creating a CSS rule.

**Always use semantic color tokens, never raw palette colors.** In templates and CSS, use the semantic aliases defined in `@theme inline` in `resources/styles/colors.css` (e.g. `bg-accent`, `text-foreground`, `border-surface-dark-border`) — never raw palette classes like `bg-primary-600` or `text-neutral-900`. If no existing semantic token fits, add a new one to the `@theme inline` block in `colors.css` first, then use it.

Tailwind v4 auto-detects classes in non-gitignored project files (including `resources/scripts/**/*.ts`), plus the explicit `@source` globs for `template-parts/` and `inc/` in `styles.css`. Write class names as complete literal strings — never build them by concatenation.

## Fonts and Images

Vite only bundles assets referenced from CSS/TS entry points — never from PHP.
- Fonts: `npm install --save-dev @fontsource/<family>` then `@import "@fontsource/<family>";` in `resources/styles/fonts.css`.
- Images: reference from CSS via `url('../images/file.webp')`; optimized by vite-plugin-image-optimizer.

Build output: images → `dist/images/[hash]`, fonts → `dist/fonts/[hash]`, CSS/JS → `dist/[hash].*`.

## CI/CD

- `.github/workflows/ci.yml` — push to `main`, PRs, and `workflow_call`: PHPCS (`cs2pr` annotations), PHPUnit matrix PHP 8.2–8.4 (8.0 syntax still enforced by PHPCompatibilityWP), `npm ci` + typecheck + build. `package-lock.json` must stay in sync with `package.json` (`npm ci` fails otherwise).
- `.github/workflows/release.yml` — `workflow_dispatch` ("Release" button). Input `bump`: `patch` (1.1.3→1.1.4), `minor` (1.1.3→1.2.0) or `none` (build zip artifact only, any branch, no commit/release). Optional `changelog` input: `;`-separated changes, turned by `scripts/bump-version.mjs --changelog` into a `= X.Y.Z =` section with `* ` bullets at the top of readme.txt's `== Changelog ==` (entries trimmed, list markers stripped, first letter capitalized; fails if the version already has a section). Inputs reach scripts via env vars only — keep it that way (shell injection). Order (main only): CI (`workflow_call`) → bump `Version:`/`Stable tag:` in the working tree → fail if tag `vX.Y.Z` exists → `make zip` + verify (contains `style.css` + manifest, no `node_modules/vendor/tests/resources`) → `info.json` (`scripts/release-info.mjs`) → artifact with `archive: false` (otherwise zip-in-zip) → commit `bump version to X.Y.Z` + push to main as github-actions[bot] → GitHub Release `vX.Y.Z` (`--latest`, zip + `info.json`, what sites update from) → re-download both via public URLs to verify. The push happens only after the zip is verified. Pushes made with GITHUB_TOKEN don't trigger CI. Locally: `npm run version:patch|version:minor`; script tests: `npm run test:scripts` (node:test, also run in CI).
- Zip contents are defined by `DIST_FILES`/`DIST_DIRS` in the `Makefile` — add new root-level PHP templates there.

## Release Checklist

1. `npm run i18n` if strings changed.
2. Merge to `main`.
3. Actions → Release → Run workflow (patch or minor, changelog as `Change one; Change two`). Sites see the update within ~12h.
