<?php

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP_Application_Passwords;

final class AccountAccess {
	private const BLOCKED = 'blocked';

	/** Request-local: another request can remove and re-add a membership while the plugin is inactive. */
	private static array $memberships = [];
	private static array $departing_accounts = [];

	public static function membership_id( int $user_id ): int {
		if ( $user_id < 1 || ! is_multisite() ) {
			return 0;
		}
		global $wpdb;
		$site_id = get_current_blog_id();
		// Core deletes this row on departure and creates a new row when the person rejoins.
		return self::$memberships[ $user_id ][ $site_id ] ??= (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT umeta_id FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = %s ORDER BY umeta_id LIMIT 1",
			$user_id, $wpdb->get_blog_prefix( $site_id ) . 'capabilities'
		) );
	}

	public static function forget_membership( mixed $meta_ids, int $user_id, string $key ): void {
		if ( str_ends_with( $key, 'capabilities' ) ) {
			unset( self::$memberships[ $user_id ] );
		}
	}

	public static function is_site_member( int $user_id ): bool {
		if ( $user_id < 1 ) {
			return false;
		}
		if ( ! is_multisite() ) {
			return true;
		}
		$user = get_userdata( $user_id );
		return $user && empty( $user->spam ) && empty( $user->deleted ) && is_user_member_of_blog( $user_id, get_current_blog_id() )
			&& self::membership_id( $user_id ) > 0;
	}

	public static function can_connect( int $user_id ): bool {
		return self::is_site_member( $user_id ) && ! self::is_blocked( $user_id );
	}

	public static function state( int $user_id ): string {
		return (string) get_user_meta( $user_id, self::state_key(), true );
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
		if ( ! update_user_meta( $user_id, self::state_key(), $state ) ) {
			return $state === self::state( $user_id );
		}

		if ( $blocked ) {
			self::revoke_connections( $user_id );
		}
		Activity::access_change( $blocked ? 'blocked' : 'unblocked', $user_id );
		return true;
	}

	public static function authorization_state( int $user_id ): string {
		$account = self::state( $user_id );
		$site = (string) get_option( 'itc_abilities_mcp_site_generation', '' );
		if ( self::BLOCKED === $account ) {
			return $account;
		}
		$state = '' === $site ? $account : $site . ':' . $account;
		return is_multisite() ? $state . ':member-' . self::membership_id( $user_id ) : $state;
	}

	public static function revoke_all(): bool {
		return update_option( 'itc_abilities_mcp_site_generation', wp_generate_uuid4(), false );
	}

	public static function allows_session( int $user_id, string $uuid ): bool {
		$state = self::authorization_state( $user_id );
		return self::is_site_member( $user_id ) && self::BLOCKED !== $state && $state === (string) get_user_meta( $user_id, self::key( $uuid ), true );
	}

	public static function record_session( int $user_id, string $uuid, string $state ): bool {
		return self::is_site_member( $user_id ) && self::BLOCKED !== $state
			&& $state === self::authorization_state( $user_id )
			&& ( '' === $state || (bool) update_user_meta( $user_id, self::key( $uuid ), $state ) );
	}

	public static function remove_session( int $user_id, string $uuid, int $site_id ): void {
		delete_user_meta( $user_id, self::key( $uuid, $site_id ) );
	}

	/** Remember only accounts with MCP access, while their policy and credentials still exist. */
	public static function before_user_deletion( int $user_id ): void {
		if ( self::state( $user_id ) || AbilityAccess::user_policy( $user_id ) || Settings::connections( $user_id ) ) {
			self::$departing_accounts[ $user_id ] = true;
		}
	}

	public static function user_deleted( int $user_id ): void {
		if ( isset( self::$departing_accounts[ $user_id ] ) ) {
			unset( self::$departing_accounts[ $user_id ] );
			Activity::access_change( 'account_deleted', $user_id );
		}
	}

	/** Core switches to the departing site before firing remove_user_from_blog. */
	public static function leave_site( int $user_id, int $site_id ): void {
		if ( $site_id && get_current_blog_id() !== $site_id ) {
			return;
		}
		if ( ! self::is_blocked( $user_id ) ) {
			update_user_meta( $user_id, self::state_key(), wp_generate_uuid4() );
		}
		delete_user_meta( $user_id, AbilityAccess::override_key() );
		self::revoke_connections( $user_id );
		Activity::access_change( 'membership_ended', $user_id );
	}

	private static function revoke_connections( int $user_id ): void {
		foreach ( WP_Application_Passwords::get_user_application_passwords( $user_id ) as $item ) {
			if ( ! ClientRegistry::local_application( (string) ( $item['app_id'] ?? '' ) ) ) {
				continue;
			}

			$uuid = $item['uuid'];
			WP_Application_Passwords::delete_application_password( $user_id, $uuid );
			delete_user_meta( $user_id, ConnectionPolicy::grant_key( $uuid ) );
		}
	}

	public static function state_key( ?int $site_id = null ): string {
		return 'itc_abilities_mcp_access_' . ( $site_id ?? get_current_blog_id() );
	}

	private static function key( string $uuid, ?int $site_id = null ): string {
		return self::state_key( $site_id ) . '_' . $uuid;
	}
}
