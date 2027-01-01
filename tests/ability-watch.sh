#!/usr/bin/env bash
# Prepared Mac only. The site, users, plugin replacement and cookies live in memory.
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
cp playground/site.mjs tests/ability-watch.mjs docs/examples/reading-time.php "$lab/"
cp dist/lab/{wordpress.zip,mcp-adapter.0.7.4.zip} "$lab/"
cp -cR dist/lab/node_modules "$lab/"
mkdir "$lab/itc-abilities-mcp"
cp -R assets includes vendor itc-abilities-mcp.php uninstall.php readme.txt "$lab/itc-abilities-mcp/"
cd "$lab"
grep -E '  (wordpress|mcp-adapter\.0\.7\.4)\.zip$' "$root/playground/inputs.sha256" | shasum -a 256 -c -
zip -qr candidate.zip itc-abilities-mcp
sandbox-exec -p '(version 1)(allow default)(deny network*)(allow network-bind network-inbound (local ip "localhost:*"))(deny process-fork)' \
  node_modules/node-bin-darwin-arm64/bin/node ability-watch.mjs
