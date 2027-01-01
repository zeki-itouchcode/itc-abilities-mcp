# Keeping MCP connections available

ITC MCP → Overview explains why connections are paused. Update both plugins from a trusted source. Check the notice again and test a draft with an existing connection. Keep a security hold in place until the affected code is fixed. Never downgrade to a vulnerable version to clear a warning.

Compatible stable 0.7 patches starting with 0.7.2 use the existing grants and sessions. Expired and revoked sessions stay invalid. A hold disables this connector and its OAuth bootstrap. Other plugins’ MCP servers are outside its scope.

## How eligibility works

The connector compares the permission, tool and transport implementation against the reviewed files from the official 0.7.2, 0.7.3 and 0.7.4 packages. It checks which files supplied the classes. This covers the hook order, signatures and permission handling in those files. Even harmless edits to those files can pause access until reviewed. A matching fingerprint cannot prove that all other code is safe. The check runs locally without telemetry or a remote control service.

## Security response

The bundled range list takes priority. An operator can add an emergency restriction in wp-config.php by defining ITCABMC_BLOCKED_ADAPTER_VERSIONS as a PHP array of exact version strings. This cannot override the bundled restrictions. The setting affects the whole network. Use a corrected release and revoke compromised credentials before restoring access if an advisory calls for it.

The repository watch checks public upstream advisories and the latest directory package twice daily on the default branch. Run locally with `python3 -B tests/monitor-adapter.py`. No WordPress site is provisioned. The downloaded PHP is read as data. A failed check means review is needed, including on an outage. Watch the Actions results. Scheduled checks may be delayed or disabled.

On a new advisory, verify the upstream affected ranges and fixes, record inclusive ranges in AdapterPolicy::BLOCKED, add boundary tests, update the monitor acknowledgement and ship a reviewed connector update promptly. A monitor failure does not remotely change customer sites. New disclosures are only enforced once the local policy is updated or an operator applies an emergency hold. No advisory feed guarantees complete coverage.

For changed files, compare official archives and upstream changes, replay allowed and denied operations and OAuth on the approved WordPress test site, then update the reviewed fingerprints only after review. Never accept a new digest solely because a test failed.

The development branch also checks public WordPress, provider and CLI version metadata using `tests/compatibility.py` in the same workflow. Run `python3 -B tests/test-compatibility.py` for offline cases. Run `python3 -B tests/compatibility.py` to compare current public feeds against `tests/compatibility.json`. A changed, missing or malformed response requires investigation. Compare the upstream changes and repeat the corresponding tests before updating a reference. A matching version confirms only the feed reading. The references confer no trust, grant or client approval. Media Workspace uses the public documentation version, which may lag its plugin builds.
