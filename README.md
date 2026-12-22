# JPKCom ACF (Pro) Enable Shortcode

**Plugin Name:** JPKCom ACF (Pro) Enable Shortcode  
**Plugin URI:** https://github.com/JPKCom/jpkcom-acf-shortcode-enable  
**Description:** Shortcodes can be used within a WYSIWYG to display another field’s value.  
**Version:** 2.0.14  
**Author:** Jean Pierre Kolb <jpk@jpkc.com>  
**Author URI:** https://www.jpkc.com  
**Contributors:** JPKCom  
**Tags:** ACF, Shortcode, HTML, Gutenberg  
**Requires Plugins:** advanced-custom-fields-pro  
**Requires at least:** 6.9  
**Tested up to:** 7.2  
**Requires PHP:** 8.3  
**Stable tag:** 2.0.14  
**License:** GPL-2.0-or-later  
**License URI:** https://www.gnu.org/licenses/gpl-2.0.html  
**Update URI:** https://github.com/JPKCom/jpkcom-acf-shortcode-enable

Shortcodes can be used within a WYSIWYG to display another field’s value.


## Description

Shortcodes can be used within a WYSIWYG to display another field’s value.

ACF disables the `[acf]` shortcode by default on any installation whose ACF was first activated on version 6.3 or later. This plugin turns it back on, and keeps it on: the setting is filtered on every read, so a later change from elsewhere cannot quietly switch it off again. On block themes it additionally lifts ACF's separate restriction that otherwise limits the shortcode to post content, so `[acf]` also works in template parts, widgets and blocks outside the content flow.

If ACF was first activated on the site with a version before 6.3, the shortcode is already enabled. Two effects of this plugin remain there: it lifts the restriction on block themes, and it keeps the setting on in code.

Since version 6.8.12, ACF has a switch of its own for the shortcode under **ACF → Settings** ("ACF Shortcode"). While this plugin is active, the switch is locked and marked "Managed via code", so the shortcode cannot be turned off there. On a classic theme with a current ACF, that switch alone does the same as this plugin; the plugin is still useful on block themes, with an older ACF, and to keep the setting independent of the database.

**Please note:** both of these are hardening defaults that ACF introduced deliberately. Enabling the shortcode is the point of this plugin — but it is worth deciding per site. ACF's output escaping is left untouched.

Verified against **ACF Pro 6.8.13.1**.

For more details visit: https://www.advancedcustomfields.com/resources/shortcode/

### Requirements for a shortcode to actually output something

Enabling the shortcode is necessary but not sufficient. ACF applies further conditions. When one of them is not met, the shortcode outputs nothing, silently; only in a preview ACF shows a message.

For every field:

- The field is **registered** (a bare post meta value is not enough: ACF resolves the name through its `_fieldname` reference row).
- The field type supports bindings, and "Allow Access to Value in Editor UI" is not switched off for the field. Password fields never output anything (since ACF 6.8.13).
- A post named with `post_id` is publicly viewable. Fields of a password-protected post appear only after the password has been entered. Fields of WooCommerce orders never appear (since ACF 6.8.13).
- User fields only output the user ID, no name or e-mail address (since ACF 6.8.11).
- A field cannot be displayed inside its own value (since ACF 6.8.13).
- Previews need the `publish_posts` capability.

For fields that do not belong to a post or term, i.e. options pages, users, comments and sites, **since ACF 6.8.13**:

- **Inside the value of another field, such as a WYSIWYG field, they output nothing**, no matter who wrote the text. Fields of the same post still work there.
- **In post content they need an author with the `edit_others_posts` capability**, by default an editor or administrator. In a post by an author or contributor they output nothing. Users can display fields of their own profile.
- Comment and site fields additionally need "Allow Access to Value in Editor UI" switched on explicitly in the field settings.

If text on your site lost values of an options page with the update to ACF 6.8.13, this is the reason. ACF introduced these checks so that users with few rights cannot publish data of the whole site, and this plugin leaves them on. If only people you trust edit the WYSIWYG fields of a site, you can allow such fields there again:

```php
add_filter( 'acf/shortcode/prevent_access_in_field_values', '__return_false' );
```

This applies to every WYSIWYG field and every author on the site: anyone who can edit one can then display any options page or user field that has a name they know. The filter does not cover shortcodes in the content of posts by authors and contributors; that check has a filter of its own, `acf/shortcode/cross_object_capability`.


### Documentation

**API Documentation:** Complete PHPDoc-generated API documentation is available at:
[https://jpkcom.github.io/jpkcom-acf-shortcode-enable/docs/](https://jpkcom.github.io/jpkcom-acf-shortcode-enable/docs/)


## Installation

1. In your admin panel, go to 'Plugins' > and click the 'Add New' button.
2. Click Upload Plugin and 'Choose File', then select the Plugin's .zip file. Click 'Install Now'.
3. Make sure 'Advanced Custom Fields' plugin is activated.
4. Click 'Activate' to use the plugin right away.


## Changelog

### 2.0.14
* Docs: ACF 6.8.13 added checks that make the shortcode output nothing in cases where it worked before, most notably options page fields inside a WYSIWYG field. The README lists them and names ACF's filters for sites that need the old behaviour. The plugin does not switch these checks off
* Docs: corrected the statement that the plugin changes nothing if ACF was first activated before version 6.3. It still lifts the restriction on block themes, and since ACF 6.8.12 it locks the new switch "ACF Shortcode" under ACF → Settings
* Verified against ACF Pro 6.8.13.1 on WordPress 7.2. Apart from the updater, the code is unchanged
* Fixed: every JPKCom plugin looked up the address of the update server on every page view. That normally takes milliseconds, but while the name service (DNS) of the server did not answer, each plugin delayed every page by up to ten seconds. The lookup now only happens when updates are actually requested (updater 1.5.2)
* Fixed: after a failed request to the update server, "View details" and a clicked update of a JPKCom plugin were refused for up to an hour with a message about a failed security verification, and `wp plugin update <plugin>` answered "already updated". All three now ask the server again, and say that the update information is not available if that is the reason; `wp plugin update <plugin>` then ends with an error (exit code 1) instead of success. The checksum check of every package is unchanged
* Added: "Check again" on the Updates screen now also asks for new versions of the JPKCom plugins. Until now a new release could take up to 30 hours to appear there

### 2.0.13
* Fixed: a JPKCom plugin installed as a Git worktree or submodule, where `.git` is a file rather than a folder, is now recognised as a version-control checkout and is no longer offered the release package, which would have replaced the working tree. WordPress 7.2's own automatic updater checks the same way (updater 1.5.1)
* Changed: `Tested up to` raised to WordPress 7.2 (tested against 7.2-RC6), and tested with WP-CLI 3.0.1

### 2.0.12
* Added: updates for inactive JPKCom plugins. WordPress never runs the code of a deactivated plugin, so its own updater never ran and it was never offered an update. Every JPKCom plugin now ships updater 1.5.0; one copy answers for all installed JPKCom plugins, active or not, with the update row, the icon and "View details". The SHA-256 check applies to an inactive plugin exactly as to an active one. On multisite, at least one JPKCom plugin must be network-active or active on the main site
* Security: the stored list of plugin updates no longer contains JPKCom download URLs; they are added back only while a JPKCom updater is loaded, so a request without one cannot install an unverified package. The checksum check now also verifies a package another plugin supplied instead of accepting it, and recognises every GitHub address of a release file
* Changed: plugins installed as a Git (or other version-control) checkout or in a renamed folder are told about a new release but never updated automatically, because an update would delete the checkout or the renamed folder. Update information is fetched only for users who can update plugins, in WordPress's update cron and in WP-CLI, never for anonymous visitors

### 2.0.11
* Added: a plugin icon. The update manifest now points WordPress to the JPKCom logo, so the Updates screen (Dashboard → Updates) shows it next to this plugin instead of the generic pattern wordpress.org generates from the slug

### 2.0.10
* Security: the plugin header now carries `Update URI: https://github.com/JPKCom/jpkcom-acf-shortcode-enable`. Without it, WordPress also asks wordpress.org for updates under this plugin's slug, so a same-named plugin published there with a higher version would be offered as an update of this one. With the header, wordpress.org answers nothing for this plugin and updates come only from this repository
* Changed: the updater keeps its manifest cache, its failure marker and its fetch lock in site transients. On multisite the network now fetches the manifest once instead of once per site; on a single site nothing changes. The old per-site entries expire on their own within a day
* Changed: the release workflow downloads phpDocumentor from a fixed GitHub release and verifies its SHA-256 before running it, instead of executing whatever phpdoc.org serves that day. No effect on the shipped plugin
* CI: `shivammathur/setup-php` pinned to 2.40.0

### 2.0.9
* Fixed: on a block theme the `[acf]` shortcode produced nothing outside `the_content` — a template part, a widget or a block outside the content flow rendered empty, with no error and no log entry. ACF gates that separately from the shortcode setting (`acf_shortcode()`, api-template.php:1025-1030); the plugin now lifts it via `acf/shortcode/allow_in_block_themes_outside_content`. Measured on Twenty Twenty-Five: outside `the_content` empty before, the field value after. Classic themes were never affected — ACF skips the branch entirely
* Changed: the shortcode setting is now also filtered on read (`acf/settings/enable_shortcode`, at `PHP_INT_MAX`) instead of relying solely on the one-shot `acf_update_setting()` on `acf/init`. `acf_get_setting()` applies that filter on every read and `acf_shortcode()` consults it at render time, so any later `acf_update_setting( 'enable_shortcode', false )` — from another plugin, or from ACF itself in a future release — used to win silently. Verified against ACF Pro 6.8.6 with a competing plugin writing false on `acf/init` priority 999: the shortcode stopped rendering before, keeps working now. The `acf_update_setting()` call stays so that readers of the raw setting see the enabled state too
* Added: `tests/test-hooks.php` covers the hook surface and every callback; CI runs it on every pull request and push to `main`
* Docs: documented why the shortcode is off in the first place (ACF only disables it by default for installations first activated on 6.3 or later, `acf.php:239-244`, so this plugin is a no-op on older installs), the block-theme restriction and that lifting it widens the scope beyond post content, and the further conditions ACF places on the shortcode — only registered fields resolved through the `_fieldname` reference meta, only field types supporting bindings, only publicly viewable posts, and an escaped value unless `acf/shortcode/allow_unsafe_html` says otherwise
* Verified against ACF Pro **6.8.6** and WordPress 7.0.2. `Requires Plugins: advanced-custom-fields-pro` resolves against the installed plugin folder even though ACF Pro is not on wordpress.org — only the "install dependency" link is unavailable

### 2.0.8
* Fixed: the update manifest no longer reports `network: true` for this plugin. The generator defaulted a missing `Network:` header to true, while WordPress' own default for a missing header is "not network-only". Metadata only — WordPress derives network-only from the plugin header via `is_network_only_plugin()`, not from the update manifest
* CI: the lint and guard workflow now also runs on pushes to `main`. It only covered pull requests, so a direct push with bypass rights skipped every check
* Changed: comments, workflow step names and CI output across the repository are now English throughout, and the developer notes in `CLAUDE.md` were translated and trimmed. No effect on the shipped plugin

### 2.0.7
* Changed: `Tested up to` raised to WordPress 7.1
* Changed: the bundled updater's runtime floor now matches the plugin's own minimum. It bailed out below WordPress 6.8 while the plugin header has required 6.9 for several releases, so the check could never fire on a supported installation
* CI: the release manifest's fallback values for `requires` and `tested` now say 6.9 and 7.1. They only apply when the README metadata cannot be read, but a stale fallback would have published a minimum the plugin no longer supports

### 2.0.6
* Added: plugin banners (`assets/banner-1544x500.avif`, `assets/banner-772x250.avif`) — a plain `#3c4955` surface with no lettering. The update manifest already advertised these two URLs, but nothing was published under them, so the plugin card in wp-admin had a broken banner

### 2.0.5
* CI: the release step no longer copies the staging directory into itself, so the ZIP has no empty `jpkcom-acf-shortcode-enable/jpkcom-acf-shortcode-enable/` folder
* CI: bumped the pinned GitHub Actions (checkout v7.0.1, setup-python v7.0.0, action-gh-release v3.0.2, fetch-metadata v3.1.0), still pinned to full commit SHAs
* CI: the release ZIP now excludes the development-only `tests/` and `tools/` directories
* CI: security and regression tests now run on every pull request, where a plugin has them

### 2.0.4
* Security: update packages are now verified *before* installation — the verified file is handed to WordPress instead of being downloaded a second time, so the bytes that were checked are the bytes that get installed
* Security: a missing or unfetchable SHA-256 checksum now aborts the update instead of installing unverified code (previously it silently skipped verification)
* Security: pinned every GitHub Action to a full commit SHA and added Dependabot with a 7-day cooldown, so a moved tag can no longer change the release build
* Security: tightened which download the updater claims, so sibling plugins cannot match each other's package
* Fixed: `sprintf()` calls in the updater bound named arguments to a variadic parameter, which raises `ArgumentCountError` on PHP 8.3
* Fixed: the "View Details" modal could fail with a `TypeError` when the manifest omitted `requires_plugins`
* Performance: a failed manifest fetch is now cached for an hour instead of being retried on every admin request
* Added: CI workflow on every pull request (PHP lint, named-argument check, YAML validation, action-pinning guard)

### 2.0.3
* Added secure self-hosted plugin updates via GitHub with SHA256 checksum verification
* Added an automated release workflow (builds the ZIP, generates the manifest and deploys to gh-pages on tag push)
* Raised the minimum WordPress version to 6.9 and "Tested up to" to WordPress 7.0
* Switched license metadata to the SPDX identifier `GPL-2.0-or-later` with the HTTPS license URI
* Added PHPDoc-generated API documentation, built and deployed to gh-pages on release
* Hardening: enabled `declare(strict_types=1)`, prefixed and guarded the ACF init callback (`jpkcom_acf_enable_shortcode`)

### 2.0.2
* Tested up to WP v6.8

### 2.0.1
* Fix Stable tag

### 2.0.0
* Added README.md
* Plugin meta data update

### 1.0.0
* Initial Release
