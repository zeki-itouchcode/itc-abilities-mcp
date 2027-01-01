# Keeping MCP connections available

ITC MCP → Overview explains why connections are paused. Update both plugins from a trusted source. Check the notice again and test a draft with an existing connection. Keep a security hold in place until the affected code is fixed. Never downgrade to a vulnerable version to clear a warning.

## How eligibility works

The [reviewed versions](../includes/class-adapter-policy.php) include 0.7.2, 0.7.3 and 0.7.4. The connector requires the exact installed version and its matching fingerprint over 21 permission, tool and transport files. It checks which files supplied the classes. An unknown patch, a blocked version or even a harmless edit to these files can pause access. The connector leaves saved grants and sessions in place. Expired and revoked sessions stay invalid.

A hold disables this connector and its OAuth bootstrap. Other plugins’ MCP servers are outside its scope. The check runs locally without telemetry or a remote control service. A matching fingerprint cannot prove that all other code is safe.

## Scheduled release checks

The [read-only workflow](../.github/workflows/adapter-watch.yml) runs twice daily on the default branch and on manual dispatch. Watch the Actions results. Scheduled checks may be delayed or disabled.

1. Check public [upstream advisories](https://github.com/WordPress/mcp-adapter/security/advisories). The latest stable [GitHub release](https://github.com/WordPress/mcp-adapter/releases) and [WordPress.org package](https://wordpress.org/plugins/mcp-adapter/) must agree. Check the archive structure and all directory SHA-256 checksums. Verify the [previously reviewed ZIP](../tests/adapter-archive.sha256) before using it as a reference.
2. Hold rollbacks, prereleases, versions outside 0.7, changes to the file list and implementation changes for review. A newer patch can proceed when only the two top-level readmes and the expected version strings in the header, Adapter class and generated Composer metadata differ. Compare the candidate byte for byte with that expected package.
3. Stage the exact version, execution fingerprint and archive hash in a temporary copy. Check the package against that policy, including all bundled security holds. No downloaded PHP runs on the host.
4. Test that same download and staged policy in a fresh WordPress 7.2 Playground with PHP 8.4 and SQLite inside an unprivileged, offline container. The probe seeds a synthetic Editor session and tests discovery, inspection, draft creation, denial of publication, permission removal, assignment expiry, human publishing capability and revocation. It also checks that unsupported versions and altered files stop OAuth startup. This covers server behavior with a bearer token. Browser consent, token refresh, desktop clients and Multisite require separate testing.
5. For a compatible patch, the job updates the temporary checkout, reruns the PHP and monitor suites and builds the complete plugin ZIP offline, including translations. The only permitted translation lock change is the source fingerprint after adding one literal version and digest. A stale input or modified translation stops the proposal.
6. On a verified new patch, download the **adapter-update** artifact from that run. It contains a proposed change to the exact version and fingerprint, archive pin and Adapter reference in the version watch. Verify the run and review the diff before applying it with `git apply --check adapter-update.patch` and `git apply adapter-update.patch`. The workflow never commits, pushes, publishes or modifies sites. An unchanged release produces no patch. The separate metadata job continues to flag version drift until the reference change lands.

A failed check, unavailable feed or missing test result blocks the proposal. For implementation changes, compare official archives and upstream changes, replay allowed and denied operations and OAuth on the approved WordPress test site, then update the policy, archive pin and compatibility reference together after review. Never accept a digest solely because a test failed.

## Local checks

- Run `php tests/adapter-policy.php` and `python3 -B tests/test-monitor-adapter.py` for offline cases. The synthetic version bump in the fixtures has no effect on a checkout or site.
- Run `python3 -B tests/monitor-adapter.py` for public release, advisory and static file checks. A new version needs the isolated test. The static check never starts WordPress.
- With Composer dependencies installed, Docker running and GNU timeout, sha256sum, curl, zip and npm available, run `python3 -B tests/monitor-adapter.py --verify adapter-update.patch` from the repository root. Choose a new output path. The probe prepares temporary inputs from the checkout and locked Playground dependencies. Only the test container loads the downloaded Adapter.

Run `python3 -B tests/test-compatibility.py` for offline metadata cases. Run `python3 -B tests/compatibility.py` to compare public WordPress, provider and CLI versions against `tests/compatibility.json`. Investigate changed, missing or malformed responses and repeat the corresponding tests before updating a reference. A matching version confirms only the feed reading. The references confer no trust, grant or client approval. Media Workspace uses the public documentation version, which may lag its plugin builds.

## Security response

The bundled range list takes priority. An operator can add an emergency restriction in wp-config.php by defining ITCABMC_BLOCKED_ADAPTER_VERSIONS as a PHP array of exact version strings. This cannot override the bundled restrictions. The setting affects the whole network. Use a corrected release and revoke compromised credentials before restoring access if an advisory calls for it.

On a new advisory, verify the upstream affected ranges and fixes, record inclusive ranges in AdapterPolicy::BLOCKED, add boundary tests, update the monitor acknowledgement and ship a reviewed connector update promptly. A monitor failure does not remotely change customer sites. New disclosures are only enforced once the local policy is updated or an operator applies an emergency hold. No advisory feed guarantees complete coverage.
