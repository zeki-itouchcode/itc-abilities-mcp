<?php
/**
 * Site-local assignments, immutable proposals and guarded restoration.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP_Error;
use WP_Post;

/** The assignment is a ceiling on one ITC OAuth session, never an access grant. */
final class WorkQueue {
	private const PREFIX   = 'itcabmc_work_';
	public const REQUEST   = 'itcabmc_request_';
	private const CHANGE   = 'itcabmc_change_';
	public const MAX_BYTES = 262144;

	/**
	 * A site-specific key for the restriction. Never store an application password.
	 *
	 * @param int    $user User ID.
	 * @param string $uuid Connection ID.
	 */
	private static function key( int $user, string $uuid ): string {
		return self::PREFIX . hash( 'sha256', get_current_blog_id() . ':' . $user . ':' . $uuid );
	}

	/**
	 * An uncached read. Authoritative approval and revocation checks must serialize.
	 *
	 * @param string $key Option name.
	 * @param bool   $lock Lock inside an existing transaction.
	 */
	private static function read( string $key, bool $lock = false ): ?array {
		global $wpdb;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery -- Avoid stale object cache during a concurrent admin decision.
		$value = $lock ?
			$wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s FOR UPDATE", $key ) ) :
			$wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key ) );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery
		if ( $wpdb->last_error ) {
			return array();
		}
		if ( null === $value ) {
			return null;
		}
		$decoded = maybe_unserialize( $value );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Load the restriction including its revoked or expired state.
	 *
	 * @param int    $user User ID.
	 * @param string $uuid Connection.
	 */
	public static function scope( int $user, string $uuid ): ?array {
		return self::read( self::key( $user, $uuid ) );
	}

	/**
	 * Intersect the live selection with the fixed assignment and its saved ceiling.
	 *
	 * @param int    $user User ID.
	 * @param string $uuid Connection.
	 * @param array  $names Previously authorized names.
	 */
	public static function restrict( int $user, string $uuid, array $names ): array {
		$scope = self::scope( $user, $uuid );
		if ( null === $scope ) {
			return array_values( array_diff( $names, WorkTools::names(), array_diff( WorkTools::requests(), self::request_tools( $names ) ) ) );
		}
		if ( ( $scope['revoked'] ?? true ) || ( $scope['expires'] ?? 0 ) <= time() ||
			( $scope['site'] ?? '' ) !== home_url() || ( $scope['user'] ?? 0 ) !== $user ||
			( $scope['uuid'] ?? '' ) !== $uuid || ! is_array( $scope['names'] ?? null ) ) {
			return array();
		}
		$allowed = array_values( array_intersect( $names, WorkTools::names(), $scope['names'] ) );
		if ( ! empty( $scope['once'] ) && self::spent( $scope ) ) {
			$allowed = array();
		}
		if ( in_array( 'itc-work/request-status', $names, true ) && ! empty( $scope['request'] ) ) {
			$allowed[] = 'itc-work/request-status';
		}
		return $allowed;
	}

	/**
	 * Requests are opt-in. Assignment-only grants never imply a request grant.
	 *
	 * @param array $names Explicit permissions.
	 */
	private static function request_tools( array $names ): array {
		$required = array_merge( WorkTools::requests(), array( 'itc-work/find', 'itc-work/inspect' ) );
		return array_diff( $required, $names ) ? array() : WorkTools::requests();
	}

	/**
	 * Check the single immutable proposal slot, even after rejection or undo.
	 *
	 * @param array $scope One-use job.
	 */
	public static function spent( array $scope ): bool {
		return null !== self::read( self::CHANGE . hash( 'sha256', $scope['id'] . ':' . $scope['ids'][0] ) );
	}

	/**
	 * Bind the admin form to the actual scope and ceiling it displayed, including absence.
	 *
	 * @param int    $user User ID.
	 * @param string $uuid Connection ID.
	 */
	public static function revision( int $user, string $uuid ): string {
		return wp_hash( wp_json_encode( array( self::key( $user, $uuid ), self::scope( $user, $uuid ), AbilityAccess::connection_mode( $user, $uuid ), AbilityAccess::unscoped_abilities( $user, $uuid ) ) ) );
	}

	/**
	 * Serialize session writes, including the first assignment which has no option row to lock.
	 *
	 * @param int      $user User ID.
	 * @param string   $uuid Connection ID.
	 * @param callable $operation Must return a result or WP_Error and never redirect.
	 */
	public static function locked( int $user, string $uuid, callable $operation ): mixed {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Lock an existing identity and its assignment in a consistent order.
		if ( ! wp_is_uuid( $uuid ) || false === $wpdb->query( 'START TRANSACTION' ) ) {
			return self::denied();
		}
		$committed = false;
		try {
			if ( $user < 1 || $user !== (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE ID = %d FOR UPDATE", $user ) ) ) {
				return self::denied();
			}
			wp_cache_delete( $user, 'user_meta' );
			$prior = self::read( self::key( $user, $uuid ), true );
			if ( array() === $prior || ! ConnectionPolicy::connection( $user, $uuid ) ) {
				return self::denied();
			}
			$result = $operation( $prior );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$committed = false !== $wpdb->query( 'COMMIT' );
			return $committed ? $result : new WP_Error( 'unconfirmed', __( 'Reload to verify this connection before trying again.', 'itc-abilities-mcp' ) );
		} finally {
			if ( ! $committed ) {
				$wpdb->query( 'ROLLBACK' );
			}
			wp_cache_delete( $user, 'user_meta' );
			wp_cache_delete( self::key( $user, $uuid ), 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Give old connector versions an explicit, empty editorial grant. The assignment
	 * ceiling lives in the same record, readable only by assignment-aware versions.
	 *
	 * @param int          $user User ID.
	 * @param string       $uuid Connection ID.
	 * @param array|string $grant Saved selection or inheritance.
	 * @param string       $expected Confirmed scope revision, when submitted from the settings screen.
	 */
	public static function save_grant( int $user, string $uuid, array|string $grant, string $expected = '' ): true|WP_Error {
		return self::locked(
			$user,
			$uuid,
			static function ( $prior ) use ( $user, $uuid, $grant, $expected ) {
				if ( '' !== $expected && ! hash_equals( self::revision( $user, $uuid ), $expected ) ) {
					return new WP_Error( 'stale_assignment', __( 'The assignment or its permissions changed. Reload and review the current scope.', 'itc-abilities-mcp' ) );
				}
				if ( null !== $prior ) {
					if ( ! is_array( $grant ) || array_diff( $grant['editorial_v1'], WorkTools::names(), WorkTools::requests() ) ) {
						return new WP_Error( 'assignment_only', __( 'This connection only accepts assignment tools. Use a new sign-in for direct actions.', 'itc-abilities-mcp' ) );
					}
					$grant = self::pin( $grant['editorial_v1'] );
				}
				return self::write_grant( $user, $uuid, $grant );
			}
		);
	}

	/**
	 * Keep direct grants empty when older connectors read this record.
	 *
	 * @param array $names Allowed tools at the time of the assignment.
	 */
	private static function pin( array $names ): array {
		return array(
			'editorial_v1'  => array(),
			'assignment_v1' => array_values( array_intersect( $names, array_merge( WorkTools::names(), WorkTools::requests() ) ) ),
		);
	}

	/**
	 * Confirm the exact connection ceiling after saving.
	 *
	 * @param int          $user User ID.
	 * @param string       $uuid Connection.
	 * @param array|string $grant Exact value.
	 */
	private static function write_grant( int $user, string $uuid, array|string $grant ): true|WP_Error {
		$key = ConnectionPolicy::grant_key( $uuid );
		update_user_meta( $user, $key, $grant );
		wp_cache_delete( $user, 'user_meta' );
		return get_user_meta( $user, $key, true ) === $grant ? true : self::denied();
	}

	/**
	 * An explicit admin operation. Replacing a job invalidates all its pending changes.
	 *
	 * @param int    $user Subject.
	 * @param string $uuid Connection.
	 * @param array  $ids Allowed objects.
	 * @param string $mode inspect or propose.
	 * @param int    $minutes Duration.
	 * @param string $terms Protected text, one phrase per line.
	 * @param string $brief Description for the assistant.
	 * @param bool   $integrations Include reviewed provider checks.
	 * @param string $expected Form revision. Omitting it only allows the first assignment.
	 * @param string $request Approved request identifier, if any.
	 * @param bool   $once Stop content access after one proposal.
	 */
	public static function assign( int $user, string $uuid, array $ids, string $mode, int $minutes, string $terms, string $brief, bool $integrations = false, string $expected = '', string $request = '', bool $once = false ): array|WP_Error {
		if ( ! current_user_can( 'manage_options' ) ) {
			return self::denied();
		}
		return self::locked(
			$user,
			$uuid,
			static function ( $previous ) use ( $user, $uuid, $ids, $mode, $minutes, $terms, $brief, $integrations, $expected, $request, $once ) {
				if ( '' === $expected ? null !== $previous : ! hash_equals( self::revision( $user, $uuid ), $expected ) ) {
					return new WP_Error( 'stale_assignment', __( 'The assignment or its permissions changed. Reload and review the current scope.', 'itc-abilities-mcp' ) );
				}
				$denied = new WP_Error( 'invalid_job', __( 'Choose a connected assistant, enter a short task and set access for 5 minutes to 7 days.', 'itc-abilities-mcp' ) );
				if ( ! $ids || count( $ids ) > 20 ) {
					return new WP_Error( 'item_count', __( 'Select between 1 and 20 posts or pages.', 'itc-abilities-mcp' ) );
				}
				if ( ! current_user_can( 'manage_options' ) || ! ConnectionPolicy::connection( $user, $uuid ) ||
				! in_array( $mode, array( 'inspect', 'propose' ), true ) ||
				$minutes < 5 || $minutes > 10080 || strlen( $terms ) > 1024 || strlen( $brief ) > 500 || ! trim( $brief ) ) {
					return $denied;
				}
				$names = array_values( array_intersect( AbilityAccess::unscoped_abilities( $user, $uuid ), WorkTools::names() ) );
				if ( ! $integrations ) {
					$names = array_values( array_diff( $names, array( 'itc-work/integrations' ) ) );
				}
				if ( 'inspect' === $mode ) {
					$names = array_values( array_diff( $names, array( 'itc-work/propose' ) ) );
				} elseif ( ! in_array( 'itc-work/propose', $names, true ) ) {
					return new WP_Error( 'cannot_suggest', __( 'This assistant cannot suggest edits. Choose read access or check its permissions.', 'itc-abilities-mcp' ) );
				}
				if ( $request ) {
					$names = array_values( array_intersect( $names, array( 'itc-work/find', 'itc-work/inspect', 'itc-work/propose' ) ) );
				}
				if ( ! $names || ( $once && ( 1 !== count( $ids ) || 'propose' !== $mode ) ) ) {
					return $denied;
				}
				$phrases = array_values( array_unique( array_filter( array_map( 'trim', explode( "\n", $terms ) ), 'strlen' ) ) );
				$missing = 'propose' === $mode ? $phrases : array();
				foreach ( $ids as $id ) {
					$item = is_int( $id ) && $id > 0 && current_user_can( 'edit_post', $id ) ? self::item( $user, $id ) : null;
					if ( ! $item ) {
						return new WP_Error( 'unavailable_item', __( 'Both accounts must be able to edit each selection. Choose an unprotected post or page up to 256 KiB.', 'itc-abilities-mcp' ) );
					}
					if ( $missing ) {
						$text    = ContentProtection::visible_text( $item->post_content );
						$missing = array_filter( $missing, static fn( $phrase ) => ! str_contains( $item->post_content, $phrase ) && ! str_contains( $text, $phrase ) );
					}
				}
				if ( $missing ) {
					/* translators: %s: first unmatched phrase entered by the current administrator. */
					return new WP_Error( 'missing_phrase', sprintf( __( 'No selected item contains “%s”. Copy the exact wording from the page or remove that phrase. The assignment has not changed.', 'itc-abilities-mcp' ), reset( $missing ) ) );
				}
				$scope = array(
					'id'      => wp_generate_uuid4(),
					'site'    => home_url(),
					'request' => $request,
					'once'    => $once,
					'owner'   => get_current_user_id(),
					'user'    => $user,
					'uuid'    => $uuid,
					'mode'    => $mode,
					'names'   => $names,
					'brief'   => sanitize_text_field( $brief ),
					'ids'     => array_values( array_unique( $ids ) ),
					'terms'   => $phrases,
					'revoked' => false,
					'expires' => time() + $minutes * MINUTE_IN_SECONDS,
				);
				if ( 'propose' === $mode ) {
					// Only new assignments disclose the additional human review period.
					$scope['review_until'] = $scope['expires'] + DAY_IN_SECONDS;
				}
				if ( $request && ! AccessRequests::consume( $scope, $expected, $minutes ) ) {
					return $denied;
				}
				$pin = self::pin( AbilityAccess::unscoped_abilities( $user, $uuid ) );
				if ( true !== self::write_grant( $user, $uuid, $pin ) ) {
					return $denied;
				}
				$key = self::key( $user, $uuid );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Serialized above. Avoid add_option upsert or stale object caches.
				global $wpdb;
				$written = null === $previous ?
				$wpdb->insert(
					$wpdb->options,
					array(
						'option_name'  => $key,
						'option_value' => maybe_serialize( $scope ),
						'autoload'     => 'off',
					)
				) :
				$wpdb->update(
					$wpdb->options,
					array( 'option_value' => maybe_serialize( $scope ) ),
					array(
						'option_name'  => $key,
						'option_value' => maybe_serialize( $previous ),
					)
				);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
				return 1 === $written && self::read( $key ) === $scope ? $scope : $denied;
			}
		);
	}

	/**
	 * Keep a tombstone. Deleting the restriction would restore broader policy.
	 *
	 * @param array $scope Current assignment.
	 */
	public static function revoke( array $scope ): bool {
		if ( ! current_user_can( 'manage_options' ) || empty( $scope['uuid'] ) ) {
			return false;
		}
		return self::close( $scope );
	}

	/**
	 * End a job without restoring access.
	 *
	 * @param array $scope Input.
	 */
	private static function close( array $scope ): bool {
		global $wpdb;
		$key               = self::key( $scope['user'], $scope['uuid'] );
		$closed            = $scope;
		$closed['revoked'] = true;
		$closed['ids']     = array();
		$closed['terms']   = array();
		$closed['names']   = array();
		$closed['brief']   = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic replacement.
		$ok = $wpdb->update(
			$wpdb->options,
			array( 'option_value' => maybe_serialize( $closed ) ),
			array(
				'option_name'  => $key,
				'option_value' => maybe_serialize( $scope ),
			)
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Compare-and-swap prevents revoking a replacement.
		wp_cache_delete( $key, 'options' );
		return 1 === $ok;
	}

	/**
	 * Both discovery and proposal execution require current WordPress access.
	 *
	 * @param int $user Connected account.
	 * @param int $id Content ID.
	 */
	public static function item( int $user, int $id ): ?WP_Post {
		$post = get_post( $id );
		return $id > 0 && $post && in_array( $post->post_type, array( 'post', 'page' ), true ) &&
			in_array( $post->post_status, array( 'draft', 'pending', 'publish' ), true ) &&
			'' === $post->post_password && strlen( $post->post_content ) <= self::MAX_BYTES &&
			user_can( $user, 'read_post', $id ) && user_can( $user, 'edit_post', $id ) ? $post : null;
	}

	/**
	 * Bind the proposal to the precise row, even across same-second saves.
	 *
	 * @param WP_Post $post Current row.
	 */
	public static function version( WP_Post $post ): string {
		return hash( 'sha256', wp_json_encode( array( get_current_blog_id(), (int) $post->ID, $post->post_type, (int) $post->post_author, $post->post_status, $post->post_title, $post->post_name, $post->post_content, $post->post_excerpt, $post->post_modified_gmt, $post->post_password ) ) );
	}

	/**
	 * Validate the reviewed text transition. Never render remote markup.
	 *
	 * @param WP_Post $post Original.
	 * @param array   $input One edit.
	 * @param array   $scope Assignment.
	 */
	private static function change( WP_Post $post, array $input, array $scope ): array|WP_Error {
		if ( self::version( $post ) !== $input['version'] || 'propose' !== $scope['mode'] ||
			ProviderChecks::protected_page( $post ) ) {
			return new WP_Error( 'conflict', __( 'Refresh the outline. Changed, checkout, cart or builder-managed pages cannot be edited here.', 'itc-abilities-mcp' ) );
		}
		$before = $post->post_content;
		$after  = BlockReview::replace( $before, $input['path'], $input['find'], $input['replacement'], ProtectionPolicy::current()['blocks'] );
		if ( is_wp_error( $after ) ) {
			return ContentProtection::correction( $after );
		}
		if ( $after === $before || strlen( $after ) > self::MAX_BYTES ) {
			return ContentProtection::correction( new WP_Error( 'no_change', __( 'No eligible change.', 'itc-abilities-mcp' ) ) );
		}
		$checks = ContentProtection::check( $post, $after, $scope['terms'] );
		if ( is_wp_error( $checks ) ) {
			return $checks;
		}
		if ( array_diff( BlockReview::inspect( $after ), BlockReview::inspect( $before ) ) ) {
			return ContentProtection::correction( new WP_Error( 'quality', __( 'The change introduces a new content issue.', 'itc-abilities-mcp' ) ) );
		}
		return array(
			'content' => $after,
			'checks'  => $checks,
		);
	}

	/**
	 * Only administrators can act on saved suggestions after the assistant's cutoff.
	 * Old assignments keep their original deadline.
	 *
	 * @param array $scope Stored assignment.
	 */
	public static function review_until( array $scope ): int {
		$expires = (int) ( $scope['expires'] ?? 0 );
		return min( $expires + DAY_IN_SECONDS, (int) ( $scope['review_until'] ?? $expires ) );
	}

	/**
	 * Recheck the assignment and all upstream access at the point of use.
	 *
	 * @param array    $scope Assignment.
	 * @param int      $id Post.
	 * @param int|null $submitted Timestamp of a saved suggestion for human review only.
	 */
	public static function can_propose( array $scope, int $id, ?int $submitted = null ): bool {
		$review = null !== $submitted;
		if ( $review && ( $submitted <= 0 || $submitted >= $scope['expires'] || $submitted > time() ) ) {
			return false;
		}
		$user    = $scope['user'];
		$uuid    = $scope['uuid'];
		$current = self::scope( $user, $uuid );
		return $scope === $current && ! $scope['revoked'] && ( $review ? self::review_until( $scope ) : $scope['expires'] ) > time() && home_url() === $scope['site']
			&& 'propose' === $scope['mode'] && in_array( 'itc-work/propose', $scope['names'], true )
			&& get_option( ConnectionPolicy::ENABLED ) && ! NetworkSettings::paused() && Readiness::ready()
			&& in_array( $id, $scope['ids'], true ) && ConnectionPolicy::connection( $user, $uuid )
			&& in_array( 'itc-work/propose', $review ? AbilityAccess::unscoped_abilities( $user, $uuid ) : AbilityAccess::connection_abilities( $user, $uuid ), true )
			&& self::item( $user, $id ) && user_can( $scope['owner'], 'manage_options' ) && user_can( $scope['owner'], 'edit_post', $id );
	}

	/**
	 * One immutable proposal per assignment and page. Identical retries return its receipt.
	 *
	 * @param WP_Post $post Current page.
	 * @param array   $scope Assignment.
	 * @param array   $input Edit request.
	 */
	public static function propose( WP_Post $post, array $scope, array $input ): array|WP_Error {
		if ( get_current_user_id() !== $scope['user'] || ! self::can_propose( $scope, $post->ID ) ) {
			return self::denied();
		}
		$change = self::change( $post, $input, $scope );
		if ( is_wp_error( $change ) ) {
			return $change;
		}
		$after = $change['content'];
		$key   = hash( 'sha256', $scope['id'] . ':' . $post->ID );
		ksort( $input );
		$entry = array(
			'id'     => $key,
			'job'    => $scope['id'],
			'uuid'   => $scope['uuid'],
			'user'   => $scope['user'],
			'at'     => time(),
			'post'   => $post->ID,
			'input'  => $input,
			'before' => $post->post_content,
			'after'  => $after,
			'checks' => $change['checks'],
			'state'  => 'pending',
		);
		if ( $entry['at'] >= $scope['expires'] ) {
			return self::denied();
		}
		// WordPress add_option() upserts on collisions. A retry must never overwrite a reviewed change.
		global $wpdb;
		$option = self::CHANGE . $key;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic insert only, checked against the exact saved value below.
		$insert = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $option, maybe_serialize( $entry ) ) );
		if ( false === $insert ) {
			return self::denied();
		}
		if ( $insert ) {
			wp_cache_delete( $option, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
		$saved = self::read( $option );
		if ( isset( $saved['input'] ) ) {
			ksort( $saved['input'] );
		}
		if ( 'pending' !== ( $saved['state'] ?? '' ) || $after !== $saved['after'] || $input !== $saved['input'] || $entry['before'] !== $saved['before'] ) {
			return new WP_Error( 'duplicate', __( 'This page already has a proposal for that assignment.', 'itc-abilities-mcp' ) );
		}
		return array(
			'proposal'      => $key,
			'status'        => 'pending',
			'review_until'  => gmdate( DATE_ATOM, self::review_until( $scope ) ),
			'post'          => $post->ID,
			'saved_to_page' => false,
			'checks'        => $change['checks'],
		);
	}

	/** Permission failure without revealing the object. */
	public static function denied(): WP_Error {
		return new WP_Error( 'itc_work_denied', __( 'The assignment, connection or requested item is unavailable.', 'itc-abilities-mcp' ) );
	}

	/** Remove old text snapshots during existing WordPress housekeeping. */
	public static function purge(): void {
		foreach ( self::records() as $row ) {
			if ( $row['at'] < time() - 30 * DAY_IN_SECONDS ) {
				delete_option( self::CHANGE . $row['id'] );
			}
		}
		foreach ( self::records( true ) as $scope ) {
			if ( ! $scope['revoked'] && self::review_until( $scope ) <= time() ) {
				self::close( $scope );
			}
		}
	}

	/**
	 * Read local records for a site administrator. No post data in the agency summary.
	 *
	 * @param bool $jobs Read assignments instead of changes.
	 * @param bool $requests List access requests.
	 * @throws \RuntimeException When storage is unavailable.
	 */
	public static function records( bool $jobs = false, bool $requests = false ): \Generator {
		global $wpdb;
		$prefix = $requests ? self::REQUEST : ( $jobs ? self::PREFIX : self::CHANGE );
		$cursor = PHP_INT_MAX;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Stream only keys from our non-autoloaded site options.
			$batch = $wpdb->get_results( $wpdb->prepare( "SELECT option_id, option_value FROM {$wpdb->options} WHERE option_name LIKE %s AND option_id < %d ORDER BY option_id DESC LIMIT 50", $wpdb->esc_like( $prefix ) . '%', $cursor ) );
			if ( ! is_array( $batch ) || $wpdb->last_error ) {
				throw new \RuntimeException( 'Cannot load assignments.' );
			}
			$size = count( $batch );
			foreach ( $batch as $key ) {
				$cursor = (int) $key->option_id;
				$row    = maybe_unserialize( $key->option_value );
				if ( ! empty( $row['id'] ) ) {
					yield $row;
				}
			}
		} while ( 50 === $size );
	}

	/**
	 * Apply exactly one reviewed change. Restore only if the saved result is still current.
	 *
	 * @param string $id Immutable proposal identifier.
	 * @param string $action approve, reject or undo.
	 */
	public static function decide( string $id, string $action ): true|WP_Error {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) || ! preg_match( '/^[a-f0-9]{64}$/D', $id ) || ! in_array( $action, array( 'approve', 'reject', 'undo' ), true ) ) {
			return self::denied();
		}
		$key     = self::CHANGE . $id;
		$post_id = 0;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery -- WordPress provides no transaction API. Lock proposal, scope and post in this order.
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return self::denied();
		}
		try {
			$row  = self::read( $key, true );
			$undo = 'undo' === $action;
			if ( ( $row['at'] ?? 0 ) < time() - 30 * DAY_IN_SECONDS || ( $undo ? 'approved' : 'pending' ) !== ( $row['state'] ?? '' ) || ! current_user_can( 'edit_post', $row['post'] ) ) {
				return self::denied();
			}
			$post_id = $row['post'];
			if ( 'reject' !== $action ) {
				$scope = self::read( self::key( $row['user'], $row['uuid'] ), true );
				$raw   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d FOR UPDATE", $post_id ) );
				if ( ! $raw || ! empty( $raw->post_password ) || ! in_array( $raw->post_type, array( 'post', 'page' ), true ) ) {
					return self::denied();
				}
				$post = new WP_Post( $raw );
				require_once ABSPATH . 'wp-admin/includes/post.php';
				if ( wp_check_post_lock( $post_id ) ) {
					return new WP_Error( 'content_locked', __( 'Someone else is editing this item. Try again when they finish.', 'itc-abilities-mcp' ) );
				}
				if ( ProviderChecks::protected_page( $post ) || self::version( $post ) !== ( $undo ? $row['written'] : $row['input']['version'] ) ) {
					return new WP_Error( 'conflict', __( 'The page changed. No overwrite was attempted.', 'itc-abilities-mcp' ) );
				}
				$content = $row['before'];
				if ( ! $undo ) {
					if ( ( $scope['id'] ?? '' ) !== $row['job'] || ! self::can_propose( $scope, $post_id, $row['at'] ) ) {
						return self::denied();
					}
					$change = self::change( $post, $row['input'], $scope );
					if ( is_wp_error( $change ) || $change['content'] !== $row['after'] || time() >= self::review_until( $scope ) ) {
						return self::denied();
					}
					$content       = $change['content'];
					$row['checks'] = $change['checks'];
				} elseif ( is_wp_error( ContentProtection::check( $post, $content ) ) ) {
					return self::denied();
				}
				$preflight = ContentChange::preflight( $post, $content );
				if ( is_wp_error( $preflight ) ) {
					return $preflight;
				}
				$expected_title = ContentChange::stored_title( $post->post_title );
				clean_post_cache( $post_id );
				$result = wp_update_post(
					wp_slash(
						array(
							'ID'           => $post_id,
							'post_content' => $content,
						)
					),
					true
				);
				$stored = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d", $post_id ) );
				if ( is_wp_error( $result ) || ! $stored || $stored->post_content !== $content ||
					$stored->post_author !== $raw->post_author || $stored->post_excerpt !== $raw->post_excerpt || $stored->post_content_filtered !== $raw->post_content_filtered ||
					$stored->post_password !== $raw->post_password || $stored->post_type !== $raw->post_type ||
					$stored->post_status !== $post->post_status || $stored->post_title !== $expected_title || $stored->post_name !== $post->post_name ) {
					return new WP_Error( 'verification', __( 'WordPress did not preserve the reviewed change. Check the page before trying again.', 'itc-abilities-mcp' ) );
				}
				if ( ! $undo ) {
					$row['written'] = self::version( new WP_Post( $stored ) );
				}
			}
			$row['state']       = array(
				'approve' => 'approved',
				'reject'  => 'rejected',
				'undo'    => 'restored',
			)[ $action ];
			$row['decisions'][] = array(
				'at'     => time(),
				'action' => $action,
				'by'     => get_current_user_id(),
			);
			$written            = update_option( $key, $row, false );
			$committed          = $written && false !== $wpdb->query( 'COMMIT' );
		} finally {
			if ( empty( $committed ) ) {
				$wpdb->query( 'ROLLBACK' );
			}
			wp_cache_delete( $key, 'options' );
			if ( $post_id ) {
				clean_post_cache( $post_id );
			}
		}
		// Read both effects outside the transaction, including after a lost COMMIT response.
		// Never replay a write. WordPress hooks may have independent side effects.
		$observed = self::read( $key );
		if ( $written && $observed === $row ) {
			$confirmed = 'reject' === $action;
			if ( ! $confirmed ) {
				$fresh     = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d", $post_id ) );
				$confirmed = $fresh && self::version( new WP_Post( $fresh ) ) === self::version( new WP_Post( $stored ) );
			}
			if ( $confirmed ) {
				Activity::access_change( 'work_' . $action, $row['user'], $post_id );
				return true;
			}
		}
		return new WP_Error( 'unconfirmed', __( 'Save unconfirmed. Check the page and receipt before retrying.', 'itc-abilities-mcp' ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
	}
}
