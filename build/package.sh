#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
root=$PWD
version=$(awk '/^ \* Version:/ {print $3}' itc-abilities-mcp.php)
[[ -n "$version" && "$(sed -n 's/^Stable tag: //p' readme.txt)" == "$version" ]]
temp=$(mktemp -d)
trap 'rm -rf -- "$temp"' EXIT
pkg="$temp/itc-abilities-mcp"
mkdir -p "$pkg/build" "$root/dist"
cp -R assets includes LICENSE itc-abilities-mcp.php uninstall.php readme.txt composer.json composer.lock "$pkg/"
python3 -I build/i18n.py stage "$pkg"
cp build/class-oauth-preparation.php "$pkg/build/"
# Generate runtime autoload metadata from the distribution manifest. The build
# helper is invoked once by the packager and is never part of that autoloader.
php -r '
$file = $argv[1];
$manifest = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
unset($manifest["scripts"], $manifest["autoload"]);
file_put_contents($file, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL);
' "$pkg/composer.json"
COMPOSER_ROOT_VERSION="$version" composer --working-dir="$pkg" install --no-dev --no-plugins --no-scripts --prefer-dist --no-interaction
php -r 'require $argv[1]; ItouchCode\AbilitiesMcp\Build\OAuthPreparation::prepare();' "$pkg/build/class-oauth-preparation.php"
rm "$pkg/build/class-oauth-preparation.php"
rmdir "$pkg/build"

cd "$temp"
zip -q -r "itc-abilities-mcp-$version.zip" itc-abilities-mcp
unzip -tq "itc-abilities-mcp-$version.zip"
mkdir "$temp/verify"
unzip -qq "itc-abilities-mcp-$version.zip" -d "$temp/verify"
artifact="$temp/verify/itc-abilities-mcp"
[[ ! -e "$artifact/build" ]]
if grep -R -F 'class-oauth-preparation.php' "$artifact"; then exit 1; fi
php -r 'require $argv[1]; exit(defined("WPMedia\\MCP\\OAuth\\Auth\\TokenEndpoint::APPLICATION_ID_FILTER") ? 0 : 1);' "$artifact/vendor/autoload.php"
mv "itc-abilities-mcp-$version.zip" "$root/dist/"
cd "$root/dist"
sha256sum "itc-abilities-mcp-$version.zip" > "itc-abilities-mcp-$version.zip.sha256"
