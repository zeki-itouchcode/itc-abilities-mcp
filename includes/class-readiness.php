<?php
/**
 * Check prerequisites for browser-authorized MCP connections.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP\MCP\Core\McpAdapter;
use WPMedia\MCP\OAuth\Bootstrap;
use WPMedia\MCP\OAuth\Auth\TokenEndpoint;

/**
 * Check prerequisites for browser-authorized MCP connections.
 */
final class Readiness {

	/**
	 * List unmet requirements that prevent the connector from starting.
	 */
	public static function problems(): array {
		return array_map( static fn ( callable $message ): string => $message(), self::failures() );
	}

	/** Check prerequisites before init without loading translations early. */
	public static function ready(): bool {
		return ! self::failures();
	}

	/** Return deferred messages for admin screens. */
	private static function failures(): array {
		$problems = array();
		$autoload = dirname( __DIR__ ) . '/vendor/autoload.php';
		if ( is_file( $autoload ) ) {
			require_once $autoload;
		}

		if ( ! class_exists( Bootstrap::class ) || ! function_exists( 'wp_get_abilities' ) ) {
			$problems[] = static fn (): string => __( 'Use WordPress 6.9 or later and install the packaged connector with its Composer dependencies.', 'itc-abilities-mcp' );
		}
		if ( is_multisite() && ! defined( TokenEndpoint::class . '::APPLICATION_ID_FILTER' ) ) {
			$problems[] = static fn (): string => __( 'Install the packaged OAuth dependency with site-specific connections before enabling MCP on Multisite.', 'itc-abilities-mcp' );
		}
		$problem = self::adapter_problem();
		if ( $problem ) {
			$problems[] = static fn (): string => match ( $problem ) {
				'security' => __( 'Access is paused because this MCP Adapter version is blocked for security. Install a supported security update to resume access.', 'itc-abilities-mcp' ),
				'missing'  => __( 'Install and activate MCP Adapter to connect an assistant.', 'itc-abilities-mcp' ),
				'version'  => __( 'This MCP Adapter version is unsupported. Check for an ITC Abilities MCP update. See ITC MCP → Settings for the list of reviewed builds.', 'itc-abilities-mcp' ),
				default    => __( 'The MCP Adapter permission checks could not be verified. Check for updates to both plugins. Your saved permissions are unchanged.', 'itc-abilities-mcp' ),
			};
		}
		if ( ! is_ssl() ) {
			$problems[] = static fn (): string => __( 'Open this site over HTTPS to enable browser connections.', 'itc-abilities-mcp' );
		}
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			$problems[] = static fn (): string => __( 'Choose a permalink structure other than Plain under Settings → Permalinks.', 'itc-abilities-mcp' );
		}
		if ( ! wp_is_application_passwords_available() ) {
			$problems[] = static fn (): string => __( 'Enable WordPress Application Passwords so MCP sessions can be registered and revoked.', 'itc-abilities-mcp' );
		}
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			$problems[] = static fn (): string => __( 'Turn off WordPress debug logging to open MCP connections. The OAuth dependency can log private tool arguments while debug logging is enabled.', 'itc-abilities-mcp' );
		}

		return $problems;
	}

	/** Check the active adapter before starting OAuth or the connector. */
	public static function adapter_problem(): string {
		$file = WP_PLUGIN_DIR . '/mcp-adapter/mcp-adapter.php';
		if ( ! is_readable( $file ) || ! class_exists( McpAdapter::class ) ) {
			return 'missing';
		}
		$version = get_file_data( $file, array( 'version' => 'Version' ) )['version'];
		$problem = AdapterPolicy::version_problem( $version );
		if ( $problem ) {
			return $problem;
		}
		$root = realpath( dirname( $file ) );
		return $root && AdapterPolicy::reviewed( $root, $version ) && AdapterPolicy::loaded( $root ) ? '' : 'contract';
	}
}
