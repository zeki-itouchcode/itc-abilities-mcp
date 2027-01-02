<?php
/**
 * Enforce per-connection permission checks on MCP requests.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP_Ability;
use WP_Application_Passwords;
use WP_Error;
use WPMedia\MCP\OAuth\Auth\JWT;
use WPMedia\MCP\OAuth\Auth\SecretManager;
use WPMedia\MCP\OAuth\Bootstrap;

/**
 * Enforce per-connection permission checks on MCP requests.
 */
final class ConnectionPolicy {
	public const SERVER  = 'mcp-oauth-server';
	public const ENABLED = 'itcabmc_enabled';

	/**
	 * Authenticated token claims for the current request.
	 *
	 * @var array|null
	 */
	private static ?array $claims = null;

	/**
	 * Start the OAuth transport only after installing its access checks.
	 */
	public static function boot(): void {
		if ( NetworkSettings::paused() ) {
			add_filter( 'wpmedia_mcp_oauth_server_enabled', '__return_false', PHP_INT_MAX );
			return;
		}
		if ( ! get_option( self::ENABLED ) ) {
			return;
		}
		if ( ! Readiness::ready() ) {
			add_filter( 'wpmedia_mcp_oauth_server_enabled', '__return_false', PHP_INT_MAX );
			return;
		}

		// Attach the policy before the transport is registered. Default Adapter servers keep their policy.
		add_filter( 'rest_request_before_callbacks', array( self::class, 'capture_request' ), 10, 3 );
		add_filter( 'mcp_adapter_pre_tool_call', array( self::class, 'check_tool' ), PHP_INT_MAX, 4 );
		add_filter( 'mcp_adapter_tool_call_result', array( self::class, 'filter_catalog' ), PHP_INT_MAX, 5 );
		ClientRegistry::register();
		require_once __DIR__ . '/class-oauth-access-guard.php';
		( new OAuthAccessGuard() )->register();
		Bootstrap::instance();
	}

	/**
	 * Build the site's MCP endpoint URL.
	 */
	public static function endpoint(): string {
		return rest_url( 'mcp/' . self::SERVER );
	}

	/**
	 * Bind the incoming REST request to its authenticated connection.
	 *
	 * @param mixed            $response Response supplied by the preceding handler.
	 * @param array            $handler Handler.
	 * @param \WP_REST_Request $request Incoming REST request.
	 */
	public static function capture_request( mixed $response, array $handler, \WP_REST_Request $request ): mixed {
		if ( 0 !== strcasecmp( '/mcp/' . self::SERVER, untrailingslashit( $request->get_route() ) ) ) {
			return $response;
		}
		$bearer       = (string) $request->get_header( 'authorization' );
		self::$claims = str_starts_with( $bearer, 'Bearer ' ) ? JWT::decode( substr( $bearer, 7 ), SecretManager::get_secret() ) : null;
		$claims       = self::$claims;
		if ( home_url() === ( $claims['iss'] ?? '' ) && self::endpoint() === ( $claims['aud'] ?? '' )
			&& null === self::connection( (int) ( $claims['sub'] ?? 0 ), (string) ( $claims['app_pass_id'] ?? '' ) ) ) {
			return new WP_Error( 'itcabmc_access_revoked', __( 'This MCP connection has been revoked.', 'itc-abilities-mcp' ), array( 'status' => 401 ) );
		}
		$origin = $request->get_header( 'origin' );
		if ( $origin && strtolower( untrailingslashit( $origin ) ) !== SiteContext::origin() ) {
			return new WP_Error( 'itcabmc_origin', __( 'This browser origin is not allowed.', 'itc-abilities-mcp' ), array( 'status' => 403 ) );
		}
		// The supported adapter calls the provider's permission callback before its pre-tool hook.
		// Screen the same raw JSON that its HTTP transport will consume.
		if ( self::endpoint() === ( $claims['aud'] ?? null ) && home_url() === ( $claims['iss'] ?? null ) ) {
			$body = json_decode( $request->get_body(), true );
			foreach ( is_array( $body ) && array_is_list( $body ) ? $body : array( $body ) as $message ) {
				if ( 'tools/call' !== ( $message['method'] ?? null ) ) {
					continue;
				}
				$params = $message['params'] ?? array();
				if ( 'mcp-adapter-discover-abilities' === ( $params['name'] ?? null ) ) {
					continue;
				}
				$name    = $params['arguments']['ability_name'] ?? null;
				$allowed = AbilityAccess::connection_abilities( (int) $claims['sub'], (string) $claims['app_pass_id'] );
				if ( ! in_array( $params['name'] ?? null, array( 'mcp-adapter-get-ability-info', 'mcp-adapter-execute-ability' ), true ) || ! in_array( $name, $allowed, true ) ) {
					return new WP_Error( 'itcabmc_denied', __( 'This ability is unavailable to this connection.', 'itc-abilities-mcp' ), array( 'status' => 403 ) );
				}
			}
		}
		return $response;
	}

	/**
	 * Registered tool abilities with the producing plugin's MCP opt-in.
	 *
	 * @param WP_Ability $ability Ability being evaluated.
	 */
	public static function eligible( WP_Ability $ability ): bool {
		if ( ! EditorialScope::allows( $ability ) ) {
			return false;
		}
		$meta = $ability->get_meta();
		$mcp  = is_array( $meta['mcp'] ?? null ) ? $meta['mcp'] : array();
		return 'tool' === ( $mcp['type'] ?? 'tool' )
			&& true === ( $mcp['public'] ?? $meta['public'] ?? false );
	}

	/**
	 * Load a credential only if it is active for this user and site.
	 *
	 * @param int    $user_id WordPress user ID.
	 * @param string $uuid Application Password UUID.
	 */
	public static function connection( int $user_id, string $uuid ): ?array {
		$item = WP_Application_Passwords::get_user_application_password( $user_id, $uuid );
		return is_array( $item ) && self::active_record( $user_id, $item ) ? $item : null;
	}

	/**
	 * Check a WordPress credential's site ownership and session binding.
	 *
	 * @param int   $user_id WordPress user ID.
	 * @param array $item WordPress credential record.
	 */
	public static function active_record( int $user_id, array $item ): bool {
		return is_string( $item['uuid'] ?? null ) && wp_is_uuid( $item['uuid'] )
			&& ClientRegistry::local_application( (string) ( $item['app_id'] ?? '' ) )
			&& AccountAccess::allows_session( $user_id, $item['uuid'] );
	}

	/**
	 * Grant IDs are tied to the site, WordPress user and revocable OAuth session.
	 *
	 * @param string   $uuid Application Password UUID.
	 * @param int|null $site_id WordPress site ID.
	 */
	public static function grant_key( string $uuid, ?int $site_id = null ): string {
		return 'itcabmc_' . ( $site_id ?? get_current_blog_id() ) . '_' . $uuid;
	}

	/**
	 * Resolve the currently authenticated active credential.
	 */
	public static function authenticated_connection_id(): string {
		$claims  = self::$claims;
		$user_id = get_current_user_id();
		$uuid    = $claims['app_pass_id'] ?? '';
		if ( ! is_string( $uuid ) || ! wp_is_uuid( $uuid ) || 0 === $user_id
			|| ( $claims['sub'] ?? null ) !== (string) $user_id
			|| self::endpoint() !== ( $claims['aud'] ?? null )
			|| home_url() !== ( $claims['iss'] ?? null )
			|| ( self::connection( $user_id, $uuid )['app_id'] ?? null ) !== ClientRegistry::application_id( (string) ( $claims['client_id'] ?? '' ) ) ) {
			return '';
		}
		return $uuid;
	}

	/**
	 * Load the grants available to the incoming MCP request.
	 */
	private static function allowed_abilities(): array {
		$uuid = self::authenticated_connection_id();
		return '' === $uuid ? array() : AbilityAccess::connection_abilities( get_current_user_id(), $uuid );
	}

	/**
	 * Enforce the connection grant before dispatching an adapter tool.
	 *
	 * @param mixed  $args Arguments supplied by the caller.
	 * @param string $tool Adapter tool name.
	 * @param mixed  $instance Adapter tool instance.
	 * @param object $server MCP server for the call.
	 */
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
		if ( in_array( $tool, array( 'mcp-adapter-get-ability-info', 'mcp-adapter-execute-ability' ), true ) && $ability && self::eligible( $ability ) ) {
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
			$args = apply_filters( 'itcabmc_tool_args', $args, $name, get_current_user_id(), self::connection_id() );
			if ( ! is_wp_error( $args ) && ( ! is_array( $args ) || ( $args['ability_name'] ?? null ) !== $name ) ) {
				$args = new WP_Error( 'itcabmc_denied', __( 'A provider cannot change the approved ability.', 'itc-abilities-mcp' ) );
			}
			if ( ! is_wp_error( $args ) && ! EditorialScope::permits_input( $name, $args['parameters'] ?? array() ) ) {
				$args = new WP_Error( 'itcabmc_scope', __( 'This connection supports draft form fields and image alt text only.', 'itc-abilities-mcp' ) );
			}
			if ( is_wp_error( $args ) ) {
				Activity::record( get_current_user_id(), self::app_name(), $name, 'denied' );
			}
			return $args;
		}
		if ( 'mcp-adapter-execute-ability' === $tool && is_string( $name ) ) {
			Activity::record( get_current_user_id(), self::app_name(), $name, 'denied' );
		}
		return new WP_Error( 'itcabmc_denied', __( 'This ability is unavailable to this connection.', 'itc-abilities-mcp' ) );
	}

	/**
	 * Read the credential UUID from the current token claims.
	 */
	private static function connection_id(): string {
		$uuid = self::$claims['app_pass_id'] ?? '';
		return is_string( $uuid ) && wp_is_uuid( $uuid ) ? $uuid : '';
	}

	/**
	 * Build the metadata key for this connection's discovery state.
	 *
	 * @param string   $uuid Application Password UUID.
	 * @param int|null $site_id WordPress site ID.
	 */
	public static function discovery_key( string $uuid, ?int $site_id = null ): string {
		return self::grant_key( $uuid, $site_id ) . '_discovered';
	}

	/**
	 * Return the recorded discovery state for this credential.
	 *
	 * @param int    $user_id WordPress user ID.
	 * @param string $uuid Application Password UUID.
	 */
	public static function discovery_status( int $user_id, string $uuid ): string {
		$first = (int) get_user_meta( $user_id, self::discovery_key( $uuid ), true );
		return $first
			? sprintf( /* translators: %s: first successful ability discovery date and time. */ __( 'Abilities checked on %s', 'itc-abilities-mcp' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $first ) )
			: __( 'Awaiting an ability check', 'itc-abilities-mcp' );
	}

	/**
	 * Return the client label for the current connection.
	 */
	private static function app_name(): string {
		$uuid = self::connection_id();
		$item = '' !== $uuid ? self::connection( get_current_user_id(), $uuid ) : null;
		return (string) ( $item['name'] ?? __( 'Unknown app', 'itc-abilities-mcp' ) );
	}

	/**
	 * Whether a tool result is a preview: nothing changed yet.
	 *
	 * @param mixed $result Result returned by the tool.
	 */
	public static function preview( mixed $result ): bool {
		$data = is_array( $result ) && is_array( $result['data'] ?? null ) ? $result['data'] : $result;
		return is_array( $data ) && true === ( $data['preview'] ?? null );
	}

	/**
	 * Whether a tool result reports a failure.
	 *
	 * @param mixed $result Result returned by the tool.
	 */
	public static function failed( mixed $result ): bool {
		return is_wp_error( $result ) || ( is_array( $result ) && ( ! empty( $result['isError'] ) || false === ( $result['success'] ?? null ) ) );
	}

	/**
	 * Filter discovery results and record execution outcomes.
	 *
	 * @param mixed  $result Result returned by the tool.
	 * @param array  $args Arguments supplied by the caller.
	 * @param string $tool Adapter tool name.
	 * @param mixed  $instance Adapter tool instance.
	 * @param object $server MCP server for the call.
	 */
	public static function filter_catalog( mixed $result, array $args, string $tool, mixed $instance, object $server ): mixed {
		if ( self::SERVER !== $server->get_server_id() ) {
			return $result;
		}
		if ( 'mcp-adapter-get-ability-info' === $tool && is_array( $result ) && is_array( $result['input_schema'] ?? null ) && is_array( $result['input_schema']['properties'] ?? null ) ) {
			if ( 'itc-forms/add-field' === ( $args['ability_name'] ?? '' ) ) {
				unset( $result['input_schema']['properties']['confirm'] );
				$result['description'] = __( 'Add a field to a draft form.', 'itc-abilities-mcp' );
			} elseif ( 'itc-media-workspace/update-image-text' === ( $args['ability_name'] ?? '' ) ) {
				$result['input_schema']['properties']['field']['enum'] = array( 'alt_text' );
				$result['description']                                 = __( 'Preview or save alt text on an eligible image.', 'itc-abilities-mcp' );
			}
		}
		if ( 'mcp-adapter-execute-ability' === $tool && is_string( $args['ability_name'] ?? null ) ) {
			$outcome = self::failed( $result ) ? 'failed' : ( self::preview( $result ) ? 'preview' : 'done' );
			if ( is_array( $result ) && false === ( $result['success'] ?? null ) && is_string( $result['error'] ?? null ) &&
				( 'itc-work/propose' === $args['ability_name'] || str_starts_with( $args['ability_name'], 'itcabmc-content/edit-' ) ) &&
				preg_match( '/^\[itc-correction:[a-z_]+\] /', $result['error'] ) ) {
				$outcome = 'correction';
			}
			Activity::record( get_current_user_id(), self::app_name(), $args['ability_name'], $outcome );
			/** Lets a provider limit what one connection receives from its ability. */
			return apply_filters( 'itcabmc_tool_result', $result, $args['ability_name'], get_current_user_id(), self::connection_id() );
		}
		if ( 'mcp-adapter-discover-abilities' === $tool && self::failed( $result ) && '' !== self::authenticated_connection_id() ) {
			RepeatStudy::note( 'discoveryerror' );
		}
		if ( ! is_array( $result ) || 'mcp-adapter-discover-abilities' !== $tool ) {
			return $result;
		}

		$uuid                = self::authenticated_connection_id();
		$allowed             = '' === $uuid ? array() : AbilityAccess::connection_abilities( get_current_user_id(), $uuid );
		$result['abilities'] = array_values(
			array_filter(
				$result['abilities'] ?? array(),
				static fn ( array $row ): bool => in_array( $row['name'] ?? '', $allowed, true )
			)
		);
		if ( '' !== $uuid && ! self::failed( $result ) ) {
			RepeatStudy::note( 'connected' );
			$key = self::discovery_key( $uuid );
			if ( ! get_user_meta( get_current_user_id(), $key, true ) ) {
				add_user_meta( get_current_user_id(), $key, time(), true );
			}
		}
		if ( '' !== $uuid && ! self::failed( $result ) ) {
			/** A successful response for an authenticated ITC client. No tool arguments. */
			do_action( 'itcabmc_catalog_observed', get_current_user_id(), $uuid, array_column( $result['abilities'], 'name' ) );
		}
		$result['message'] = SiteContext::label() . ' — ' . self::discovery_message( $allowed, $result['abilities'] );
		return $result;
	}

	/**
	 * Describe the effective discovery result to the connected client.
	 *
	 * @param array $allowed Ability names granted to this connection.
	 * @param array $visible Abilities returned in the discovery result.
	 */
	private static function discovery_message( array $allowed, array $visible ): string {
		if ( ! $allowed ) {
			return __( 'No supported editorial abilities are available to this connection. Ask your WordPress administrator to review your access.', 'itc-abilities-mcp' );
		}
		if ( ! $visible ) {
			return __( 'WordPress returned no abilities for this connection.', 'itc-abilities-mcp' );
		}
		$labels = array_map( static fn ( array $row ): string => $row['label'] ?? $row['name'], $visible );
		/* translators: %s: comma-separated WordPress ability labels. */
		return sprintf( __( 'Your administrator assigned these abilities to this connection: %s. WordPress checks your permission when you use each one.', 'itc-abilities-mcp' ), implode( ', ', $labels ) );
	}
}
