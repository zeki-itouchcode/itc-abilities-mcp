<?php
/**
 * Local comparison of WordPress ability declarations after provider changes.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

/** Keep one site baseline, independent of all grants and restrictions. */
final class AbilityWatch {
	private const OPTION = 'itcabmc_ability_watch_v1';

	/** Compare on fresh admin requests, never in the request that replaced plugin files. */
	public static function register(): void {
		add_action( 'admin_notices', array( self::class, 'notice' ) );
		add_action( 'admin_post_itcabmc_review_abilities', array( self::class, 'review' ) );
	}

	/** Read only stable identifiers and declarations. Never interpret a failed scan as removals. */
	private static function snapshot(): ?array {
		if ( ! function_exists( 'wp_get_abilities' ) || wp_is_recovery_mode() || ( is_multisite() && ms_is_switched() ) ) {
			return null;
		}
		$rows = array();
		try {
			foreach ( wp_get_abilities() as $ability ) {
				$name = $ability->get_name();
				if ( ! preg_match( '#^[a-z0-9-]+/[a-z0-9-]+$#D', $name ) || isset( $rows[ $name ] ) ) {
					return null;
				}
				$rows[ $name ] = AbilityContract::inspect( $ability );
				if ( null === $rows[ $name ]['adapter_public'] ) {
					// A missing resolver must not produce a site-wide change of exposure.
					return null;
				}
			}
		} catch ( \Throwable ) {
			// A provider's failed metadata getter may include private data in its error.
			return null;
		}
		ksort( $rows, SORT_STRING );
		return $rows ? $rows : null;
	}

	/** Compare the live registry with the first visit or the last deliberate review. */
	private static function comparison(): ?array {
		$now = self::snapshot();
		if ( ! $now ) {
			return null;
		}
		$before = get_option( self::OPTION );
		if ( false === $before && 'GET' === Request::method() ) {
			add_option( self::OPTION, $now, '', false );
			$before = get_option( self::OPTION );
		}
		if ( ! is_array( $before ) || ! $before ) {
			return null;
		}
		$changes = array();
		foreach ( $now + $before as $name => $row ) {
			if ( isset( $before[ $name ] ) && ! is_array( $before[ $name ] ) ) {
				return null;
			}
			if ( ( $before[ $name ] ?? null ) !== ( $now[ $name ] ?? null ) ) {
				$changes[] = $name;
			}
		}
		return compact( 'before', 'now', 'changes' );
	}

	/** Location of the comparison, also used after a successful review. */
	private static function url(): string {
		return Admin::url( Admin::OVERVIEW ) . '#itcabmc-ability-changes';
	}

	/** Draw attention to pending changes only on the site dashboard and Plugins screens. */
	public static function notice(): void {
		if ( ! current_user_can( 'manage_options' ) || 'GET' !== Request::method() || ! in_array( get_current_screen()?->id, array( 'dashboard', 'plugins' ), true ) ) {
			return;
		}
		$state = self::comparison();
		if ( empty( $state['changes'] ) ) {
			return;
		}
		$count = count( $state['changes'] );
		echo '<div class="notice notice-info"><p>';
		/* translators: %s: number of added, removed or changed abilities. */
		echo esc_html( sprintf( _n( 'ITC MCP detected a change to %s WordPress ability.', 'ITC MCP detected changes to %s WordPress abilities.', $count, 'itc-abilities-mcp' ), number_format_i18n( $count ) ) );
		echo ' <a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Review ability changes', 'itc-abilities-mcp' ) . '</a></p></div>';
	}

	/**
	 * Bind the acknowledgement to this site and both sides of the comparison.
	 *
	 * @param array $state Current comparison.
	 */
	private static function action( array $state ): string {
		return 'itcabmc_review_' . get_current_blog_id() . '_' . hash( 'sha256', (string) wp_json_encode( $state ) );
	}

	/** Advance the comparison only. Recompute the review from WordPress, never from form data. */
	public static function review(): void {
		if ( 'POST' !== Request::method() || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied.', 'itc-abilities-mcp' ), '', array( 'response' => 403 ) );
		}
		$state = self::comparison();
		if ( empty( $state['changes'] ) || ! wp_verify_nonce( Request::field( 'itcabmc_watch_nonce' ), self::action( $state ) ) ) {
			wp_die( esc_html__( 'Reload Overview and review the current changes.', 'itc-abilities-mcp' ), '', array( 'response' => 409 ) );
		}
		if ( ! update_option( self::OPTION, $state['now'], false ) && get_option( self::OPTION ) !== $state['now'] ) {
			wp_die( esc_html__( 'Could not save this review.', 'itc-abilities-mcp' ), '', array( 'response' => 500 ) );
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Format a fact for a human without turning unknown effects into assurances.
	 *
	 * @param mixed $value Normalized field.
	 */
	private static function value( mixed $value ): string {
		return match ( $value ) {
			true => __( 'Yes', 'itc-abilities-mcp' ),
			false => __( 'No', 'itc-abilities-mcp' ),
			'tool' => __( 'Tool', 'itc-abilities-mcp' ),
			'resource' => __( 'Resource', 'itc-abilities-mcp' ),
			'prompt' => __( 'Prompt', 'itc-abilities-mcp' ),
			default => is_array( $value ) ? implode( ', ', array_filter( $value, 'is_string' ) ) : __( 'Unknown', 'itc-abilities-mcp' ),
		};
	}

	/**
	 * Show both routes for context and highlight the fields that changed.
	 *
	 * @param array|null $before Previous declarations.
	 * @param array|null $now Current declarations.
	 */
	private static function details( ?array $before, ?array $now ): void {
		$labels = array(
			'type'                  => __( 'MCP type', 'itc-abilities-mcp' ),
			'mcp_public'            => __( 'Explicit MCP public flag', 'itc-abilities-mcp' ),
			'adapter_public'        => __( 'Default Adapter public flag', 'itc-abilities-mcp' ),
			'itc_eligible'          => __( 'Eligible for ITC sign-in', 'itc-abilities-mcp' ),
			'readonly'              => __( 'Read only', 'itc-abilities-mcp' ),
			'destructive'           => __( 'May be destructive', 'itc-abilities-mcp' ),
			'idempotent'            => __( 'Repeated calls have no additional effect', 'itc-abilities-mcp' ),
			'required_capabilities' => __( 'Declared minimum capabilities', 'itc-abilities-mcp' ),
		);
		foreach ( $labels as $key => $label ) {
			$old = $before[ $key ] ?? null;
			$new = $now[ $key ] ?? null;
			if ( $before && $now && $old === $new && ! in_array( $key, array( 'adapter_public', 'itc_eligible' ), true ) ) {
				continue;
			}
			$value = self::value( $now ? $new : $old );
			if ( $before && $now && $old !== $new ) {
				/* translators: 1: former declaration, 2: current declaration. */
				$value = sprintf( __( '%1$s → %2$s', 'itc-abilities-mcp' ), self::value( $old ), $value );
			}
			echo '<div>' . esc_html( $label ) . ' <strong>' . esc_html( $value ) . '</strong></div>';
		}
	}

	/** Show only the site administrator the net changes since the saved comparison. */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$state = self::comparison();
		?>
		<section class="itcabmc-card" id="itcabmc-ability-changes">
			<h2><?php esc_html_e( 'Ability changes', 'itc-abilities-mcp' ); ?></h2>
			<?php if ( ! $state ) : ?>
				<p><?php esc_html_e( 'Comparison unavailable. Check the WordPress registry and MCP Adapter, then reload Overview. Any saved comparison is unchanged.', 'itc-abilities-mcp' ); ?></p>
			<?php elseif ( ! $state['changes'] ) : ?>
				<p class="description"><?php esc_html_e( 'No changes to registered abilities or their tracked declarations since the last saved comparison.', 'itc-abilities-mcp' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'These WordPress registrations changed since the first check or last review. Plugin updates, settings and registration filters can change this list.', 'itc-abilities-mcp' ); ?></p>
				<p><?php esc_html_e( 'Public tools may appear on the default Adapter server, subject to its limits. ITC sign-in requires a separate grant. Existing selections may apply again when an ability returns. WordPress and the provider still check each request.', 'itc-abilities-mcp' ); ?></p>
				<p class="description"><?php esc_html_e( 'Arrows show previous and current declarations. Added abilities show current values. Removed abilities show previous values. Permission callback code is outside this check.', 'itc-abilities-mcp' ); ?></p>
				<ul>
					<?php foreach ( $state['changes'] as $name ) : ?>
						<?php
						$before = $state['before'][ $name ] ?? null;
						$now    = $state['now'][ $name ] ?? null;
						$status = ! $before ? __( 'Added', 'itc-abilities-mcp' ) : ( ! $now ? __( 'Removed', 'itc-abilities-mcp' ) : __( 'Changed', 'itc-abilities-mcp' ) );
						?>
						<li><details class="itcabmc-connection" <?php echo 1 === count( $state['changes'] ) ? 'open' : ''; ?>>
							<summary><span><strong><?php echo esc_html( $status ); ?></strong> <code><?php echo esc_html( $name ); ?></code></span></summary>
							<div class="itcabmc-guide-body"><?php self::details( $before, $now ); ?></div>
						</details></li>
					<?php endforeach; ?>
				</ul>
				<p><a href="<?php echo esc_url( Admin::url( Admin::ROLES ) ); ?>"><?php esc_html_e( 'Review role permissions', 'itc-abilities-mcp' ); ?></a> ·
					<a href="<?php echo esc_url( Admin::url( AdapterScreen::PAGE ) ); ?>"><?php esc_html_e( 'Review default server limits', 'itc-abilities-mcp' ); ?></a></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="itcabmc-actions">
					<input type="hidden" name="action" value="itcabmc_review_abilities">
					<?php wp_nonce_field( self::action( $state ), 'itcabmc_watch_nonce', false ); ?>
					<?php submit_button( __( 'Mark all changes reviewed', 'itc-abilities-mcp' ), 'secondary', 'submit', false ); ?>
					<span class="description"><?php esc_html_e( 'Saves this comparison for the site. Permissions stay unchanged.', 'itc-abilities-mcp' ); ?></span>
				</form>
			<?php endif; ?>
		</section>
		<?php
	}
}
