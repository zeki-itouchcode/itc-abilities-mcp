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
	 * Display the available assistant connection instructions.
	 */
	public static function setup(): void {
		?>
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
