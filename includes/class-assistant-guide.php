<?php
/**
 * Display site-specific client connection instructions.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

/** In-admin instructions use the current site's URL and the client IDs accepted by its OAuth server. */
final class AssistantGuide {
	/**
	 * Show saved policy scope without running provider callbacks or testing credentials.
	 *
	 * @param string $role    Selected role.
	 * @param array  $allowed Saved ITC role grants.
	 */
	public static function role_endpoints( string $role, array $allowed ): void {
		$routes = array();
		foreach ( rest_get_server()->get_routes() as $path => $handlers ) {
			if ( ! preg_match( '~^/(?:mcp/[a-z0-9._/-]+|[a-z0-9._/-]+/mcp)/?$~iD', $path ) || str_contains( $path, '..' ) || str_contains( $path, '//' ) ) {
				continue;
			}
			foreach ( $handlers as $handler ) {
				if ( ! empty( $handler['methods']['POST'] ) ) {
					$routes[ untrailingslashit( $path ) ] = rest_url( ltrim( $path, '/' ) );
					break;
				}
			}
		}
		$itc     = '/mcp/' . ConnectionPolicy::SERVER;
		$adapter = '/mcp/' . AdapterLimits::SERVER;
		$enabled = get_option( ConnectionPolicy::ENABLED ) && ! NetworkSettings::paused() && Readiness::ready();
		$tools   = array_keys( AdapterLimits::inventory( false ) );
		if ( AdapterLimits::active() ) {
			$tools = array_intersect( array_keys( AdapterLimits::tools() ), AdapterLimits::role( $role ) );
		}
		$tools = array_diff( $tools, AdapterLimits::disabled_tools(), AdapterLimits::role_blocks( $role ) );
		?>
		<details class="itcabmc-endpoints" id="itcabmc-role-endpoints">
			<summary><?php esc_html_e( 'MCP endpoints for this role', 'itc-abilities-mcp' ); ?></summary>
			<p class="description"><?php esc_html_e( 'These addresses are shared across roles. Counts reflect saved settings only. Other roles, user restrictions and plugin permissions can change what a person can use.', 'itc-abilities-mcp' ); ?></p>
			<h4><?php esc_html_e( 'ITC sign-in', 'itc-abilities-mcp' ); ?></h4>
			<?php if ( ! $enabled || ! isset( $routes[ $itc ] ) ) : ?>
				<p><?php esc_html_e( 'ITC sign-in is off or unavailable on this site.', 'itc-abilities-mcp' ); ?></p>
			<?php else : ?>
				<p><?php echo esc_html( sprintf( /* translators: %s: saved ability count. */ __( 'Selected for this role: %s.', 'itc-abilities-mcp' ), Settings::ability_count( count( $allowed ) ) ) ); ?></p>
				<?php self::address( $routes[ $itc ] ); ?>
			<?php endif; ?>
			<h4><?php esc_html_e( 'MCP Adapter', 'itc-abilities-mcp' ); ?></h4>
			<?php if ( ! isset( $routes[ $adapter ] ) ) : ?>
				<p><?php esc_html_e( 'The default server is not registered.', 'itc-abilities-mcp' ); ?></p>
			<?php elseif ( AdapterLimits::active() && ( NetworkSettings::paused() || Readiness::adapter_problem() ) ) : ?>
				<p><?php esc_html_e( 'Strict limits currently block requests on this server.', 'itc-abilities-mcp' ); ?></p>
			<?php else : ?>
				<p><?php echo esc_html( sprintf( /* translators: %s: number of tools remaining before provider checks. */ __( 'After site and role restrictions: %s. Each plugin still checks access.', 'itc-abilities-mcp' ), Settings::ability_count( count( $tools ) ) ) ); ?></p>
				<?php self::address( $routes[ $adapter ] ); ?>
			<?php endif; ?>
			<?php unset( $routes[ $itc ], $routes[ $adapter ] ); ?>
			<?php if ( $routes ) : ?>
				<h4><?php esc_html_e( 'Other plugin routes', 'itc-abilities-mcp' ); ?></h4>
				<p><?php esc_html_e( 'These routes mention MCP. ITC does not control them or verify access. Check the plugin’s settings separately.', 'itc-abilities-mcp' ); ?></p>
				<?php foreach ( $routes as $url ) : ?>
					<code><?php echo esc_html( $url ); ?></code>
				<?php endforeach; ?>
			<?php endif; ?>
		</details>
		<?php
	}

	/**
	 * Render an address for manual copy or the existing clipboard control.
	 *
	 * @param string $url Registered server URL.
	 */
	private static function address( string $url ): void {
		?>
		<div data-mcp-copy class="itcabmc-actions">
			<code><?php echo esc_html( $url ); ?></code>
			<button type="button" class="button" hidden><?php esc_html_e( 'Copy', 'itc-abilities-mcp' ); ?></button>
			<span role="status" data-copied="<?php esc_attr_e( 'Copied.', 'itc-abilities-mcp' ); ?>" data-failed="<?php esc_attr_e( 'Copy the selected URL manually.', 'itc-abilities-mcp' ); ?>"></span>
		</div>
		<?php
	}

	/**
	 * Walk through one real, user-initiated test. This page never calls the assistant.
	 *
	 * @param string $login WordPress account for the draft.
	 * @param string $uuid  Validated connection, or empty before first sign-in.
	 */
	public static function first_draft( string $login, string $uuid ): void {
		$connections = Admin::url( Admin::CONNECTIONS ) . ( $uuid ? '#itcabmc-end-' . $uuid : '' );
		?>
		<div class="itcabmc-first-draft" id="itcabmc-first-draft">
			<h3><?php esc_html_e( 'Try one draft', 'itc-abilities-mcp' ); ?></h3>
			<p>
				<?php
				/* translators: %s: WordPress account selected for the test. */
				printf( esc_html__( 'Check that your assistant is connected as %s on this site. If another account appears, cancel and switch accounts before continuing.', 'itc-abilities-mcp' ), esc_html( $login ) );
				?>
			</p>
			<div class="itcabmc-actions" data-mcp-copy>
				<code><?php esc_html_e( 'Create one new post draft titled “My first MCP draft” with a one-sentence welcome. Leave it unpublished.', 'itc-abilities-mcp' ); ?></code>
				<button type="button" class="button" hidden><?php esc_html_e( 'Copy prompt', 'itc-abilities-mcp' ); ?></button>
				<span role="status" data-copied="<?php esc_attr_e( 'Copied.', 'itc-abilities-mcp' ); ?>" data-failed="<?php esc_attr_e( 'Copy the selected prompt manually.', 'itc-abilities-mcp' ); ?>"></span>
			</div>
			<p><?php esc_html_e( 'Send this once in your app. In Posts → All Posts, check the title, author and Draft label before trying again.', 'itc-abilities-mcp' ); ?>
				<?php if ( current_user_can( 'edit_others_posts' ) ) : ?>
					<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=post&post_status=draft' ) ); ?>"><?php esc_html_e( 'View draft posts', 'itc-abilities-mcp' ); ?></a>
				<?php endif; ?>
			</p>
			<p><?php esc_html_e( 'To disconnect, match the app and account, expand End connection, tick the box and confirm. Check that the row disappears.', 'itc-abilities-mcp' ); ?>
				<a href="<?php echo esc_url( $connections ); ?>"><?php echo $uuid ? esc_html__( 'Show this connection', 'itc-abilities-mcp' ) : esc_html__( 'Open Connections', 'itc-abilities-mcp' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Display the available assistant connection instructions.
	 */
	public static function setup(): void {
		?>
		<p><?php esc_html_e( 'First, sign in to WordPress in the browser your app opens. Use the account you chose for the assistant. If the app starts sign-in, you have 60 seconds to log in. If you see “Invalid or expired state”, finish signing in and start the connection again from your app.', 'itc-abilities-mcp' ); ?></p>
		<p><label for="itcabmc-ability-url"><?php esc_html_e( 'MCP URL for your assistant', 'itc-abilities-mcp' ); ?></label></p>
		<p class="itcabmc-actions" data-mcp-copy>
			<input type="url" id="itcabmc-ability-url" class="large-text code" readonly value="<?php echo esc_url( ConnectionPolicy::endpoint() ); ?>">
			<button type="button" class="button button-primary" id="itcabmc-copy-mcp-url" hidden><?php esc_html_e( 'Copy', 'itc-abilities-mcp' ); ?></button>
			<span id="itcabmc-copy-mcp-status" role="status" data-copied="<?php esc_attr_e( 'Copied.', 'itc-abilities-mcp' ); ?>" data-failed="<?php esc_attr_e( 'Copy the selected URL manually.', 'itc-abilities-mcp' ); ?>"></span>
		</p>
		<?php
		self::render();
		?>
		<h3><?php esc_html_e( 'Check access', 'itc-abilities-mcp' ); ?></h3>
		<p><?php esc_html_e( 'After signing in, ask your assistant: “Which WordPress site am I connected to, and which abilities are assigned to this connection?”', 'itc-abilities-mcp' ); ?></p>
		<?php
	}

	/**
	 * Display site-specific client connection instructions.
	 */
	private static function render(): void {
		$url   = ConnectionPolicy::endpoint();
		$alias = SiteContext::client_alias();
		?>
		<h3><?php esc_html_e( 'Connect your assistant', 'itc-abilities-mcp' ); ?></h3>
		<?php
		self::app(
			__( 'Claude app', 'itc-abilities-mcp' ),
			/* translators: %s: suggested connector name, including the site's domain. */
			sprintf( __( 'In Settings → Connectors, add a custom connector named %s. Paste the MCP URL above and sign in to WordPress.', 'itc-abilities-mcp' ), SiteContext::label() )
		);
		self::app(
			'Codex CLI',
			/* translators: %s: command that opens WordPress sign-in for this site's Codex connection. */
			sprintf( __( 'Run the command below in your terminal. If WordPress sign-in does not open, run %s.', 'itc-abilities-mcp' ), 'codex mcp login ' . $alias . ' --oauth-client-registration cimd' ),
			'codex mcp add ' . $alias . ' --url ' . escapeshellarg( $url )
		);
		?>
		<details class="itcabmc-connection itcabmc-guide">
			<summary><?php esc_html_e( 'Other assistants and local models', 'itc-abilities-mcp' ); ?></summary>
			<div class="itcabmc-guide-body itcabmc-other-clients">
				<?php
				self::app( 'ChatGPT', __( 'In developer mode, add a custom MCP server using the URL above. Choose OAuth and Client ID Metadata Document (CIMD), then connect your WordPress account.', 'itc-abilities-mcp' ) );
				self::app( 'Claude Code', __( 'Add this site in your terminal. If the browser does not open, enter /mcp in Claude Code and authenticate the server.', 'itc-abilities-mcp' ), 'claude mcp add --transport http ' . $alias . ' ' . escapeshellarg( $url ) );
				self::app( 'VS Code Copilot', __( 'Run “MCP: Add Server” from the Command Palette, choose HTTP and enter the MCP URL above. Start the server and follow the sign-in prompt.', 'itc-abilities-mcp' ) );
				self::app( 'Cursor', __( 'Add this server to mcp.json in Cursor’s MCP settings, then connect it. Keep any other servers already in the file.', 'itc-abilities-mcp' ), self::server_json( $alias, array( 'url' => $url ) ) );
				self::app( 'Google Antigravity', __( 'Add this server to your Antigravity mcp_config.json, then connect it. Keep any other servers already in the file.', 'itc-abilities-mcp' ), self::server_json( $alias, array( 'serverUrl' => $url ) ) );
				self::app(
					'Gemini CLI',
					__( 'Add this server to your Gemini settings.json and start Gemini CLI. Complete the WordPress sign-in in your browser.', 'itc-abilities-mcp' ),
					self::server_json(
						$alias,
						array(
							'httpUrl' => $url,
							'oauth'   => array(
								'enabled'  => true,
								'clientId' => ClientRegistry::site_client_id( 'gemini-cli' ),
							),
						)
					)
				);
				?>
				<h4><?php esc_html_e( 'Local models', 'itc-abilities-mcp' ); ?></h4>
				<p><?php esc_html_e( 'Choose a model that supports tools in your app. Install Node.js with npx on that computer. MCP Remote opens WordPress sign-in for you.', 'itc-abilities-mcp' ); ?></p>
				<?php
				$clients = array(
					'lm-studio'  => array( 'LM Studio', __( 'Add this server to mcp.json in LM Studio. Select a local model and connect the server.', 'itc-abilities-mcp' ) ),
					'cline'      => array( 'Cline', __( 'In Cline, open MCP Servers → Configure and merge this entry into your MCP settings. Select your model separately in Cline.', 'itc-abilities-mcp' ) ),
					'continue'   => array( 'Continue', __( 'Save this as a new YAML file in .continue/mcpServers/ in your project. Select Agent mode to use the tools.', 'itc-abilities-mcp' ) ),
					'mcp-remote' => array( __( 'Other apps using MCP Remote', 'itc-abilities-mcp' ), __( 'Use this configuration in an app that accepts local MCP servers in mcpServers JSON format.', 'itc-abilities-mcp' ) ),
				);
				foreach ( $clients as $profile => [ $name, $instructions ] ) {
					$args   = array( '-y', 'mcp-remote@0.17.2', $url, '--client-metadata-url', ClientRegistry::site_client_id( $profile ) );
					$config = 'continue' === $profile ? self::continue_yaml( $alias, $args ) : self::server_json(
						$alias,
						array(
							'command' => 'npx',
							'args'    => $args,
						)
					);
					self::app( $name, $instructions, $config );
				}
				?>
				<p class="description"><?php esc_html_e( 'The MCP Remote bridge has been tested. Full sign-in in each additional app still needs verification. Direct connections from Open WebUI, Copilot Studio and Perplexity are outside this release.', 'itc-abilities-mcp' ); ?></p>
			</div>
		</details>
		<?php
	}

	/**
	 * Display the steps and example for an individual client.
	 *
	 * @param string $name Name.
	 * @param string $instructions Instructions.
	 * @param string $example Example.
	 */
	private static function app( string $name, string $instructions, string $example = '' ): void {
		?>
		<details class="itcabmc-connection itcabmc-guide">
			<summary><?php echo esc_html( $name ); ?></summary>
			<div class="itcabmc-guide-body">
				<p><?php echo esc_html( $instructions ); ?></p>
				<?php if ( '' !== $example ) : ?>
					<div data-mcp-copy>
						<pre dir="ltr"><code><?php echo esc_html( $example ); ?></code></pre>
						<button type="button" class="button" hidden aria-label="<?php echo esc_attr( sprintf( /* translators: %s: assistant name. */ __( 'Copy setup for %s', 'itc-abilities-mcp' ), $name ) ); ?>"><?php esc_html_e( 'Copy setup', 'itc-abilities-mcp' ); ?></button>
						<span role="status" data-copied="<?php esc_attr_e( 'Copied.', 'itc-abilities-mcp' ); ?>" data-failed="<?php esc_attr_e( 'Copy the selected text manually.', 'itc-abilities-mcp' ); ?>"></span>
					</div>
				<?php endif; ?>
			</div>
		</details>
		<?php
	}

	/**
	 * Format a site-specific MCP client configuration as JSON.
	 *
	 * @param string $alias Alias.
	 * @param array  $server MCP server for the call.
	 */
	private static function server_json( string $alias, array $server ): string {
		return (string) wp_json_encode( array( 'mcpServers' => array( $alias => $server ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * Format a site-specific Continue client configuration as YAML.
	 *
	 * @param string $alias Alias.
	 * @param array  $args Arguments supplied by the caller.
	 */
	private static function continue_yaml( string $alias, array $args ): string {
		$lines = array( 'name: ' . $alias, 'version: 1.0.0', 'schema: v1', 'mcpServers:', '  - name: ' . $alias, '    command: npx', '    args:' );
		foreach ( $args as $arg ) {
			// A JSON string is also a quoted YAML scalar, including for URLs with a port or fragments.
			$lines[] = '      - ' . wp_json_encode( $arg, JSON_UNESCAPED_SLASHES );
		}
		return implode( "\n", $lines );
	}
}
