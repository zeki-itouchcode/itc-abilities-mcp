=== ITC Abilities MCP ===
Contributors: aytac
Tags: mcp, abilities, permissions, editorial, multisite
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.0.3
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Connect an AI assistant to WordPress and choose which editorial and plugin actions each role or person can use.

== Description ==

ITC Abilities MCP is developed by [iTouchCode](https://itouchcode.com/).

ITC Abilities MCP gives compatible assistants a site-specific MCP URL. People sign in to WordPress in their browser. Administrators assign abilities by role or person, and WordPress checks the signed-in user's permissions on each operation.

* Give an Editor permission to create drafts while reserving publication for another role.
* Choose separate actions for posts and pages. Edit and publish operations preview the change before applying it.
* With a reviewed Media Workspace build, grant missing-alt-text lookup or single-image alt-text editing. Reading the duplicate report also requires the WordPress manage_options capability.
* ITC Forms 0.16.x uses its own MCP endpoint. Its local WordPress abilities are private to the site and cannot be granted here.
* Inspect connections and activity, revoke a session or block a person on one site. Multisite networks can share role templates for each site to review and adopt.

== Installation ==

1. Install and activate WordPress MCP Adapter version 0.7.2. The plugin checks the adapter version before enabling sign-in.
2. Install ITC Abilities MCP and activate it. Use HTTPS, enable pretty permalinks and allow WordPress Application Passwords.
3. In ITC MCP → Overview, enable assistant connections. In ITC MCP → Roles, choose a role and select the individual abilities it can use.
4. Copy the MCP URL into your assistant, sign in to WordPress, and ask which abilities are available. People can also find setup instructions under their WordPress profile.

== Frequently Asked Questions ==

= Do I need a model API key? =

The connector uses your MCP client's existing account or local model. Client subscription terms and remote MCP support vary. See Other assistants and local models in Overview for client-specific setup.

= What does the activity log store? =

When enabled, it records the account, client, action, time and outcome. Editorial saves may also record the post and revision IDs. The default retention is 90 days with a cap of 1,000 events per site. Administrators can adjust retention, disable logging or clear the log.

= What happens when someone leaves a client site? =

Remove their membership or block their MCP access on that site. On a subdirectory Multisite network, removing membership ends that site's sessions. The person's memberships and connections on other sites remain available.

== External services ==

When a person starts connecting, WordPress may fetch that client's public OAuth metadata over HTTPS to validate its identity and allowed redirects. The publisher receives a request from the WordPress server. The document fetch carries no WordPress password or editorial content. Metadata for the plugin's site-hosted client profiles is served by the site itself.

Supported external metadata publishers include Anthropic (claude.ai), OpenAI (chatgpt.com), Microsoft (vscode.dev), Cursor (cursor.com) and Google (antigravity.google). Connecting authorizes the chosen client to request the abilities assigned to that person. Content returned by an allowed ability goes to that client. Its handling depends on the client and the account settings.

* Anthropic: [terms](https://www.anthropic.com/legal/consumer-terms) and [privacy](https://www.anthropic.com/legal/privacy).
* OpenAI: [terms](https://openai.com/policies/terms-of-use/) and [privacy](https://openai.com/policies/privacy-policy/).
* Microsoft: [terms](https://www.microsoft.com/servicesagreement) and [privacy](https://privacy.microsoft.com/privacystatement).
* Cursor: [terms](https://cursor.com/terms-of-service) and [privacy](https://cursor.com/privacy).
* Google: [terms](https://policies.google.com/terms) and [privacy](https://policies.google.com/privacy).

== Changelog ==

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

= 1.0.3 =
Upgrading from 1.0.1 or earlier starts with connections off. Reconfigure grants and reconnect assistants. Settings from 1.0.2 are retained.

= 1.0.2 =
Earlier GitHub settings do not carry over. Review permissions, enable the connector and reconnect assistants.

= 1.0.1 =
Post and page grants carry over. Custom post type actions are removed. Review role, user and connection grants to restore supported provider actions.
