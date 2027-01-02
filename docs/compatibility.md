# ITC Abilities MCP compatibility directory

**Development snapshot · 1 January 2027.** This directory distinguishes tested operations from configuration instructions. See the [reproduction notes](field-review.md) and [maintenance policy](adapter-policy.md). Public links identify the providers. They do not imply endorsement.

## Server paths

| Component | Evidence in this checkout | Boundary |
| --- | --- | --- |
| [WordPress](https://wordpress.org/) 7.2, [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) 0.7.4 | Isolated PHP 8.4 Playground. Editor draft creation, denied publication preview, one-use request, approval, rejection, undo, expiry and revocation | Synthetic accounts and seeded authorization. No desktop sign-in observed in this run |
| [Adapter releases](https://github.com/WordPress/mcp-adapter/releases) 0.7.2 and 0.7.3 | Exact package versions and reviewed execution-file fingerprints retained | The full new workflow was exercised with 0.7.4 |
| WordPress 7.2, PHP CLI, MySQL 8.4.0 | Two separate processes competed for one approval. One applied, one was refused. A third checked both the receipt and post | Disposable single site, transactional tables. External effects from third-party hooks are outside rollback |
| [ITC Abilities MCP](https://wordpress.org/plugins/itc-abilities-mcp/) 1.4.0 rollback | Original archive read an empty grant on an active and revoked assignment, for both inherited and custom ceilings | Legacy registry notices about unknown new tools. Revoke older experimental sessions first |
| [Example provider](examples/reading-time.php) | WordPress permission checks and Adapter HTTP discovery and execution. Private by default. A Subscriber was denied | This example stays outside ITC sign-in |
| [ITC Forms](https://itouchcode.com/docs/forms/changelog/) 0.16.3 | A permitted account saw template choices. The Editor lacked template access | No submissions read and no form changes |
| [Media Workspace](https://itouchcode.com/docs/media-workspace/changelog/) | Reviewed bindings retained | No installed-provider claim in this run |
| [WooCommerce](https://wordpress.org/plugins/woocommerce/), [ACF](https://wordpress.org/plugins/advanced-custom-fields/), [Elementor](https://wordpress.org/plugins/elementor/), [Yoast](https://wordpress.org/plugins/wordpress-seo/) and [Rank Math](https://wordpress.org/plugins/seo-by-rank-math/) | [Recorded version-specific checks](field-review.md#integration-coverage) for page diagnostics and protected content | No general editing, SEO outcome or order access claim |

### WooCommerce on the default Adapter server

On WordPress 7.2 with Adapter 0.7.4, the isolated test covers WooCommerce 11.3.1 and 11.4.2. The optional lookup rule accepts only `woocommerce/products-query` with reviewed implementation files, callbacks, declarations and no additional query filters or product extension fields. A changed or unknown implementation is withheld. A permitted query can include private product information. This rule does not expose products through ITC sign-in.

## Client setup and proof

Use a disposable HTTPS site with pretty permalinks. Open **ITC MCP → Overview**, choose a dedicated account, review the permission changes and copy the ITC sign-in URL. Select the app under connection instructions. The plugin generates the exact URL, alias and connection snippet for the site. Keep credentials and session tokens out of prompts and reports.

| Client | Starting point in the connector |
| --- | --- |
| Claude app | Use the custom connector instructions under Claude app. Give the connection a distinct site name. |
| Claude Code | Copy the generated HTTP server command, then authenticate using the server entry in the client. [Terminal guide](../README.md#claude-code) |
| Codex CLI | Use the generated remote URL and browser authorization command. [Terminal guide](../README.md#codex-cli) |
| ChatGPT | Open Other assistants and local models. Follow the OAuth client metadata instructions if custom MCP is available in this workspace. |
| VS Code Copilot | Use the HTTP entry, then start and authorize the connection. |
| Cursor | Merge the site's generated server entry into the existing MCP JSON configuration. |
| Google Antigravity | Copy the configuration with the server URL field for this client. Preserve other entries. |
| Gemini CLI | Merge the HTTP URL and site-specific OAuth client ID. [Configuration](../README.md#more-clients) |
| LM Studio | Choose the generated LM Studio bridge entry and a model that supports tools. [Local examples](../README.md#local-models-and-other-model-providers) |
| Cline | Use the generated Cline bridge entry with its own client metadata URL. |
| Continue | Use the generated Continue entry and a tool-capable agent. |
| Other MCP Remote clients | Select the generic bridge only in a compatible local host. Check its redirect and client identity before relying on it. |

For every app, check the domain and account in WordPress before authorizing. Choose **Connections → Test AI access**, ask that app for a fresh full ability list and reload the result. For a dedicated request-only connection the expected initial tools are `itc-work/request-access` and `itc-work/request-status`. If they are missing, check both tools, Find and Inspect in the simulator, then check the account and per-app limits. A server-side discovery match leaves desktop rendering, signing in again and actual editorial operations to be demonstrated on that client.

## Add a provider

Run the [SDK conformance example](extend.md). Provide versions, explicit capability metadata, allowed and denied fixtures, and the exact route used. A change to registration metadata prompts local review. An implementation change with identical metadata still needs a fresh execution test. A declaration check never adds grants.
