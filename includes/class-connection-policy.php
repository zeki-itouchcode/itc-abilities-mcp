<?php

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP_Ability;
use WP_Application_Passwords;
use WP_Error;
use WPMedia\MCP\OAuth\Auth\JWT;
use WPMedia\MCP\OAuth\Auth\SecretManager;
use WPMedia\MCP\OAuth\Bootstrap;

final class ConnectionPolicy {
	public const SERVER = 'mcp-oauth-server';
	public const ENABLED = 'itc_abilities_mcp_enabled';

	private static ?array $claims = null;

	public static function boot(): void {
		if ( ! get_option( self::ENABLED ) || ! is_ssl() || ! self::dependencies_available() ) {
			return;
		}

		// Attach the policy before the transport is registered. Default Adapter servers keep their policy.
		add_filter( 'rest_request_before_callbacks', [ self::class, 'capture_request' ], 10, 3 );
		add_filter( 'mcp_adapter_pre_tool_call', [ self::class, 'check_tool' ], PHP_INT_MAX, 4 );
		add_filter( 'mcp_adapter_tool_call_result', [ self::class, 'filter_catalog' ], PHP_INT_MAX, 5 );
		ClientRegistry::register();
		require_once __DIR__ . '/class-oauth-access-guard.php';
		( new OAuthAccessGuard() )->register();
		add_filter( 'itc_forms_mcp_abilities_public', [ self::class, 'forms_exposure' ] );
		Bootstrap::instance();
	}

	public static function dependencies_available(): bool {
		$autoload = dirname( __DIR__ ) . '/vendor/autoload.php';
		if ( is_file( $autoload ) ) {
			require_once $autoload;
		}
		return class_exists( Bootstrap::class ) && class_exists( \WP\MCP\Core\McpAdapter::class ) && function_exists( 'wp_get_abilities' );
	}

	/** Expose Forms to this connector's catalog and admin screen only. */
	public static function forms_exposure( bool $enabled ): bool {
		if ( $enabled || ( is_admin() && current_user_can( 'manage_options' ) ) ) {
			return true;
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$endpoint = self::endpoint();
		if ( wp_parse_url( $uri, PHP_URL_PATH ) !== wp_parse_url( $endpoint, PHP_URL_PATH ) ) {
			return false;
		}
		$query = wp_parse_url( $endpoint, PHP_URL_QUERY );
		if ( ! $query ) {
			return true;
		}
		// Plain permalinks carry the REST route in the query, so the path alone is insufficient.
		parse_str( (string) wp_parse_url( $uri, PHP_URL_QUERY ), $actual );
		return ( $actual['rest_route'] ?? '' ) === '/mcp/' . self::SERVER;
	}

	public static function endpoint(): string {
		return rest_url( 'mcp/' . self::SERVER );
	}

	public static function capture_request( mixed $response, array $handler, \WP_REST_Request $request ): mixed {
		if ( '/mcp/' . self::SERVER !== $request->get_route() ) {
			return $response;
		}
		$bearer       = (string) $request->get_header( 'authorization' );
		self::$claims = str_starts_with( $bearer, 'Bearer ' ) ? JWT::decode( substr( $bearer, 7 ), SecretManager::get_secret() ) : null;
		$claims       = self::$claims;
		if ( home_url() === ( $claims['iss'] ?? '' ) && self::endpoint() === ( $claims['aud'] ?? '' )
			&& ! AccountAccess::allows_session( (int) ( $claims['sub'] ?? 0 ), (string) ( $claims['app_pass_id'] ?? '' ) ) ) {
			return new WP_Error( 'itc_abilities_mcp_access_revoked', __( 'This MCP connection has been revoked.', 'itc-abilities-mcp' ), [ 'status' => 401 ] );
		}
		$origin = $request->get_header( 'origin' );
		if ( $origin && untrailingslashit( $origin ) !== untrailingslashit( home_url() ) ) {
			return new WP_Error( 'itc_abilities_mcp_origin', __( 'This browser origin is not allowed.', 'itc-abilities-mcp' ), [ 'status' => 403 ] );
		}
		return $response;
	}

	/** Registered tool abilities with the producing plugin's MCP opt-in. */
	public static function eligible( WP_Ability $ability ): bool {
		$meta = $ability->get_meta();
		$mcp  = is_array( $meta['mcp'] ?? null ) ? $meta['mcp'] : [];
		return ! str_starts_with( $ability->get_name(), 'mcp-adapter/' )
			&& 'tool' === ( $mcp['type'] ?? 'tool' )
			&& true === ( $mcp['public'] ?? $meta['public'] ?? false );
	}

	public static function connection( int $user_id, string $uuid ): ?array {
		$item = WP_Application_Passwords::get_user_application_password( $user_id, $uuid );
		if ( ! is_array( $item ) || ! ClientRegistry::includes( (string) ( $item['app_id'] ?? '' ) ) || ! AccountAccess::allows_session( $user_id, $uuid ) ) {
			return null;
		}
		return $item;
	}

	/** Grant IDs are tied to the site, WordPress user and revocable OAuth session. */
	public static function grant_key( string $uuid ): string {
		return 'itc_abilities_mcp_' . get_current_blog_id() . '_' . $uuid;
	}

	private static function allowed_abilities(): array {
		$claims = self::$claims;
		$user_id = get_current_user_id();
		$uuid    = $claims['app_pass_id'] ?? '';
		if ( ! is_string( $uuid ) || ! wp_is_uuid( $uuid ) || 0 === $user_id
			|| (string) $user_id !== ( $claims['sub'] ?? null )
			|| self::endpoint() !== ( $claims['aud'] ?? null )
			|| home_url() !== ( $claims['iss'] ?? null )
			|| ( self::connection( $user_id, $uuid )['app_id'] ?? null ) !== ( $claims['client_id'] ?? '' ) ) {
			return [];
		}
		$grant = get_user_meta( $user_id, self::grant_key( $uuid ), true );
		return is_array( $grant ) ? $grant : [];
	}

	public static function check_tool( mixed $args, string $tool, mixed $instance, object $server ): mixed {
		if ( self::SERVER !== $server->get_server_id() || is_wp_error( $args ) ) {
			return $args;
		}
		if ( 'mcp-adapter-discover-abilities' === $tool ) {
			return $args;
		}
		$name    = $args['ability_name'] ?? null;
		$ability = is_string( $name ) && in_array( $name, self::allowed_abilities(), true ) ? wp_get_ability( $name ) : null;
		if ( in_array( $tool, [ 'mcp-adapter-get-ability-info', 'mcp-adapter-execute-ability' ], true ) && $ability && self::eligible( $ability ) ) {
			return $args;
		}
		return new WP_Error( 'itc_abilities_mcp_denied', __( 'This ability is not approved for this connection.', 'itc-abilities-mcp' ) );
	}

	public static function filter_catalog( mixed $result, array $args, string $tool, mixed $instance, object $server ): mixed {
		if ( self::SERVER !== $server->get_server_id() || 'mcp-adapter-discover-abilities' !== $tool || ! is_array( $result ) ) {
			return $result;
		}

		$allowed = self::allowed_abilities();
		$result['abilities'] = array_values( array_filter(
			$result['abilities'] ?? [],
			static function ( array $row ) use ( $allowed ): bool {
				$name = $row['name'] ?? '';
				$ability = in_array( $name, $allowed, true ) ? wp_get_ability( $name ) : null;
				return $ability && self::eligible( $ability );
			}
		) );
		return $result;
	}
}
