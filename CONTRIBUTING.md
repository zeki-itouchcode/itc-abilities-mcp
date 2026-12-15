# Develop and test ITC Abilities MCP

Use PHP 8.2 or newer and Composer 2. Install from the lockfile with `composer install --no-dev --no-plugins`. Composer applies the reviewed OAuth patch for per-site session identifiers. The build stops if the upstream file differs from its expected checksum. See [the patch](build/class-oauth-preparation.php) and [the extension guide](docs/extend.md).

Before opening a pull request, run `composer validate`, `composer audit`, `composer test` and PHP syntax checks on changed files. Describe the affected roles, the expected behavior with and without a grant, and the WordPress and MCP Adapter versions tested. Report suspected security issues through [the private channel](SECURITY.md).

## Build and verify a release

1. Keep the plugin header and the stable tag in [readme.txt](readme.txt) in sync. Update its changelog and document any changes to permissions, dependencies or external services.
2. From a clean checkout run `bash build/package.sh`. This requires Composer, zip, unzip and sha256sum. The installable ZIP and SHA-256 file are written under `dist/`. The ZIP includes the prepared runtime dependencies.
3. Install that ZIP on the existing single-site test installation. Run Plugin Check against the installed package and the editorial regression with WP-CLI. Connect a temporary Editor, run a granted action, verify an unassigned action is denied, revoke the connection and retry. Remove the fixtures.
4. For membership or OAuth changes, repeat on the existing two-site network. Removing the Editor from one site must leave the other site's session usable.
5. Submit the checked ZIP through the [WordPress.org plugin submission page](https://wordpress.org/plugins/developers/add/) using the owner's account. After approval, follow the directory team's instructions for the assigned SVN repository and release tag. A GitHub pull request or release alone does not publish to the directory.

Run PHPCS with WordPress Coding Standards 3.4.1 using `phpcs --standard=phpcs.xml.dist`. The same check runs in GitHub Actions for the shipped first-party PHP. The ruleset preserves the existing hyphenated class filenames. Line-specific exceptions explain the WordPress or OAuth constraint that requires them.

## Interface translations

The minimum supported WordPress version reads the plugin's Domain Path header. Keep the text domain equal to the slug. WordPress checks site language packs before the bundled catalog. Missing entries fall back to English. Test both precedence and partial coverage when changing the loader.

### Prepare a private review

Use WP-CLI with i18n and a local Python 3 environment with polib 1.2.0. No extra WordPress runtime dependency is needed. From the repository root, run the following with a new private destination outside the repository and one or more previous full plugin PO files.

    python3 -B build/i18n.py refresh /private/new /private/previous/itc-abilities-mcp-*.po

Use the global --wp option before the subcommand if wp is outside PATH. Files are named itc-abilities-mcp-LOCALE.po. Refresh matches context, singular and plural English exactly. Previously reviewed entries win. Missing strings are blank and unreviewed suggestions remain fuzzy. Existing output files are never overwritten. Review changes in meaning even when English is unchanged. Check role names, publishing, revocation, OAuth and connection errors in context.

### Accept a partial review

After a fluent reviewer has checked each selected entry, use the private review page's Export reviewed PO command. Its plugin export contains only reviewed entries. Confirm the locale, placeholders, links and plural forms and inspect the diff. The reviewer argument records the reviewer you identify, not a verified signature.

    python3 -B build/i18n.py import-reviewed /private/reviewed-itc-abilities-mcp-nb_NO.po --reviewer "Reviewer name"
    python3 -B tests/translations.py

The import merges selected entries into build/reviewed, compiles languages/*.mo and writes build/translations.json. Archive the source reviews privately. Commit the merged PO, binary and lock together. An import failure can leave a source edit. Check the diff and fix or revert it before proceeding. After PHP or JS changes run the following to verify reviewed keys against current source and refresh the lock.

    python3 -B build/i18n.py compile

Retired entries must be removed explicitly from the reviewed PO after inspection. If dropping a locale, remove its reviewed source and binary together and remove the lock if retiring the last locale. Packaging verifies the source and artifact hashes with standard Python and stages only compiled MO files. The directory check compares every packaged translation against the tag. English-only builds are valid when no approved catalogs exist. Never copy drafts, browser exports or directory readme translations into languages. JavaScript currently receives strings through PHP. If adding direct wp.i18n calls, add JSON generation and script translation registration first.

Directory listing translations are separate. Review against the published Stable Readme in GlotPress. These commands do not publish or submit translations.
