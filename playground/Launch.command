#!/bin/bash
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
root=$PWD
mkdir -p dist/lab
cd dist/lab
shasum -a 256 -c "$root/playground/inputs.sha256"
cp "$root/playground/"{package*.json,*.mjs} .
node=node_modules/node-bin-darwin-arm64/bin/node
if [[ ! -x "$node" ]] || ! cmp -s package-lock.json .installed-lock; then
  npm ci --ignore-scripts --no-audit --no-fund --offline
  cp package-lock.json .installed-lock
fi
if [[ "${1:-}" == '--package' ]]; then
  (cd "$root/dist" && shasum -c itc-abilities-mcp-development.zip.sha256)
  cp "$root/dist/itc-abilities-mcp-development.zip" candidate.zip
  shift
else
  [[ -f "$root/vendor/autoload.php" ]]
  stage=$(mktemp -d)
  trap 'rm -rf -- "$stage"' EXIT
  mkdir "$stage/itc-abilities-mcp"
  cp -R "$root/"{assets,includes,vendor,itc-abilities-mcp.php,uninstall.php,readme.txt} "$stage/itc-abilities-mcp/"
  (cd "$stage" && zip -qr candidate.zip itc-abilities-mcp)
  mv "$stage/candidate.zip" candidate.zip
fi
if [[ "${1:-}" == '--benchmark' ]]; then
  (cd ../bench && shasum -a 256 -c "$root/playground/competitors.sha256")
  result=0
  for archive in $(awk '{print "../bench/"$2}' "$root/playground/competitors.sha256") itc-abilities-mcp.1.4.0.zip candidate.zip; do
    sandbox-exec -p '(version 1)(allow default)(deny network*)(allow network-bind network-inbound (local ip "localhost:*"))(deny process-fork)' "$node" compare.mjs "$archive" || result=1
  done
  exit "$result"
elif [[ "${1:-}" == '--providers' ]]; then
  (cd ../providers && shasum -a 256 -c "$root/playground/providers.sha256")
  result=0
  for archive in $(awk '{print "../providers/"$2}' "$root/playground/providers.sha256"); do
    sandbox-exec -p '(version 1)(allow default)(deny network*)(allow network-bind network-inbound (local ip "localhost:*"))(deny process-fork)' "$node" providers.mjs "$archive" || result=1
  done
  exit "$result"
elif [[ "${1:-}" == '--test' ]]; then
  sandbox-exec -p '(version 1)(allow default)(deny network*)(allow network-bind network-inbound (local ip "localhost:*"))(deny process-fork)' "$node" demo.mjs --test
else
  "$node" demo.mjs "$@"
fi
