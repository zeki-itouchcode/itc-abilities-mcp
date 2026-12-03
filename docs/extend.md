# Add an ability to ITC MCP

An active WordPress plugin can provide its own abilities. ITC discovers eligible tools through the WordPress Abilities API. Use a stable namespace belonging to your plugin. The namespace groups tools together on the Roles screen.

## Try a small provider

Save this PHP file in its own plugin directory and activate it on a test site.

```php
<?php
/**
 * Plugin Name: Editorial tools example
 */

add_action( 'wp_abilities_api_init', static function () {
    wp_register_ability( 'editorial-tools/get-site-title', [
        'label'               => 'Read the site title',
        'description'         => 'Return the configured title of this site.',
        'category'            => 'site',
        'output_schema'       => [ 'type' => 'string' ],
        'permission_callback' => static fn () => current_user_can( 'read' ),
        'execute_callback'    => static fn () => get_bloginfo( 'name' ),
        'meta'                => [
            'mcp'         => [ 'public' => true ],
            'annotations' => [ 'readonly' => true, 'destructive' => false, 'idempotent' => true ],
        ],
    ] );
} );
```

Open **ITC MCP → Roles** and grant **Read the site title** to the intended role. Connect as a member of that role and ask for the site title. Verify a second account without the grant cannot call the ability. User overrides and narrower connection grants can affect the result. The public metadata makes a tool eligible for discovery; the permission callback still governs execution.

## Add a write operation

See the [draft provider](../includes/class-draft-abilities.php) for separately grantable post and page tools. In **ITC MCP → Roles**, choose a role and expand **ITC Abilities MCP — Content** to grant **Create a draft post** or **Create a draft page**. Draft editing, editing published content and publishing are separate choices for each post type, including public custom post types registered by themes and plugins. The edit and publish tools preview by default. To save, repeat the same request with the returned version as `apply_version`.

For a new write tool, define accepted fields and reject additional properties. Check the WordPress capability for the operation and target. Set author and status on the server when they are part of the tool’s promise. Describe side effects and repeat-call behavior. Return the smallest useful result, such as an ID and editor link. Test the denied path as well as a successful call, then check the saved object and Activity entry.

## Verify discovery in an assistant

Connect to the intended site's MCP URL as a test user. Ask the assistant to list its available abilities and identify the site. Grant only the example ability to the user's role and repeat discovery. Run it once, then revoke the connection and repeat the request. The second request should require a new sign-in. Test writes with a disposable draft and confirm the stored result in WordPress.
