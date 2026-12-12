# Add a supported editorial integration

Keep the implementation and its WordPress permission checks in the plugin that owns the data. The connector owns sign-in, discovery, role and user policy, and connection restrictions.

To propose an integration, identify the individual operation, its inputs, its output, its required capabilities and any side effects. Include a small permitted example, a denied example, the provider source revision and its registration entry point. Registering a public ability by itself does not make it available through this OAuth endpoint.

Review the implementation and the code it calls. Add its exact name and callback binding to `EditorialScope`, with checks for inputs that would expand its effect. For external providers the connector checks the expected provider directory, provider version, actual callbacks and reviewed registration-file digest. Recheck changes to the provider and its dependencies on release. The connector fails closed when the registered implementation does not match. This boundary governs remote clients; installed WordPress code is trusted.

Run the scope, grant and revocation tests. Check discovery, inspection and execution as both an Editor and an administrator, including an old connection. Each new integration requires an explicit grant. The list used to recognize pre-1.0.1 grants stays frozen.

To exercise the offline registration contract with provider sources, run `php tests/editorial-scope.php /path/to/connector /path/to/plugins`. The latter directory should contain the supported `itc-forms` and `itc-media-workspace` trees. This test registers callbacks without installing WordPress or writing site data.

The released Forms 0.15.6 package uses its own MCP route and does not register WordPress abilities. The seven Forms operations require the reviewed abilities-bridge implementation. Media Workspace 0.3.43, 0.3.44 and 0.3.45 support the three reviewed media operations. Version 0.3.45 uses its own registration file checksums. The new cleanup planner remains outside the connector.
