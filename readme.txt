=== ITC Abilities MCP ===
Contributors: aytac
Tags: mcp, mcp adapter, abilities api, ai assistant, permissions
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.5.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Set WordPress MCP permissions for AI assistants. Create drafts without publishing or review suggested changes to selected pages before they go live.

== Description ==

**ITC Abilities MCP** connects your AI app to WordPress through the Model Context Protocol (MCP). Let the assistant write a new post draft or suggest a change to one paragraph. You choose which actions the app can use without changing your editor’s WordPress role.

[Try a page review in WordPress Playground](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/zeki-itouchcode/itc-abilities-mcp/main/.wordpress-org/blueprints/blueprint.json). A simulated assistant suggests a shorter opening for a workshop page. Approve and undo the edit, or reject it. The editor uses a real WordPress draft. No AI account required.

**Choose how the assistant can help**

* **Create new drafts** lets it save new posts as drafts. It cannot change existing posts or publish with this selection.
* **Read selected pages** lets it read the posts or pages you assign.
* **Suggest edits to selected pages** lets it send a text change to **ITC MCP → Requests**. The page stays unchanged until an administrator approves.

Connections start switched off. All features are free. Your AI provider may charge for access.

**First try — create a post draft**

On a test site, use a dedicated account such as `draft-writer` with the standard WordPress **Contributor** role if your site permits it. A Contributor can write post drafts and cannot publish. Custom roles can differ. Draft creation works without an assignment or assignment deadline.

1. As an administrator, open **ITC MCP → Overview**. Resolve any setup warnings, check **Allow assistants to connect on this site** and click **Save connection settings**.
2. Select the Contributor and click **Load user**. Under **Choose a task**, select **Create new drafts** and click **Review selection**.
3. Check the username and the changes. Only **Create a draft post** should be allowed. Tick the box to replace this person’s MCP access, then click **Save individual access**.
4. In the browser your app opens, sign in to WordPress as the same Contributor first. Then follow **MCP URL and app instructions**. Check the account before approving. If you start from the app while signed out, you have 60 seconds to log in. If you see “Invalid or expired state”, finish signing in and reconnect from the app.
5. As an administrator, open **ITC MCP → Connections** and click **Test AI access** for that app and person. Ask the app to refresh its full tool list, then reload the page within ten minutes. Check that WordPress verified one tool.
6. Ask the assistant, “Create one new post draft titled ‘My first MCP draft’ with a one-sentence welcome. Leave it unpublished.”
7. In **Posts → All Posts**, find the title and check the **Draft** label and author. Check here before retrying to avoid duplicate drafts.
8. As an administrator, return to **ITC MCP → Connections**. In the row for that app and person, expand **End connection**, tick **Require a new sign-in for this connection** and click **End connection**. Check that the row is gone. Refresh the app’s tool list again. The old session should require a new sign-in.

You can also end your own connection from your WordPress profile. Open **My assistant access**, expand the app and click **Disconnect this assistant**.

**Try a suggestion on an existing draft**

1. Follow the same setup through sign-in, choosing **Suggest edits to selected pages** for an account that can read and edit the test draft.
2. In **ITC MCP → Requests → New assignment**, select that connection and **Suggest text edits**. Search for the draft by title and tick it. Enter “Shorten the introduction” and choose a time limit.
3. Tick the box to replace this connection’s access and cancel any pending edits, then click **Assign selected content**.
4. Ask the assistant, “Find my assigned draft and suggest a shorter first paragraph. Keep the facts unchanged.”
5. In **Requests**, compare **Before** with **Proposed**. Reject the suggestion or save it to the draft. **Approving an edit on an already published page changes the live site immediately.**

Each assignment allows one suggestion per item. The assistant stops when its time runs out. For new assignments, an administrator has an extra 24 hours to review work already submitted. Check **Review before** on the suggestion. Ending or replacing the assignment or disconnecting the app cancels pending approvals.

Open **History and undo** to undo a saved edit while its version still matches, the review record is available and current protections allow it. A later edit by a colleague prevents an overwrite. To get another suggestion after a rejection, assign the item again.

**Keep important content intact**

ITC lets the assistant change one passage at a time in ordinary WordPress paragraphs, headings, list items, plain text or simple HTML paragraphs. Even on drafts, text edits must preserve formatting, buttons, forms, links and numbers. For example, an edit changing €49 to €59 is refused. Changing “monthly” to “yearly” might pass. Check meaning, prices and commitments before approving. ITC compares stored content and cannot confirm that a form works.

To reserve a section for manual edits, select a block or group as an administrator. In the block sidebar, open **ITC Abilities MCP**, turn on **Protect from ITC edits** and save the page. The control appears on blocks that support custom CSS classes. It adds the class `itc-protect`.

Use **ITC MCP → Settings → Site protections** to protect block types or exact phrases across the site. These rules restrict editing. An assistant with read access can still see protected text.

**For teams and agencies**

* Give each connection a narrower set of actions. Review activity and revoke access in WordPress.
* Require review for publishing and live edits to posts and pages, even with an existing publishing grant. Separate permissions can still allow direct changes to image alt text.
* Preview a saved protection policy on another site before applying it. Accounts, connections and permissions stay separate.
* Restrict WooCommerce tools on the MCP Adapter’s default server. This is a separate, optional setting. See the FAQ below.

**Share your experience**

If you’ve used the plugin, [leave an honest review](https://wordpress.org/support/plugin/itc-abilities-mcp/reviews/#new-post). Mention the client you tried and where you got stuck or what worked. Leave out site addresses, logs and sign-in details.

== Installation ==

1. Use WordPress 6.9 or later, PHP 8.2 or later, HTTPS, pretty permalinks and WordPress Application Passwords. Install and activate [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/).
2. Activate ITC Abilities MCP and open **ITC MCP → Overview**. Follow **First try — create a post draft** in the description or choose a task for selected pages. For reading or suggestions, assign content in **Requests** after sign-in.
3. For an existing connection, use **Manage user access** and review the connection’s restrictions.

On MySQL or MariaDB, saving role access requires InnoDB for the WordPress options table. Saving individual access in the user editor requires InnoDB for the users and usermeta tables. If the editor shows a warning, ask your host to check those tables. You can still block an account or end a connection.

[Client setup instructions](https://itouchcode.com/docs/ai-assistants/clients/) · [See a draft example and the Codex walkthrough](https://itouchcode.com/ai-assistants/).

== Screenshots ==

1. Choose what one person’s assistant can do on an example site.
2. Review a request for one page. Allow one suggestion, allow 30 minutes or decline.
3. Compare the wording and check which links, buttons and form references were preserved.
4. Review the saved edit and undo it if the current version still matches.

== Frequently Asked Questions ==

= Can the assistant publish without my approval? =

The three starter choices do not allow publishing. Advanced permissions can allow direct edits to published content or publishing a draft. A preview is part of that workflow and the assistant can apply it itself.

To prevent both actions through ITC, choose **Settings → Site protections → Publishing and live edits → Require review in WordPress**. Preview the changes and save. Assign the page for suggestions in Requests. People keep their WordPress editing rights. Permitted drafts and Media Workspace image alt text can still change directly. Switching back restores the effect of existing grants.

= How do I check what an app can do? =

**Test AI access** in **ITC MCP → Connections** compares the app’s full tool list with the expected permissions. The check verifies the list only. It never attempts to edit or publish. The site stores a temporary fingerprint, count and result for up to ten minutes. Activity records the outcome if logging is on.

Use a dedicated account with the minimum permissions needed. For assignments, the connected user must be able to read and edit the selected items in WordPress, even when the assistant only has read access. You can revoke a connection or block a person’s access to this site.

= Can the assistant ask for access to another page? =

On an unassigned connection, enable both request tools, Find and Inspect in Permissions. Add Propose for suggestions. The assistant can then ask to work on a known post or page. Approve access for 30 minutes, approve once or decline. **Approve once** ends reading as soon as the suggestion arrives. Approving access never approves the wording.

Once assigned, that connection cannot request another page. An administrator can assign new items in Requests. The connection stays restricted after expiry. Direct actions need a fresh sign-in.

= Why is a page or block unavailable? =

Check the selected connection, its expiry and the user’s WordPress permissions. Assignments support up to 20 posts or pages. Password-protected items and content over 256 KiB are excluded. Use the WordPress editor for checkout, cart and Elementor-managed pages, locked blocks, complex layouts or changes spanning several blocks. In classic HTML, use simple text-only paragraphs such as `<p>First entry</p>`. Edit mixed markup in WordPress.

= What happens to WooCommerce products and orders? =

The ITC sign-in gives no WooCommerce product or order tools. The MCP Adapter has a separate default server. **Existing rules on that server remain in effect until you change them.**

In **Settings → Site protections**, choose **Block all WooCommerce tools** to block the WooCommerce provider on that server. **Reviewed product lookup only** allows just the verified product query where existing permissions also allow it. It can return private product information. Product changes, deletions and order tools stay blocked in both modes. If the lookup cannot be verified it stays blocked too.

Other providers, independent MCP servers, REST routes, resources and prompts have their own permissions. Check them separately. Deactivating ITC removes its restrictions.

= How do default server limits work? =

Block a provider in Settings or individual tools in Permissions or **Users → MCP access**. A block on any assigned role wins. New tools otherwise follow the Adapter’s rules. For a stricter setup, save the reviewed actions for each role first, then enable strict limits. These apply immediately, including to administrators. A person with several roles gets their combined selections subject to blocks and individual restrictions. These controls never grant new permissions.

= Which assistants and plugins can I use? =

Overview includes setup help for ChatGPT, Claude, Claude Code, Codex CLI, VS Code Copilot, Cursor, Antigravity and Gemini CLI. LM Studio can use the MCP Remote bridge. Client support depends on your app, plan and workspace. ITC needs no model API key.

Other plugins can provide reviewed actions, such as finding images missing alt text. [Check available integrations](https://itouchcode.com/docs/ai-assistants/install/#integrations).

= What happens after a plugin update? =

ITC checks the Adapter version and files. An unreviewed build or security hold pauses ITC access. Check **ITC MCP → Settings** for supported builds. Your permissions remain saved. You can also review added, removed and changed tool declarations. This comparison cannot detect every change inside a plugin.

= What does the activity log store? =

When enabled, it records the account, client, action, time and outcome. Access changes include site sign-in, provider switches, tool limits and bulk grants. Network pause and resume events appear only on the network’s main site if logging is enabled there. Review decisions include the affected account and item ID. Editorial saves may also record the post and revision IDs. The default retention is 90 days with a cap of 1,000 events per site. Administrators can adjust retention, disable logging or clear the log.

= Where are assignments and changes stored? =

Request reasons, the selected item ID and decisions stay in WordPress. Pending requests expire after a day. Housekeeping removes request records after 30 days or a later request can replace an older decision. Use short reasons without private information.

Assignment details, the connected account and the reviewer stay on this site. The assistant receives the task and requested content through your chosen client. Use a brief without secrets. The review inbox keeps local copies of the original and suggested text separately from the activity log. They expire after 30 days and are removed by WordPress housekeeping when it runs. A closed assignment retains a local restriction so access cannot silently expand. Existing WordPress revisions and backups have separate retention.

Agency overview compares site summaries in your browser. The downloaded files include site addresses, timestamps and counts. Keep them private. This feature does not connect one site to another.

= What happens when someone leaves a client site? =

Remove their membership or block their MCP access on that site. On a subdirectory Multisite network, removing membership ends that site's sessions. The person's memberships and connections on other sites remain available.

== External services ==

**Optional draft study (off by default)**

Review the sample report before deciding. Sharing is optional and declining has no effect on access. On single-site installations an authorized administrator can join under ITC MCP → Settings → Product research. The study covers all accounts on that site. It uses no earlier activity. For the first seven days it measures successful connections, authenticated discovery errors, failed draft creations and the first successfully created post or page draft. It measures another draft between 24 and 168 hours after that first draft. The 15-minute flag is measured from opting in and does not establish unaided use.

For up to 15 days the site sends changed snapshots to https://itouchcode.com/wp-json/itc-observe/v1/draft over HTTPS. They contain a temporary random study code, UTC start and first-draft dates and yes/no indicators for connection, discovery and draft errors, first draft within 15 minutes, repeat and follow-up completion. No URL, post IDs, account details, prompts or draft contents are included. Network requests expose the sender IP to the server. The study retains a digest of the code with the flags for up to 35 days. Aggregate results help iTouchCode improve onboarding. Turn sharing off at any time on the same screen to stop further reporting and delete local study state. All plugin features work without joining.

[iTouchCode terms](https://itouchcode.com/terms/) · [Privacy](https://itouchcode.com/privacy/)

When a person starts connecting, WordPress may fetch that client's public OAuth metadata over HTTPS to validate its identity and allowed redirects. The publisher receives a request from the WordPress server. The document fetch carries no WordPress password or editorial content. Metadata for the plugin's site-hosted client profiles is served by the site itself.

Supported external metadata publishers include Anthropic (claude.ai), OpenAI (chatgpt.com), Microsoft (vscode.dev), Cursor (cursor.com) and Google (antigravity.google). Connecting authorizes the chosen client to request the abilities assigned to that person. Content returned by an allowed ability goes to that client. Its handling depends on the client and the account settings.

* Anthropic: [terms](https://www.anthropic.com/legal/consumer-terms) and [privacy](https://www.anthropic.com/legal/privacy).
* OpenAI: [terms](https://openai.com/policies/terms-of-use/) and [privacy](https://openai.com/policies/privacy-policy/).
* Microsoft: [terms](https://www.microsoft.com/servicesagreement) and [privacy](https://privacy.microsoft.com/privacystatement).
* Cursor: [terms](https://cursor.com/terms-of-service) and [privacy](https://cursor.com/privacy).
* Google: [terms](https://policies.google.com/terms) and [privacy](https://policies.google.com/privacy).

== Changelog ==

= 1.5.0 =
* Check the selected account’s WordPress permissions before suggesting a draft. Explain the sign-in deadline and recovery.
* Keep personal tool restrictions intact if restoring a role fails. Record confirmed access changes in Activity.
* Follow guided setup, assign pages by title and review suggestions in WordPress. An administrator can review on-time suggestions for 24 hours after assistant access expires.
* Protect post and page edits, restrict WooCommerce tools separately and check the tools available to a connection.
* Preserve WordPress title encoding for Authors and Contributors. Allow text edits in simple HTML paragraphs while keeping links, prices and formatting protected.

= 1.4.0 =
* Add an optional, time-limited draft study for administrators. Sharing is off by default.

= 1.3.1 =
* Support MCP Adapter 0.7.4 while keeping existing access rules and connections.

= 1.3.0 =
* See which tools WordPress and plugins make available on the MCP Adapter default server.
* Block a provider for the whole site or restrict individual tools by role or user. A block on any assigned role wins.
* See which connection a restriction affects and any minimum permissions declared by the tool provider.

= 1.2.0 =
* Optionally restrict MCP Adapter default server tools by role and individual account.
* Show declared WordPress permission requirements where available.

= 1.1.0 =
* Add Dutch interface translations and selected controls in 15 other languages, including Norwegian Bokmål. Untranslated text appears in English.
* Show setup options for web, desktop and command-line assistants in the plugin guide.
* Accept compatible MCP Adapter 0.7 patches from 0.7.2 and pause access for blocked releases.

= 1.0.4 =
* Enable connections with MCP Adapter 0.7.3 while retaining support for 0.7.2.

= 1.0.3 =
* Support the reviewed Media Workspace 0.3.46 duplicate report, including usage index status. Existing permissions still apply.

= 1.0.2 =
* Use a distinct itcabmc prefix for settings, metadata, actions, filters, admin screens and content abilities.
* Recognize reviewed Media Workspace 0.3.45 operations.

= 1.0.1 =
* Restrict assistant connections to reviewed editorial operations. Custom post type actions and unreviewed third-party actions are no longer available. Reselect any supported provider actions after upgrading. Existing post and page grants remain available.
* Prepare the OAuth dependency during packaging and exclude development scripts from the installed plugin.

= 1.0.0 =
* Adds separate role choices for creating drafts, editing drafts, editing published content and publishing for each public custom post type.
* Links successful editorial saves to their WordPress item and matching revision when available.
* Supports site-specific connections, membership removal and role templates on Multisite.

== Upgrade Notice ==

= 1.5.0 =
Existing grants remain. Even draft edits must preserve protected content. Use WordPress for complex HTML, builder, cart and checkout pages. Review publishing grants before downgrading. New suggestions have a separate review deadline.

= 1.4.0 =
Participation in the draft study is optional. No reporting starts on upgrade.

= 1.3.1 =
MCP Adapter 0.7.4 is now supported. Existing permissions stay in place.

= 1.3.0 =
Existing permissions stay in place. Review default server tools under ITC MCP → Overview. Separate plugin endpoints keep their own access rules.

= 1.2.0 =
Default server limits start off. Existing ITC OAuth connections and grants are unchanged. Review all roles before enabling the new limits.

= 1.1.0 =
Existing connections from 1.0.2 or later keep their permissions. If access is paused, check ITC MCP → Overview. For older installations, review permissions and reconnect.

= 1.0.4 =
Supports MCP Adapter 0.7.3 and 0.7.2. When upgrading from 1.0.1 or earlier, review permissions and reconnect assistants.

= 1.0.3 =
Upgrading from 1.0.1 or earlier starts with connections off. Reconfigure grants and reconnect assistants. Settings from 1.0.2 are retained.

= 1.0.2 =
Earlier GitHub settings do not carry over. Review permissions, enable the connector and reconnect assistants.

= 1.0.1 =
Post and page grants carry over. Custom post type actions are removed. Review role, user and connection grants to restore supported provider actions.
