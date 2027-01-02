# Private evaluation · 2 January 2027

Development from upstream 1.4.0 at `6f00e4a`. No release or production change. The test data is synthetic. Runs were local unless explicitly marked as temporary HTTPS checks.

## Independent recheck of `45f0f7f` and local corrections · 2 January 2027

Claude Opus 5.6 confirmed all five fixes by static review and found no blocker for a supervised trial. Git contains the Editor image at that commit. The reviewer did not execute the tests or review the two subsequent corrections below.

- A simulated 51-person role reproduced the missing confirmation prompt in Chrome. The editor now keeps new selections, focuses the checkbox and sends no request until confirmation. Removing access still works without confirmation. WordPress rejected an unconfirmed addition and accepted a confirmed one on both databases.
- The WordPress protection test now registers its completion guard before bootstrap and marks completion after the last block editor assertion. Injecting a zero exit before bootstrap, before the Settings checks and during the editor checks failed the run in all three cases. The unmodified offline and WordPress runs passed.

The corrected local ZIP has SHA-256 `53023725d71a6c81a7e086dfd9153833757b46b1c28bfcb0ba97892d3da6c38f`. Of its 111 files only `assets/settings.js` differs from the HTTPS trial package. The active trial kept its original build. Isolated MySQL 8.4.0 and MariaDB 11.4.14 each produced the same 220 passing assertions, including repeated scenarios. Both exercised MyISAM, InnoDB, rollback, concurrent decisions and downgrade. The old version still logged missing-ability notices on downgrade. Chrome admin views and walkthroughs passed at 320, 390, 768 and 1280 pixels. Offline Plugin Check, Playground, local SVN rehearsal, Composer, translation and coding checks passed.

## Follow-up to the independent review of `5229ad5` · 2 January 2027

The private development ZIP keeps the 1.4.0 header. Its SHA-256 is `fba429cd1bed4d0e3575f079461f9eb15c76d61a1974dcf6f29dedbaec87b696`. The review covered the preceding commit. The following are the implementer's checks of the fixes.

- MySQL with the options, users and usermeta tables switched separately to MyISAM showed the affected editor's InnoDB warning. Existing access and sign-in stayed available. Stale saves still returned 409. Chrome exercised the rendered role and user forms with simulated 409, 422 and 500 responses. Restoring InnoDB cleared the warning. The transaction and downgrade runs passed. Older code logged missing-ability notices on downgrade.
- Regression checks cover the role recorded on a save, the account and item on a declined request, no role on a site-wide change, an update filter that reports success without storing access, and preserving editing when creation is disabled. The suggestion walkthrough now shows an Editor. Both walkthroughs ran at 320, 390, 768 and 1280 CSS pixels.
- WordPress 6.9 and 7.2 with Adapter 0.7.4 passed the OAuth route, permission and draft checks. WordPress 7.2 also passed with a persistent SQLite object cache across processes. A local two-domain Multisite fixture passed 21 checks including cross-site separation, removal of membership and network pause. Plugin Check, Playground actions, UI checks and a disposable local SVN rehearsal passed.
- **Temporary HTTPS check.** A separate WordPress 7.2 and PHP 8.4.29 instance used a path on an existing test hostname. All 111 plugin files matched the ZIP. Both discovery URL forms returned 200, anonymous MCP returned 401, and a scripted Contributor sign-in reached the correct Claude consent page. It stopped before consent. The sandbox used a local copy of Claude's public client metadata because outbound requests were disabled. This uncovered a trailing-slash redirect on OAuth URLs. The fix preserves case-sensitive state and leaves unrelated redirects alone.

**Pending at this checkpoint.** A real Claude web grant, draft and disconnect, an unaided first-time participant and the separately deferred native desktop test. The scripted request above does not establish those outcomes. Rebuild and verify any eventual release artifact separately.

## Private release rehearsal · 2 January 2027

For this rehearsal only, a disposable source copy used 1.5.0 for the header, stable tag and two unreleased headings. The source branch keeps 1.4.0 and the unreleased headings. No upload, public tag, release or production change was made. The 111-file test ZIP had SHA-256 `c8359c162d8f720bd3bd2bcc4a6b4d952fb3b219fd00a0ee37ab0871bb016a86`. Its PHP implementation, assets and languages matched the checkout. The package check compared the archive with the staged source. A disposable local SVN repository passed the dry run, trunk/tag/artwork readback, repeat with no changes and negative controls.

- **Permissions.** On WordPress 6.9 and 7.2 with Adapter 0.7.4 and PHP 8.5.6, the six draft previews agreed with actual calls. Subscribers could create neither type, Contributors could draft posts only, Editors could draft posts and pages. Denials left no item. The offline checks also verify both prompts, changed permissions and discovery wording.
- **Save failure.** Both versions passed 13 SQLite checks on the paired saves. MySQL 8.4 with 7.2 passed those cases plus the outer transaction control and rollback check. Failed writes, false success from filters and a discarded commit left grants and blocks intact. A separate concurrent approval race applied one decision and refused the other. The 1.4.0 downgrade checks withheld restricted access, with missing-ability notices from the old version. Plugin and core update calls were blocked in the offline lab.
- **Activity.** The offline suite covered refused, repeated and successful access changes and disabled logging. A disposable two-site network recorded pause and resume once each on the main site. Removing the Contributor on the second site left the first site's draft-only connection usable. The 108 assignment checks included decision attribution and a failed approval with no success entry. The 7.2 SQLite lab also passed 153 direct-action and 66 Adapter checks.
- **Sign-in.** In isolated Chrome against a loopback HTTPS site, waiting 64 seconds before logging in produced an expired state and no consent button. Restarting from the app showed the intended account. Codex CLI 0.180.0 and MCP Remote 0.17.2 both completed browser OAuth. MCP Remote discovered the single post draft tool, created a draft as the Contributor and received HTTP 403 for publishing. WordPress confirmed the author and draft status. The lab revoked that credential. The optional streaming GET returned 405, while the POST path worked. The test served Codex's public metadata from a local copy and routed the site's client document through WordPress REST. No model was needed for these calls.
- **Presentation and packaging.** The first listing image came from the packaged WordPress Overview with a Contributor selected. The screenshot check requires the account, role label and tip. The walkthroughs and admin fragments passed at 320, 390, 768 and 1280 CSS pixels. Composer, PHP lint, WordPress coding standards, translation checks, offline Plugin Check 2.2.0 and the private Playground passed. Deliberately exiting each of four guarded test scripts before assertions produced a failure.

**Still open.** No native ChatGPT or Claude desktop sign-in and no unaided first-time person were observed. A CLI run does not cover either. For the client test use an authorized, reachable, disposable HTTPS site and check the account, draft author, publication denial and disconnect. For the human trial give a new tester the listing, an administrator login and a separate Contributor on a clean test site. Ask them to connect their app, save one unpublished post as the Contributor and disconnect. Record elapsed time, assistance, wrong-account attempts, duplicate drafts and whether the revoked connection still works. Stop before any live operation. Repeat the package checks on any different archive.

## First post draft and disconnect · 2 January

The local development ZIP has SHA-256 `dacafbcd3140fa036552916699e008b00487c340502a25207569f33f7d0fa653`. Its version and stable tag remain 1.4.0. No release was made.

On three disposable WordPress 7.2 sites with Adapter 0.7.4, PHP 8.5.6 and SQLite, Chrome drove an administrator and a separate Contributor through setup. The contributor username appeared on the consent screen. A scripted local OAuth client used PKCE and the site's MCP Remote metadata, resolved internally through WordPress REST. Connections verified one tool. Each run saved one draft under the right author and refused publishing with HTTP 403. The draft remained intact after disconnecting through Connections, My assistant access and the individual access screen respectively. Each time, the old session and a new initialization with the old token returned HTTP 401.

The package passed the local payload comparison, private Playground tests and UI exercise. The disposable lab passed 153 direct-action and 105 assignment checks. Chrome checked the two walkthroughs and admin fragments at 320, 390, 768 and 1280 CSS pixels. Clipboard tests simulated success and denial. A missing WordPress bootstrap constant had let the offline connection-policy test exit early. It now reaches its final assertion and treats premature exit as failure.

The previous build also completed separate MCP Remote 0.17.2 and Codex CLI 0.180.0 browser sign-ins. The new build used the scripted client. No unaided first-time human trial or native ChatGPT or Claude desktop app trial was performed.

## Follow-up after the release review · 1 January

The earlier private ZIP had SHA-256 `cce438f16d1187792fdc8d33b22d0fcb65048a775b38a5ead11e93601ac5174d`. Its header and stable tag still read 1.4.0. Use the digest to distinguish it from the public installation. No upload or tag was made.

- WordPress 7.2 passed 153 direct-action checks and 104 assignment checks on disposable SQLite. Authors and Contributors saved titles with ampersands. Simple HTML drafts stayed editable. Separate cases covered protected prices, missing phrases, title search, invalid nonces and editor denial. The timed grant and Playground checks also passed.
- A subdirectory Multisite conversion of the local test installation verified approval and undo by a site administrator without network rights. The same account was stopped before saving or undoing an edit that would remove an iframe. Both single-site and network uninstall checks removed seeded ITC data and kept an unrelated option.
- The new review deadline applies only to new suggestions under newly granted assignments. Tests moved stored timestamps to exercise expiry and cleanup. Revocation and disconnect stopped approval during the extra day. This was a clock simulation.
- The packaged admin fragments passed Chrome checks at 320, 390, 768 and 1280 pixels. Search responses in Chrome were simulated. The WordPress AJAX handler was exercised separately. Plugin Check reported no errors offline. WordPress could not contact its update service in the isolated lab.

The trials used seeded sessions. A fresh desktop OAuth sign-in, an unaided first-time user trial and a release-numbered archive with an SVN rehearsal remain unverified. Earlier database concurrency results below describe their original builds.

## Previous development run

- In the private package an attempted price insertion returned an MCP error with a correction marker. The stored page was unchanged and a corrected suggestion used the one available submission. A separate WordPress test preserved the booking button and form shortcode byte for byte, withheld approval under a new restriction, respected another editor’s lock and refused undo when the wording became protected. No form was submitted.
- The disposable SQLite site passed 93 direct-action checks including both Adapter handlers, protected passages, publishing limits, changes made by save hooks, and readback after an uncertain commit. The tests used synthetic authentication. Desktop OAuth sign-in remains unverified here.
- The editor test loaded WordPress 7.2's own block packages in Chrome, isolated ITC's filter and serialized, parsed and restored a paragraph and a group. The PHP check separately exercised the administrator script registration. This does not cover every third-party block or editor combination.
- On the default server the WooCommerce tests exercised 8 registered store tools on 11.3.1 and 46 on 11.4.2. The tests covered discovery and denials, including a product deletion request, a replaced callback, a Subscriber, stricter permissions and switching the limit back off. All data was synthetic.

- The development ZIP passed the local directory payload check, offline Plugin Check, activation, draft-only creation and HTTP denial, authenticated discovery comparison, request and decline, one suggestion, human approval, undo, rejection and revocation. The separate 30-minute request test checked the expiry against the decision time, denied another page, verified that approval left content intact and confirmed early revocation. A server fixture uses a seeded token. A fresh desktop OAuth flow remains unobserved. The private demo also rejected cross-origin requests and repeated decisions.
- The MySQL 8.4.0 harness uses a throwaway Unix socket with IP networking disabled. Two processes entered one approval. Exactly one succeeded. A third verified the post and decision. With receipt storage suppressed, the edit rolled back. With the commit response suppressed after a real commit, the handler found both results without another save.
- Older forms and changed scopes were refused. Reordered input returned the existing suggestion. A superseded proposal left the active count. The official 1.4.0 package read no grants for still-connected assigned sessions before and after revocation, with custom and inherited permission sources. It logged notices for newer ability names. The newer grant format only protects connections assigned by this implementation.
- The in-memory site exercised authenticated admin screens, a sample provider, discovery over the default Adapter route and stale comparison rejection. Offline Chrome checked layout at 320, 390, 768 and 1280 CSS pixels and played the one-minute walkthrough at two widths. [Captured cards](walkthrough.html) show synthetic content.
- The release watch passed static checks against 0.7.4 and a native isolated WordPress probe. A synthetic metadata-only 0.7.5 fixture passed the runtime probe, patch application, PHP and watcher suites, fresh translation staging and a complete offline ZIP build in a temporary copy. Its fingerprint is absent from the actual support list. Docker and the enhanced hosted workflow remain untested. The pre-existing GitHub watch had 25 successful scheduled runs at `7d6ce51`, including [run 34](https://github.com/zeki-itouchcode/itc-abilities-mcp/actions/runs/53155622675). No scheduled run was returned for `6f00e4a` at inspection. Local Plugin Check had no reported errors. WordPress update lookups were deliberately blocked during offline runs.
- The packaging step verified version metadata, hashes and directory media locally. No SVN or public posting was performed.

## Earlier branch evidence

- **Private package.** Composer validation and tests, PHP syntax, WordPress coding standards, translation checks and offline packaging passed. WordPress Plugin Check returned no errors. Core's requests for theme and plugin updates were blocked in the offline test. This does not constitute a directory review. New interface strings use English where a reviewed translation is unavailable.
- **Connection.** In WordPress Playground with WordPress 7.2, PHP 8.4.29 and Adapter 0.7.4, the preconfigured Editor retained the WordPress publish capability. Two MCP draft creations returned HTTP 200. Publication preview requests returned HTTP 403 and both posts stayed drafts. The test client could see one draft tool before assignment. After assignment it could see four work tools, only one of the drafts, and direct draft creation failed. After revocation it could discover zero tools and inspection returned HTTP 403. The integration flag was deliberately off in this example.
- **Actual content.** The guest client proposed changing “wheel throwing” to “pottery”. The database remained unchanged until an administrator approved it. Approval applied the proposed content. Restoration recovered the original bytes. A new review ended in rejection. The interactive demo also refused an incorrect origin and reuse of a submitted form.
- **Review integrity.** WordPress CLI on a separate local WordPress 7.2 site with PHP 8.5.6 tested the admin forms, wrong user, an unassigned post, read-only work, expiry, provider restrictions, protected text, duplicate submission, changed page, policy withdrawal, rejection, undo after a later edit and cleanup across batches. The activity log records a proposed change separately from a completed edit. These exercises used SQLite. The later MySQL test above covers two simultaneous approvals in a disposable database. Production traffic remains unmeasured.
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

Each run started with an isolated WordPress 7.2 instance and Adapter 0.7.4, measured the initial registry as an administrator, activated one package, then read the registry on two new requests. All eight activated, returned consistent registry data on repeat inspection and kept the Editor role capabilities unchanged.

| Package | Additional WordPress abilities | Of these, explicit MCP public flag |
| --- | ---: | ---: |
| [Agent Abilities for MCP](https://wordpress.org/plugins/agent-abilities-for-mcp/) 1.14.0 | 0 | 0 |
| [Enable Abilities for MCP](https://wordpress.org/plugins/enable-abilities-for-mcp/) 3.2.2 | 72 | 72 |
| [FlitAgent](https://wordpress.org/plugins/flitagent/) 1.1.0 | 0 | 0 |
| [miniOrange](https://wordpress.org/plugins/miniorange-secure-mcp-server/) 1.6.2 | 325 | 0 |
| [Spoko Content MCP](https://wordpress.org/plugins/spoko-content-mcp/) 2.9.2 | 20 | 20 |
| [ITC Abilities MCP](https://wordpress.org/plugins/itc-abilities-mcp/) 1.4.0 | 8 | 8 |
| [Axle Agent Approvals](https://wordpress.org/plugins/axle-agent-approvals/) 1.5.0 | 1 | 1 |
| Development branch | 15 | 15 |

Two additional archives were excluded before execution. The downloaded files for [MCP Abilities Guard](https://wordpress.org/plugins/kevinplugins-mcp-abilities-guard/) 1.0.0 and [BuildWire](https://wordpress.org/plugins/buildwire/) 1.3.1 differed from their WordPress.org checksum responses. For BuildWire the mismatch was in the readme. The reason is unknown. Recheck both before including them.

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

## Additional local checks

On the prepared, offline Mac run `bash tests/protection-policy.sh`, `python3 -B tests/editor-protection.py`, `bash tests/direct-protection.sh` (with `WP_CLI_PHAR`) and `bash tests/store-protection.sh --with-11.3.1`. The latter requires both pinned WooCommerce fixtures.

Run `bash tests/ability-watch.sh`, `python3 -B tests/test-monitor-adapter.py`, `python3 -B tests/test-agency-study.py` and `python3 -B tests/walkthrough.py`. The last check uses Chrome and a virtual clock. To repeat the database test, prepare the pinned files in dist/lab, set `MYSQL_BASE` to an approved MySQL 8.4 or MariaDB 11.4 installation and `WP_CLI_PHAR` to an approved local WP-CLI executable, then run `bash tests/transaction-lab.sh` on macOS. Set `ITC_TEST_ARCHIVE` to the absolute path of a matching ZIP with its checksum file to test the packaged plugin. The test creates a socket-only database and removes only its own temporary tree. The fixture has no customer data.

## How to measure the next trial

Use the [six-person paired agency study](agency-study.md). No person has participated. No time, activation, preference or retention claim can be drawn from these developer tests.
