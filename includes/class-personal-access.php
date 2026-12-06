<?php
/**
 * Display connection details and disconnect actions for the current user.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP_Application_Passwords;

/** Self-service is limited to the signed-in person's connections on this site. */
final class PersonalAccess {
	private const PAGE = 'itc-mcp-my-access';
	/**
	 * Registered personal access screen hook.
	 *
	 * @var string
	 */
	private static string $hook = '';

	/**
	 * Register the WordPress hooks for personal access.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'show_user_profile', array( self::class, 'profile_link' ) );
		add_action( 'admin_post_itc_abilities_mcp_disconnect_self', array( self::class, 'disconnect' ) );
	}

	/**
	 * Register the screen with the WordPress admin menu.
	 */
	public static function menu(): void {
		self::$hook = (string) add_users_page( __( 'My assistant access', 'itc-abilities-mcp' ), __( 'My assistant access', 'itc-abilities-mcp' ), 'read', self::PAGE, array( self::class, 'render' ) );
	}

	/**
	 * Check whether the hook suffix belongs to the personal access screen.
	 *
	 * @param string $hook WordPress screen hook suffix.
	 */
	public static function is_screen( string $hook ): bool {
		return '' !== $hook && $hook === self::$hook;
	}

	/**
	 * Build the URL for this administration screen.
	 */
	private static function url(): string {
		return add_query_arg( 'page', self::PAGE, admin_url( current_user_can( 'edit_users' ) ? 'users.php' : 'profile.php' ) );
	}

	/**
	 * Link the current user's profile to their assistant connections.
	 */
	public static function profile_link(): void {
		if ( ! is_network_admin() && ! is_user_admin() && current_user_can( 'read' ) ) {
			echo '<h2>' . esc_html__( 'AI assistants', 'itc-abilities-mcp' ) . '</h2><p><a href="' . esc_url( self::url() ) . '">' . esc_html__( 'My assistant access', 'itc-abilities-mcp' ) . '</a></p>';
		}
	}

	/**
	 * Display connection details and disconnect actions for the current user.
	 */
	public static function render(): void {
		$id = get_current_user_id();
		if ( ! current_user_can( 'read' ) || ! AccountAccess::is_site_member( $id ) ) {
			wp_die( esc_html__( 'This page is for members of this site.', 'itc-abilities-mcp' ), '', array( 'response' => 403 ) );
		}
		$assigned = AbilityAccess::user_policy( $id );
		?>
		<div class="wrap itc-mcp-admin">
			<h1><?php esc_html_e( 'My assistant access', 'itc-abilities-mcp' ); ?></h1>
			<?php SiteContext::render(); ?>
			<?php if ( '' !== Request::query( 'disconnected' ) ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'Connection ended on this site.', 'itc-abilities-mcp' ); ?></p></div>
			<?php endif; ?>
			<div class="itc-mcp-stack">
				<section class="itc-mcp-card">
					<h2><?php esc_html_e( 'Connection', 'itc-abilities-mcp' ); ?></h2>
					<?php if ( AccountAccess::is_blocked( $id ) ) : ?>
						<p><?php esc_html_e( 'Your assistant access is blocked on this site. Contact your site administrator.', 'itc-abilities-mcp' ); ?></p>
					<?php elseif ( ! $assigned ) : ?>
						<p><?php esc_html_e( 'No abilities are assigned to you on this site. Your site administrator can assign access.', 'itc-abilities-mcp' ); ?></p>
					<?php elseif ( ! get_option( ConnectionPolicy::ENABLED ) || NetworkSettings::paused() || Readiness::problems() ) : ?>
						<p><?php esc_html_e( 'Assistant connections are unavailable on this site. Contact your site administrator.', 'itc-abilities-mcp' ); ?></p>
					<?php else : ?>
						<?php AssistantGuide::setup(); ?>
					<?php endif; ?>
				</section>
				<?php if ( $assigned && ! AccountAccess::is_blocked( $id ) ) : ?>
					<section class="itc-mcp-card">
						<h2><?php esc_html_e( 'Your assigned abilities', 'itc-abilities-mcp' ); ?></h2>
						<p class="description"><?php esc_html_e( 'An individual connection can have fewer abilities. WordPress checks your permission when you use each one.', 'itc-abilities-mcp' ); ?></p>
						<ul>
						<?php
						foreach ( $assigned as $name ) :
							?>
							<li><?php echo esc_html( Activity::label( $name ) ); ?></li><?php endforeach; ?></ul>
					</section>
				<?php endif; ?>
				<section class="itc-mcp-card">
					<h2><?php esc_html_e( 'Your connected assistants', 'itc-abilities-mcp' ); ?></h2>
					<?php $items = Settings::connections( $id ); ?>
					<?php
					if ( ! $items ) :
						?>
						<p><?php esc_html_e( 'You have no assistant connections on this site.', 'itc-abilities-mcp' ); ?></p><?php endif; ?>
					<?php foreach ( $items as $item ) : ?>
						<details class="itc-mcp-connection">
							<summary><?php echo esc_html( $item['name'] . ' · ' . wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $item['created'] ) ); ?></summary>
							<p><?php echo esc_html( ConnectionPolicy::discovery_status( $id, $item['uuid'] ) ); ?></p>
							<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
								<input type="hidden" name="action" value="itc_abilities_mcp_disconnect_self">
								<input type="hidden" name="connection" value="<?php echo esc_attr( $item['uuid'] ); ?>">
								<?php wp_nonce_field( 'itc_abilities_mcp_disconnect_' . $item['uuid'] ); ?>
								<?php submit_button( __( 'Disconnect this assistant', 'itc-abilities-mcp' ), 'secondary', 'disconnect', false, array( 'id' => '' ) ); ?>
							</form>
						</details>
					<?php endforeach; ?>
				</section>
			</div>
		</div>
		<?php
	}

	/**
	 * Revoke one of the signed-in user's connections on this site.
	 */
	public static function disconnect(): void {
		$id   = get_current_user_id();
		$uuid = is_string( $_POST['connection'] ?? null ) ? sanitize_text_field( wp_unslash( $_POST['connection'] ) ) : '';
		if ( 'POST' !== Request::method() || ! current_user_can( 'read' ) || ! wp_is_uuid( $uuid ) ) {
			wp_die( esc_html__( 'Access denied.', 'itc-abilities-mcp' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'itc_abilities_mcp_disconnect_' . $uuid );
		if ( ! ConnectionPolicy::connection( $id, $uuid ) || true !== WP_Application_Passwords::delete_application_password( $id, $uuid ) ) {
			wp_die(
				esc_html__( 'This connection could not be disconnected.', 'itc-abilities-mcp' ),
				'',
				array(
					'response'  => 400,
					'back_link' => true,
				)
			);
		}
		Activity::access_change( 'disconnected', $id );
		wp_safe_redirect( add_query_arg( 'disconnected', '1', self::url() ) );
		exit;
	}
}
