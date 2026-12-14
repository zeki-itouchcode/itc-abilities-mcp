<?php
/**
 * Compatibility and local security holds for the official MCP Adapter.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

/** No remote calls or persistent authorization decisions. */
final class AdapterPolicy {
	// Inclusive ranges. GHSA-7x77-5r4r-q4rf was fixed in 0.5.0.
	private const BLOCKED = array( array( '0.0.0', '0.4.1' ) );

	// Fingerprint the execution path including the order of the permission and tool hooks.
	private const FILES = array(
		'Core/McpAdapter',
		'Core/McpServer',
		'Handlers/Tools/ToolsHandler',
		'Domain/Tools/McpTool',
		'Domain/Utils/AbilityPermissionChecker',
		'Abilities/ExecuteAbilityAbility',
		'Abilities/McpAbilityExposure',
		'Transport/HttpTransport',
		'Transport/Infrastructure/HttpRequestHandler',
		'Transport/Infrastructure/HttpSessionValidator',
		'Transport/Infrastructure/McpWireOrchestrator',
		'Transport/Infrastructure/RequestRouter',
	);

	private const REVIEWED = array(
		'4e66009f4894f4bb713438c8b2c8a3d5061e3fff6d64c8ae03a54456127f9e85',
		'db69b8b1cb3211654354ce874b440d4d4550d81bb8510d2d407d914872510913',
	);

	/**
	 * Return a reason code, or an empty string when the release is eligible.
	 *
	 * @param string $version Installed adapter version.
	 */
	public static function version_problem( string $version ): string {
		if ( ! preg_match( '/^(?:0|[1-9][0-9]{0,8})(?:\.(?:0|[1-9][0-9]{0,8})){2}$/D', $version ) ) {
			return 'version';
		}
		foreach ( self::BLOCKED as [ $first, $last ] ) {
			if ( version_compare( $version, $first, '>=' ) && version_compare( $version, $last, '<=' ) ) {
				return 'security';
			}
		}
		if ( defined( 'ITCABMC_BLOCKED_ADAPTER_VERSIONS' ) &&
			( ! is_array( ITCABMC_BLOCKED_ADAPTER_VERSIONS ) || in_array( $version, ITCABMC_BLOCKED_ADAPTER_VERSIONS, true ) ) ) {
			return 'security';
		}
		return str_starts_with( $version, '0.7.' ) && version_compare( $version, '0.7.2', '>=' ) ? '' : 'version';
	}

	/**
	 * Verify the installed files without executing downloaded code.
	 *
	 * @param string $root Resolved adapter directory.
	 */
	public static function reviewed( string $root ): bool {
		$hash = hash_init( 'sha256' );
		foreach ( self::FILES as $name ) {
			$file = $root . '/includes/' . $name . '.php';
			if ( ! is_readable( $file ) || ! is_file( $file ) || wp_normalize_path( (string) realpath( $file ) ) !== wp_normalize_path( $file ) ) {
				return false;
			}
			$digest = hash_file( 'sha256', $file );
			if ( false === $digest ) {
				return false;
			}
			hash_update( $hash, $digest );
		}
		return in_array( hash_final( $hash ), self::REVIEWED, true );
	}

	/**
	 * Ensure the actual autoloader resolves each class to this adapter installation.
	 *
	 * @param string $root Resolved adapter directory.
	 */
	public static function loaded( string $root ): bool {
		foreach ( self::FILES as $name ) {
			$class = 'WP\\MCP\\' . str_replace( '/', '\\', $name );
			if ( ! class_exists( $class ) || wp_normalize_path( (string) ( new \ReflectionClass( $class ) )->getFileName() ) !== wp_normalize_path( $root . '/includes/' . $name . '.php' ) ) {
				return false;
			}
		}
		return true;
	}
}
