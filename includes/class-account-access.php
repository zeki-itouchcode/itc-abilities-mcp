<?php

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP_Application_Passwords;

final class AccountAccess {
	private const BLOCKED = 'blocked';

	public static function state( int $user_id ): string {
		return (string) get_user_meta( $user_id, self::key(), true );
	}

	public static function is_blocked( int $user_id ): bool {
		return self::BLOCKED === self::state( $user_id );
	}

	public static function set_blocked( int $user_id, bool $blocked ): bool {
		if ( $blocked === self::is_blocked( $user_id ) ) {
			return true;
		}

		// A fresh generation on unblock keeps every previously issued session invalid.
		$state = $blocked ? self::BLOCKED : wp_generate_uuid4();
		if ( ! update_user_meta( $user_id, self::key(), $state ) ) {
			return $state === self::state( $user_id );
		}

		if ( $blocked ) {
			self::revoke_connections( $user_id );
		}
		return true;
	}

	public static function allows_session( int $user_id, string $uuid ): bool {
		$state = self::state( $user_id );
		return self::BLOCKED !== $state && $state === (string) get_user_meta( $user_id, self::key( $uuid ), true );
	}

	public static function record_session( int $user_id, string $uuid, string $state ): bool {
		return self::BLOCKED !== $state
			&& $state === self::state( $user_id )
			&& ( '' === $state || (bool) update_user_meta( $user_id, self::key( $uuid ), $state ) );
	}

	public static function remove_session( int $user_id, string $uuid ): void {
		delete_user_meta( $user_id, self::key( $uuid ) );
	}

	private static function revoke_connections( int $user_id ): void {
		foreach ( WP_Application_Passwords::get_user_application_passwords( $user_id ) as $item ) {
			if ( ! ClientRegistry::includes( (string) ( $item['app_id'] ?? '' ) ) ) {
				continue;
			}

			$uuid = $item['uuid'];
			// WordPress stores Application Passwords across the network.
			if ( ! is_multisite() ) {
				WP_Application_Passwords::delete_application_password( $user_id, $uuid );
			}
			delete_user_meta( $user_id, ConnectionPolicy::grant_key( $uuid ) );
		}
	}

	private static function key( string $uuid = '' ): string {
		$key = 'itc_abilities_mcp_access_' . get_current_blog_id();
		return '' === $uuid ? $key : $key . '_' . $uuid;
	}
}
