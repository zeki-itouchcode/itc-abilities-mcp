from compatibility import parse, report, LOCK
import json

reference = json.loads(LOCK.read_text())
assert report(reference, reference)[0]
assert not report(reference, {**reference, "Codex CLI": None})[0]
assert not report(reference, {**reference, "woocommerce": "999.1"})[0]
assert not report(reference, {})[0]
assert parse("Media Workspace docs", b'<script>1.3.8</script><span class="version">0.3.44</span>') == "0.3.44"
assert parse("WordPress", b'{"offers":[{"version":"7.2"}]}') == "7.2"
assert parse("Codex CLI", b'{"tag_name":"rust-v1.20.2"}') == "1.20.2"
for key, data in [("Claude Code", b'{"tag_name":"v3.0","prerelease":true}'),
                  ("woocommerce", b'{"version":"5.4","slug":"other"}'),
                  ("ITC Forms", b'{"version":"<fake>"}')]:
    try:
        parse(key, data)
    except ValueError:
        continue
    raise AssertionError(key)
print("Version watch fixtures passed")
