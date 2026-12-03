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
