<?php

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP_Application_Passwords;

final class Settings {
	private const PAGE = 'itc-abilities-mcp';

	public static function register(): void {
		add_action( 'admin_menu', [ self::class, 'menu' ] );
		add_action( 'admin_post_itc_abilities_mcp_save', [ self::class, 'save' ] );
		add_action( 'admin_post_itc_abilities_mcp_account_access', [ self::class, 'save_account_access' ] );
		add_action( 'wp_delete_application_password', [ self::class, 'remove_grant' ], 10, 2 );
	}

	public static function menu(): void {
		add_options_page( 'ITC Abilities MCP', 'ITC Abilities MCP', 'manage_options', self::PAGE, [ self::class, 'render' ] );
	}

	public static function remove_grant( int $user_id, array $item ): void {
		delete_user_meta( $user_id, ConnectionPolicy::grant_key( $item['uuid'] ) );
		AccountAccess::remove_session( $user_id, $item['uuid'] );
	}

	private static function account_id( array $input ): int {
		return isset( $input['user_id'] ) && is_scalar( $input['user_id'] ) ? absint( $input['user_id'] ) : get_current_user_id();
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$user_id   = self::account_id( $_GET ); // Read-only account selector.
		$connected = (bool) get_option( ConnectionPolicy::ENABLED );
		$ready      = ConnectionPolicy::dependencies_available() && is_ssl();
		?>
		<div class="wrap">
			<h1>ITC Abilities MCP</h1>
			<p><?php esc_html_e( 'Connect a supported MCP client with browser approval. Select abilities for each connection below.', 'itc-abilities-mcp' ); ?></p>
			<?php if ( ! $ready ) : ?>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'HTTPS, the active MCP Adapter plugin and the Composer dependencies are required.', 'itc-abilities-mcp' ); ?></p></div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="itc_abilities_mcp_save">
				<?php wp_nonce_field( 'itc_abilities_mcp_toggle' ); ?>
				<p><label><input type="checkbox" name="enabled" value="1" <?php checked( $connected ); disabled( ! $ready ); ?>> <?php esc_html_e( 'Enable browser connections', 'itc-abilities-mcp' ); ?></label></p>
				<?php submit_button(); ?>
			</form>
			<?php if ( $connected && $ready ) : ?>
				<p><label for="itc-ability-url"><?php esc_html_e( 'MCP URL', 'itc-abilities-mcp' ); ?></label><br>
					<input type="url" id="itc-ability-url" class="large-text code" readonly value="<?php echo esc_url( ConnectionPolicy::endpoint() ); ?>">
				</p>
			<?php endif; ?>
			<h2><?php esc_html_e( 'Connections', 'itc-abilities-mcp' ); ?></h2>
			<form method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
				<label for="itc-mcp-user"><?php esc_html_e( 'WordPress user ID', 'itc-abilities-mcp' ); ?></label>
				<input type="number" id="itc-mcp-user" name="user_id" min="1" value="<?php echo esc_attr( (string) $user_id ); ?>">
				<?php submit_button( __( 'Show connections', 'itc-abilities-mcp' ), 'secondary', '', false ); ?>
			</form>
			<?php self::render_account( $user_id ); ?>
		</div>
		<?php
	}

	private static function account( int $user_id ): ?\WP_User {
		$user = $user_id ? get_userdata( $user_id ) : false;
		return $user && ( ! is_multisite() || is_user_member_of_blog( $user_id ) ) ? $user : null;
	}

	private static function render_account( int $user_id ): void {
		$user = self::account( $user_id );
		if ( ! $user ) {
			echo '<p>' . esc_html__( 'No user with that ID was found on this site.', 'itc-abilities-mcp' ) . '</p>';
			return;
		}

		$blocked = AccountAccess::is_blocked( $user_id );
		?>
		<h3><?php echo esc_html( $user->user_login ); ?></h3>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="itc_abilities_mcp_account_access">
			<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $user_id ); ?>">
			<input type="hidden" name="access" value="<?php echo esc_attr( $blocked ? 'unblock' : 'block' ); ?>">
			<?php wp_nonce_field( 'itc_abilities_mcp_account_' . $user_id ); ?>
			<p id="itc-mcp-account-help">
				<?php
				if ( $blocked ) {
					esc_html_e( 'MCP access is blocked for this user. Unblocking allows a new connection that needs fresh approval.', 'itc-abilities-mcp' );
				} else {
					esc_html_e( 'Blocking ends this user’s MCP connections on this site and prevents new ones. The user can still sign in to WordPress.', 'itc-abilities-mcp' );
				}
				?>
			</p>
			<?php
			submit_button(
				$blocked ? __( 'Unblock MCP access', 'itc-abilities-mcp' ) : __( 'Block MCP access', 'itc-abilities-mcp' ),
				$blocked ? 'secondary' : 'delete',
				'submit',
				false,
				[ 'aria-describedby' => 'itc-mcp-account-help' ]
			);
			?>
		</form>
		<?php
		if ( ! $blocked ) {
			self::render_connections( $user_id );
		}
	}

	public static function save_account_access(): void {
		self::require_admin_post();
		$user_id = self::account_id( $_POST );
		check_admin_referer( 'itc_abilities_mcp_account_' . $user_id );
		$access = $_POST['access'] ?? '';
		if ( ! self::account( $user_id ) || ! in_array( $access, [ 'block', 'unblock' ], true ) ) {
			wp_die( esc_html__( 'Choose a valid user and access action.', 'itc-abilities-mcp' ), '', [ 'response' => 400 ] );
		}
		if ( ! AccountAccess::set_blocked( $user_id, 'block' === $access ) ) {
			wp_die( esc_html__( 'MCP access could not be updated.', 'itc-abilities-mcp' ), '', [ 'response' => 500 ] );
		}
		self::redirect_to_account( $user_id );
	}

	private static function render_connections( int $user_id ): void {
		$connections = array_filter(
			WP_Application_Passwords::get_user_application_passwords( $user_id ),
			static fn ( array $item ): bool => null !== ConnectionPolicy::connection( $user_id, $item['uuid'] )
		);
		if ( ! $connections ) {
			echo '<p>' . esc_html__( 'No browser connections for this user.', 'itc-abilities-mcp' ) . '</p>';
			return;
		}
		$abilities = function_exists( 'wp_get_abilities' ) ? array_filter( wp_get_abilities(), [ ConnectionPolicy::class, 'eligible' ] ) : [];
		ksort( $abilities );
		foreach ( $connections as $item ) {
			$uuid    = $item['uuid'];
			$allowed = (array) get_user_meta( $user_id, ConnectionPolicy::grant_key( $uuid ), true );
			?>
			<h3><?php echo esc_html( $item['name'] ); ?></h3>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="itc_abilities_mcp_save">
				<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $user_id ); ?>">
				<input type="hidden" name="connection" value="<?php echo esc_attr( $uuid ); ?>">
				<?php wp_nonce_field( 'itc_abilities_mcp_' . $uuid ); ?>
				<fieldset>
					<legend><?php esc_html_e( 'Allowed abilities', 'itc-abilities-mcp' ); ?></legend>
					<?php foreach ( $abilities as $name => $ability ) : ?>
						<p><label><input type="checkbox" name="abilities[]" value="<?php echo esc_attr( $name ); ?>" <?php checked( in_array( $name, $allowed, true ) ); ?>>
							<?php echo esc_html( $ability->get_label() ); ?> <code><?php echo esc_html( $name ); ?></code></label></p>
					<?php endforeach; ?>
				</fieldset>
				<?php submit_button( __( 'Save abilities', 'itc-abilities-mcp' ), 'primary', 'save', false ); ?>
				<?php submit_button( __( 'Revoke connection', 'itc-abilities-mcp' ), 'delete', 'revoke', false ); ?>
			</form>
			<?php
		}
	}

	private static function require_admin_post(): void {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'Access denied.', 'itc-abilities-mcp' ), '', [ 'response' => 403 ] );
		}
	}

	public static function save(): void {
		self::require_admin_post();
		$user_id = self::account_id( $_POST );
		$uuid    = isset( $_POST['connection'] ) && is_string( $_POST['connection'] ) ? wp_unslash( $_POST['connection'] ) : '';
		if ( '' === $uuid ) {
			check_admin_referer( 'itc_abilities_mcp_toggle' );
			update_option( ConnectionPolicy::ENABLED, isset( $_POST['enabled'] ) && is_ssl() && ConnectionPolicy::dependencies_available(), false );
		} else {
			check_admin_referer( 'itc_abilities_mcp_' . $uuid );
			if ( ! wp_is_uuid( $uuid ) || null === ConnectionPolicy::connection( $user_id, $uuid ) ) {
				wp_die( esc_html__( 'This connection no longer exists.', 'itc-abilities-mcp' ), '', [ 'response' => 404 ] );
			}
			if ( isset( $_POST['revoke'] ) ) {
				$result = WP_Application_Passwords::delete_application_password( $user_id, $uuid );
				if ( is_wp_error( $result ) ) {
					wp_die( esc_html( $result->get_error_message() ) );
				}
			} else {
				$selected = isset( $_POST['abilities'] ) && is_array( $_POST['abilities'] ) ? wp_unslash( $_POST['abilities'] ) : [];
				$eligible = function_exists( 'wp_get_abilities' ) ? array_filter( wp_get_abilities(), [ ConnectionPolicy::class, 'eligible' ] ) : [];
				$allowed  = array_intersect( array_keys( $eligible ), array_filter( $selected, 'is_string' ) );
				update_user_meta( $user_id, ConnectionPolicy::grant_key( $uuid ), array_values( $allowed ) );
			}
		}
		self::redirect_to_account( $user_id );
	}

	private static function redirect_to_account( int $user_id ): never {
		wp_safe_redirect( add_query_arg( [ 'page' => self::PAGE, 'user_id' => $user_id ], admin_url( 'options-general.php' ) ) );
		exit;
	}
}
