<?php
/**
 * Optional restrictions on the Adapter's existing default tool server.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

/** Narrow tool access on the existing default server without creating credentials. */
final class AdapterLimits {
	public const BLOCKS    = 'itcabmc_adapter_blocks_';
	public const OPTION    = 'itcabmc_limit_adapter';
	public const SERVER    = 'mcp-adapter-default-server';
	private const DISCOVER = 'mcp-adapter-discover-abilities';
	private const TARGETS  = array( 'mcp-adapter-get-ability-info', 'mcp-adapter-execute-ability' );

	/** Install the request, execution and discovery checks. */
	public static function register(): void {
		add_filter( 'rest_request_before_callbacks', array( self::class, 'screen' ), PHP_INT_MAX, 3 );
		add_filter( 'mcp_adapter_pre_tool_call', array( self::class, 'check' ), PHP_INT_MAX, 4 );
		add_filter( 'mcp_adapter_tool_call_result', array( self::class, 'filter_result' ), PHP_INT_MAX, 5 );
	}

	/** Whether this site has opted into default server limits. */
	public static function active(): bool {
		return (bool) get_option( self::OPTION, false );
	}

	/** Keep strict mode restricted to explicitly reviewed MCP registrations. */
	public static function tools(): array {
		return self::inventory( true );
	}

	/**
	 * Keep blocks for absent providers so reactivation cannot clear a restriction.
	 *
	 * @param string $role WordPress role key.
	 */
	public static function role_blocks( string $role ): array {
		$value = get_option( self::BLOCKS . $role, array() );
		return is_array( $value ) ? array_filter( $value, 'is_string' ) : array();
	}

	/** Site-scoped restrictions, never account grants. */
	public static function personal_key(): string {
		return 'itcabmc_tool_blocks_' . get_current_blog_id();
	}

	/**
	 * Read a personal selection independently of grants.
	 *
	 * @param int $id User ID.
	 */
	public static function personal( int $id ): array {
		$names = get_user_meta( $id, self::personal_key(), true );
		return is_array( $names ) ? array_filter( $names, 'is_string' ) : array();
	}

	/** Read provider switches for this site. */
	public static function providers(): array {
		$disabled = get_option( 'itcabmc_disabled_providers', array() );
		return is_array( $disabled ) ? array_filter( $disabled, 'is_string' ) : array();
	}

	/** Get all currently disabled tools, including future registrations in those namespaces. */
	public static function disabled_tools(): array {
		$providers = self::providers();
		if ( ! $providers ) {
			return array();
		}
		return array_filter( array_keys( self::inventory( false ) ), static fn( $name ) => in_array( explode( '/', $name, 2 )[0], $providers, true ) );
	}

	/**
	 * A block on any assigned role wins.
	 *
	 * @param \WP_User|null $user Account under review or the current user.
	 * @param bool          $inherited Return only site and role limits.
	 */
	public static function blocked( ?\WP_User $user = null, bool $inherited = false ): array {
		$user    = $user ?? wp_get_current_user();
		$blocked = self::disabled_tools();
		if ( ! $inherited && $user->ID ) {
			$blocked = array_merge( $blocked, self::personal( $user->ID ) );
		}
		foreach ( $user->roles as $role ) {
			$blocked = array_merge( $blocked, self::role_blocks( $role ) );
		}
		return array_unique( $blocked );
	}

	/**
	 * List registrations for display. Only the reviewed subset is selectable for grants.
	 *
	 * @param bool $reviewed Restrict to reviewed actions.
	 * @param bool $planning Include explicitly staged tools for editing restrictions only.
	 */
	public static function inventory( bool $reviewed, bool $planning = false ): array {
		$tools = array();
		foreach ( function_exists( 'wp_get_abilities' ) ? wp_get_abilities() : array() as $ability ) {
			$name = $ability->get_name();
			$meta = $ability->get_meta();
			$mcp  = $meta['mcp'] ?? array();
			if ( ! is_array( $mcp ) || in_array( $mcp['type'] ?? 'tool', array( 'resource', 'prompt' ), true ) ) {
				continue;
			}
			if ( $reviewed ) {
				if ( true !== ( $mcp['public'] ?? false ) || 'tool' !== ( $mcp['type'] ?? 'tool' ) || ! EditorialScope::allows( $ability ) ) {
					continue;
				}
			} elseif ( ! self::exposed( $ability ) && ! ( $planning && true === ( $meta['itcabmc_preconfigure'] ?? false ) && false === ( $mcp['public'] ?? null ) ) ) {
				continue;
			}
			$tools[ $name ] = $ability->get_label();
		}
		ksort( $tools );
		return $tools;
	}

	/**
	 * Use the installed Adapter's own exposure rules for restrictions only.
	 *
	 * @param \WP_Ability $ability Registered ability.
	 */
	public static function exposed( \WP_Ability $ability ): bool {
		return is_callable( array( \WP\MCP\Abilities\McpAbilityExposure::class, 'is_public' ) )
			? \WP\MCP\Abilities\McpAbilityExposure::is_public( $ability )
			: true === ( $ability->get_meta()['mcp']['public'] ?? false );
	}

	/**
	 * Build a site option key for one role.
	 *
	 * @param string $role WordPress role key.
	 */
	public static function role_key( string $role ): string {
		return 'itcabmc_adapter_role_' . $role;
	}

	/**
	 * Read the saved tool names for a role.
	 *
	 * @param string $role WordPress role key.
	 */
	public static function role( string $role ): array {
		$value = get_option( self::role_key( $role ), array() );
		return is_array( $value ) ? array_filter( $value, 'is_string' ) : array();
	}

	/** Keep personal limits separate across network sites. */
	public static function user_key(): string {
		return 'itcabmc_adapter_limit_' . get_current_blog_id();
	}

	/**
	 * Intersect current role selections with any personal restrictions.
	 *
	 * @param \WP_User $user Account under review.
	 */
	public static function allowed( \WP_User $user ): array {
		if ( NetworkSettings::paused() || ! AccountAccess::can_connect( $user->ID ) ) {
			return array();
		}
		$names = array();
		foreach ( $user->roles as $role ) {
			$names = array_merge( $names, self::role( $role ) );
		}
		$names = array_intersect( array_keys( self::tools() ), $names );
		if ( metadata_exists( 'user', $user->ID, self::user_key() ) ) {
			$ceiling = get_user_meta( $user->ID, self::user_key(), true );
			$names   = is_array( $ceiling ) ? array_intersect( $names, array_filter( $ceiling, 'is_string' ) ) : array();
		}
		return array_values( array_diff( $names, self::blocked( $user ) ) );
	}

	/** Use a generic denial without revealing tool details. */
	private static function denied(): \WP_Error {
		return new \WP_Error( 'itcabmc_adapter_denied', __( 'This tool is unavailable on the default server.', 'itc-abilities-mcp' ), array( 'status' => 403 ) );
	}

	/**
	 * Check a default tool request against the signed-in account.
	 *
	 * @param mixed $tool Adapter tool name.
	 * @param mixed $args Submitted tool arguments.
	 */
	private static function permits( mixed $tool, mixed $args ): bool {
		if ( ! self::active() ) {
			// A site block never supplies an alternative permission or executes a provider.
			return ! in_array( $tool, self::TARGETS, true ) || ( is_array( $args ) && is_string( $args['ability_name'] ?? null ) && ! in_array( $args['ability_name'], self::blocked(), true ) );
		}
		if ( NetworkSettings::paused() || ! AccountAccess::can_connect( get_current_user_id() ) ) {
			return false;
		}
		if ( self::DISCOVER === $tool ) {
			return true;
		}
		if ( ! in_array( $tool, self::TARGETS, true ) || ! is_array( $args ) ) {
			return false;
		}
		$name = $args['ability_name'] ?? null;
		if ( ! is_string( $name ) || ! in_array( $name, self::allowed( wp_get_current_user() ), true ) ) {
			return false;
		}
		return 'mcp-adapter-get-ability-info' === $tool || EditorialScope::permits_input( $name, $args['parameters'] ?? null );
	}

	/**
	 * Reject blocked calls before the Adapter asks a provider to check input permissions.
	 *
	 * @param mixed            $result Existing result or error.
	 * @param array            $handler REST request handler.
	 * @param \WP_REST_Request $request Incoming REST request.
	 */
	public static function screen( mixed $result, array $handler, \WP_REST_Request $request ): mixed {
		if ( 0 !== strcasecmp( '/mcp/' . self::SERVER, untrailingslashit( $request->get_route() ) ) || ( ! self::active() && ! self::blocked() ) || is_wp_error( $result ) ) {
			return $result;
		}
		if ( self::active() && ( NetworkSettings::paused() || Readiness::adapter_problem() || ! AccountAccess::can_connect( get_current_user_id() ) ) ) {
			return self::denied();
		}
		$body = json_decode( $request->get_body(), true );
		foreach ( is_array( $body ) && array_is_list( $body ) ? $body : array( $body ) as $message ) {
			if ( 'tools/call' === ( $message['method'] ?? null ) && ! self::permits( $message['params']['name'] ?? null, $message['params']['arguments'] ?? null ) ) {
				return self::denied();
			}
		}
		return $result;
	}

	/**
	 * Recheck the normalized arguments, preserving any earlier denial.
	 *
	 * @param mixed  $args Submitted tool arguments.
	 * @param string $tool Adapter tool name.
	 * @param mixed  $instance Adapter tool instance.
	 * @param object $server Server handling the call.
	 */
	public static function check( mixed $args, string $tool, mixed $instance, object $server ): mixed {
		if ( self::SERVER !== $server->get_server_id() || ( ! self::active() && ! self::blocked() ) || is_wp_error( $args ) ) {
			return $args;
		}
		return ( ! self::active() || ! Readiness::adapter_problem() ) && self::permits( $tool, $args ) ? $args : self::denied();
	}

	/**
	 * Record completed calls and narrow the default discovery result.
	 *
	 * @param mixed  $result Existing result or error.
	 * @param mixed  $args Submitted tool arguments.
	 * @param string $tool Adapter tool name.
	 * @param mixed  $instance Adapter tool instance.
	 * @param object $server Server handling the call.
	 */
	public static function filter_result( mixed $result, mixed $args, string $tool, mixed $instance, object $server ): mixed {
		if ( self::SERVER !== $server->get_server_id() || ( ! self::active() && ! self::blocked() ) ) {
			return $result;
		}
		if ( self::active() && 'mcp-adapter-execute-ability' === $tool && is_string( $args['ability_name'] ?? null ) ) {
			$outcome = ConnectionPolicy::failed( $result ) ? 'failed' : ( ConnectionPolicy::preview( $result ) ? 'preview' : 'done' );
			Activity::record( get_current_user_id(), __( 'MCP Adapter default server', 'itc-abilities-mcp' ), $args['ability_name'], $outcome );
		}
		if ( self::DISCOVER !== $tool || is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! is_array( $result ) || ! is_array( $result['abilities'] ?? null ) ) {
			return self::denied();
		}
		if ( ! self::active() ) {
			$blocked             = self::blocked();
			$result['abilities'] = array_values( array_filter( $result['abilities'], static fn( $row ) => is_array( $row ) && isset( $row['name'] ) && ! in_array( $row['name'], $blocked, true ) ) );
			return $result;
		}
		$allowed = self::allowed( wp_get_current_user() );
		return array( 'abilities' => array_values( array_filter( $result['abilities'], static fn( $row ) => is_array( $row ) && in_array( $row['name'] ?? null, $allowed, true ) ) ) );
	}
}
