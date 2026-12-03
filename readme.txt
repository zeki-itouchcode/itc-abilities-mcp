=== ITC Abilities MCP ===
Contributors: aytac
Tags: mcp, abilities, permissions, editorial, multisite
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 0.1.0-beta.7
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Connect an AI assistant to WordPress and choose which editorial and plugin actions each role or person can use.

== Description ==

ITC Abilities MCP is developed by [iTouchCode](https://itouchcode.com/).

ITC Abilities MCP is a public beta. It gives compatible assistants a site-specific MCP URL. People sign in to WordPress in their browser. Administrators assign abilities by role or person, and WordPress checks the signed-in user's permissions on each operation.

* Give an Editor permission to create drafts while reserving publication for another role.
* Choose separate actions for posts, pages and public custom post types. Edit and publish operations preview the change before applying it.
* Connect abilities supplied by other plugins. Developers can follow the [extension guide](https://github.com/zeki-itouchcode/itc-abilities-mcp/blob/c2e63cc/docs/extend.md).
* Inspect connections and activity, revoke a session or block a person on one site. Multisite networks can share role templates for each site to review and adopt.

== Installation ==

1. Install and activate WordPress MCP Adapter version 0.7.2. This beta checks the adapter version before enabling sign-in.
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

= 0.1.0-beta.7 =
* Adds separate role choices for creating drafts, editing drafts, editing published content and publishing for each public custom post type.
* Links successful editorial saves to their WordPress item and matching revision when available.
* Supports site-specific connections, membership removal and role templates on Multisite.
