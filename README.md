# ITC Abilities MCP

Start with a [new post draft](#connect) that your assistant can save without publishing. To work on existing content, assign one page to read or one change to propose. A person reviews the wording in WordPress before it changes the page. Your Editor keeps their normal publishing rights.

ITC Abilities MCP uses the [WordPress MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) for MCP and [WP Media MCP OAuth](https://github.com/wp-media/mcp-oauth) for browser authorization. It exposes reviewed editorial operations from supported implementations.

[**Try a page review in WordPress Playground**](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/zeki-itouchcode/itc-abilities-mcp/main/.wordpress-org/blueprints/blueprint.json) · [Set up a draft on your test site](https://itouchcode.com/docs/ai-assistants/install/)

Review a shorter introduction to a pottery workshop. Approve the edit and undo it, or reject it. The price, button and booking shortcode stay in the draft. The example uses a simulated assistant on a disposable WordPress site. No API key, account on a provider or live AI call is needed. Open a fresh Playground to repeat it. No client data belongs in the example.

## New in 1.5.0

Guided setup checks what the selected WordPress account can do. Assign a page by title, review a suggestion in WordPress and check which tools a connection can see. Existing grants carry over. Review your site protections and WooCommerce controls before granting more access.

[Try the private Playground and review workflow](docs/assignment-review.md) · [Read the changelog](readme.txt) · [Review the test evidence](docs/field-review.md) · [Read about the optional study](docs/study-privacy.md)

[Open the local walkthrough for drafts and suggestions](docs/walkthrough.html) · [Compare tested providers](docs/compatibility.md) · [Run the agency comparison](docs/agency-study.md) · [Review the Adapter watch](docs/adapter-policy.md)

## Install the plugin

Check the [requirements](#requirements). Install and activate **a reviewed MCP Adapter build** listed in [the compatibility directory](docs/compatibility.md). Upload the installable plugin ZIP under **Plugins → Add Plugin → Upload Plugin** and activate ITC Abilities MCP. For a source checkout or GitHub's automatic source archive, first run `composer install --no-dev --no-plugins`.

- [App instructions](#app-instructions) and [Multisite configuration](#agencies-and-wordpress-multisite)
- [Directory listing and external services](readme.txt)
- [Development, testing and release packaging](CONTRIBUTING.md)
- [Report a security issue privately](SECURITY.md)

## Connect

### First test — create a post draft

On a test site, use a dedicated account such as `draft-writer` with the standard WordPress **Contributor** role if your site permits it. A Contributor can write post drafts and cannot publish. Custom roles can differ. Leave your editors’ roles unchanged.

1. As an administrator, open **ITC MCP → Overview**. Resolve any setup warnings, check **Allow assistants to connect on this site** and click **Save connection settings**.
2. Select the Contributor and click **Load user**. Under **Choose a task**, select **Create new drafts** and click **Review selection**.
3. Check the username and the changes. Only **Create a draft post** should be allowed. Tick the box to replace this person’s MCP access, then click **Save individual access**.
4. Sign in to WordPress as that Contributor in the browser your app opens. Keep your administrator session in a separate browser profile. Follow **MCP URL and app instructions** and check the account before approving. Starting from the app while signed out gives you 60 seconds to log in, including two-factor authentication. If you see “Invalid or expired state”, finish signing in and restart the connection from the app.
5. As an administrator, open **ITC MCP → Connections** and click **Test AI access** for that app and person. Ask the app to refresh its full tool list, then reload the page within ten minutes. Check that WordPress verified one tool and lists only `itcabmc-content/create-draft-post` under **Tools in scope**.
6. Ask the assistant, “Create one new post draft titled ‘My first MCP draft’ with a one-sentence welcome. Leave it unpublished.”
7. In **Posts → All Posts**, find the title and check the **Draft** label and author. Check here before retrying an uncertain save. Each request can create another post.
8. Back in **ITC MCP → Connections**, expand **End connection** in that app’s row. Tick **Require a new sign-in for this connection** and click **End connection**. Check that the row is gone. Refresh the app’s tool list again. The old session should require a new sign-in.

Draft creation works without an assignment or assignment deadline. If the person already has a connected app, use **Manage user access** to review their permissions and connection restrictions.

### Try a suggestion on an existing draft

For a [reviewed edit](docs/assignment-review.md#use-the-plugin-on-a-test-site), choose **Suggest edits to selected pages** before connecting an account that can read and edit the test draft. In **ITC MCP → Requests → New assignment**, choose that connection and **Suggest text edits**. Assign the draft, ask for a shorter first paragraph and compare the suggestion with the original in **Requests**. Approving a change to a published page updates the live site immediately.

Under [Site protections](docs/assignment-review.md#site-protections), choose **Require review in WordPress** to stop direct ITC publishing and live edits to posts and pages. Separately granted changes to image alt text remain direct. Choose **Block all WooCommerce tools** to restrict that provider on the separate Adapter default server. Neither restriction is enabled by default.

## The ITC MCP menu

- **Overview:** choose a task, inspect permissions and changes since review, turn connections on or off, and copy the MCP URL. Abilities are grouped by plugin and sorted into Read, Edit, and Publish or change live content using their standard `readonly` and `destructive` annotations.
- **Connections** shows every connected app, who connected it and when it was last used. Test access or end one connection here.
- **Permissions:** choose a WordPress role, expand a plugin and select individual abilities. New grants for a role with more than 50 people require confirmation. Under **Reuse a role policy** you can preview the differences before copying a setup from another site.
- **My assistant access** in your WordPress profile shows the site’s connection instructions, your assigned abilities, your connected apps and their first confirmed ability check. Expand your app and select **Disconnect this assistant** to end your own connection.
- **Requests** holds access decisions, assignments, proposals and rollback. Granting access and approving a specific change are separate decisions.
- **Settings** lists reviewed Adapter versions, provider controls, strict limits and optional product research on single sites.
- **Activity** records who used an ability, when and the result. With logging enabled, it also records confirmed changes to site sign-in, provider access, role and individual grants, connection limits, default-server restrictions and network pause. It identifies the affected role or account where applicable, including access decisions, blocks, disconnections and Multisite membership removal. Successful built-in editorial saves can store the post and revision IDs. Open the item or view that specific change from Activity when your current WordPress permissions allow it. Prompts, content and full tool responses are never stored in the log. The log keeps up to 1,000 events for 90 days by default. Choose 1 to 3650 days. A notice in wp-admin and an email after each change can be switched on or off.

### For plugin developers
The [integration guide](docs/extend.md) includes the read-only PHP SDK, a sample provider and a conformance check. Two [practical articles](docs/permissions-in-practice.md) explain the draft boundary and one-use suggestions.

**Supported through the connector:** create drafts, edit drafts, edit live content, and publish posts or pages. Each action can be granted separately. ITC Forms 0.16.x uses its own MCP endpoint. Its local abilities stay private. Reviewed Media Workspace builds through 0.3.46 support finding missing image alt text, updating one image’s alt text, and reading existing duplicate results. Reading duplicate results requires the WordPress manage_options capability. An updated provider build must match a reviewed registration before its tools become available.

**Installing over a GitHub build before 1.0.2.** The connector starts disabled. Previous settings, grants and activity remain in the database under their original names and are ignored. Review site and network settings, assign permissions again, enable the connector and reconnect each assistant. Revoke obsolete Application Passwords in WordPress. Refresh discovery for the new `itcabmc-content/` abilities and update custom filters to `itcabmc_tool_args` and `itcabmc_tool_result`.

The OAuth endpoint excludes arbitrary PHP callbacks, unreviewed custom post types, recipient and retention settings, scan workers, and site administration. The boundary applies equally to administrators. Other plugins’ own REST routes and independently configured MCP servers have their own policies.

## Requirements

- WordPress 6.9 or later and PHP 8.2 or later.
- On MySQL or MariaDB, the role editor requires InnoDB for the WordPress options table. The user editor requires InnoDB for users and usermeta. If the host cannot confirm support, the affected editor refuses paired permission changes. Existing access, account blocking and connection revocation remain available.
- HTTPS, pretty permalinks, and an active WordPress MCP Adapter. Only exact reviewed versions with matching files are eligible. See [adapter maintenance](docs/adapter-policy.md) for security holds, monitoring and recovery.
- WordPress Application Passwords must be available. The connector also stays off when both `WP_DEBUG` and `WP_DEBUG_LOG` are enabled, because the OAuth dependency can write request data to the debug log.
- A host that passes Authorization headers to WordPress and sends the OAuth discovery URLs under `/.well-known/` to WordPress. Keep your host's ACME challenge handling intact.

## App instructions

Sign in to your AI app as usual. The MCP URL in **ITC MCP → Overview** normally ends in `/wp-json/mcp/mcp-oauth-server`. After WordPress sign-in, ask the assistant “Which site am I connected to, and which abilities are assigned to this connection?” WordPress checks your permission when you use each ability. The client decides how to present discovery results.

### Claude app

Copy the ITC sign-in URL into a custom connector and complete WordPress authorization with the intended user. The [client setup and verification directory](docs/compatibility.md#client-setup-and-proof) lists each client path and its evidence limits.

### Codex CLI

Run `codex mcp add wordpress --url YOUR_MCP_URL`. If it does not prompt you immediately, run `codex mcp login wordpress --oauth-client-registration cimd`. Use a client version that supports Codex's published native client identity and the dynamic loopback redirect.

### Claude Code

Run `claude mcp add --transport http wordpress YOUR_MCP_URL`, then `claude mcp login wordpress`. Versions that do not provide the login command can use the authentication option in `/mcp`. The client must use Claude's published OAuth client metadata.

### More clients

Open **ITC MCP → Overview → Other assistants and local models** for instructions and configuration using your site's own URLs.

These paths passed OAuth and ability checks on a WordPress test site using the client identities and redirects below. MCP Remote 0.17.2 also completed sign-in and listed WordPress tools. The corresponding app interfaces still need end-to-end testing.

| Client | Setup |
| --- | --- |
| [ChatGPT](https://developers.openai.com/plugins/build/auth) | Add the URL as an OAuth app in Developer mode and select Client ID Metadata Documents. This server supports ChatGPT's public OAuth exchange. |
| [VS Code Copilot](https://code.visualstudio.com/docs/agent-customization/mcp-servers) | Add an HTTP MCP server with the URL. The VS Code client uses its published OAuth metadata. |
| [Cursor](https://cursor.com/docs/mcp) and [Google Antigravity](https://antigravity.google/) | Add the URL as a remote MCP server. The server recognizes each app's published OAuth metadata. |
| [Gemini CLI](https://github.com/google-gemini/gemini-cli/blob/main/docs/tools/mcp-server.md) | Add an HTTP MCP server and set its OAuth client ID to the site-hosted document shown below. |
| [LM Studio](https://lmstudio.ai/docs/app/mcp) with a local model | Add the MCP Remote bridge as a local MCP server. The bridge handles WordPress browser sign-in. Native LM Studio OAuth has not been verified. |

For Gemini CLI, replace the example domain in `settings.json`:

```json
{
  "mcpServers": {
    "wordpress": {
      "httpUrl": "https://example.com/wp-json/mcp/mcp-oauth-server",
      "oauth": {
        "enabled": true,
        "clientId": "https://example.com/wp-json/itc-abilities-mcp/v1/clients/gemini-cli"
      }
    }
  }
}
```

### Local models and other model providers

Choose a tool-calling model in the client. LM Studio can run the model on your computer. Cline and Continue can use Ollama locally or a hosted provider configured in the app. WordPress needs no model API key. Install Node.js with npx on the computer running the client.

For LM Studio, add this to `mcp.json` for the [MCP Remote bridge](https://github.com/punkpeye/mcp-remote):

```json
{
  "mcpServers": {
    "wordpress": {
      "command": "npx",
      "args": [
        "-y",
        "mcp-remote@0.17.2",
        "https://example.com/wp-json/mcp/mcp-oauth-server",
        "--client-metadata-url",
        "https://example.com/wp-json/itc-abilities-mcp/v1/clients/lm-studio"
      ]
    }
  }
}
```

For Cline, use the same JSON in its MCP server settings and change the final URL suffix from `/clients/lm-studio` to `/clients/cline`. Select your model separately in Cline’s provider settings.

For Continue, add this entry under `mcpServers` in your existing `config.yaml` and select Agent mode with a tool-capable model:

```yaml
mcpServers:
  - name: WordPress
    command: npx
    args:
      - "-y"
      - mcp-remote@0.17.2
      - https://example.com/wp-json/mcp/mcp-oauth-server
      - --client-metadata-url
      - https://example.com/wp-json/itc-abilities-mcp/v1/clients/continue
```

Replace both example URLs with your site's URLs. Sign in to WordPress when the bridge opens your browser. Ask “Which WordPress abilities can I use?” to verify discovery. Each profile is a public client identifier for displaying and managing connections, not proof of the local app’s identity. Existing generic MCP Remote configurations continue to work.

Gemini CLI and MCP Remote use public client IDs, which are URLs and can be copied into configuration. Neither path requires a client secret or provider API key. The server must be able to fetch those metadata URLs from its own public site address.

Direct support for **Open WebUI with Ollama**, **Microsoft Copilot Studio**, and **Perplexity** is pending. These integrations need dynamic registration or a confidential OAuth client. The current OAuth library supports public clients only.

## Role defaults and user overrides

In **ITC MCP → Permissions**, choose a role and select its abilities by plugin. A person with several roles inherits their combined abilities. Under **Users → MCP access**, **User abilities** shows what that person inherits. To set individual access, select **Choose abilities for this user**, pick abilities by plugin, then select **Save user access**. Leaving every ability unchecked gives the person an empty override.

Connections follow the current user policy automatically. Changes apply on the next request, including requests from existing connections. Use **Restrict this connection** to allow only a subset for a particular connection. Site administrators manage access, including for their own accounts. Connections have no abilities until a role or user policy assigns them. Newly supported abilities stay off until an administrator enables them.

## Agencies and WordPress Multisite

**Separate client installations.** Connect each client site using its own MCP URL. Overview shows the site name, domain and path and provides a site-specific Codex command. Use distinct connector names in your assistant so staff can tell a staging site from a live one. Discovery identifies the site before listing its abilities.

To reuse an Editor setup, open **ITC MCP → Permissions → Editor → Reuse a role policy** and select **Copy saved policy**. On the destination, choose Editor, paste the policy and preview it. Review which abilities Editor would gain or lose and which are unavailable, select **Use these selections**, then **Save Editor access**. A policy contains the role key, format version and ability IDs. People, credentials, site URLs, activity and individual overrides stay on their original site.

**One WordPress network.** Network-activate the connector and its supported adapter for network-wide management. Site administrators still turn MCP on and set grants separately for each site. A network administrator can:

- Open **Network Admin → Sites** and follow a site's MCP setup or role access link.
- Share the current site's saved role policy as a network template from **Reuse a role policy**. Other sites preview and adopt that template from their own role editor. Withdrawing or updating a template preserves existing site choices.
- Pause access across the current network under **Network Admin → Settings**. Each site can still edit its preference. The network uses those saved choices when access resumes. To offboard one client, block the account under **Users → MCP access** on that site, or remove its site membership.

A person needs a WordPress role on the site to use its assistant connection, including a network administrator. A native membership that is removed and recreated starts fresh even if the connector was inactive during offboarding. Blocking, reconnecting or removing a user on one site leaves their other sites' connections intact. The activity log and its read marker belong to the site.

On a subdirectory network, OAuth clients start discovery at the host root. Network activation lets WordPress direct those requests to the right subsite. If the connector is active only on individual subsites, the host must route each path-qualified discovery request to that subsite. Both the host-root and site-local `/.well-known/` paths must reach WordPress. For a domain-mapped site, connect using its own public HTTPS URL. Beta 7 was tested on a WordPress 7.1.5 subdirectory network with MCP Adapter 0.7.2. A protocol client using the Codex public client ID signed in to two subsites and created a draft on each. After removal from one subsite, its next MCP request and token refresh were refused while the other session continued to work. Domain-mapped networks and desktop client interfaces were outside this test.

## Permissions and revocation

The connector exposes the adapter's discover, inspect, and execute tools. Discovery and execution are limited to the user policy and any restriction on the OAuth connection. The provider's MCP exposure flag and WordPress ability permission callback still apply. The adapter's own helper abilities cannot be granted as nested tools.

Ending [one connection](#connect) leaves other sessions and the user's saved permissions in place. The OAuth dependency uses an internally generated WordPress Application Password record as its revocation handle. The password itself is discarded and users never paste one into the client. A disabled ability is removed from discovery and blocked at execution, even if it is still in a saved grant.

To block a WordPress user on this site, go to **Users**, open **MCP access** for the user, and click **Block MCP access**. Existing access and refresh tokens stop working. The user can still sign in to WordPress. **Unblock MCP access** allows a fresh connection under the current user policy.

**End all connections** in **ITC MCP → Connections** ends every session on this site and requires users to connect again. Turning off browser connections pauses access, and turning it back on resumes connections that were still valid.

The OAuth layer reserves its own discovery, authorization, and MCP routes. Run one owner of those routes on a site. Other REST and MCP endpoints keep their existing permissions. This plugin selects MCP tool abilities only. A client that requires dynamic registration cannot connect with this build.

## Development

```sh
composer install --no-dev --no-plugins
composer test
composer audit
```

The root Composer install script prepares the locked OAuth dependency for site-specific session limits. When installing with `--no-scripts`, run `composer run-script post-install-cmd` before packaging. The build rejects unreviewed changes to that dependency.

Source is available under GPL-3.0-or-later. Dependencies retain their own licenses.

## WordPress.org releases

See the [publishing and recovery guide](docs/wordpress-org.md) for the automated GitHub release handoff.

### Default server limits

The MCP Adapter already exposes its own default server at `/wp-json/mcp/mcp-adapter-default-server`. Open ITC MCP → Settings → Advanced → Review strict default server limits to restrict its tools. This feature never creates a connection or grants extra WordPress permissions. The reviewed ITC OAuth endpoint has its own policy.

In ITC MCP → Settings, turn off a provider to block its default server tools for everyone. Turning it back on restores the previous restrictions. In Permissions or Users → MCP access, uncheck individual tools and save. Checked tools still require the provider’s permission. A site or role block always wins. New tools follow Adapter rules unless their provider is off or strict limits apply. These controls never add tools to ITC sign-in.

1. With limits off, save the desired selection for each role first. Only reviewed actions with verified implementations and explicit MCP public access can be selected.
2. Select **Apply limits to all roles on this site** and save. This affects existing clients too. Unselected tools and new names start blocked, including for administrators. Users with several roles get their combined selections.
3. Under Users → MCP access, review personal limits. Saving a selection restricts that person to the intersection with their roles. An empty selection denies all tools. Remove the personal selection to follow roles again.
4. To roll back, first review what the Adapter would expose. Expand **Remove role restrictions**, confirm and save. Individual tool blocks remain until removed. Deactivating ITC ends both protections.

For example, select draft page creation and editing. Leave publishing unchecked. WooCommerce product and order actions are outside the reviewed list. A saved name cannot grant access to an unreviewed implementation.

Limits apply to the stock Adapter default tool server only. They do not govern prompts, resources, other servers, REST access using the same credentials, or personal data already present in allowed content. A native WordPress application password can be used outside MCP. Never give an assistant administrator credentials on the assumption that these limits protect every route.
