<?php
/**
 * Administrator-initiated evidence of one authenticated discovery response.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

/** No impersonation, token storage, content access or background calls. */
final class AccessCheck {
	/** Register admin and catalog handlers. */
	public static function register(): void {
		add_action( 'admin_post_itcabmc_check_access', array( self::class, 'start' ) );
		add_action( 'itcabmc_catalog_observed', array( self::class, 'observe' ), 10, 3 );
	}

	/**
	 * Site-local identifier.
	 *
	 * @param int    $user Account.
	 * @param string $uuid Connection.
	 */
	private static function key( int $user, string $uuid ): string {
		return 'itcabmc_check_' . hash( 'sha256', get_current_blog_id() . ':' . $user . ':' . $uuid );
	}

	/**
	 * The catalog order is non-semantic. Keep duplicates visible in the comparison.
	 *
	 * @param array $names Ability names.
	 */
	private static function signature( array $names ): string {
		sort( $names, SORT_STRING );
		return hash( 'sha256', wp_json_encode( $names ) );
	}

	/**
	 * Bind a ten-minute check to a single active connection and current settings.
	 *
	 * @param int    $user Account.
	 * @param string $uuid Connection.
	 */
	public static function begin( int $user, string $uuid ): bool {
		if ( ! current_user_can( 'manage_options' ) || ! wp_is_uuid( $uuid ) || ! ConnectionPolicy::connection( $user, $uuid ) || ! self::enabled() ) {
			return false;
		}
		$names = AbilityAccess::connection_abilities( $user, $uuid );
		$check = array(
			'expected' => self::signature( $names ),
			'count'    => count( $names ),
			'revision' => WorkQueue::revision( $user, $uuid ),
			'expires'  => time() + 10 * MINUTE_IN_SECONDS,
		);
		return set_transient( self::key( $user, $uuid ), $check, 10 * MINUTE_IN_SECONDS );
	}

	/** Check the site-wide transport switches. */
	private static function enabled(): bool {
		return Readiness::ready() && ! NetworkSettings::paused() && get_option( ConnectionPolicy::ENABLED );
	}

	/** Accept only an explicit admin post. */
	public static function start(): void {
		$user = absint( Request::field( 'user_id' ) );
		$uuid = Request::field( 'connection' );
		$key  = self::key( $user, $uuid );
		check_admin_referer( $key, '_itcabmc_check_' . $uuid );
		if ( 'POST' !== Request::method() || ! self::begin( $user, $uuid ) ) {
			wp_die( esc_html__( 'Check that this connection is active and the assistant endpoint is enabled.', 'itc-abilities-mcp' ), '', array( 'response' => 403 ) );
		}
		wp_safe_redirect( Admin::url( Admin::CONNECTIONS, array( 'check' => $key ) ) );
		exit;
	}

	/**
	 * Observe the first catalog response after an explicit check.
	 *
	 * @param int    $user Account.
	 * @param string $uuid Connection.
	 * @param array  $names Actual names.
	 */
	public static function observe( int $user, string $uuid, array $names ): void {
		$key   = self::key( $user, $uuid );
		$check = get_transient( $key );
		if ( ! $check || isset( $check['observed'] ) || $check['expires'] <= time() ||
			get_current_user_id() !== $user || ConnectionPolicy::authenticated_connection_id() !== $uuid || ! self::enabled() ) {
			return;
		}
		$check['matched']  = self::signature( $names ) === $check['expected'] && WorkQueue::revision( $user, $uuid ) === $check['revision'];
		$check['observed'] = time();
		if ( set_transient( $key, $check, max( 1, $check['expires'] - time() ) ) ) {
			Activity::access_change( $check['matched'] ? 'discovery_verified' : 'discovery_difference', $user );
		}
	}

	/**
	 * Render an independent control per active client.
	 *
	 * @param int    $user Account.
	 * @param string $uuid Connection.
	 */
	public static function button( int $user, string $uuid ): void {
		?>
		<form id="itcabmc-check-<?php echo esc_attr( $uuid ); ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="itcabmc_check_access">
			<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $user ); ?>">
			<input type="hidden" name="connection" value="<?php echo esc_attr( $uuid ); ?>">
			<?php wp_nonce_field( self::key( $user, $uuid ), '_itcabmc_check_' . $uuid ); ?>
			<button class="button button-small" type="submit" <?php disabled( ! self::enabled() ); ?>><?php esc_html_e( 'Test AI access', 'itc-abilities-mcp' ); ?></button>
		</form>
		<a href="
		<?php
		echo esc_url(
			Admin::url(
				Admin::OVERVIEW,
				array(
					'itcabmc_person'  => '%23' . $user,
					'itcabmc_session' => wp_hash( $uuid ),
				)
			) . '#itcabmc-simulator'
		);
		?>
					"><?php esc_html_e( 'Explain permissions', 'itc-abilities-mcp' ); ?></a>
		<?php
	}

	/**
	 * Show evidence separately from authorization and successful execution.
	 *
	 * @param array $rows Current site connections.
	 */
	public static function report( array $rows ): void {
		$key = Request::query( 'check' );
		if ( ! $key || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		foreach ( $rows as $row ) {
			$user = $row['user']->ID;
			$uuid = $row['item']['uuid'];
			if ( self::key( $user, $uuid ) !== $key ) {
				continue;
			}
			$check = get_transient( $key );
			$names = AbilityAccess::connection_abilities( $user, $uuid );
			if ( ! $check || $check['expires'] <= time() || ! self::enabled() || WorkQueue::revision( $user, $uuid ) !== $check['revision'] || self::signature( $names ) !== $check['expected'] ) {
				break;
			}
			if ( ! isset( $check['observed'] ) ) {
				$message = __( 'Waiting for discovery. Ask the assistant to refresh its full list of abilities, then reload this page within ten minutes.', 'itc-abilities-mcp' );
			} elseif ( $check['matched'] ) {
				/* translators: 1: Ability count, 2: Local discovery time. */
				$message = sprintf( _n( 'Verified discovery of %1$d tool at %2$s. This check did not run any actions.', 'Verified discovery of %1$d tools at %2$s. This check did not run any actions.', $check['count'], 'itc-abilities-mcp' ), $check['count'], wp_date( 'H:i:s', $check['observed'] ) );
			} else {
				$message = __( 'The returned list differs from the policy. Check filters, provider availability and grants before relying on this connection.', 'itc-abilities-mcp' );
			}
			echo '<div class="notice notice-info inline"><p><strong>' . esc_html( $row['item']['name'] ) . '</strong> — ' . esc_html( $message ) . '</p></div>';
			if ( ! empty( $check['observed'] ) && ! empty( $check['matched'] ) && AccountAccess::can_connect( $user ) ) {
				foreach ( $names as $name ) {
					$tool = wp_get_ability( $name );
					if ( ! $tool ) {
						continue;
					}
					$hint = PermissionHint::describe( $tool, $row['user'] );
					if ( $hint['missing'] ) {
						/* translators: %s: name of a discovered tool that needs additional WordPress capabilities. */
						$warning = sprintf( __( 'WordPress blocks “%s” for this account.', 'itc-abilities-mcp' ), $tool->get_label() );
						echo '<div class="notice notice-warning inline"><p>' . esc_html( $warning . ' ' . $hint['message'] ) . '</p></div>';
					} elseif ( array( DraftAbilities::name( 'create-draft', 'post' ) ) === $names ) {
						AssistantGuide::first_draft( $row['user']->user_login, $uuid );
					}
				}
			}
			self::scope_details( $user, $uuid );
			return;
		}
		echo '<p>' . esc_html__( 'Connection, settings or time window changed. Start a fresh check.', 'itc-abilities-mcp' ) . '</p>';
	}

	/**
	 * Site-side observations only. Do not execute provider callbacks to simulate a client.
	 *
	 * @param int    $user Account.
	 * @param string $uuid Connection.
	 */
	private static function scope_details( int $user, string $uuid ): void {
		$scope  = WorkQueue::scope( $user, $uuid );
		$names  = AbilityAccess::connection_abilities( $user, $uuid );
		$policy = ProtectionPolicy::current();
		$live   = array();
		foreach ( array( 'post', 'page' ) as $type ) {
			$live[] = DraftAbilities::name( 'edit-published', $type );
			$live[] = DraftAbilities::name( 'publish', $type );
		}
		$store = match ( $policy['store'] ) {
			'read' => StoreProtection::reviewed_query() ? __( 'Only the reviewed product lookup can pass the store rule. Other permissions still apply.', 'itc-abilities-mcp' ) : __( 'The reviewed product lookup is unavailable. WooCommerce tools are blocked.', 'itc-abilities-mcp' ),
			'block' => __( 'WooCommerce tools are blocked.', 'itc-abilities-mcp' ),
			default => __( 'Existing permissions apply. No extra WooCommerce restriction is enabled.', 'itc-abilities-mcp' ),
		};
		?>
		<section class="itcabmc-card">
			<h2><?php esc_html_e( 'Current policy', 'itc-abilities-mcp' ); ?></h2>
			<p><?php echo user_can( $user, 'publish_posts' ) ? esc_html__( 'The WordPress account can publish posts.', 'itc-abilities-mcp' ) : esc_html__( 'The WordPress account lacks the publish posts capability.', 'itc-abilities-mcp' ); ?></p>
			<p><strong>
				<?php
				if ( $policy['review'] ) {
					esc_html_e( 'Review is required for publishing and live edits to posts and pages. Separately granted image alt text changes can still go live directly.', 'itc-abilities-mcp' );
				} elseif ( array_intersect( $names, $live ) ) {
					esc_html_e( 'This connection can publish or edit published posts or pages. Check its permissions below.', 'itc-abilities-mcp' );
				} else {
					esc_html_e( 'This connection cannot publish or directly edit published posts or pages through ITC.', 'itc-abilities-mcp' );
				}
				?>
			</strong></p>
			<?php if ( $scope && array_intersect( WorkTools::names(), $names ) ) : ?>
				<p><?php esc_html_e( 'Assigned until', 'itc-abilities-mcp' ); ?> <?php echo esc_html( wp_date( 'Y-m-d H:i T', $scope['expires'] ) ); ?></p>
				<ul>
				<?php foreach ( $scope['ids'] as $id ) : ?>
					<li>#<?php echo esc_html( (string) $id ); ?> · <?php echo WorkQueue::item( $user, $id ) && user_can( $scope['owner'], 'manage_options' ) && user_can( $scope['owner'], 'edit_post', $id ) ? esc_html__( 'Eligible item', 'itc-abilities-mcp' ) : esc_html__( 'Blocked item', 'itc-abilities-mcp' ); ?></li>
				<?php endforeach; ?>
				</ul>
			<?php elseif ( null !== $scope ) : ?>
				<p><?php esc_html_e( 'Assigned content access is closed.', 'itc-abilities-mcp' ); ?></p>
			<?php endif; ?>
			<p><?php esc_html_e( 'Tools in scope', 'itc-abilities-mcp' ); ?> · <?php echo esc_html( $names ? implode( ', ', $names ) : __( 'None', 'itc-abilities-mcp' ) ); ?></p>
			<p class="description"><?php esc_html_e( 'No content was fetched through MCP. Each action still checks the item and WordPress permissions. Verify writes, expiry and revocation on a disposable site.', 'itc-abilities-mcp' ); ?></p>
			<p><strong><?php esc_html_e( 'Separate Adapter default server', 'itc-abilities-mcp' ); ?></strong> · <?php echo esc_html( $store ); ?>
				<a href="<?php echo esc_url( Admin::url( Admin::SETTINGS ) . '#itcabmc-protections' ); ?>"><?php esc_html_e( 'Review site protections', 'itc-abilities-mcp' ); ?></a>
			</p>
		</section>
		<?php
	}
}
