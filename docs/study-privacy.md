# Optional product research

Proposed addition to the [iTouchCode privacy policy](https://itouchcode.com/privacy/). This draft has not been published to the website.

## Your choice

Sharing starts off. Choosing to participate on one site applies only to the named product and study on that site. A different product, site or study would require a separate choice. All features work if you decline or stop.

### ITC Abilities MCP draft study

We want to learn where sites have difficulty connecting an assistant and creating a second draft. We plan to use combined results to guide improvements to setup.

An authorized administrator can join on a single-site WordPress installation under **ITC MCP → Settings → Product research**. The invitation appears once in **Overview** when connections are enabled. WordPress keeps one local flag so the invitation stays dismissed. The flag contains no identifier and never goes to iTouchCode. Reviewing the sample report creates no study code and sends nothing.

After you join, the plugin observes new activity across all accounts using this connector on the site. It does not read earlier activity from the log. During the first seven days it checks whether the site connected, encountered an authenticated discovery error or failed to create a draft, and created a first post or page draft. It checks whether another draft follows between 24 hours and seven days after the first. Different people can create the two drafts.

### What we receive

For up to 15 days, WordPress schedules hourly checks and sends changed reports over HTTPS to `https://itouchcode.com/wp-json/itc-observe/v1/draft`. The current report can be previewed locally on the Product research screen. It contains only these fields.

| Field | Meaning |
| --- | --- |
| `id` | Random code used to associate updates from a single study run. |
| `start` | UTC date the site joined. |
| `connected` | Whether the site connected successfully. |
| `discoveryerror` | Whether an authenticated request to discover tools failed. |
| `failed` | Whether creating a draft failed. |
| `first` | UTC date of the first successful draft, or `null` if none was recorded. |
| `quick` | Whether the first draft was created within 15 minutes of joining. |
| `repeat` | Whether a second draft was created during the follow-up window. |
| `complete` | Whether the seven-day window after the first draft, or after joining if there was no draft, has ended. |

The report excludes the site URL, account details, client details, post IDs, prompts and content. The receiving server sees the sending server’s IP address. The code lets us link reports within a run, so treat them as pseudonymous. We keep a digest of the code with the study results for up to 35 days. The local site check and exact event times stay on the site.

### Stopping participation

Select **Stop sharing** in **ITC MCP → Settings → Product research** at any time. This cancels future reports and deletes the local study code and observations. It leaves the invitation dismissed. Reports already received remain subject to the 35-day retention limit.

Reporting ends when the final report is acknowledged or the 15-day limit passes. A delayed WordPress scheduled task may clear local records later, but it cannot send after the limit. Deactivating the plugin also stops reporting. Uninstalling removes the local invitation preference.

## Public improvement history

The [plugin changelog](../readme.txt) for version 1.4.0 records the addition of the optional draft study. There are no documented product changes attributable to these results yet.

---

## Reusable pattern for other plugin maintainers

This section is implementation guidance and is separate from the proposed website text.

1. **Name one product, one site and one purpose.** Describe the specific question, event definitions, recipients, endpoint, schedule, exclusions, IP visibility, retention and deletion limits before asking for a decision. Document a new scope and ask again if any of these expand.
2. **Offer the choice in context.** Use one dismissible invitation inside the product’s setup screen for authorized administrators. Keep the dismissal local to that plugin and site. Never report impressions, clicks or refusals. Keep normal setup available throughout.
3. **Separate consent from setup.** Start off, use an unchecked opt-in and verify the capability, request method and product-specific nonce. Give every product its own settings, schedule, random study code and receiver scope. Never read a sibling product’s decision, reuse its code, link study records across products or create a global opt-in.
4. **Make reporting inspectable.** Before consent show a fixed synthetic example. After consent use the sender’s own field list and serializer for the local preview. Record only new observations within the stated time window. Keep transport off the user interaction path.
5. **Make stopping as easy as joining.** Show the remaining time, final deadline and one-click withdrawal in the same place. Clear the schedule and local observations on withdrawal, expiry or deactivation. Preserve dismissal through upgrades. Remove plugin settings on uninstall.
6. **Keep the public record accurate.** Supply optional wording through the WordPress privacy guide. When findings inform a change, publish the question, aggregate evidence, limitations, change and shipped version in the product changelog. Leave individual sites, codes and reports out of that record.

For the reference implementation run `php tests/study-ux.php` in the plugin root. It uses synthetic data and a local HTTP stub.
