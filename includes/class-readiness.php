<?php
/**
 * Check prerequisites for browser-authorized MCP connections.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use ReflectionClass;
use WP\MCP\Core\McpAdapter;
use WPMedia\MCP\OAuth\Bootstrap;
use WPMedia\MCP\OAuth\Auth\TokenEndpoint;

/**
 * Check prerequisites for browser-authorized MCP connections.
 */
final class Readiness {
	private const ADAPTER_VERSIONS = array( '0.7.3', '0.7.2' );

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
		if ( ! self::adapter_supported() ) {
			/* translators: %s: tested MCP Adapter version. */
			$problems[] = static fn (): string => sprintf( __( 'Install and activate MCP Adapter %s. Other versions need compatibility verification before connections can open.', 'itc-abilities-mcp' ), self::ADAPTER_VERSIONS[0] );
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

	/**
	 * Check the installed adapter against the tested versions.
	 */
	private static function adapter_supported(): bool {
		$file = WP_PLUGIN_DIR . '/mcp-adapter/mcp-adapter.php';
		if ( ! class_exists( McpAdapter::class ) || ! is_readable( $file ) ) {
			return false;
		}
		$source = ( new ReflectionClass( McpAdapter::class ) )->getFileName();
		$root   = realpath( dirname( $file ) );

		return is_string( $source ) && is_string( $root )
			&& str_starts_with( wp_normalize_path( $source ), trailingslashit( wp_normalize_path( $root ) ) )
			&& in_array( get_file_data( $file, array( 'version' => 'Version' ) )['version'], self::ADAPTER_VERSIONS, true );
	}
}
