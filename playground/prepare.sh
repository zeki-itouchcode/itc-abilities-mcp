#!/bin/bash
# Prepare the local Mac sandbox from public, checked inputs. Launch.command works offline afterwards.
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
root=$PWD
get_files() {
  local manifest=$1 folder=$2 digest archive url
  mkdir -p "$folder"
  while read -r digest archive; do
    if [[ "$archive" == 'wordpress.zip' ]]; then
      url='https://wordpress.org/wordpress-7.2.zip'
    elif [[ "$archive" =~ ^[a-z0-9-]+[.][0-9.]+[.]zip$ ]]; then
      url="https://downloads.wordpress.org/plugin/$archive"
    else
      exit 1
    fi
    if [[ ! -e "$folder/$archive" ]]; then
      tmp=$(mktemp "$folder/.input.XXXXXX")
      curl -fsSL --max-redirs 3 --proto-redir '=https' --proto '=https' --max-time 120 --max-filesize 75000000 "$url" -o "$tmp"
      echo "$digest  $tmp" | shasum -c -a 256 -
      mv "$tmp" "$folder/$archive"
    fi
  done <"$root/playground/$manifest.sha256"
  (cd "$folder" && shasum -a 256 -c "$root/playground/$manifest.sha256")
}
get_files inputs dist/lab
if [[ "${1:-}" == '--comparison' ]]; then
  get_files competitors dist/bench
  get_files providers dist/providers
fi
cd dist/lab
cp "$root/playground/"package*.json .
if [[ ! -x node_modules/node-bin-darwin-arm64/bin/node ]] || ! cmp -s package-lock.json .installed-lock; then
  npm ci --no-audit --ignore-scripts --no-fund
  cp package-lock.json .installed-lock
fi
