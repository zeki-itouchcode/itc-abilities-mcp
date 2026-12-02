# ITC Abilities MCP

Give Claude Code or Codex access to selected WordPress abilities through one MCP URL. Use the AI subscription in the client and sign in to WordPress when the client asks to connect.

ITC Abilities MCP uses the [WordPress MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) for MCP and [WP Media MCP OAuth](https://github.com/wp-media/mcp-oauth) for browser authorization. It works with MCP-enabled tool abilities registered by other plugins or themes. ITC Forms and ITC Block Library are optional providers.

## Requirements

- WordPress 6.9 or later and PHP 8.2 or later.
- HTTPS, pretty permalinks, and an active WordPress MCP Adapter. The tested adapter version is 0.7.2.
- A host that passes Authorization headers to WordPress and sends the OAuth discovery URLs under `/.well-known/` to WordPress. Keep your host's ACME challenge handling intact.

## Connect

1. Install the plugin ZIP and the WordPress MCP Adapter. For a source checkout, first run `composer install --no-dev --no-plugins --no-scripts`.
2. Open **Settings → ITC Abilities MCP**, enable browser connections, and copy the MCP URL. It normally ends in `/wp-json/mcp/mcp-oauth-server`.
3. Configure your client with the URL. Sign in to your AI client using its normal subscription login.
4. Sign in as a dedicated WordPress user and approve the connection in WordPress. Use the minimum capabilities needed for the abilities you want.
5. On the connector settings screen, an administrator enters that user's ID and approves individual abilities for the connection. Each new connection starts with an empty ability list. Reconnect or rediscover abilities in the client if needed.

### Codex CLI

Run `codex mcp add wordpress --url YOUR_MCP_URL`. If it does not prompt you immediately, run `codex mcp login wordpress --oauth-client-registration cimd`. Use a client version that supports Codex's published native client identity and the dynamic loopback redirect.

### Claude Code

Run `claude mcp add --transport http wordpress YOUR_MCP_URL`, then `claude mcp login wordpress`. Versions that do not provide the login command can use the authentication option in `/mcp`. The client must use Claude's published OAuth client metadata.

## Permissions and revocation

The connector exposes the adapter's discover, inspect, and execute tools. Discovery and execution are limited to the grant for each OAuth connection. The provider's MCP exposure flag and WordPress ability permission callback still apply. The adapter's own helper abilities cannot be granted as nested tools.

Use **Revoke connection** on the settings page to end access. The OAuth dependency uses an internally generated WordPress Application Password record as its revocation handle. The password itself is discarded and users never paste one into the client. A disabled ability is removed from discovery and blocked at execution, even if it is still in a saved grant.

The OAuth layer reserves its own discovery, authorization, and MCP routes. Run one owner of those routes on a site. Other REST and MCP endpoints keep their existing permissions. This plugin selects MCP tool abilities only. Hosted clients that require dynamic client registration are outside this first version.

## Development

```sh
composer install --no-dev --no-plugins --no-scripts
composer test
composer audit
```

Source is available under GPL-3.0-or-later. Dependencies retain their own licenses.
