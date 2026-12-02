# ITC Abilities MCP

Give an MCP client access to selected WordPress abilities through one URL. Use your existing AI subscription or a local model. Sign in to WordPress when the client asks to connect.

ITC Abilities MCP uses the [WordPress MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) for MCP and [WP Media MCP OAuth](https://github.com/wp-media/mcp-oauth) for browser authorization. It works with MCP-enabled tool abilities registered by other plugins or themes. ITC Forms and ITC Block Library are optional providers.

## The ITC MCP menu

- **Overview:** turn connections on or off, copy the MCP URL, and see the abilities each plugin offers. Abilities are grouped by plugin and sorted into Read, Edit, and Publish and settings using their standard `readonly` and `destructive` annotations.
- **Connections:** every connected app, who connected it, and when it was last used. End all connections at once.
- **Roles:** one card per plugin. It lists the roles that have access, each with one level: Read, Read and edit, All, or No access. Other roles are added from a short list sorted by how many people have them; roles without people are folded away, and a filter appears when there are many. Giving access to a role with more than 50 people needs an extra confirmation. You can also choose abilities one by one.
- **Activity:** who used which ability, when, and the result. Inputs and results are never stored. The log keeps 90 days by default; choose 1 to 3650 days. A notice in wp-admin and an email after each change can be switched on or off.

### For plugin developers
[Add an ability](docs/extend.md) includes a minimal provider, role setup and a working draft-creation example. Coding assistants can start with [AGENTS.md](AGENTS.md).

Register abilities with `meta.mcp.public = true` and the standard annotations. ITC MCP picks them up automatically. Keep permission checks in your ability's `permission_callback`. When an ability only previews a change, return `preview: true` in its result; the call is then logged as a preview and does not trigger the notice or email. To limit one connection, filter `itc_abilities_mcp_tool_args` (return a `WP_Error` to refuse) or `itc_abilities_mcp_tool_result`; both receive the ability name, user ID and connection ID.

## Requirements

- WordPress 6.9 or later and PHP 8.2 or later.
- HTTPS, pretty permalinks, and an active WordPress MCP Adapter. This beta enables connections with adapter version 0.7.2 only. The connector stays off with unverified adapter versions.
- WordPress Application Passwords must be available. The connector also stays off when both `WP_DEBUG` and `WP_DEBUG_LOG` are enabled, because the OAuth dependency can write request data to the debug log.
- A host that passes Authorization headers to WordPress and sends the OAuth discovery URLs under `/.well-known/` to WordPress. Keep your host's ACME challenge handling intact.

## Connect

1. Install the plugin ZIP and the WordPress MCP Adapter. For a source checkout, first run `composer install --no-dev --no-plugins --no-scripts`.
2. Open **ITC MCP → Overview**, check **Allow assistants to connect**, and copy the MCP URL. It normally ends in `/wp-json/mcp/mcp-oauth-server`.
3. Configure your client with the URL. Sign in to your AI client using its normal subscription login.
4. In WordPress, an administrator turns on abilities per plugin on **ITC MCP → Overview** or per role on **ITC MCP → Roles**, or for one person on their **MCP access** page under Users. New abilities from any plugin stay off until someone turns them on. Use the minimum WordPress capabilities needed.
5. Sign in to WordPress from the client and confirm the connection. WordPress applies the assigned abilities immediately. Ask the assistant “What can I do on this WordPress site?” to see the list. The client decides how to present discovery results.

### Codex CLI

Run `codex mcp add wordpress --url YOUR_MCP_URL`. If it does not prompt you immediately, run `codex mcp login wordpress --oauth-client-registration cimd`. Use a client version that supports Codex's published native client identity and the dynamic loopback redirect.

### Claude Code

Run `claude mcp add --transport http wordpress YOUR_MCP_URL`, then `claude mcp login wordpress`. Versions that do not provide the login command can use the authentication option in `/mcp`. The client must use Claude's published OAuth client metadata.

### More clients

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

In **ITC MCP → Roles**, choose per role and plugin, and tick each individual ability the role should have. Users with more than one role inherit the combined set. From a user’s **MCP access** page, you can replace that set with a user override, including an empty override.

Connections follow the current user policy automatically. Changes apply on the next request, including requests from existing connections. Use **Restrict this connection** to allow only a subset for a particular connection. Site administrators manage access, including for their own accounts. Connections have no abilities until a role or user policy assigns them.

Existing custom and collection grants are retained as restrictions. A previously granted ability requires a matching role default or user override after upgrading.

## Permissions and revocation

The connector exposes the adapter's discover, inspect, and execute tools. Discovery and execution are limited to the user policy and any restriction on the OAuth connection. The provider's MCP exposure flag and WordPress ability permission callback still apply. The adapter's own helper abilities cannot be granted as nested tools.

Use **Revoke connection** on the settings page to end access. The OAuth dependency uses an internally generated WordPress Application Password record as its revocation handle. The password itself is discarded and users never paste one into the client. A disabled ability is removed from discovery and blocked at execution, even if it is still in a saved grant.

To block a WordPress user on this site, go to **Users**, open **MCP access** for the user, and click **Block MCP access**. Existing access and refresh tokens stop working. The user can still sign in to WordPress. **Unblock MCP access** allows a fresh connection under the current user policy.

**Revoke all connections** in Connection setup ends existing sessions on this site and requires users to connect again. Turning off browser connections pauses access, and turning it back on resumes connections that were still valid.

The OAuth layer reserves its own discovery, authorization, and MCP routes. Run one owner of those routes on a site. Other REST and MCP endpoints keep their existing permissions. This plugin selects MCP tool abilities only. A client that requires dynamic registration cannot connect with this build.

## Development

```sh
composer install --no-dev --no-plugins --no-scripts
composer test
composer audit
```

Source is available under GPL-3.0-or-later. Dependencies retain their own licenses.
