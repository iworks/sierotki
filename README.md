# Orphans

The **Orphans** plugin automatically improves the typography of your WordPress site by preventing single-letter or very short words—known as _orphans_—from appearing alone at the end or beginning of a line. By replacing the space after these words with a non-breaking space, the plugin ensures cleaner, more professional-looking text layouts, especially for languages like Polish where such typographic rules are important.

## What are Orphans?

An _orphan_ in typography is a short word (often a single character) left isolated at the end or start of a line, separated from the rest of the sentence. This is considered a composition error and can negatively affect readability and the visual appeal of your content.

## Key Features

- **Automatic Orphan Fixing:** Scans your content and replaces spaces after short words (orphans) with non-breaking spaces, preventing them from being separated by line breaks.
- **Customizable:** Easily modify which words are treated as orphans using filters, or provide your own list of orphan terms.
- **Non-Destructive:** The plugin does not alter your original content in the database; changes are applied only when content is displayed.
- **Builder and Plugin Integration:** Seamless compatibility with popular page builders like Bricks, Divi, Muffin (beTheme), WPBakery, and Advanced Custom Fields.
- **Flexible Usage:** Apply orphan fixes to custom fields or any string using provided filters.
- **Site Health Check:** Warns in Site Health when the plugin is active but its language configuration means it does nothing on your site.

## How It Works

Once activated, Orphans automatically processes your posts, pages, and other custom post types, fixing orphaned words on the fly. You can customize its behavior through the settings panel found under Appearance > Orphans, or extend functionality with WordPress filters for advanced use cases.

## Ideal For

- Bloggers, publishers, and editors seeking to maintain high typographic standards.
- Sites in languages (like Polish or Czech) where orphan control is a common publishing requirement.
- Anyone wanting to enhance the professional appearance and readability of their WordPress content.

## WordPress.org

[Orphans plugin on the WordPress.org](https://wordpress.org/plugins/sierotki/)

## For developers

### Requirements

- [Bun](https://bun.sh) ≥ 1.3 (package manager, script runner, bundler)
- PHP ≥ 8.0 (for the translation tooling via wp-cli)

### Setup

```bash
git clone --recurse-submodules git@github.com:iworks/sierotki.git
cd sierotki
bun install          # installs devDependencies and downloads wp-cli.phar
```

The plugin uses two git submodules (`includes/iworks/options`,
`includes/iworks/rate`) — clone with `--recurse-submodules`, or run
`git submodule update --init` after a regular clone.

### Build

| Command                | Description                                                                                      |
| ---------------------- | ------------------------------------------------------------------------------------------------ |
| `bun run dev`          | Watcher — prettier on JS source change (no ZIP, no i18n)                                         |
| `bun run build`        | Build **both** release ZIPs (github first, then wporg) + Plugin Check (PCP) on the wporg release |
| `bun run build:wporg`  | WordPress.org ZIP → `release/wporg/sierotki.zip`                                                 |
| `bun run build:github` | GitHub ZIP (with `.po`/`.mo`) → `release/github/sierotki.zip`                                    |
| `bun run i18n`         | Regenerate `languages/sierotki.pot` and update all `.po` files                                   |
| `bun run update-libs`  | Update the vendored iWorks libraries (git pull in the submodules)                                |
| `bun run test`         | Run the PHPUnit test suite (`--testdox` output)                                                  |
| `bun run plugin-check` | PHPUnit + Plugin Check (PCP) on the wporg release                                                |

The release ZIPs are built from a staging copy: build-time placeholders
(`PLUGIN_VERSION`, `PLUGIN_TILL_YEAR`, …) are replaced there — never in the
sources. The version lives **only** in `package.json`.

Flavor differences:

|                           | `build:wporg` | `build:github`      |
| ------------------------- | ------------- | ------------------- |
| `readme.txt`              | included      | excluded            |
| `languages/*.po` / `*.mo` | excluded      | included / compiled |
| GitHub self-updater class | excluded      | included            |

### Using the plugin in code

Apply orphan replacement to any string or custom field:

```php
// any string
$value = apply_filters( 'orphan_replace', 'any string' );

// a custom field
$value = apply_filters(
    'orphan_replace',
    get_post_meta( $post_id, 'meta_key', true )
);
```

Temporarily disable replacement in your own code:

```php
add_filter( 'orphan_skip_replacement', '__return_true' );
// … your code …
remove_filter( 'orphan_skip_replacement', '__return_true' );
```

Customize the orphan terms (default lists live in `etc/terms-*.txt`):

```php
// add your own terms
add_filter( 'iworks_orphan_terms', function ( $terms ) {
    $terms[] = 'your-word';
    return $terms;
} );

// or remove selected defaults
add_filter( 'iworks_orphan_terms', 'remove_iworks_orphan_terms' );
function remove_iworks_orphan_terms( $terms ) {
    $default_orphans_to_remove = array( 'oraz', 'na', 'nie' );
    foreach ( $default_orphans_to_remove as $value ) {
        if ( $key = array_search( $value, $terms ) ) {
            unset( $terms[ $key ] );
        }
    }
    return $terms;
}
```

Use your own terms definition file instead of the bundled `etc/` lists:

```php
add_filter(
    'iworks_orphan_own_terms_file',
    function ( $file ) {
        return '/own/path/to/terms-file.txt';
    }
);
```

Change the capability required to manage the plugin settings (default
`manage_options`):

```php
add_filter( 'iworks/orphans/capability', 'my_orphans_capability' );
function my_orphans_capability( $capability ) {
    return 'unfiltered_html';
}
```

The legacy `iworks_orphans_capability` filter still works as a fallback
(deprecated since 3.7.0) — migrate to the new name.

Exclude specific HTML elements from replacement by their CSS class —
every element carrying one of the listed classes (and all of its
descendants) keeps its original spacing:

```php
add_filter( 'iworks/orphans/skip-classes', 'my_orphans_skip_classes' );
function my_orphans_skip_classes( $classes ) {
    $classes[] = 'my-no-orphans';
    return $classes;
}
```

The class `skip-orphans-check` is excluded out of the box, and more
class names can be set in the **Excluded CSS Classes** field on the
settings page (Appearance → Orphans), so in any block or builder you
can simply add a listed class to an element:

```html
<div class="my-section skip-orphans-check">i w z o na do …</div>
```

#### Filter reference

Since 3.4.5 all plugin filters use the namespaced `iworks/orphans/…` schema.
Every legacy `iworks_orphan_*` name still works as a **deprecated fallback**
(deprecated since 3.7.0, kept as an alias). Since 3.6.0 the remaining public
`orphan_*` filters (except `orphan_replace` and `orphan_get_terms`) also have
namespaced names with the old ones kept as deprecated fallbacks, and the
options functions have prefixed aliases `iworks_orphans_get_options()` /
`iworks_orphans_options()`.

| Filter                                   | Legacy name (deprecated 3.7.0)                | Purpose                                                       |
| ---------------------------------------- | --------------------------------------------- | ------------------------------------------------------------- |
| `orphan_replace`                         | —                                             | Apply replacement to any string / custom field                |
| `iworks/orphans/skip-replacement`        | `orphan_skip_replacement`                     | Temporarily disable replacement                               |
| `orphan_get_terms`                       | —                                             | Get the current orphan terms                                  |
| `iworks/orphans/allowed-filters`         | `orphan_allowed_filters`                      | Change the list of content filters the plugin hooks           |
| `iworks/orphans/replace-acf`             | `orphan_replace_acf`                          | Turn off replacement for selected ACF fields                  |
| `iworks/orphans/replace-gettext`         | `orphan_replace_gettext`                      | Turn off replacement in translation functions                 |
| `iworks/orphans/capability`              | `iworks_orphans_capability`                   | Change the settings-page capability                           |
| `iworks/orphans/terms`                   | `iworks_orphan_terms`, `iworks_orphan_therms` | Add/remove/replace orphan terms                               |
| `iworks/orphans/own-terms-file`          | `iworks_orphan_own_terms_file`                | Use a custom terms definition file                            |
| `iworks/orphans/own-terms-filename`      | `iworks_orphan_own_terms_filename`            | Use a custom terms file name                                  |
| `iworks/orphans/terms-files`             | `iworks_orphan_terms_files_array`             | Change the array of terms files to load                       |
| `iworks/orphans/protected-tags`          | `iworks_orphan_protected_tags`                | Change HTML tags whose content is never replaced              |
| `iworks/orphans/skip-classes`            | —                                             | Exclude elements by CSS class (default: `skip-orphans-check`) |
| `iworks/orphans/apply-to-all-languages`  | `iworks_orphan_apply_to_all_languages`        | Apply replacements to all languages                           |
| `iworks/orphans/get-post-types-args`     | `iworks_orphan_get_post_types_args`           | Arguments for the settings post-type selector                 |
| `iworks/orphans/get-post-types`          | `orphan_get_post_types`                       | Post types offered in the settings selector                   |
| `iworks/orphans/options-cached`          | `orphans_indicator_options_cached`            | Filter the cached options-config array                        |
| `iworks/orphans/export/plugins`          | `iworks_orphans_export_plugins`               | Toggle plugins data in the JSON export                        |
| `iworks/orphans/export/theme`            | `iworks_orphans_export_theme`                 | Toggle theme data in the JSON export                          |
| `iworks/orphans/replace`                 | `iworks_orphan_replace`                       | Replacement hook (consumed by the plugin)                     |
| `iworks/orphans/etc/config/integrations` | `orphans/etc/config/integrations`             | Integrations inject their settings fields                     |
| `iworks/orphans/use-options-cache`       | `orphans_indicator_options_use_cache`         | Disable the options-config cache                              |

For the full behavior, see the docblocks in
`includes/iworks/class-iworks-orphan.php`.

### Tests

The plugin ships a self-contained PHPUnit test suite (no WordPress test
case, no external test scaffold — only `phpunit/phpunit` from Composer).
Tests run against lightweight WordPress function stubs plus the **real**
`WP_HTML_Tag_Processor` from a local WordPress core checkout, so the
HTML parsing behavior under test matches production.

```bash
composer install    # once — installs phpunit into vendor/
bun run test        # full suite, --testdox output
```

The HTML API classes are loaded from a WordPress core checkout found
relative to the plugin directory. Set the `ORPHANS_TEST_WP_PATH`
environment variable to point at another checkout (or its extracted
`wp-includes`); without either, entity-decoding tests cannot run.

CI runs the suite on every push to `master` and every pull request
(PHP 8.0–8.5 matrix, see `.github/workflows/tests.yml`).

To run a single group:

```bash
vendor/bin/phpunit --configuration tests/php/phpunit.xml --group protected-tags
```

The suite is organized as one class per group in `tests/php/tests/`,
sharing helpers from `tests/php/OrphanTestCase.php`:

| Group                                                          | Covers                                                                                |
| -------------------------------------------------------------- | ------------------------------------------------------------------------------------- |
| `PlainStringReplacement`                                       | Core nbsp insertion in plain strings                                                  |
| `HtmlContent`                                                  | Mixed HTML content handling                                                           |
| `ProtectedTags` / `ProtectedTagsAreSkipped`                    | Protected tags: default list, custom configs, rawtext semantics                       |
| `NumbersStayTogether`                                          | Number–unit grouping                                                                  |
| `NbspCharacterIntegrity`                                       | U+00A0 is never double-encoded or mangled                                             |
| `PostPageTitleAndContent` / `UpdateDeletePostPage`             | Post/page filters and lifecycle hooks                                                 |
| `CreateModifyTagCategory` / `UpdateDeleteTagCategory`          | Term filters and lifecycle hooks                                                      |
| `ShortcodeGuard` / `AdminFeedContextGuards`                    | Divi shortcode guard, feed/admin context skipping                                     |
| `LocaleGate` / `LanguageOptionSecurity` / `LanguageFileOption` | Language gating and the language-file option surface                                  |
| `OwnOrphansOptionSecurity`                                     | Custom terms option: escaping, ReDoS safety, entity round-trip                        |
| `ConfigFieldsSecurity`                                         | All config fields against hostile values                                              |
| `XssPayloads`                                                  | 21-payload OWASP matrix (stored XSS, handler/URI injection, CSTI, dangling markup, …) |
| `PassThroughMethods`                                           | Non-replacing public methods stay pass-through                                        |

A key invariant asserted throughout: the plugin only ever inserts U+00A0
into text nodes — it never decodes entities, never rewrites attributes,
and never modifies content inside protected tags.
