<?php
/**
 * Record and display site-scoped assistant activity.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

/**
 * What assistants did on this site: who, which ability, when and the outcome.
 * Arguments and results are never stored. Every plugin's abilities are logged
 * here, so providers need no logging code of their own.
 */
final class Activity {
	public const SETTINGS = 'itcabmc_activity_settings';
	private const LOG     = 'itcabmc_activity';
	private const SEEN    = 'itcabmc_activity_seen';
	private const MAX     = 1000;
	public const DAYS     = 90;
	public const MAX_DAYS = 3650;

	/**
	 * Register the WordPress hooks for activity.
	 */
	public static function register(): void {
		add_action( 'admin_notices', array( self::class, 'notice' ) );
	}

	/**
	 * Load the site activity preferences with their defaults.
	 *
	 * @return array{log:bool, notice:bool, email:bool, days:int}
	 */
	public static function settings(): array {
		$saved = get_option( self::SETTINGS, array() );
		$saved = is_array( $saved ) ? $saved : array();
		return array(
			'log'    => (bool) ( $saved['log'] ?? true ),
			'notice' => (bool) ( $saved['notice'] ?? true ),
			'email'  => (bool) ( $saved['email'] ?? false ),
			'days'   => self::days( $saved['days'] ?? self::DAYS ),
		);
	}

	/**
	 * A number of days between 1 and 3650; anything else becomes the default.
	 *
	 * @param mixed $value Value.
	 */
	public static function days( mixed $value ): int {
		$days = is_numeric( $value ) ? (int) $value : 0;
		return $days >= 1 && $days <= self::MAX_DAYS ? $days : self::DAYS;
	}

	/**
	 * Save the activity preferences and apply the new retention period.
	 *
	 * @param array $input Submitted operation fields.
	 */
	public static function save_settings( array $input ): void {
		$settings = array();
		foreach ( array( 'log', 'notice', 'email' ) as $key ) {
			$settings[ $key ] = ! empty( $input[ $key ] );
		}
		$settings['days'] = self::days( $input['days'] ?? self::DAYS );
		update_option( self::SETTINGS, $settings, false );
		if ( ! $settings['log'] ) {
			delete_option( self::LOG );
		} else {
			// A shorter period removes older entries straight away.
			update_option( self::LOG, self::entries(), false );
		}
	}

	/**
	 * Record one ability call.
	 *
	 * @param int    $user_id WordPress user ID.
	 * @param string $app Connected client label.
	 * @param string $ability Ability being evaluated.
	 * @param string $outcome done, failed, preview, correction or denied.
	 */
	public static function record( int $user_id, string $app, string $ability, string $outcome ): void {
		if ( 'itc-work/propose' === $ability && 'done' === $outcome ) {
			$outcome = 'proposed';
		} elseif ( 'itc-work/request-access' === $ability && 'done' === $outcome ) {
			$outcome = 'requested';
		}
		$settings  = self::settings();
		$reference = EditorialActivity::finish( $ability, $outcome );
		if ( in_array( $ability, array( 'itcabmc-content/create-draft-post', 'itcabmc-content/create-draft-page' ), true ) ) {
			if ( 'done' === $outcome && ! empty( $reference['post'] ) && 'draft' === get_post_status( $reference['post'] ) ) {
				RepeatStudy::note( 'draft' );
			} elseif ( 'failed' === $outcome ) {
				RepeatStudy::note( 'failed' );
			}
		}
		$changes = 'done' === $outcome && ! self::readonly( $ability );
		if ( $settings['log'] ) {
			self::append(
				array(
					'time'    => time(),
					'user'    => $user_id,
					'app'     => mb_substr( $app, 0, 80 ),
					'ability' => $ability,
					'outcome' => $outcome,
				) + $reference
			);
		}
		if ( $changes && $settings['email'] ) {
			self::email( $user_id, $app, $ability );
		}
	}

	/**
	 * Append an event within the site's activity retention limits.
	 *
	 * @param array $entry Site activity record.
	 */
	private static function append( array $entry ): void {
		$entries   = self::entries();
		$entries[] = $entry;
		update_option( self::LOG, array_slice( $entries, -self::MAX ), false );
	}

	/**
	 * Record a change to an account or site access policy.
	 *
	 * @param string $event Event.
	 * @param int    $person ID of the affected account.
	 * @param int    $post ID of the reviewed item.
	 * @param string $subject Registered provider or role key, never a request body or tool list.
	 */
	public static function access_change( string $event, int $person = 0, int $post = 0, string $subject = '' ): void {
		if ( ! self::settings()['log'] ) {
			return;
		}
		$entry = array(
			'time'    => time(),
			'user'    => $person,
			'actor'   => get_current_user_id(),
			'event'   => $event,
			'outcome' => 'done',
		);
		if ( $post > 0 ) {
			$entry['post'] = $post;
		}
		if ( '' !== $subject ) {
			$entry['subject'] = substr( sanitize_key( $subject ), 0, 80 );
		}
		self::append( $entry );
	}

	/**
	 * Return the display label for an access event.
	 *
	 * @param string $event Event.
	 */
	public static function access_label( string $event ): string {
		return match ( $event ) {
			'protection_review' => __( 'Publishing review rule changed', 'itc-abilities-mcp' ),
			'protection_store' => __( 'WooCommerce protection changed', 'itc-abilities-mcp' ),
			'protection_blocks' => __( 'Protected block types changed', 'itc-abilities-mcp' ),
			'protection_terms' => __( 'Protected phrases changed', 'itc-abilities-mcp' ),
			'guided_access' => __( 'Guided setup permissions saved', 'itc-abilities-mcp' ),
			'user_access' => __( 'Individual permissions saved', 'itc-abilities-mcp' ),
			'connection_access' => __( 'Connection permissions saved', 'itc-abilities-mcp' ),
			'role_access' => __( 'Role permissions saved', 'itc-abilities-mcp' ),
			'site_enabled' => __( 'ITC sign-in turned on', 'itc-abilities-mcp' ),
			'site_disabled' => __( 'ITC sign-in turned off', 'itc-abilities-mcp' ),
			'provider_blocked' => __( 'Provider blocked', 'itc-abilities-mcp' ),
			'provider_restored' => __( 'Provider block removed', 'itc-abilities-mcp' ),
			'admin_grant' => __( 'Provider tools granted to administrators', 'itc-abilities-mcp' ),
			'limits_enabled' => __( 'Strict default server limits turned on', 'itc-abilities-mcp' ),
			'limits_disabled' => __( 'Strict default server limits turned off', 'itc-abilities-mcp' ),
			'limits_role' => __( 'Default server limits changed for a role', 'itc-abilities-mcp' ),
			'limits_user' => __( 'Default server limits changed for an account', 'itc-abilities-mcp' ),
			'network_paused' => __( 'Assistant access paused across the network', 'itc-abilities-mcp' ),
			'network_resumed' => __( 'Assistant access resumed across the network', 'itc-abilities-mcp' ),
			'work_assign' => __( 'Assignment saved', 'itc-abilities-mcp' ),
			'work_revoke' => __( 'Assignment ended', 'itc-abilities-mcp' ),
			'work_allow' => __( 'Access approved for 30 minutes', 'itc-abilities-mcp' ),
			'work_once' => __( 'One suggestion approved for review', 'itc-abilities-mcp' ),
			'work_decline' => __( 'Access request declined', 'itc-abilities-mcp' ),
			'work_reject' => __( 'Proposal rejected', 'itc-abilities-mcp' ),
			'work_approve' => __( 'Reviewed edit applied', 'itc-abilities-mcp' ),
			'work_undo' => __( 'Reviewed edit restored', 'itc-abilities-mcp' ),
			'discovery_verified' => __( 'Discovery matched the connection policy', 'itc-abilities-mcp' ),
			'discovery_difference' => __( 'Discovery differed from the connection policy', 'itc-abilities-mcp' ),
			'blocked'          => __( 'MCP access blocked', 'itc-abilities-mcp' ),
			'unblocked'        => __( 'MCP access unblocked', 'itc-abilities-mcp' ),
			'account_deleted'  => __( 'MCP access ended on account deletion', 'itc-abilities-mcp' ),
			'membership_ended' => __( 'MCP access ended on membership removal', 'itc-abilities-mcp' ),
			'disconnected'     => __( 'Assistant connection ended', 'itc-abilities-mcp' ),
			'ended_all'        => __( 'All site connections ended', 'itc-abilities-mcp' ),
			'cleared'          => __( 'Activity log cleared', 'itc-abilities-mcp' ),
			default            => __( 'Access changed', 'itc-abilities-mcp' ),
		};
	}

	/**
	 * Read activity entries within the configured retention window.
	 *
	 * @return list<array{time:int, user:int, outcome:string, actor?:int, event?:string, subject?:string, app?:string, ability?:string, post?:int, revision?:int}> Oldest first.
	 */
	public static function entries(): array {
		$entries = get_option( self::LOG, array() );
		$cutoff  = time() - self::settings()['days'] * DAY_IN_SECONDS;
		return array_values( array_filter( is_array( $entries ) ? $entries : array(), static fn ( mixed $entry ): bool => is_array( $entry ) && (int) ( $entry['time'] ?? 0 ) >= $cutoff ) );
	}

	/**
	 * Clear this site's recorded activity.
	 */
	public static function clear(): void {
		delete_option( self::LOG );
	}

	/**
	 * Read the ability's declared read-only annotation.
	 *
	 * @param string $name Name.
	 */
	public static function readonly( string $name ): bool {
		$ability = function_exists( 'wp_get_ability' ) ? wp_get_ability( $name ) : null;
		return $ability && Levels::READ === Levels::of( $ability );
	}

	/**
	 * Resolve the display label for the recorded ability.
	 *
	 * @param string $name Name.
	 */
	public static function label( string $name ): string {
		$ability = function_exists( 'wp_get_ability' ) ? wp_get_ability( $name ) : null;
		return $ability ? (string) $ability->get_label() : $name;
	}

	/**
	 * Build the key for the current site's activity read marker.
	 */
	private static function seen_key(): string {
		return is_multisite() ? self::SEEN . '_' . get_current_blog_id() : self::SEEN;
	}

	/**
	 * Changes since the current user last opened the Activity page.
	 */
	public static function unseen_changes(): int {
		$seen = (int) get_user_meta( get_current_user_id(), self::seen_key(), true );
		return count( array_filter( self::entries(), static fn ( array $entry ): bool => $entry['time'] > $seen && ! isset( $entry['event'] ) && 'done' === $entry['outcome'] && ! self::readonly( $entry['ability'] ) ) );
	}

	/**
	 * Advance the current administrator's activity read marker.
	 */
	public static function mark_seen(): void {
		update_user_meta( get_current_user_id(), self::seen_key(), time() );
	}

	/**
	 * Show a notice when the administrator has unseen activity.
	 */
	public static function notice(): void {
		if ( ! current_user_can( 'manage_options' ) || ! self::settings()['notice'] || ! self::settings()['log'] || Admin::is_activity_screen() ) {
			return;
		}
		$count = self::unseen_changes();
		if ( ! $count ) {
			return;
		}
		/* translators: %s: number of changes made by AI assistants. */
		$text = sprintf( _n( 'An AI assistant made %s change on this site.', 'AI assistants made %s changes on this site.', $count, 'itc-abilities-mcp' ), number_format_i18n( $count ) );
		printf( '<div class="notice notice-info"><p>%s <a href="%s">%s</a></p></div>', esc_html( $text ), esc_url( Admin::url( Admin::ACTIVITY ) ), esc_html__( 'View activity', 'itc-abilities-mcp' ) );
	}

	/**
	 * Send the configured activity notification to the site administrator.
	 *
	 * @param int    $user_id WordPress user ID.
	 * @param string $app Connected client label.
	 * @param string $ability Ability being evaluated.
	 */
	private static function email( int $user_id, string $app, string $ability ): void {
		$user = get_userdata( $user_id );
		/* translators: %s: site name. */
		$subject = sprintf( __( '[%s] An AI assistant made a change', 'itc-abilities-mcp' ), wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) );
		$body    = implode(
			"\n",
			array(
				/* translators: %s: ability label. */
				sprintf( __( 'Action: %s', 'itc-abilities-mcp' ), self::label( $ability ) ),
				/* translators: %s: WordPress user display name. */
				sprintf( __( 'Account: %s', 'itc-abilities-mcp' ), $user ? $user->display_name : '#' . $user_id ),
				/* translators: %s: name of the connected app. */
				sprintf( __( 'App: %s', 'itc-abilities-mcp' ), $app ),
				'',
				Admin::url( Admin::ACTIVITY ),
			)
		);
		wp_mail( (string) get_option( 'admin_email' ), $subject, $body );
	}
}
