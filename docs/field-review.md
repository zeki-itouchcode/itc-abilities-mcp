# Private evaluation · 1 January 2027

Local development from upstream 1.4.0 at `6f00e4a`. No new version, release or change to a public site. The test data is synthetic. The test site, database, plugin code, MCP Adapter and HTTP responses are real local executions.

## What worked

- **Private package.** Composer validation and tests, PHP syntax, WordPress coding standards, translation checks and offline packaging passed. WordPress Plugin Check returned no errors. Core's requests for theme and plugin updates were blocked in the offline test. This does not constitute a directory review. New interface strings use English where a reviewed translation is unavailable.
- **Connection.** In WordPress Playground with WordPress 7.2, PHP 8.4.29 and Adapter 0.7.4, the preconfigured Editor retained the WordPress publish capability. Two MCP draft creations returned HTTP 200. Publication preview requests returned HTTP 403 and both posts stayed drafts. The test client could see one draft tool before assignment. After assignment it could see four work tools, only one of the drafts, and direct draft creation failed. After revocation it could discover zero tools and inspection returned HTTP 403. The integration flag was deliberately off in this example.
- **Actual content.** The guest client proposed changing “wheel throwing” to “pottery”. The database remained unchanged until an administrator approved it. Approval applied the proposed content. Restoration recovered the original bytes. A new review ended in rejection. The interactive demo also refused an incorrect origin and reuse of a submitted form.
- **Review integrity.** WordPress CLI on a separate local WordPress 7.2 site with PHP 8.5.6 tested the admin forms, wrong user, an unassigned post, read-only work, expiry, provider restrictions, protected text, duplicate submission, changed page, policy withdrawal, rejection, undo after a later edit and cleanup across batches. The activity log records a proposed change separately from a completed edit. These exercises used SQLite. A race under simultaneous production traffic and MySQL storage engines remains unmeasured.
- **Admin display.** A headless Chrome test used WordPress-rendered setup, research and assignment fragments with local styles. The test checked horizontal fit at actual widths of 320, 390, 768 and 1280 pixels. It exercised user switching, selecting summaries, rejecting malformed input, choosing the newest duplicate and marking stale and paused sites. These checks do not cover the full surrounding WordPress shell or a physical phone.
- **Consent.** Offline tests cover dismissal, report preview, withdrawal, expiry, multisite restrictions and a stubbed transport. No participant was enrolled and no report was sent to the receiving service.
- **Version watch.** Eleven public reference versions were read and compared. The offline checks rejected changed, malformed and missing results. This branch extends the existing workflow for a future release. No remote workflow was started or modified.

## Integration coverage

| Provider | Evidence | Limit |
| --- | --- | --- |
| [WooCommerce](https://wordpress.org/plugins/woocommerce/) | 11.4.2 identified a cart block in Playground. The separate site tested 11.3.1 and refused edits to a configured cart page. | No orders or payments |
| [Advanced Custom Fields](https://wordpress.org/plugins/advanced-custom-fields/) | 6.8.13.1 detected a newly registered group for pages | Count only |
| [Yoast SEO](https://wordpress.org/plugins/wordpress-seo/) and [Rank Math](https://wordpress.org/plugins/seo-by-rank-math/) | 29.1 and 1.0.285 separately detected a change from missing to present in a custom description | No metadata writing or claim about search performance |
| [Elementor](https://wordpress.org/plugins/elementor/) | 4.4.6 detected the builder flag. A separate check refused a proposal on builder content. | No builder document edits |
| [ITC Forms](https://itouchcode.com/docs/forms/changelog/) | 0.16.3 returned the reviewed starter catalog to an authorized account and withheld it from the test Editor | No entry data or remote form edits |
| [Media Workspace](https://itouchcode.com/docs/media-workspace/changelog/) | Existing reviewed tool bindings retained. Image checks ran with the media provider absent. | No independent installed-provider test in this pass. Documentation reported 0.3.44. The existing reviewed bindings include builds through 0.3.46. |

## Comparison on clean sites

Each run started with an isolated WordPress 7.2 instance and Adapter 0.7.4, measured the initial registry as an administrator, activated one package, then read the registry on two new requests. All seven activated, returned consistent registry data on repeat inspection and kept the Editor role capabilities unchanged.

| Package | Additional WordPress abilities | Of these, explicit MCP public flag |
| --- | ---: | ---: |
| [Agent Abilities for MCP](https://wordpress.org/plugins/agent-abilities-for-mcp/) 1.14.0 | 0 | 0 |
| [Enable Abilities for MCP](https://wordpress.org/plugins/enable-abilities-for-mcp/) 3.2.2 | 72 | 72 |
| [FlitAgent](https://wordpress.org/plugins/flitagent/) 1.1.0 | 0 | 0 |
| [miniOrange](https://wordpress.org/plugins/miniorange-secure-mcp-server/) 1.6.2 | 325 | 0 |
| [Spoko Content MCP](https://wordpress.org/plugins/spoko-content-mcp/) 2.9.2 | 20 | 20 |
| [ITC Abilities MCP](https://wordpress.org/plugins/itc-abilities-mcp/) 1.4.0 | 8 | 8 |
| Development branch | 13 | 13 |

A zero may indicate a different protocol, dependency or setup requirement. A public flag describes registration metadata. It grants no user access by itself. Counts say nothing about security, usefulness or onboarding quality. The decision to focus on controlled review needs a human comparison before any superiority claim.

## Reproduce

From the checkout on the prepared Mac run `composer test`, `python3 -B tests/test-compatibility.py` and the following private exercises. Pinned checksums live next to the scripts.

```sh
playground/Launch.command --test
playground/Launch.command --verify-ui
playground/Launch.command --benchmark
playground/Launch.command --providers
```

The packaged workflow and UI runs used the local development ZIP with `--package` before the test flag. Provider and registry comparisons used work-in-progress source snapshots before the final activity labeling and form refinements. The CLI regression fixture `tests/work-live.php` requires a disposable local-only installation at `https://pilot.invalid`, the lab marker, disabled cron and blocked outbound HTTP. It creates local accounts and content. Never run this fixture against a customer or production site. The layout test uses only the three exported synthetic fragments under `dist/site`.

## How to measure the next trial

Observe five consenting WordPress editors on disposable sites. Counterbalance the order of the public plugin and this branch for the common draft task. Use the same supported assistant and prompt. Time from activation to the first saved draft including connection and authentication. Record failures, help required, denied publication attempts and whether the normal Editor can still publish. Report median completion time for successful attempts alongside all five outcomes. Two minutes is a target.

Separately ask each person to assign one page, spot a deliberately incorrect suggestion, reject it, approve a correct one and undo it. Record wrong-page access, unintended saves and failed restores individually. Stop a trial on any uncontrolled write. Follow up seven days later on a voluntary repeat draft. Keep missing responses separate. The optional draft study measures site activity, which can include different people. It cannot establish individual retention or explain download counts. No participants were recruited, contacted or measured here.
