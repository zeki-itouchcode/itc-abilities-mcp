<?php
/**
 * Move the 1.0.1 and earlier settings without changing authorization.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

/** The shared user table is processed once, site options on each site's first load. */
final class PrefixUpgrade {
	private const OLD  = 'itc_abilities_mcp_';
	private const NEW  = 'itcabmc_';
	private const DONE = 'itcabmc_prefix_version';

	/** Avoid running the connector with a partially migrated access policy. */
	public static function ready(): bool {
		global $wpdb;
		if ( get_option( self::DONE ) ) {
			return true;
		}
		$lock = 'itcabmc-' . md5( DB_NAME . $wpdb->base_prefix );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Serialize the one-time move across sites and requests.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) {
			return false;
		}
		try {
			if ( is_multisite() && ! get_network_option( null, self::DONE ) ) {
				$keys = $wpdb->get_col( $wpdb->prepare( "SELECT meta_key FROM {$wpdb->sitemeta} WHERE site_id = %d AND meta_key LIKE %s", get_current_network_id(), $wpdb->esc_like( self::OLD ) . '%' ) );
				if ( $wpdb->last_error || ! self::options( $keys, true ) || ! self::users() ) {
					return false;
				}
				update_network_option( null, self::DONE, '1' );
			}
			$keys = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::OLD ) . '%' ) );
			if ( $wpdb->last_error || ! self::options( $keys, false ) || ( ! is_multisite() && ! self::users() ) ) {
				return false;
			}
			update_option( self::DONE, '1', false );
			return (bool) get_option( self::DONE );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Convert only ability lists. Historical events retain the original identifiers.
	 *
	 * @param mixed $value Stored selection or template.
	 */
	private static function names( mixed $value ): mixed {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		foreach ( array( 'abilities', 'editorial_v1' ) as $key ) {
			if ( isset( $value[ $key ] ) ) {
				$value[ $key ] = self::names( $value[ $key ] );
				return $value;
			}
		}
		foreach ( $value as $i => $name ) {
			if ( is_string( $name ) && preg_match( '~^itc-content/(create-draft|edit-draft|edit-published|publish)-(post|page)$~D', $name ) ) {
				$value[ $i ] = 'itcabmc-content/' . substr( $name, strlen( 'itc-content/' ) );
			} elseif ( is_string( $name ) && str_starts_with( $name, 'itcabmc-content/' ) ) {
				// A similarly named third-party operation never granted this plugin access.
				unset( $value[ $i ] );
			}
		}
		return $value;
	}

	/**
	 * Copy, verify, then retire the previous key. Never overwrite newer settings.
	 *
	 * @param array $keys Legacy option names.
	 * @param bool  $network Network storage.
	 */
	private static function options( array $keys, bool $network ): bool {
		foreach ( $keys as $old ) {
			$suffix = substr( $old, strlen( self::OLD ) );
			$new    = self::NEW . $suffix;
			$value  = $network ? get_network_option( null, $old ) : get_option( $old );
			if ( str_starts_with( $suffix, 'role_' ) || 'known_abilities' === $suffix ) {
				$value = self::names( $value );
			}
			if ( $network ) {
				add_network_option( null, $new, $value );
				if ( get_network_option( null, $new, null ) !== $value || ! delete_network_option( null, $old ) ) {
					return false;
				}
			} else {
				add_option( $new, $value, '', false );
				if ( get_option( $new, null ) !== $value || ! delete_option( $old ) ) {
					return false;
				}
			}
		}
		return true;
	}

	/** Preserve membership bindings, explicit denials and per-connection restrictions. */
	private static function users(): bool {
		global $wpdb;
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT umeta_id, user_id, meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s ORDER BY umeta_id LIMIT 200", $wpdb->esc_like( self::OLD ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Discover dynamic UUID and site keys once, then use metadata APIs.
			if ( $wpdb->last_error ) {
				return false;
			}
			foreach ( $rows as $row ) {
				$user  = (int) $row->user_id;
				$new   = self::NEW . substr( $row->meta_key, strlen( self::OLD ) );
				$value = self::names( get_user_meta( $user, $row->meta_key, true ) );
				if ( ! metadata_exists( 'user', $user, $new ) ) {
					add_user_meta( $user, $new, wp_slash( $value ), true );
				}
				if ( ! metadata_exists( 'user', $user, $new ) || get_user_meta( $user, $new, true ) !== $value || ! delete_metadata_by_mid( 'user', (int) $row->umeta_id ) ) {
					return false;
				}
			}
			$size = count( $rows );
		} while ( 200 === $size );
		return true;
	}

	/** Explain a paused upgrade to the site administrator. */
	public static function notice(): void {
		if ( current_user_can( 'manage_options' ) ) {
			wp_admin_notice( __( 'ITC MCP is paused while its settings are being upgraded. If this persists, check database access and conflicting settings.', 'itc-abilities-mcp' ), array( 'type' => 'error' ) );
		}
	}
}
