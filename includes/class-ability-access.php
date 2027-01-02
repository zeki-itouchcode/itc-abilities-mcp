<?php
/**
 * Resolve role defaults, user overrides and connection restrictions for this site.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

/**
 * Resolve role defaults, user overrides and connection restrictions for this site.
 */
final class AbilityAccess {
	public const FOLLOW_POLICY = 'user-policy';

	/**
	 * Return the user metadata key for this site's policy override.
	 */
	public static function override_key(): string {
		return 'itcabmc_user_policy_' . get_current_blog_id();
	}

	/**
	 * Keep only unique names that still resolve to eligible abilities.
	 *
	 * @param array $names Registered ability names.
	 */
	public static function eligible_names( array $names ): array {
		if ( ! function_exists( 'wp_get_ability' ) ) {
			return array();
		}
		return array_values(
			array_unique(
				array_filter(
					$names,
					static function ( mixed $name ): bool {
						$ability = is_string( $name ) && ( ! function_exists( 'wp_has_ability' ) || wp_has_ability( $name ) ) ? wp_get_ability( $name ) : null;
						return $ability && ConnectionPolicy::eligible( $ability );
					}
				)
			)
		);
	}

	/**
	 * Store a deliberate selection made under the editorial scope.
	 *
	 * @param array $names Explicitly selected operation names.
	 */
	public static function selection( array $names ): array {
		return array( 'editorial_v1' => self::eligible_names( $names ) );
	}

	/**
	 * Older grants can only authorize operations in the original editorial release.
	 *
	 * @param array $saved Persisted selection.
	 */
	private static function selected_names( array $saved ): array {
		$names = $saved['editorial_v1'] ?? null;
		return self::eligible_names( is_array( $names ) ? $names : EditorialScope::legacy_names( $saved ) );
	}

	/**
	 * Build the option name for a role's grant on this site.
	 *
	 * @param string $role WordPress role key.
	 */
	public static function role_key( string $role ): string {
		return 'itcabmc_role_' . $role;
	}

	/**
	 * Load the eligible abilities assigned to a role.
	 *
	 * @param string $role WordPress role key.
	 */
	public static function defaults( string $role ): array {
		$names = get_option( self::role_key( $role ), array() );
		return is_array( $names ) ? self::selected_names( $names ) : array();
	}

	/**
	 * Load the override for the user's current membership, if any.
	 *
	 * @param int $user_id WordPress user ID.
	 */
	public static function user_override( int $user_id ): ?array {
		$saved = get_user_meta( $user_id, self::override_key(), true );
		if ( ! is_array( $saved ) ) {
			return null;
		}
		if ( ! is_multisite() ) {
			return self::selected_names( $saved );
		}
		if ( ! isset( $saved['membership'] ) ) {
			// Older overrides may restrict a more permissive role. Keep access closed until review.
			return array();
		}
		if ( AccountAccess::membership_id( $user_id ) !== $saved['membership'] ) {
			return null;
		}
		return is_array( $saved['abilities'] ?? null ) ? self::selected_names( $saved['abilities'] ) : array();
	}

	/**
	 * Read an older override pending administrator review.
	 *
	 * @param int $user_id WordPress user ID.
	 */
	public static function legacy_override( int $user_id ): ?array {
		if ( ! is_multisite() ) {
			return null;
		}
		$saved = get_user_meta( $user_id, self::override_key(), true );
		return is_array( $saved ) && ! isset( $saved['membership'] ) ? self::selected_names( $saved ) : null;
	}

	/**
	 * Bind the selected abilities to the user's current membership.
	 *
	 * @param int   $user_id WordPress user ID.
	 * @param array $names Registered ability names.
	 */
	public static function save_user_override( int $user_id, array $names ): bool {
		$value = self::selection( $names );
		if ( is_multisite() ) {
			$membership = AccountAccess::membership_id( $user_id );
			if ( ! $membership ) {
				return false;
			}
			$value = array(
				'membership' => $membership,
				'abilities'  => $value,
			);
		}
		// A metadata filter can report success without writing, and unchanged values return false.
		$key = self::override_key();
		update_user_meta( $user_id, $key, $value );
		return get_user_meta( $user_id, $key, true ) === $value;
	}

	/**
	 * Resolve a user's effective site policy.
	 *
	 * @param int $user_id WordPress user ID.
	 */
	public static function user_policy( int $user_id ): array {
		if ( ! AccountAccess::is_site_member( $user_id ) ) {
			return array();
		}
		$override = self::user_override( $user_id );
		if ( null !== $override ) {
			return $override;
		}
		$user = get_userdata( $user_id );
		return $user ? self::role_defaults( $user->roles ) : array();
	}

	/**
	 * Role access before an individual override, for every role on the current site.
	 *
	 * @param array $roles Roles.
	 */
	public static function role_defaults( array $roles ): array {
		$names = array();
		foreach ( $roles as $role ) {
			$names = array_merge( $names, self::defaults( $role ) );
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * Determine how the connection inherits or restricts user access.
	 *
	 * @param int    $user_id WordPress user ID.
	 * @param string $uuid Application Password UUID.
	 */
	public static function connection_mode( int $user_id, string $uuid ): string {
		$grant = get_user_meta( $user_id, ConnectionPolicy::grant_key( $uuid ), true );
		return self::follows_policy( $grant ) ? self::FOLLOW_POLICY : 'custom';
	}

	/**
	 * Resolve the abilities available through one connection.
	 *
	 * @param int    $user_id WordPress user ID.
	 * @param string $uuid Application Password UUID.
	 */
	public static function connection_abilities( int $user_id, string $uuid ): array {
		$names = array_values( array_diff( self::unscoped_abilities( $user_id, $uuid ), DraftAbilities::blocked() ) );
		return WorkQueue::restrict( $user_id, $uuid, $names );
	}

	/**
	 * Resolve policy before the last, assignment-specific restriction. Never use to dispatch.
	 *
	 * @param int    $user_id Subject.
	 * @param string $uuid Connection.
	 */
	public static function unscoped_abilities( int $user_id, string $uuid ): array {
		$grant  = get_user_meta( $user_id, ConnectionPolicy::grant_key( $uuid ), true );
		$policy = self::user_policy( $user_id );
		if ( self::follows_policy( $grant ) ) {
			return $policy;
		}
		// Grants from the retired collection review (beta 6 and earlier) allow nothing until access is chosen again.
		if ( ! is_array( $grant ) || isset( $grant['workflow'] ) ) {
			return array();
		}
		if ( isset( $grant['assignment_v1'] ) ) {
			$tools = is_array( $grant['assignment_v1'] ) ? $grant['assignment_v1'] : array();
			return array_values( array_intersect( $policy, $tools, array_merge( WorkTools::names(), WorkTools::requests() ) ) );
		}
		return array_values( array_intersect( $policy, self::selected_names( $grant ) ) );
	}

	/**
	 * Recognize a grant that follows the user's site policy.
	 *
	 * @param mixed $grant Grant.
	 */
	private static function follows_policy( mixed $grant ): bool {
		return in_array( $grant, array( null, '', self::FOLLOW_POLICY ), true );
	}
}
