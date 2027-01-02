# A private editing session

This is a development branch. Leave the public install on its existing version. Use a disposable site or the packaged Playground to evaluate changes.

## Try it on this Mac

Open [Launch.command](../playground/Launch.command) in Finder. The prepared lab uses the current source, an in-memory WordPress site and synthetic content. The demo opens on a random loopback URL and stops after 20 minutes. Closing the terminal ends it sooner. Each launch starts fresh.

1. The test Editor can publish in WordPress. The connected app creates two drafts and gets a denial on a publication preview. No draft is published.
2. An administrator assigns the app just the second draft. The demo checks the list of visible tools and content. Further direct draft creation is denied.
3. Review the proposed wording and approve or reject it. On approval, restore the original or start a fresh review after restoration. Each decision checks the stored page. A different or repeated decision on the old form is refused.

This demonstration uses the MCP Adapter and a local test client with a preconfigured WordPress session. The demo’s buttons act as the test administrator. They do not model an assistant signing in for you.

On a fresh Apple silicon Mac, install the development dependencies with Composer as described in [Contributing](../CONTRIBUTING.md). Use Node and npm to run `bash playground/prepare.sh` once. The helper fetches the pinned public inputs, verifies their digests and installs the pinned Playground runtime with install scripts disabled. The alternatives and integration checks use additional packages selected with `--comparison`. The plugin itself includes none of this tooling.

## Use the plugin on a test site

1. Open **ITC MCP → Overview**. Resolve the checks for the adapter, site and sign-in route. Select a dedicated user with the normal WordPress rights to read and edit the chosen pages.
2. Choose **Suggest edits to selected pages** for suggestions, **SEO** for checks, or **Agency** for checks and suggestions including integrations. Review additions and removals. **Create new drafts** is different. It creates new draft posts directly. Applying a preset saves an individual override. Existing connections or a policy outside the guided selection require the normal access editor.
3. Sign in with the intended client and select its exact connection in the simulator. The simulator explains the saved restrictions. WordPress still checks each requested item when used.
4. Open **Requests → New assignment**. Choose the assistant and **Suggest text edits**. Search by title, select a draft, describe the task and choose how long access lasts. Optional protected phrases must match the selected content exactly. Keep integration checks off unless needed.
5. Ask the assistant to find the assigned page, read the outline, improve one paragraph without changing the facts, and submit it for review. Review the visible wording and the exact source. Approval of an edit to a published page updates the live text immediately. For evaluation, use disposable drafts.
6. Expect one suggestion per item, even if you reject it. For another suggestion, assign the item again. Undo applies only to the exact approved result. Superseded, changed and closed proposals move to **History and undo**.

The assistant loses access when the timer ends. New assignments give administrators another 24 hours to review suggestions already submitted. The site shows the deadline in its local time zone. Every approval rechecks the connection, permissions, saved version and content rules. Ending or replacing the assignment or revoking the connection prevents approval immediately. Older assignments keep their original deadline. Before downgrading, revoke direct publishing and published-edit grants that would otherwise become effective again.

## Ask before assigning

This route is optional. On a dedicated, unassigned connection grant only Find, Inspect and **both** request tools. Include Propose only for suggestions. Use **Permissions** for a role or **Users → MCP access** for one person, then check the app’s connection restrictions. A separate direct action remains usable until that connection is assigned. Avoid combining direct actions with a request-only setup.

With a known test ID, an example tool input for `itc-work/request-access` is `{"id":42,"mode":"propose","reason":"Clarify the workshop introduction"}`. Use `inspect` for reading. The call cannot look up titles. An administrator sees a local notice in Overview and a Requests badge. One pending request per connection expires after 24 hours. An unchanged retry returns the prior receipt. A different request has a 10-minute cooldown after a decision. A new request can replace the prior receipt.

Use `itc-work/request-status` with `{"request":"<returned UUID>"}` on that same connection after review. Stop on decline, replacement, expiry or unknown outcome. On approval, refresh discovery. The 30-minute ceiling applies to both approval choices. Approve once allows one text proposal, closing reads after submission. The receipt remains available until the deadline unless access is revoked. Neither choice approves an edit, diagnostics or publishing.

## Test AI access

In **Connections**, choose the named app and select **Test AI access**. Ask the same client to refresh its full list within ten minutes. Reload the confirmation page. The comparison checks the filtered discovery response, independently of the visible preview. A client cache, a partial list or an inactive app can leave the check pending or cause a mismatch. Review current WordPress publishing capability and assigned item eligibility separately. Those are current policy checks. They do not execute actions. Use the private Playground for writes, expired access and revocation tests.

When ending work, end the assignment or revoke the app. A reserved session keeps an empty legacy grant. End older experimental sessions explicitly before downgrading, especially those created before the rollback fix. Access controls apply to ITC sign-in only. A WordPress hook can trigger external effects outside a database rollback.

## What the tools do

| MCP ability | Inputs and behavior |
| --- | --- |
| `itc-work/find` | Search the assigned titles, slugs and text. An empty query lists the visible assignment. |
| `itc-work/inspect` | Read a version and a zero-based block outline. A nested paragraph might have path `0.1`. |
| `itc-work/analyze` | Check headings, image descriptions, link labels and selected local destinations. No external URL requests. |
| `itc-work/integrations` | Return supported facts about the assigned page. Requires both the permission and the assignment checkbox. |
| `itc-work/propose` | Supply the ID, version, path and a unique text replacement. The site stores one proposal per page per assignment. Only a WordPress administrator with page access can apply it. |

An assignment narrows one ITC OAuth session to the selected actions. The underlying personal, role and connection restrictions remain in effect. An expired or revoked session stays closed until reassigned. Separate authorizations, other MCP endpoints and the normal editor remain independent. Check the other access paths before assuming a user has no direct write access.

Only eligible posts and pages up to 256 KiB are included, up to 20 per assignment. Inspection is limited to 400 blocks. Supported edits include ordinary paragraph, heading and list-item text inside supported containers and plain classic text. Keep links, prices, numbers, protected phrases and markup intact. Checkout, cart and Elementor-managed pages require manual editing. The checks are aids to review. Verify factual claims, the final layout, links and accessibility yourself. Undo restores the stored content. It cannot reverse actions a third-party plugin already performed on save.

## Site protections

Open **ITC MCP → Settings → Site protections** as an administrator. Preview the changes, check the old and new values and confirm. These limits can narrow access. They never add an action to a grant.

- **Require review in WordPress** hides ITC publishing and direct edits to published posts and pages on both catalogs and refuses those calls at execution. It does not convert an attempted direct edit to a proposal. For a live edit, choose the suggestion workflow. Publish new drafts from WordPress. Turning the rule off makes existing grants effective again.
- **Block all WooCommerce tools** covers the WooCommerce provider on the Adapter default server. **Reviewed product lookup only** keeps one eligible query subject to all other limits. Strict default-server mode can still block it. Verify the permissions of other servers, custom tools and REST clients separately.
- Select a paragraph or group in the block editor, choose **Protect from ITC edits** in the block sidebar and save. This writes the ordinary `itc-protect` CSS class. A protected parent reserves its children. The marker is visible in content and can be removed in WordPress. It survives deactivation. It provides no confidentiality.
- Add block types such as `core/heading` or case-sensitive phrases, one per line. A phrase check compares occurrence counts in source and decoded plain text. Protect the whole block when wording must stay in the same context. **Reuse a protection policy** includes the phrases. Review the text before copying settings between clients.

On an eligible change, ITC compares stored text and markup. The counts in Requests cover links, buttons, and recognized form references. A link styled as a button may count in both categories. The check never follows links, renders templates or submits a form. For a working booking flow, test the actual page separately.

The Adapter forwards a rejected text edit as an error with a marker such as `[itc-correction:protected_passage]`. After this marker a client can submit a revised passage within the same assignment. A validation refusal does not consume the one-suggestion allowance. The tool asks clients to stop after one revision. Clients control retries. On a conflict or uncertain save, inspect the receipt and stored content before taking further action. The plugin never contacts a model to rewrite text.

## Comparing separate sites

Use **Requests → Agency overview** to download a summary on each site. A local operator can also run `wp itc-work summary` inside the intended site. Select the JSON files together on any one of the dashboards. The browser keeps the newest summary per site for that view. It prioritizes pending reviews, flags paused sites, and marks snapshots after 24 hours or the next active expiry. No background refresh, cross-site permissions, shared credentials or remote writes. Summary files are unverified, private and separate from optional product research.

The proposal store contains original and proposed text plus local review history. A receipt expires 30 days after submission. WordPress housekeeping clears expired receipts and minimizes expired assignment records when it runs. A disabled or delayed cron delays physical removal. Plan backups, access and content retention accordingly. An administrator can remove the plugin’s local data by uninstalling it.
