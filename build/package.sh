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
cp build/prepare-oauth.php "$pkg/build/"
composer --working-dir="$pkg" install --no-dev --no-plugins --prefer-dist --no-interaction
rm -r "$pkg/build" "$pkg/composer.json" "$pkg/composer.lock"
cd "$temp"
zip -q -r "itc-abilities-mcp-$version.zip" itc-abilities-mcp
unzip -tq "itc-abilities-mcp-$version.zip"
mv "itc-abilities-mcp-$version.zip" "$root/dist/"
cd "$root/dist"
sha256sum "itc-abilities-mcp-$version.zip" > "itc-abilities-mcp-$version.zip.sha256"
