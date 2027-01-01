=== ITC Abilities MCP ===
Contributors: aytac
Tags: mcp, ai assistant, abilities api, permissions, multisite
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.4.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Connect AI assistants to WordPress via MCP. Let your team create drafts while you control who can edit live content or publish.

== Description ==

Ask your assistant to draft a post. Open it in the WordPress editor, make your changes and publish when you’re ready. You can give the assistant permission to write drafts while keeping the Publish button in your hands.

ITC Abilities MCP connects compatible AI assistants to WordPress through the Model Context Protocol (MCP). Each person signs in with their own WordPress account. Administrators choose which actions to allow by role or by person. WordPress still checks that person's permissions on every request.

**Try a draft-only workflow**

1. Allow an Editor to create and edit draft posts. Leave editing published posts and publishing turned off.
2. Connect an assistant and ask it to create a draft called “Our next workshop”.
3. Open Posts → All Posts → Drafts in WordPress. Check the draft and decide what goes live.

[Try the permission example and watch the Codex walkthrough](https://itouchcode.com/ai-assistants/).

**Give an assistant one assignment**

Choose a person and preview a preset under ITC MCP → Overview. After they connect, choose their session under Assignments. Select up to 20 posts or pages and a duration between five minutes and seven days. The assistant can search the selected items, check page structure and suggest text changes within its saved permissions.

Review each suggestion in WordPress. Approval changes the page immediately, including a published page. Undo checks the saved version first. Expiry and revocation block this connection until reassignment. Other connections, clients and endpoints have their own permissions.

**What you control**

* Choose separate actions for posts and pages. Preview edits and publishing changes before applying them.
* Review connections, revoke a session or block a person's access on one site.
* Check the activity log to see which account used an action and whether it succeeded.
* On Multisite, share role templates for each site to review and adopt.

ITC OAuth connections start switched off. The connector limits these connections to reviewed editorial actions. It gives assistants no tools for installing plugins, managing users or changing site settings.

**Optional limits for the MCP Adapter default server**

In ITC MCP → Overview, turn off a provider to block its default server tools for everyone. Turning it back on restores the previous restrictions. In Roles or Users → MCP access, uncheck individual tools and save. Checked tools still require the provider’s permission. A site or role block always wins. New tools follow Adapter rules unless their provider is off or strict limits apply. These controls never add tools to ITC sign-in.

For stricter control, use role limits. Choose from reviewed actions only. Save your selections for each role first, then apply limits to the site. Existing clients are affected immediately. Unreviewed tools stay blocked while limits are on, even for administrators. A person with multiple roles gets their combined selections. Under Users → MCP access, you can narrow that selection for one person.

These limits only restrict existing default server tools. They never grant WordPress permissions or add tools to the ITC OAuth connection. A tool can read or change several fields. Check what it does before selecting it. Permission hints appear only when the provider declares minimum capabilities and WordPress makes them available.

Other servers, REST access, resources and prompts have separate permissions. Use a dedicated account with the minimum permissions needed. Turning off role limits keeps individual tool blocks in place. Deactivating ITC restores the Adapter’s own access rules and may expose additional tools.

== Installation ==

1. Install and activate [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) from the supported 0.7 series (0.7.2 or later). Use HTTPS, enable pretty permalinks and allow WordPress Application Passwords.
2. Activate ITC Abilities MCP. In ITC MCP → Overview, enable assistant connections.
3. In ITC MCP → Roles, choose a role and select the individual actions to allow.
4. Copy the MCP URL from Overview into your assistant. Sign in through WordPress and check the requested access.
5. Ask your assistant which site it is connected to and which actions it can use.

[Setup instructions for different clients](https://itouchcode.com/docs/ai-assistants/clients/)

== Screenshots ==

1. Give an Editor access to drafts while keeping changes to published posts and publication switched off.
2. Enable connections, copy the site's MCP URL and choose setup instructions for your assistant.

== Frequently Asked Questions ==

= Can an assistant publish a post if I only allow drafts? =

No. Publishing is a separate permission. Even if the person can publish in WordPress, the assistant also needs permission to publish through this connection.

= Which clients can I use? =

Open ITC MCP → Overview for setup instructions for ChatGPT, Claude, Claude Code, Codex CLI, VS Code Copilot, Cursor, Antigravity and Gemini CLI. You can also use LM Studio with the MCP Remote bridge. Available tools and sign-in options depend on your app, plan and workspace permissions. [Compare connection options](https://itouchcode.com/docs/ai-assistants/clients/).

= Does it work with other plugins? =

Yes. For example, with a compatible media plugin you can let an assistant find images missing alt text. You choose which supported actions to allow. [Check available integrations](https://itouchcode.com/docs/ai-assistants/install/#integrations).

= Will an update disconnect my assistant? =

Compatible patch updates keep your settings and permissions. If a security issue or an unexpected change to permission checks blocks access, open ITC MCP → Overview for the next step.

= Do I need a model API key? =

The connector uses your MCP client's existing account or local model. Client subscription terms and remote MCP support vary. See Other assistants and local models in Overview for client-specific setup.

= What does the activity log store? =

When enabled, it records the account, client, action, time and outcome. Editorial saves may also record the post and revision IDs. The default retention is 90 days with a cap of 1,000 events per site. Administrators can adjust retention, disable logging or clear the log.

= Where are assignments and changes stored? =

Assignment details, the connected account and the reviewer stay on this site. The assistant receives the task and requested content through your chosen client. Use a brief without secrets. The review inbox keeps local copies of the original and suggested text separately from the activity log. They expire after 30 days and are removed by WordPress housekeeping when it runs. A closed assignment retains a local restriction so access cannot silently expand. Existing WordPress revisions and backups have separate retention.

Agency overview compares site summaries in your browser. The downloaded files include site addresses, timestamps and counts. Keep them private. This feature does not connect one site to another.

= What happens when someone leaves a client site? =

Remove their membership or block their MCP access on that site. On a subdirectory Multisite network, removing membership ends that site's sessions. The person's memberships and connections on other sites remain available.

== External services ==

**Optional draft study (off by default)**

Review the sample report before deciding. Sharing is optional and declining has no effect on access. On single-site installations an authorized administrator can join under ITC MCP → Product research. The study covers all accounts on that site. It uses no earlier activity. For the first seven days it measures successful connections, authenticated discovery errors, failed draft creations and the first successfully created post or page draft. It measures another draft between 24 and 168 hours after that first draft. The 15-minute flag is measured from opting in and does not establish unaided use.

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
