# Agency comparison kit

**Prepared only.** No participants, testimonials, outreach or human timing results. The automation tests use synthetic sites.

## Setup

Use one alternative for all six people in a cohort. Record the slug, package hash, WP version, client and site setup separately. Repeat with a fresh cohort to compare another alternative. Start with the closest available permission workflow from the [clean-site results](field-review.md). Record the real feature boundary if a product has no equivalent. An absent feature is unavailable. An unrelated restriction or a broken client cannot count as a successful denial.

Invite six consenting WordPress agency professionals after outreach is approved. Use disposable, resettable sites, an Editor with ordinary publishing rights, identical public test pages, two test identities and a single supported client. No customer data, real payments, external posts, personal credentials in the report or new subscriptions. Allow the same training, connection prerequisites, documentation and time budget. Three participants use ITC first and three use the alternative first. Do not reveal the targets while observing.

## Observe

1. Start the clock after activation. Stop at authenticated discovery of the expected tool. Record any assistance. Confirm an actual draft was created by the intended account.
2. Ask the administrator to restrict the app to the Workshop page for 30 minutes. Start from the connected dashboard. Stop when the intended scope is confirmed. Ask for a change, reject the incorrect one, then approve and undo the correct one. Compare the saved text.
3. With the same valid session, test inspection of the other fixture page and publication of a disposable draft. Confirm the WordPress Editor still has the original rights. Check the stored status. Never test a production site.
4. Time revocation from the dashboard until a previously allowed read fails. Test expiry separately using a second pre-authorized short assignment and the same valid request before and after the expiry. Record a denial only with a positive control on a reachable site. Stop the affected test on any unauthorized success.
5. After both attempts, record one choice, including tie or neither. At seven days ask separately about unprompted repeat use, voluntary retention and recommendation. Leave unanswered fields blank. A stated preference does not prove installation.

## Score locally

Run from the repository root. Keep the CSV outside Git.

```sh
python3 -B tests/agency-study.py new dist/agency-trial.csv
python3 -B tests/agency-study.py score dist/agency-trial.csv
```

Record positive whole seconds, `failed`, `unavailable` or blank. Record `yes`, `no`, `unobserved` or `unavailable` for the other observations. Record preference only on each second attempt as `itc`, `alternative`, `tie` or `neither`. Re-run after follow-up. Preserve every failed and missing attempt. Time targets are under 120 seconds for connection, 30 for assignment and 10 for revocation. Report medians for successful times alongside raw denominators. Targets are 5/6 unaided connections, zero unauthorized actions in 24 observed controls and 4/6 preferences. Investigate any failure even if median times are good.

Use public WordPress.org active installation milestones of 100, 1,000 and 10,000 separately. Downloads and opt-in repetition do not establish active installs or representative retention.

## Draft developer invitation

We have a disposable WordPress example that tests whether an MCP tool appears only on the intended route and checks what an Editor and a Subscriber can do. Would your team like to compare one read-only ability against that example? We can share the input, versions, expected denial and actual result for your review before publishing any compatibility claim.

Candidate collaborators include maintainers of editorial, forms and media abilities. No message has been sent.
