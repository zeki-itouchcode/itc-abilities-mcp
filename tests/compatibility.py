"""Public version watch. No credentials, archive downloads or automatic allowlist changes."""
from concurrent.futures import ThreadPoolExecutor
import json
import os
from pathlib import Path
import re
import sys
from urllib.request import Request, urlopen

LOCK = Path(__file__).with_name("compatibility.json")
PLUGINS = ("mcp-adapter", "woocommerce", "advanced-custom-fields", "wordpress-seo",
           "seo-by-rank-math", "elementor")
SOURCES = {
    "WordPress": "https://api.wordpress.org/core/version-check/1.7/",
    "Codex CLI": "https://api.github.com/repos/openai/codex/releases/latest",
    "Claude Code": "https://api.github.com/repos/anthropics/claude-code/releases/latest",
    "ITC Forms": "https://itouchcode.com/docs/forms/latest.json",
    "Media Workspace docs": "https://itouchcode.com/docs/media-workspace/changelog/",
    **{slug: "https://api.wordpress.org/plugins/info/1.2/?action=plugin_information&request%5Bslug%5D=" + slug
       for slug in PLUGINS}
}


def parse(name, payload):
    if name == "Media Workspace docs":
        version = re.search(r'<(?:span|h[23])\b[^>]*>\s*([0-9]+\.[0-9]+\.[0-9]+)\s*</', payload.decode()).group(1)
    else:
        body = json.loads(payload)
        if name == "WordPress":
            version = body["offers"][0]["version"]
        elif name in ("Codex CLI", "Claude Code"):
            if body.get("draft") or body.get("prerelease"):
                raise ValueError("Not a stable release")
            version = body["tag_name"].removeprefix("rust-").removeprefix("v")
        else:
            if name in PLUGINS and body.get("slug") != name:
                raise ValueError("Unexpected product")
            version = body["version"]
    if not re.fullmatch(r"[0-9]+(?:\.[0-9]+){1,3}", version):
        raise ValueError("Unrecognized release")
    return version


def observe(name):
    try:
        req = Request(SOURCES[name], headers={"User-Agent": "ITC-Compatibility/1.0"})
        with urlopen(req, timeout=15) as response:
            if response.geturl() != SOURCES[name]:
                raise ValueError("Check upstream redirect")
            return parse(name, response.read(4000000))
    except (OSError, ValueError, AttributeError, KeyError, TypeError, IndexError):
        return None


def report(baseline, checks):
    rows = ["| Product | Reference | Seen | Action |", "|---|---|---|---|"]
    success = set(checks) == set(baseline) == set(SOURCES)
    for name in SOURCES:
        actual = checks.get(name)
        action = "Recheck feed" if not actual else "Repeat compatibility tests" if baseline.get(name) != actual else "Unchanged"
        success = success and action == "Unchanged"
        rows.append(f"| [{name}]({SOURCES[name]}) | {baseline.get(name, 'Missing')} | {actual or 'Unavailable'} | {action} |")
    return success, "\n".join(rows)


if __name__ == "__main__":
    with ThreadPoolExecutor(4) as pool:
        observed = dict(zip(SOURCES, pool.map(observe, SOURCES)))
    ok, output = report(json.loads(LOCK.read_text()), observed)
    print(output)
    if os.environ.get("GITHUB_STEP_SUMMARY"):
        with open(os.environ["GITHUB_STEP_SUMMARY"], "a") as summary:
            print("### Version drift only. No compatibility or client approval implied.\n", output, file=summary)
    sys.exit(0 if ok else 1)
