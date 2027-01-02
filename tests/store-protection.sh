#!/usr/bin/env bash
# Prepared Mac only. Synthetic sites, products and credentials stay in the offline Playground.
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
root=$PWD
lab=$(mktemp -d)
trap 'rm -rf -- "$lab"' EXIT
cmp -s playground/package-lock.json dist/lab/.installed-lock || {
  echo 'Prepare the offline Playground with playground/Launch.command --test first.' >&2
  exit 1
}
cp playground/site.mjs tests/store-protection.mjs "$lab/"
cp dist/lab/{wordpress.zip,mcp-adapter.0.7.4.zip} dist/providers/woocommerce.11.4.2.zip "$lab/"
cp -cR dist/lab/node_modules "$lab/"
mkdir "$lab/itc-abilities-mcp"
cp -R assets includes vendor itc-abilities-mcp.php uninstall.php readme.txt "$lab/itc-abilities-mcp/"
if [[ ${1:-} == --with-11.3.1 ]]; then
  (cd dist/site/wordpress/wp-content/plugins && zip -qr "$lab/woocommerce.11.3.1.zip" woocommerce)
fi
cd "$lab"
grep -E '  (wordpress|mcp-adapter\.0\.7\.4)\.zip$' "$root/playground/inputs.sha256" | shasum -a 256 -c -
echo '33b13884501c8365cbb413b7071604e2f0fa7e0bf9de7054b567f4e440498a79  woocommerce.11.4.2.zip' | shasum -a 256 -c -
zip -qr candidate.zip itc-abilities-mcp
for archive in woocommerce.*.zip; do
  sandbox-exec -p '(version 1)(allow default)(deny network*)(allow network-bind network-inbound (local ip "localhost:*"))(deny process-fork)' \
    node_modules/node-bin-darwin-arm64/bin/node store-protection.mjs "$archive"
done
