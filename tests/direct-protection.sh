#!/usr/bin/env bash
# Prepared Mac only. The lab launcher blocks all networking and subprocesses.
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
root=$PWD
: "${WP_CLI_PHAR:?Set WP_CLI_PHAR to the approved wp-cli.phar}"
lab=$(mktemp -d)
trap 'rm -rf -- "$lab"' EXIT
mkdir "$lab/dist"
cp "$WP_CLI_PHAR" "$lab/wp-cli.phar"
cp -cR dist/site dist/cmd "$lab/dist/"
test -f "$lab/dist/site/wordpress/wp-content/db.php"
touch "$lab/dist/site/wordpress/.itc-direct-test"
plugin="$lab/dist/site/wordpress/wp-content/plugins/itc-abilities-mcp"
mv "$plugin" "$lab/old-plugin"
mkdir "$plugin"
cp -R assets includes vendor itc-abilities-mcp.php "$plugin/"
cd "$lab"
F="$lab" dist/cmd eval-file "$root/tests/direct-protection.php"
