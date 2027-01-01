#!/usr/bin/env bash
# Called only by monitor-adapter.py after static checks. Work in its private directory.
set -euo pipefail
lab=$1
version=$2
root=$PWD
[[ $version =~ ^0\.7\.[1-9][0-9]{0,8}$ && -f "$lab/mcp-adapter.$version.zip" ]]

# Build the test copy from the checkout and its locked, prepared OAuth dependency.
plugin="$lab/../itc-abilities-mcp"
mkdir "$plugin"
cp -R assets includes vendor itc-abilities-mcp.php "$plugin/"
cp "$lab/../includes/class-adapter-policy.php" "$plugin/includes/"
(cd "$lab/.." && zip -qr lab/candidate.zip itc-abilities-mcp)
cp playground/{site.mjs,package.json,package-lock.json} tests/adapter-probe.mjs "$lab/"
cd "$lab"
curl --fail --silent --show-error --proto '=https' --max-time 120 --max-filesize 75000000 \
  https://wordpress.org/wordpress-7.2.zip -o wordpress.zip
grep '  wordpress.zip$' "$root/playground/inputs.sha256" | sha256sum -c -

# Use the container's Node instead of the Mac launcher's binary. Retain the locked WASM dependencies.
python3 -I - <<'PY'
import json
from pathlib import Path
for name in ('package.json', 'package-lock.json'):
    path = Path(name)
    data = json.loads(path.read_text())
    if name == 'package-lock.json':
        del data['packages']['node_modules/node-bin-darwin-arm64']
        del data['packages']['']['dependencies']['node-bin-darwin-arm64']
    else:
        del data['dependencies']['node-bin-darwin-arm64']
    path.write_text(json.dumps(data))
PY
npm ci --ignore-scripts --no-audit --no-fund

# Only disposable inputs are mounted. No checkout, Docker socket, credentials or external network.
# Do not pass container output to the Actions command processor.
image='node:24-bookworm-slim@sha256:57701ab7c5e907b8a28c043c4ae5dad66156fc2016bc05602f07d688cf2c0202'
docker pull --quiet "$image"
if ! result=$(timeout 120 docker run --rm --network none --read-only --cap-drop ALL \
    --security-opt no-new-privileges --pids-limit 128 --memory 2g --user "$(id -u):$(id -g)" \
    --mount "type=bind,src=$lab,dst=/lab,readonly" --tmpfs /tmp:rw,noexec,nosuid,size=128m \
    --workdir /lab "$image" node adapter-probe.mjs "$version" 2>&1) ||
    [[ "$result" != "PASS Adapter $version on WordPress 7.2" ]]; then
  echo 'Isolated WordPress verification failed. Hold this release for review.' >&2
  exit 1
fi
echo "$result"
