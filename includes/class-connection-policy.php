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
		if ( NetworkSettings::paused() ) {
			add_filter( 'wpmedia_mcp_oauth_server_enabled', '__return_false', PHP_INT_MAX );
			return;
		}
		if ( ! get_option( self::ENABLED ) ) {
			return;
		}
		if ( Readiness::problems() ) {
			add_filter( 'wpmedia_mcp_oauth_server_enabled', '__return_false', PHP_INT_MAX );
			return;
		}

		// Attach the policy before the transport is registered. Default Adapter servers keep their policy.
		add_filter( 'rest_request_before_callbacks', [ self::class, 'capture_request' ], 10, 3 );
		add_filter( 'mcp_adapter_pre_tool_call', [ self::class, 'check_tool' ], PHP_INT_MAX, 4 );
		add_filter( 'mcp_adapter_tool_call_result', [ self::class, 'filter_catalog' ], PHP_INT_MAX, 5 );
		ClientRegistry::register();
		require_once __DIR__ . '/class-oauth-access-guard.php';
		( new OAuthAccessGuard() )->register();
		Bootstrap::instance();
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
			&& null === self::connection( (int) ( $claims['sub'] ?? 0 ), (string) ( $claims['app_pass_id'] ?? '' ) ) ) {
			return new WP_Error( 'itc_abilities_mcp_access_revoked', __( 'This MCP connection has been revoked.', 'itc-abilities-mcp' ), [ 'status' => 401 ] );
		}
		$origin = $request->get_header( 'origin' );
		if ( $origin && strtolower( untrailingslashit( $origin ) ) !== SiteContext::origin() ) {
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
		return is_array( $item ) && self::active_record( $user_id, $item ) ? $item : null;
	}

	public static function active_record( int $user_id, array $item ): bool {
		return is_string( $item['uuid'] ?? null ) && wp_is_uuid( $item['uuid'] )
			&& ClientRegistry::local_application( (string) ( $item['app_id'] ?? '' ) )
			&& AccountAccess::allows_session( $user_id, $item['uuid'] );
	}

	/** Grant IDs are tied to the site, WordPress user and revocable OAuth session. */
	public static function grant_key( string $uuid, ?int $site_id = null ): string {
		return 'itc_abilities_mcp_' . ( $site_id ?? get_current_blog_id() ) . '_' . $uuid;
	}

	private static function authenticated_connection_id(): string {
		$claims = self::$claims;
		$user_id = get_current_user_id();
		$uuid    = $claims['app_pass_id'] ?? '';
		if ( ! is_string( $uuid ) || ! wp_is_uuid( $uuid ) || 0 === $user_id
			|| (string) $user_id !== ( $claims['sub'] ?? null )
			|| self::endpoint() !== ( $claims['aud'] ?? null )
			|| home_url() !== ( $claims['iss'] ?? null )
			|| ( self::connection( $user_id, $uuid )['app_id'] ?? null ) !== ClientRegistry::application_id( (string) ( $claims['client_id'] ?? '' ) ) ) {
			return '';
		}
		return $uuid;
	}

	private static function allowed_abilities(): array {
		$uuid = self::authenticated_connection_id();
		return '' === $uuid ? [] : AbilityAccess::connection_abilities( get_current_user_id(), $uuid );
	}

	public static function check_tool( mixed $args, string $tool, mixed $instance, object $server ): mixed {
		if ( self::SERVER !== $server->get_server_id() || is_wp_error( $args ) ) {
			return $args;
		}
		if ( 'mcp-adapter-execute-ability' === $tool ) {
			EditorialActivity::begin( is_string( $args['ability_name'] ?? null ) ? $args['ability_name'] : '' );
		}
		if ( 'mcp-adapter-discover-abilities' === $tool ) {
			return $args;
		}
		$name    = $args['ability_name'] ?? null;
		$ability = is_string( $name ) && in_array( $name, self::allowed_abilities(), true ) ? wp_get_ability( $name ) : null;
		if ( in_array( $tool, [ 'mcp-adapter-get-ability-info', 'mcp-adapter-execute-ability' ], true ) && $ability && self::eligible( $ability ) ) {
			if ( 'mcp-adapter-execute-ability' !== $tool ) {
				return $args;
			}
			/**
			 * Lets a provider limit what one connection may do with its ability,
			 * for example to one collection. Return a WP_Error to deny the call.
			 *
			 * @param array  $args    Tool arguments, with the ability input in `parameters`.
			 * @param string $name    Ability name.
			 * @param int    $user_id Connected WordPress user.
			 * @param string $uuid    Connection (Application Password) ID.
			 */
			$args = apply_filters( 'itc_abilities_mcp_tool_args', $args, $name, get_current_user_id(), self::connection_id() );
			if ( is_wp_error( $args ) ) {
				Activity::record( get_current_user_id(), self::app_name(), $name, 'denied' );
			}
			return $args;
		}
		if ( 'mcp-adapter-execute-ability' === $tool && is_string( $name ) ) {
			Activity::record( get_current_user_id(), self::app_name(), $name, 'denied' );
		}
		return new WP_Error( 'itc_abilities_mcp_denied', __( 'This ability is unavailable to this connection.', 'itc-abilities-mcp' ) );
	}

	private static function connection_id(): string {
		$uuid = self::$claims['app_pass_id'] ?? '';
		return is_string( $uuid ) && wp_is_uuid( $uuid ) ? $uuid : '';
	}

	public static function discovery_key( string $uuid, ?int $site_id = null ): string {
		return self::grant_key( $uuid, $site_id ) . '_discovered';
	}

	public static function discovery_status( int $user_id, string $uuid ): string {
		$first = (int) get_user_meta( $user_id, self::discovery_key( $uuid ), true );
		return $first
			? sprintf( /* translators: %s: first successful ability discovery date and time. */ __( 'Abilities checked on %s', 'itc-abilities-mcp' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $first ) )
			: __( 'Awaiting an ability check', 'itc-abilities-mcp' );
	}

	private static function app_name(): string {
		$uuid = self::connection_id();
		$item = '' !== $uuid ? self::connection( get_current_user_id(), $uuid ) : null;
		return (string) ( $item['name'] ?? __( 'Unknown app', 'itc-abilities-mcp' ) );
	}

	/** Whether a tool result is a preview: nothing changed yet. */
	private static function preview( mixed $result ): bool {
		$data = is_array( $result ) && is_array( $result['data'] ?? null ) ? $result['data'] : $result;
		return is_array( $data ) && true === ( $data['preview'] ?? null );
	}

	/** Whether a tool result reports a failure. */
	private static function failed( mixed $result ): bool {
		return is_wp_error( $result ) || ( is_array( $result ) && ( ! empty( $result['isError'] ) || false === ( $result['success'] ?? null ) ) );
	}

	public static function filter_catalog( mixed $result, array $args, string $tool, mixed $instance, object $server ): mixed {
		if ( self::SERVER !== $server->get_server_id() ) {
			return $result;
		}
		if ( 'mcp-adapter-execute-ability' === $tool && is_string( $args['ability_name'] ?? null ) ) {
			Activity::record( get_current_user_id(), self::app_name(), $args['ability_name'], self::failed( $result ) ? 'failed' : ( self::preview( $result ) ? 'preview' : 'done' ) );
			/** Lets a provider limit what one connection receives from its ability. */
			return apply_filters( 'itc_abilities_mcp_tool_result', $result, $args['ability_name'], get_current_user_id(), self::connection_id() );
		}
		if ( ! is_array( $result ) || 'mcp-adapter-discover-abilities' !== $tool ) {
			return $result;
		}

		$uuid = self::authenticated_connection_id();
		$allowed = '' === $uuid ? [] : AbilityAccess::connection_abilities( get_current_user_id(), $uuid );
		$result['abilities'] = array_values( array_filter(
			$result['abilities'] ?? [],
			static fn ( array $row ): bool => in_array( $row['name'] ?? '', $allowed, true )
		) );
		if ( '' !== $uuid && ! self::failed( $result ) ) {
			$key = self::discovery_key( $uuid );
			if ( ! get_user_meta( get_current_user_id(), $key, true ) ) {
				add_user_meta( get_current_user_id(), $key, time(), true );
			}
		}
		$result['message'] = SiteContext::label() . ' — ' . self::discovery_message( $allowed, $result['abilities'] );
		return $result;
	}

	private static function discovery_message( array $allowed, array $visible ): string {
		if ( ! $allowed ) {
			return __( 'No abilities are assigned to this connection. Ask your WordPress administrator to check your MCP access.', 'itc-abilities-mcp' );
		}
		if ( ! $visible ) {
			return __( 'WordPress returned no abilities for this connection.', 'itc-abilities-mcp' );
		}
		$labels = array_map( static fn ( array $row ): string => $row['label'] ?? $row['name'], $visible );
		/* translators: %s: comma-separated WordPress ability labels. */
		return sprintf( __( 'Your administrator assigned these abilities to this connection: %s. WordPress checks your permission when you use each one.', 'itc-abilities-mcp' ), implode( ', ', $labels ) );
	}
}
