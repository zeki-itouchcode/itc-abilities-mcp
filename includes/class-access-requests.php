<?php
/**
 * An unassigned ITC client may ask to use a named page within its existing ceiling.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP_Error;

/** One open request per connection. Never probe a requested object on the client path. */
final class AccessRequests {
	/**
	 * Site and connection bound option.
	 *
	 * @param int    $user Account.
	 * @param string $uuid Session.
	 */
	private static function key( int $user, string $uuid ): string {
		return WorkQueue::REQUEST . hash( 'sha256', get_current_blog_id() . ':' . $user . ':' . $uuid );
	}

	/**
	 * Never return another session's receipt, an object title or any account data.
	 *
	 * @param int    $user Account.
	 * @param string $uuid Session.
	 * @param array  $input Validated request.
	 * @param bool   $status Read-only operation.
	 */
	public static function execute( int $user, string $uuid, array $input, bool $status ): array|WP_Error {
		if ( get_current_user_id() !== $user || ! $uuid || ConnectionPolicy::authenticated_connection_id() !== $uuid || NetworkSettings::paused() || ! Readiness::ready() || ! get_option( ConnectionPolicy::ENABLED ) ) {
			return WorkQueue::denied();
		}
		$key = self::key( $user, $uuid );
		if ( $status ) {
			$row = self::load( $key );
			if ( ! in_array( 'itc-work/request-status', AbilityAccess::connection_abilities( $user, $uuid ), true ) || ( $row['id'] ?? '' ) !== $input['request'] ) {
				return WorkQueue::denied();
			}
			return self::receipt( $row );
		}
		return WorkQueue::locked(
			$user,
			$uuid,
			static function ( $scope ) use ( $user, $uuid, $input, $key ) {
				$names   = AbilityAccess::connection_abilities( $user, $uuid );
				$ceiling = AbilityAccess::unscoped_abilities( $user, $uuid );
				$reason  = trim( sanitize_text_field( $input['reason'] ) );
				if ( null !== $scope || ! in_array( 'itc-work/request-access', $names, true ) || '' === $reason ||
				( 'propose' === $input['mode'] && ! in_array( 'itc-work/propose', $ceiling, true ) ) ) {
					return WorkQueue::denied();
				}
				$prior = self::load( $key );
				if ( null !== $prior ) {
					if ( empty( $prior['id'] ) ) {
						return WorkQueue::denied();
					}
					if ( $prior['post'] === $input['id'] && $prior['mode'] === $input['mode'] && $prior['reason'] === $reason && ( 'pending' === self::state( $prior ) || $prior['at'] > time() - DAY_IN_SECONDS ) ) {
						return self::receipt( $prior );
					}
					if ( 'pending' === self::state( $prior ) || ( $prior['decided'] ?? $prior['at'] ) > time() - 10 * MINUTE_IN_SECONDS ) {
						return new WP_Error( 'busy', __( 'A request is pending or was recently decided. Do not retry automatically.', 'itc-abilities-mcp' ) );
					}
				}
				$row = array(
					'id'       => wp_generate_uuid4(),
					'site'     => home_url(),
					'uuid'     => $uuid,
					'user'     => $user,
					'post'     => $input['id'],
					'mode'     => $input['mode'],
					'reason'   => $reason,
					'state'    => 'pending',
					'at'       => time(),
					'revision' => WorkQueue::revision( $user, $uuid ),
				);
				return self::save( $key, $row, $prior ) ? self::receipt( $row ) : WorkQueue::denied();
			}
		);
	}

	/**
	 * Read the current stored request.
	 *
	 * @param string $key Option.
	 */
	private static function load( string $key ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Uncached connection-local receipt.
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key ) );
		if ( $wpdb->last_error ) {
			return array();
		}
		return null === $value ? null : (array) maybe_unserialize( $value );
	}

	/**
	 * Save only if the stored row still agrees.
	 *
	 * @param string     $key Option.
	 * @param array      $row New value.
	 * @param array|null $prior Expected record.
	 */
	private static function save( string $key, array $row, ?array $prior ): bool {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Never overwrite a concurrent decision.
		$changed = null === $prior ?
			$wpdb->insert(
				$wpdb->options,
				array(
					'option_name'  => $key,
					'option_value' => maybe_serialize( $row ),
					'autoload'     => 'off',
				)
			) :
			$wpdb->update(
				$wpdb->options,
				array( 'option_value' => maybe_serialize( $row ) ),
				array(
					'option_name'  => $key,
					'option_value' => maybe_serialize( $prior ),
				)
			);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		wp_cache_delete( $key, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return 1 === $changed;
	}

	/**
	 * Check for expired or displaced requests.
	 *
	 * @param array $row Stored request.
	 */
	public static function state( array $row ): string {
		if ( 'pending' !== $row['state'] ) {
			return $row['state'];
		}
		if ( time() >= $row['at'] + DAY_IN_SECONDS ) {
			return 'expired';
		}
		if ( home_url() !== $row['site'] || ! ConnectionPolicy::connection( $row['user'], $row['uuid'] ) ||
			! hash_equals( $row['revision'], WorkQueue::revision( $row['user'], $row['uuid'] ) ) ) {
			return 'superseded';
		}
		return 'pending';
	}

	/**
	 * Return a minimal receipt to the authenticated connection.
	 *
	 * @param array $row Saved request.
	 */
	private static function receipt( array $row ): array|WP_Error {
		$receipt = array(
			'request' => $row['id'],
			'state'   => self::state( $row ),
		);
		if ( 'approved' === $receipt['state'] ) {
			$scope = WorkQueue::scope( $row['user'], $row['uuid'] );
			if ( ( $scope['request'] ?? '' ) !== $row['id'] || $scope['revoked'] || $scope['expires'] <= time() ) {
				return WorkQueue::denied();
			}
			$receipt['expires']  = gmdate( DATE_ATOM, $scope['expires'] );
			$receipt['once']     = $scope['once'];
			$receipt['consumed'] = $scope['once'] && WorkQueue::spent( $scope );
		}
		return $receipt;
	}

	/**
	 * Part of the same transaction as the assignment. Never trust a client-supplied scope.
	 *
	 * @param array  $scope Candidate.
	 * @param string $expected Confirmed revision.
	 * @param int    $minutes Approved minutes.
	 */
	public static function consume( array $scope, string $expected, int $minutes ): bool {
		$key = self::key( $scope['user'], $scope['uuid'] );
		$row = self::load( $key );
		if ( ! current_user_can( 'manage_options' ) || ! $row || ! self::eligible( $row ) || 'pending' !== self::state( $row ) || $row['id'] !== $scope['request'] ||
			$expected !== $row['revision'] || array( $row['post'] ) !== $scope['ids'] || $scope['mode'] !== $row['mode'] ||
			30 !== $minutes || ! in_array( 'itc-work/request-access', AbilityAccess::connection_abilities( $row['user'], $row['uuid'] ), true ) ) {
			return false;
		}
		$after            = $row;
		$after['state']   = 'approved';
		$after['decided'] = time();
		$after['by']      = get_current_user_id();
		return self::save( $key, $after, $row );
	}

	/**
	 * Admin decisions refer to a stored request only.
	 *
	 * @param string $id Request.
	 * @param string $action Choice.
	 */
	public static function decide( string $id, string $action ): array|true|WP_Error {
		if ( ! current_user_can( 'manage_options' ) || ! wp_is_uuid( $id ) || ! in_array( $action, array( 'allow', 'once', 'decline' ), true ) ) {
			return WorkQueue::denied();
		}
		foreach ( WorkQueue::records( false, true ) as $row ) {
			if ( $row['id'] !== $id || 'pending' !== self::state( $row ) ) {
				continue;
			}
			if ( 'decline' === $action ) {
				$after            = $row;
				$after['state']   = 'declined';
				$after['decided'] = time();
				$after['by']      = get_current_user_id();
				if ( ! self::save( self::key( $row['user'], $row['uuid'] ), $after, $row ) ) {
					return WorkQueue::denied();
				}
				Activity::access_change( 'work_decline', $row['user'], $row['post'] );
				return true;
			}
			if ( ! self::eligible( $row ) ) {
				return WorkQueue::denied();
			}
			return WorkQueue::assign( $row['user'], $row['uuid'], array( $row['post'] ), $row['mode'], 30, '', __( 'Review only the approved item within its assigned permissions.', 'itc-abilities-mcp' ), false, $row['revision'], $id, 'once' === $action );
		}
		return WorkQueue::denied();
	}

	/**
	 * Check both accounts and the current site before approval.
	 *
	 * @param array $row Request.
	 */
	public static function eligible( array $row ): bool {
		$post = WorkQueue::item( $row['user'], $row['post'] );
		return current_user_can( 'edit_post', $row['post'] ) && $post && ! NetworkSettings::paused() && Readiness::ready() && get_option( ConnectionPolicy::ENABLED )
			&& ( 'inspect' === $row['mode'] || ! ProviderChecks::protected_page( $post ) );
	}

	/** Remove expired local request descriptions after 30 days. */
	public static function purge(): void {
		global $wpdb;
		foreach ( WorkQueue::records( false, true ) as $row ) {
			if ( $row['at'] < time() - 30 * DAY_IN_SECONDS ) {
				$key = self::key( $row['user'], $row['uuid'] );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Preserve a new request that replaced this one.
				$wpdb->delete(
					$wpdb->options,
					array(
						'option_name'  => $key,
						'option_value' => maybe_serialize( $row ),
					)
				);
				wp_cache_delete( $key, 'options' );
			}
		}
	}
}
