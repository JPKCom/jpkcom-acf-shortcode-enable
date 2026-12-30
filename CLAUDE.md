# JPKCom ACF (Pro) Enable Shortcode – Developer Reference

## Plugin Overview

Re-enables ACF (Pro)'s `[acf]` shortcode, which ACF turns off by default, and lifts the extra restriction ACF places on it under block themes.

- **Text Domain:** `jpkcom-acf-shortcode-enable` (no header declared, defaults to slug; the plugin has no translatable strings of its own)
- **Requires Plugins:** `advanced-custom-fields-pro`
- **Min PHP:** 8.3 | **Min WP:** 6.9
- **Network:** not network-only (no `Network:` header)

> **Verified against ACF Pro 6.8.13.1** (2026-12-22) and WordPress 7.2; first verified against 6.8.6 and WordPress 7.0.2. Every hook below carries the ACF file and line that consumes it — check those first when an ACF update lands.

---

## Why the shortcode is off in the first place

ACF does not simply ship `enable_shortcode => false`. The default is `true`, and ACF then flips it based on when ACF was *first activated* on the site (`acf.php:247-253`):

```php
$first_activated_version = acf_get_version_when_first_activated();

// Only enable shortcode by default for versions prior to 6.3
if ( $first_activated_version && version_compare( $first_activated_version, '6.3', '>=' ) ) {
    $this->settings['enable_shortcode'] = false;
}
```

So on an installation whose ACF was first activated on **6.3 or later** the shortcode is off and this plugin is what turns it back on. On an older installation the setting is already on, but **the plugin is not a no-op there**: it still lifts the block-theme restriction (below), and it locks ACF's own switch. On `posts.ddev.site`, `acf_get_version_when_first_activated()` returns `6.3.6`, so the plugin is load-bearing there — measured: `acf_get_setting( 'enable_shortcode' )` is `true` with the plugin and `false` without it, and the field value appears in the rendered page only with it.

**ACF's own switch (since 6.8.12).** ACF → Settings has a toggle "ACF Shortcode" (`src/Settings_Page/Settings_Page.php:633`, stored as option `acf_enable_shortcode`). Our filter makes `acf_is_setting_managed( 'enable_shortcode' )` true, so the toggle is locked and shows "Managed via code"; with `acf_enable_shortcode = 0` stored, `acf_get_setting()` still returns `true` (measured on 6.8.13.1). Keep both filters: sites rely on them, and the toggle does not cover block themes.

Turning the shortcode on is, by design, taking back a hardening ACF introduced. That is the purpose of the plugin, not an oversight — but it should be a conscious decision per site.

---

## Architecture

```
Main file (jpkcom-acf-shortcode-enable.php)
├── declare(strict_types=1)
├── Plugin header (Requires Plugins: advanced-custom-fields-pro)
├── JPKCOM_ACF_SHORTCODE_ENABLE_VERSION constant
├── init @ priority 5: boot JPKComGitPluginUpdater
├── acf/init → jpkcom_acf_enable_shortcode()
│              └── acf_update_setting( 'enable_shortcode', true )
├── acf/settings/enable_shortcode                        → __return_true (PHP_INT_MAX)
└── acf/shortcode/allow_in_block_themes_outside_content  → __return_true (PHP_INT_MAX)
```

---

## Behaviour

| Hook | Consumed by (ACF Pro 6.8.13.1) | Effect |
|------|-----------------------------|--------|
| `acf/init` | — | Writes `enable_shortcode = true` so readers of `acf_raw_setting()` see it |
| `acf/settings/enable_shortcode` (`PHP_INT_MAX`) | `acf_get_setting()`, `includes/api/api-helpers.php:199` | Reports the shortcode as enabled on **every read**, which is the read `acf_shortcode()` performs |
| `acf/shortcode/allow_in_block_themes_outside_content` (`PHP_INT_MAX`) | `acf_shortcode()`, `includes/api/api-template.php:1026-1031` | Allows the shortcode outside `the_content` on block themes |

The `acf/init` callback is `function_exists()`-guarded and `jpkcom_`-prefixed (renamed from the previous generic `set_acf_settings`) to avoid global-namespace collisions.

### Why both the write and the filter

`acf_shortcode()` reads the setting at render time through `acf_get_setting()`, which applies `acf/settings/enable_shortcode` on every call. A one-shot `acf_update_setting()` on `acf/init` is therefore not authoritative: any later write wins. Measured against 6.8.6 with a competing plugin writing `false` on `acf/init` priority 999 — with only the write, the shortcode stopped rendering; with the filter it kept working. The write is kept because anything reading `acf_raw_setting( 'enable_shortcode' )` bypasses the filter.

Timing is not the problem, and was worth ruling out: `add_shortcode( 'acf', 'acf_shortcode' )` runs unconditionally at include time (`api-template.php:1271`) and the setting is only consulted inside the callback (line 1018), so `acf/init` is early enough.

### The block-theme restriction, and that we lift it

On a block theme `acf_shortcode()` returns nothing unless it is running inside the `the_content` filter, independently of `enable_shortcode`. Without the filter this plugin now sets, enabling the shortcode only covered post content on an FSE theme; a template part, a widget or a block outside the content flow rendered empty with no diagnostic.

Measured on Twenty Twenty-Five, rendering `[acf]` from `wp_footer` (i.e. outside `the_content`):

| Theme | State | outside `the_content` | inside `the_content` |
|---|---|---|---|
| Twenty Twenty-Five (block) | 2.0.8 behaviour | **empty** | value |
| Twenty Twenty-Five (block) | 2.0.9 | **value** | value |
| bootscore-child (classic) | 2.0.9 | value | value |

Note the scope: this covers **every** rendering context, not only post content. It is a deliberate widening, chosen for this fleet; if a site should keep ACF's narrower default, remove that one filter.

---

## What "enabled" still does not get you

ACF places several further conditions on the shortcode. All of these bite silently — the shortcode returns an empty string, with no error and no log entry, except in previews where ACF substitutes an explanatory message:

- **Only registered fields.** `acf_shortcode()` forces `acf/prevent_access_to_unknown_fields` to `true` for the duration of the call, so a field name with no ACF definition yields nothing.
- **Resolved through the reference meta.** `acf_maybe_get_field( …, $strict = true )` looks the name up via `acf_get_meta_field()`, i.e. through the `_fieldname` → field-key meta. A value written with a bare `update_post_meta()` and no reference row is invisible to the shortcode, even when `get_field()` returns it.
- **Only bindings-capable field types** (`acf_field_type_supports( $type, 'bindings', true )`), and only fields whose `allow_in_bindings` is not false.
- **Only publicly viewable posts**, when a `post_id` other than the current one is passed (`acf/shortcode/prevent_access_to_fields_on_non_public_posts`). WooCommerce orders are never public (6.8.13), password-protected posts only after the password (6.8.11).
- **Fields outside a post or term (options page, user, comment, site), since 6.8.13:**
  - nothing inside another field's value (`doing_filter( 'acf_the_content' )`), whoever wrote it — `acf/shortcode/prevent_access_in_field_values`;
  - inside `the_content` only if the post's author has `edit_others_posts` (`edit_user` for the own profile) — `acf/shortcode/cross_object_capability`;
  - comment and site fields only with `allow_in_bindings` set explicitly — `acf/shortcode/prevent_access_to_non_public_fields`.
- **No password fields, no field inside its own value** (6.8.13). User fields output only the ID (6.8.11, `acf/bindings/allow_user_data`).
- **Capability gates:** previews need `publish_posts` (`acf/shortcode/preview_capability`), AJAX requests need `edit_posts` (`acf/ajax/shortcode_capability`).
- **The value is escaped** unless `acf/shortcode/allow_unsafe_html` is filtered; when ACF strips something it fires `acf/removed_unsafe_html`.

Measured on 6.8.13.1 with an options page field and a user field, the same text in the post content and in a WYSIWYG field:

| Post author | post content | WYSIWYG field | WYSIWYG, `prevent_access_in_field_values` = false |
|---|---|---|---|
| administrator, editor | value | **empty** | value |
| author | **empty** | **empty** | value |

**Decision (2026-12-22): these checks stay on.** They stop low-privileged authors from publishing site-wide data, and 6.8.6 really did print e-mail addresses. The README explains them and names the filters; do not add those filters here, because they would apply to every author on every site that updates.

---

## Constants

| Constant | Value | Purpose |
|----------|-------|---------|
| `JPKCOM_ACF_SHORTCODE_ENABLE_VERSION` | matches the header `Version:` | Plugin version (sync with header/README/phpdoc.xml) |

---

## File Structure

```
jpkcom-acf-shortcode-enable/
├── jpkcom-acf-shortcode-enable.php ← Main: header, constant, acf/init callback, updater bootstrap
├── includes/
│   └── class-plugin-updater.php  ← GitHub auto-updater (namespace: JPKComAcfShortcodeEnableGitUpdate)
├── .github/workflows/release.yml ← Build ZIP, manifest, PHPDoc, deploy to gh-pages (on tag push)
├── phpdoc.xml                    ← phpDocumentor config
├── README.md                     ← Public readme (source for the WP plugin modal)
├── CLAUDE.md                     ← This file
├── LICENSE                       ← GPL-2.0-or-later
└── .gitignore
```

---

## Plugin Updater

**Family updates (updater 1.5.0).** WordPress only runs the code of active plugins, so the updater copy inside an inactive JPKCom plugin never runs and that plugin was never offered an update. Since 1.5.0 every copy registers in a shared registry (`$GLOBALS['jpkcom_git_updater_registry']`); the copy with the highest `UPDATER_VERSION` is elected leader (ties: the first registered) and serves every installed JPKCom plugin, active or inactive. A plugin counts as JPKCom when its Plugin URI is `https://github.com/JPKCom/<slug>` and it sits in the canonical `<slug>/<slug>.php` layout. The leader provides the update rows with icons, "View details" and the SHA-256 gate (`upgrader_pre_download` at priority `PHP_INT_MAX - 100`, which also hashes a package an earlier filter supplied instead of trusting it). All other 1.5+ copies stay passive; a plugin whose pre-1.5 copy is loaded keeps serving itself and the leader leaves it alone.
- Package URLs are removed before the update transient is stored (`pre_set_site_transient_update_plugins`) and re-injected on read. A request in which no 1.5+ copy is loaded therefore finds an empty package and core refuses the update ("Update package not available") instead of installing an unverified ZIP.
- Version-control checkouts (`.git`, `.svn`, `.hg`, `.bzr` as a directory **or a file** - in a Git worktree or submodule `.git` is a file; since updater 1.5.1, like WordPress 7.2's automatic updater; only the plugin's own directory, not its parents; core's `automatic_updates_is_vcs_checkout` filter applies) and renamed folders (e.g. `<slug>-main`) are told about a new release but never get a package (core shows "Automatic update is unavailable for this plugin", and the gate refuses an update through a stale row with core's `no_package` error): an update would wipe the working tree, or unpack into `<slug>/` and orphan the active plugin.
- Installs without a plugin name (`wp plugin install <url>`, the details modal) are claimed by the asset's file name `<slug>.zip`, as in 1.4, so every URL GitHub serves for a release asset (`releases/latest/download/`, any case, `www.`, `http`, a query string) must match the manifest checksum.
- Manifests are fetched while rendering update data only for users with `update_plugins`, in cron and in WP-CLI; an interactive request fetches at most 5 uncached manifests, and a host breaker (`jpk_git_update_host_fail`, 15 min) stops further reads after a transport error, a 429/5xx or a fetch slower than 3 s. Installs, updates and the details modal always may fetch: since 1.5.2 also within the hour after a failed fetch (`…_fail` holds back reads only), and an unreachable manifest is reported neutrally, not as a security problem. Core deletes the stored update data after a failed update, too, so a second click would find no row and answer "The plugin is at the latest version", and `wp plugin update <plugin>` "already updated"; for the plugin an update request or that command names (`is_update_requested()`; not `--all`, `--dry-run`, `--version`) the read may therefore ask like an action, and without an answer it adds a row without package for this request only. After an action got no answer from the host, the rest of that request does not ask again. The manifest cache (`jpk_git_update_<md5(slug)>`, shared with older copies) lives 24–30 h, spread per plugin.
- Multisite: at least one JPKCom plugin with updater 1.5+ must be network-active or active on the main site. A plugin that is active only on a subsite cannot serve updates (nothing is offered; nothing unverified is installed).
- **No DNS lookup outside a real request (1.5.2).** `wp_http_validate_url()` calls `gethostbyname()`, which PHP does not cache; the constructor used it in every request, so ten plugins cost ten lookups per page view and about 10 s each with a dead resolver, and then no copy registered - no checksum gate either. The constructor compares the manifest URL with `https://jpkcom.github.io/<slug>/plugin_<slug>.json` as text; package, banner and icon URLs are checked by pattern. The resolved address is still checked by `wp_safe_remote_get()` and `download_url()` at the moment of the request. Do not bring `wp_http_validate_url()` back into the class.
- **"Check again" (1.5.2)** (`load-update-core.php` with `force-check=1`, `update_plugins`, at most once a minute because the link has no nonce) lifts the failure markers and replaces every member's cached manifest in that request, starts no fetch after 12 s and stops at the host breaker. Slugs not reached stay in the site transient `jpk_git_update_recheck` (`at`, `due`); normal reads and cron fetch them under their usual limits, and the next click starts with them. A cached manifest is replaced, never deleted: a known update stays on offer when the host is down. A plugin whose loaded copy is older than 1.5 is not covered.
- Covered by `tests/test-updater-family.php`, identical in every JPKCom plugin (272 checks, red against 1.4.0; the three Git-worktree checks are red against 1.5.0, the sections marked 1.5.2 against 1.5.1; `UPDATER_OLD_FILE=<older updater>` also runs a real older copy beside it, in both load orders). Measured live on WordPress 7.1.3, single site and multisite.

- **Namespace:** `JPKComAcfShortcodeEnableGitUpdate\JPKComGitPluginUpdater`
- **Manifest URL:** `https://jpkcom.github.io/jpkcom-acf-shortcode-enable/plugin_jpkcom-acf-shortcode-enable.json`
- Shared JPKCom updater (downstream copy of upstream `jpkcom-post-filter`; do not edit per-plugin). SHA256 verification, `wp_safe_remote_get()`, URL validation, race-condition lock, 24 h cache, timing-safe `hash_equals()`. Checksum verification is **mandatory**: a missing or unfetchable `checksum_sha256` aborts the update instead of installing unverified code. The verified temp file is returned from `upgrader_pre_download`, so WordPress installs exactly the bytes that were hashed (no second download). Failed manifest fetches are negatively cached for 1 h.
- Hooks: `plugins_api`, `site_transient_update_plugins`, `pre_set_site_transient_update_plugins` (priority `PHP_INT_MAX`), `upgrader_process_complete`, `deleted_plugin`, `upgrader_pre_download` (priority `PHP_INT_MAX - 100`).

---

## Release Workflow

**Actions are pinned to commit SHAs.** Every `uses:` line in `.github/workflows/` references a 40-character commit SHA instead of a tag (`@v4`), with the version as a trailing comment. A tag is a movable pointer and can be repointed; a SHA cannot. Since the release workflow builds the plugin ZIP **and** the SHA256 checksum the auto-updater trusts, a compromised action would ship a tampered ZIP together with a matching checksum — the checksum secures the transport, the pinning secures the build. `.github/dependabot.yml` keeps the pins current weekly in one combined PR; when updating, always change the SHA *and* the version comment together.

**CI** (`.github/workflows/ci.yml`) runs on every pull request *and* on every push to `main` — a required status check only covers pull requests, so a direct push with bypass rights would otherwise skip the checks entirely. It runs `php -l` over all PHP files; flags invalid named arguments to internal PHP functions (catches `sprintf(format:, values:)` → `ArgumentCountError`, which `php -l` does not see); validates the YAML of every `.github` file; asserts every action is pinned to a 40-character commit SHA; and executes `tests/test-*.php` where present. It also checks that the version is the same everywhere (`.github/check-versions.sh`, identical in every JPKCom plugin). **A tag is built only after these checks:** `release.yml` calls this workflow first (`workflow_call`), and its build stops before anything is published unless the tag equals all version places and the changelog has no "unreleased" heading left. **Everything is built and checked before anything is published:** `.github/release-manifest.py` reads the metadata only above the first `## ` heading of `README.md`, writes all JSON with `json.dumps()` and compares the finished manifest with the tag and the ZIP; only the upload and the deployment follow. Until December 2026 the manifest was put together as text after the release was public, and one double quote in a `**Word:** text` line anywhere in the README would have left a public version that no site is ever offered. If the upload or the deployment fails, "Re-run failed jobs" on that run completes the release, no new version needed: the same commit gives the same ZIP and checksum. Do that only for the newest tag; the run of an older one would deploy the older manifest. Covered by `tests/test-release-checks.php`, identical in every JPKCom plugin.

**Dependabot auto-merge** (`.github/workflows/dependabot-auto-merge.yml`) merges only `semver-patch` and `semver-minor`, and only PRs from `dependabot[bot]` in this repo — never from forks. Major updates get a comment and stay manual. Two repo settings are prerequisites, otherwise this is useless or outright dangerous: "Allow auto-merge" must be enabled, and branch protection must list `CI / Lint & Guards` as a **required status check** — without it `gh pr merge --auto` merges *immediately*, since there is nothing left to wait for. Together with `cooldown: default-days: 7` no action release is adopted during its first week.

Triggered by **pushing a `v*` tag**; the workflow creates the GitHub release automatically. Pipeline: setup PHP/Python/Pandoc/GraphViz → README metadata → slug-named ZIP → SHA256 → `plugin_<slug>.json` manifest → PHPDoc → check of the finished manifest against the tag and the ZIP → upload ZIP + `.sha256` → deploy to `gh-pages`. The documentation page (`index.html` there) is README.md through `.github/docs-page.html` and `.github/docs-page.lua`, styled by [JPKCSS](https://jpkcom.github.io/jpkcss/); both files are identical in every JPKCom plugin.

---

## Security Checklist

- `declare(strict_types=1)` in every PHP file
- `acf/init` callback prefixed + `function_exists()`-guarded (no collision)
- No input, no output, no database writes of its own
- Deliberately reverses two ACF hardening defaults — see the two sections above; that is the plugin's purpose, but it belongs in a per-site decision
- ACF's own output escaping is left intact: `acf/shortcode/allow_unsafe_html` is **not** filtered here, and neither are the access checks of ACF 6.8.13
- Updater: SHA256 verification + URL validation (audited separately)

### Plugin dependency

`Requires Plugins: advanced-custom-fields-pro` works even though ACF Pro is not on wordpress.org: WordPress resolves the slug against the installed plugin folder. Verified on WP 7.0.2 — `WP_Plugin_Dependencies::get_dependency_filepath()` returns `advanced-custom-fields-pro/acf.php`, `has_unmet_dependencies()` is `false`, and the name resolves to "Advanced Custom Fields PRO". Only `get_dependency_data()` returns `false`, which just means no "install dependency" link in the Plugins screen. The prerequisite is that ACF Pro sits in a folder with exactly that name.

---

## Tests

`tests/test-hooks.php` runs standalone — no WordPress and no ACF. It stubs the functions the main file touches at load time, requires the plugin, then asserts hook names and priorities and invokes each callback: both new filters and their return values, that the `acf/init` write still happens and touches only `enable_shortcode`, the updater bootstrap priority, and that the version constant matches the header. 10 cases; 2 of them fail against 2.0.8. CI runs it on every pull request and push to `main`.

```bash
php tests/test-hooks.php   # exit 0 = green
```

What it cannot cover is whether ACF still honours these hooks, or the block-theme behaviour — both need a real instance with a block theme active. See the measured table above.

---

## Release Checklist

1. Bump the version in five places:
   - Plugin header `Version:`
   - Plugin header `Stable tag:`
   - Constant `JPKCOM_ACF_SHORTCODE_ENABLE_VERSION`
   - `phpdoc.xml` `<version number="…">`
   - `README.md` — `**Version:**` and `**Stable tag:**`
2. Add a `### x.y.z` block to `## Changelog` in `README.md`
3. Run `php tests/test-hooks.php`
4. Commit, then push the tag `vx.y.z` → the workflow builds and publishes everything
