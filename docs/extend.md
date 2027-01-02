# Build and check a WordPress ability

Register the ability once using the WordPress Abilities API. Keep the implementation and its permission checks in the plugin that owns the data. The connector reads the native registry and applies its own review, grants and connection restrictions for ITC sign-in.

## Try a read-only reference integration

On a disposable WordPress site, copy [reading-time.php](examples/reading-time.php) into `wp-content/plugins` and activate **Reading time ability (development example)**. The source example is separate from the installable connector ZIP. It estimates reading time from a word count without reading posts or sending content anywhere.

1. The provider registers a category on `wp_abilities_api_categories_init` and `reading-time-example/estimate` on `wp_abilities_api_init`. It accepts a single integer from 1 to 1,000,000 and returns whole minutes.
2. Run the following in a local PHP test after WordPress has loaded, once as an Editor and once as a Subscriber. An Editor with `edit_posts` gets three minutes. A Subscriber without it gets a `WP_Error`. A count of zero also fails.
3. By default, the example opts out of MCP and REST. To test Adapter discovery in the disposable site, define `READING_TIME_EXAMPLE_PUBLIC` as boolean `true` before plugins load, then make a fresh request. The sample still requires `edit_posts` and stays outside ITC sign-in. Remove the constant and deactivate the example when done.

```php
$ability = wp_get_ability( 'reading-time-example/estimate' );
$result  = $ability->execute( array( 'words' => 401 ) );
```

With a real provider, check the target object and input in the permission callback. Declare only universal prerequisites in `required_capabilities` on WordPress versions that support it. Use a separate ability for an action with different effects or permissions.

## Inspect registrations and check conformance

The local PHP SDK is [AbilityContract](../includes/class-ability-contract.php). Version 1 accepts a registered `WP_Ability` after WordPress initialization. The following WP-CLI example checks the sample and exits with status 1 for a missing registration or any advisory finding. Replace the name to check your own provider.

```sh
wp eval '
$name = "reading-time-example/estimate";
if ( ! wp_has_ability( $name ) ) {
    WP_CLI::error( "Ability missing" );
}
$ability = wp_get_ability( $name );
$check   = \ItouchCode\AbilitiesMcp\AbilityContract::class;
$issues  = $check::issues( $ability );
WP_CLI::line( wp_json_encode( array(
    "version" => $check::VERSION,
    "facts"   => $check::inspect( $ability ),
    "issues"  => $issues,
) ) );
if ( $issues ) {
    WP_CLI::halt( 1 );
}
'
```

`inspect()` returns the following fields. Treat `null` as unknown. Implementations should check `VERSION` and ignore additional fields. The SDK opens no endpoint, changes no grants and calls neither the permission callback nor the execution callback.

| Field | Meaning |
| --- | --- |
| `type` | `tool`, `resource`, `prompt` or null. The default type is `tool`. |
| `mcp_public` | Explicit boolean `meta.mcp.public` declaration, or null if absent or malformed. |
| `adapter_public` | Public flag resolved by the installed Adapter, including inheritance from `meta.public`. Null if its resolver is unavailable. Even a public tool can be blocked by limits or provider checks. |
| `itc_eligible` | Whether the registered implementation and exposure meet the ITC sign-in eligibility check. A user still needs a grant, a valid connection and permission to perform the action. |
| `readonly`, `destructive`, `idempotent` | Boolean annotations supplied by the provider, or null. These declarations describe intent. Verify the behavior separately. |
| `required_capabilities` | Sorted unique identifiers returned by `get_required_capabilities()`. Null for empty, unsupported or malformed declarations. Each identifier may contain up to 128 ASCII letters, digits or `._:-` characters. Callback-only requirements stay unknown. |

`issues()` returns a list of advisory codes for the example's tool conventions. An empty list means the declarations passed these checks. Private tools can pass. Always test capability denial and execution separately.

| Code | What to check |
| --- | --- |
| `expected_tool` | Use a tool registration for this checklist. Resources and prompts have separate conventions. |
| `declare_mcp_public` | Set a boolean opt-in or opt-out explicitly. |
| `declare_readonly`, `declare_destructive`, `declare_idempotent` | Supply a boolean for each effect annotation. |
| `conflicting_effects` | Check why both read-only and destructive are true. |
| `close_input_object` | For a tool with input, use an object schema with `additionalProperties` set to false. |
| `declare_output_type` | Name the output schema type. The checklist does not validate the full schema. |

## Review changes after an update

The first successful site administrator visit to Dashboard, Plugins or **ITC MCP → Overview** saves a local baseline. Subsequent visits compare current WordPress registrations with that baseline, including private abilities. Dashboard and Plugins link to **Overview → Ability changes** when differences are pending. Expand a name to compare declarations and check both routes. A returning ability may match a saved selection.

**Mark all changes reviewed** replaces the site baseline after WordPress verifies the administrator and the exact comparison. It leaves access settings and the separate ITC tool selection process untouched. A stale form asks for a fresh review. Each site keeps one non-autoloaded option, `itcabmc_ability_watch_v1`, with registered names and the fields above. It stores no user records, inputs, outputs, schema defaults or callback source.

This is a net comparison, with no background polling. It can miss changes that revert between visits. A conditional registration or a filter can change the observed list. It cannot attribute a change to an update or detect a change inside a callback or schema. A failed or empty scan, recovery mode, a switched site or an absent Adapter resolver leaves the saved list intact.

## Compatibility and evidence

Run `php tests/ability-watch.php` for the offline cases. On the prepared Playground Mac, `bash tests/ability-watch.sh` uses the pinned local archives and locked dependencies in a temporary directory, with outbound networking blocked. The live checks below used WordPress 7.2, PHP 8.4.29 and MCP Adapter 0.7.4.

| Path | Evidence and limits |
| --- | --- |
| Reference provider | In Playground, native execution allowed an Editor, denied a Subscriber and rejected zero words. The Adapter execute helper denied the private example. Over local HTTP an Editor discovered the tool only after opt-in, executed it successfully and lost discovery after deactivation. ITC eligibility remained false. The test used the default Adapter server and a synthetic protocol client. Desktop apps and OAuth sign-in were outside this test. |
| Change review | Authenticated Playground requests covered Plugins, Overview, adding the provider, replacing its file, deactivation, acknowledgement and a stale review. Offline tests cover Multisite isolation, missing declarations, malformed metadata, registration order, translations and rejected writes. |
| Built-in editorial operations | The offline registration tests check the reviewed callback bindings. See the [installation and connection evidence](field-review.md#what-worked) for the separate client tests. |
| ITC Forms | The seven bridge operations require the reviewed 0.15.6 implementation. Forms 0.16.x uses its own MCP route. The [0.16.3 diagnostic test](field-review.md#integration-coverage) covered the starter catalog only. |
| Media Workspace | The connector recognizes reviewed registrations for three operations in 0.3.43 through 0.3.46. Each of 0.3.45 and 0.3.46 requires its own duplicate report checksum. This test did not install the provider. The cleanup planner stays outside the connector. |
| WooCommerce, ACF, Yoast, Rank Math and Elementor | [Separate local tests](field-review.md#integration-coverage) cover specific page diagnostics or editing restrictions. They do not establish general MCP compatibility. |

## Propose an integration for ITC sign-in

Identify the individual operation, its inputs, its output, its required capabilities and any side effects. Include a permitted example, a denied example, the provider source revision and its registration entry point. Registering a public ability by itself does not make it available through this OAuth endpoint.

Review the implementation and the code it calls. Add its exact name and callback binding to `EditorialScope`, with checks for inputs that would expand its effect. For external providers the connector checks the expected provider directory, provider version, actual callbacks and reviewed registration-file digest. Recheck changes to the provider and its dependencies on release. The connector fails closed when the registered implementation does not match. This boundary governs remote clients. Installed WordPress code is trusted.

Run the scope, grant and revocation tests. Check discovery, inspection and execution as both an Editor and an administrator, including an old connection. Each new integration requires an explicit grant. The list used to recognize pre-1.0.1 grants stays frozen.

To exercise the offline registration contract with provider sources, run `php tests/editorial-scope.php /path/to/connector /path/to/plugins`. The latter directory should contain the supported `itc-forms` and `itc-media-workspace` trees. This test registers callbacks without installing WordPress or writing site data.

## Assigned work

The five built-in assignment tools and the two separate access request tools use a final `WorkTools` instance per operation. The registry name, instance identity and callback methods must match. Connections use the saved personal or role policy, narrowed by any connection grant. An active assignment further restricts work on content. Access requests need their own opt-in. The unscoped policy is only for configuration. Never use it to authorize a tool call. Neither approval nor undo is an MCP ability.

The integration diagnostic returns a small set of facts from the assigned page. Keep provider writes out of this diagnostic. Test both a present and an absent value, check normal WordPress permissions and ensure no field contents, entries or orders appear in the response. A new ITC Forms release requires a review of its template catalog implementation before updating the fingerprint.
