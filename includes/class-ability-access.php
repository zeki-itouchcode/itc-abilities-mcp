<?php

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

final class AbilityAccess {
	public const FOLLOW_POLICY = 'user-policy';

	public static function override_key(): string {
		return 'itc_abilities_mcp_user_policy_' . get_current_blog_id();
	}

	public static function eligible_names( array $names ): array {
		if ( ! function_exists( 'wp_get_ability' ) ) {
			return [];
		}
		return array_values( array_unique( array_filter( $names, static function ( mixed $name ): bool {
			$ability = is_string( $name ) ? wp_get_ability( $name ) : null;
			return $ability && ConnectionPolicy::eligible( $ability );
		} ) ) );
	}

	public static function role_key( string $role ): string {
		return 'itc_abilities_mcp_role_' . $role;
	}

	public static function defaults( string $role ): array {
		$names = get_option( self::role_key( $role ), [] );
		return is_array( $names ) ? self::eligible_names( $names ) : [];
	}

	public static function user_override( int $user_id ): ?array {
		$saved = get_user_meta( $user_id, self::override_key(), true );
		if ( ! is_array( $saved ) ) {
			return null;
		}
		if ( ! is_multisite() ) {
			return self::eligible_names( $saved );
		}
		if ( ! isset( $saved['membership'] ) ) {
			// Older overrides may restrict a more permissive role. Keep access closed until review.
			return [];
		}
		if ( $saved['membership'] !== AccountAccess::membership_id( $user_id ) ) {
			return null;
		}
		return is_array( $saved['abilities'] ?? null ) ? self::eligible_names( $saved['abilities'] ) : [];
	}

	public static function legacy_override( int $user_id ): ?array {
		if ( ! is_multisite() ) {
			return null;
		}
		$saved = get_user_meta( $user_id, self::override_key(), true );
		return is_array( $saved ) && ! isset( $saved['membership'] ) ? self::eligible_names( $saved ) : null;
	}

	public static function save_user_override( int $user_id, array $names ): bool {
		$value = $names;
		if ( is_multisite() ) {
			$membership = AccountAccess::membership_id( $user_id );
			if ( ! $membership ) {
				return false;
			}
			$value = [ 'membership' => $membership, 'abilities' => $names ];
		}
		return (bool) update_user_meta( $user_id, self::override_key(), $value ) || $value === get_user_meta( $user_id, self::override_key(), true );
	}

	public static function user_policy( int $user_id ): array {
		if ( ! AccountAccess::is_site_member( $user_id ) ) {
			return [];
		}
		$override = self::user_override( $user_id );
		if ( null !== $override ) {
			return $override;
		}
		$user = get_userdata( $user_id );
		return $user ? self::role_defaults( $user->roles ) : [];
	}

	/** Role access before an individual override, for every role on the current site. */
	public static function role_defaults( array $roles ): array {
		$names = [];
		foreach ( $roles as $role ) {
			$names = array_merge( $names, self::defaults( $role ) );
		}
		return array_values( array_unique( $names ) );
	}

	public static function connection_mode( int $user_id, string $uuid ): string {
		$grant = get_user_meta( $user_id, ConnectionPolicy::grant_key( $uuid ), true );
		return self::follows_policy( $grant ) ? self::FOLLOW_POLICY : 'custom';
	}

	public static function connection_abilities( int $user_id, string $uuid ): array {
		$grant = get_user_meta( $user_id, ConnectionPolicy::grant_key( $uuid ), true );
		$policy = self::user_policy( $user_id );
		if ( self::follows_policy( $grant ) ) {
			return $policy;
		}
		// Grants from the retired collection review (beta 6 and earlier) allow nothing until access is chosen again.
		if ( ! is_array( $grant ) || isset( $grant['workflow'] ) ) {
			return [];
		}
		return array_values( array_filter( $policy, static fn ( string $name ): bool => in_array( $name, $grant, true ) ) );
	}

	private static function follows_policy( mixed $grant ): bool {
		return in_array( $grant, [ null, '', self::FOLLOW_POLICY ], true );
	}
}
