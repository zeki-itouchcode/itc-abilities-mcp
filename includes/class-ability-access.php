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
		$names = get_user_meta( $user_id, self::override_key(), true );
		return is_array( $names ) ? self::eligible_names( $names ) : null;
	}

	public static function user_policy( int $user_id ): array {
		$override = self::user_override( $user_id );
		if ( null !== $override ) {
			return $override;
		}
		$user = get_userdata( $user_id );
		$names = [];
		foreach ( $user ? $user->roles : [] as $role ) {
			$names = array_merge( $names, self::defaults( $role ) );
		}
		return array_values( array_unique( $names ) );
	}

	public static function collection_scope( int $user_id, string $uuid ): ?int {
		return MediaReview::collection_id( get_user_meta( $user_id, ConnectionPolicy::grant_key( $uuid ), true ) );
	}

	public static function connection_mode( int $user_id, string $uuid ): string {
		$grant = get_user_meta( $user_id, ConnectionPolicy::grant_key( $uuid ), true );
		if ( null !== MediaReview::collection_id( $grant ) ) {
			return 'media-review';
		}
		return self::follows_policy( $grant ) ? self::FOLLOW_POLICY : 'custom';
	}

	public static function connection_abilities( int $user_id, string $uuid ): array {
		$grant = get_user_meta( $user_id, ConnectionPolicy::grant_key( $uuid ), true );
		$policy = self::user_policy( $user_id );
		if ( self::follows_policy( $grant ) ) {
			return $policy;
		}
		$collection = MediaReview::collection_id( $grant );
		if ( null !== $collection ) {
			return in_array( MediaReview::ABILITY, $policy, true ) && MediaReview::term( $collection ) && MediaReview::available()
				? [ MediaReview::ABILITY ] : [];
		}
		return is_array( $grant ) ? array_values( array_filter( $policy, static fn ( string $name ): bool => in_array( $name, $grant, true ) ) ) : [];
	}

	private static function follows_policy( mixed $grant ): bool {
		return in_array( $grant, [ null, '', self::FOLLOW_POLICY ], true );
	}
}
