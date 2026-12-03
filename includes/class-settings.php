<?php

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP_Application_Passwords;

final class Settings {
	private const USER_PAGE = 'itc-mcp-user';

	public static function register(): void {
		add_action( 'admin_menu', [ self::class, 'menu' ] );
		add_filter( 'manage_users_columns', [ self::class, 'user_columns' ] );
		add_filter( 'manage_users_custom_column', [ self::class, 'user_column' ], 10, 3 );
		add_filter( 'user_row_actions', [ self::class, 'user_actions' ], 10, 2 );
		add_action( 'admin_post_itc_abilities_mcp_user_policy', [ self::class, 'save_user_policy' ] );
		add_action( 'admin_post_itc_mcp_network_template', [ RoleTemplate::class, 'save_network_template' ] );
		add_action( 'admin_post_itc_abilities_mcp_role_policy', [ self::class, 'save_role_policy' ] );
		add_action( 'admin_enqueue_scripts', [ self::class, 'assets' ] );
		add_action( 'admin_post_itc_abilities_mcp_save', [ self::class, 'save' ] );
		add_action( 'admin_post_itc_abilities_mcp_account_access', [ self::class, 'save_account_access' ] );
		add_action( 'admin_post_itc_abilities_mcp_revoke_all', [ self::class, 'revoke_all' ] );
		if ( is_multisite() ) {
			add_action( 'added_user_meta', [ AccountAccess::class, 'forget_membership' ], 10, 3 );
			add_action( 'deleted_user_meta', [ AccountAccess::class, 'forget_membership' ], 10, 3 );
		}
		add_action( 'remove_user_from_blog', [ AccountAccess::class, 'leave_site' ], 10, 2 );
		add_action( 'wp_delete_application_password', [ self::class, 'remove_grant' ], 10, 2 );
	}

	public static function menu(): void {
		add_users_page( __( 'User MCP access', 'itc-abilities-mcp' ), __( 'User MCP access', 'itc-abilities-mcp' ), 'manage_options', self::USER_PAGE, [ self::class, 'render_user' ] );
		remove_submenu_page( 'users.php', self::USER_PAGE );
	}

	public static function assets( string $hook ): void {
		if ( '' === Admin::current_page() && 'users_page_' . self::USER_PAGE !== $hook ) {
			return;
		}
		$directory = dirname( __DIR__ );
		$root = $directory . '/itc-abilities-mcp.php';
		wp_enqueue_style( 'itc-abilities-mcp', plugins_url( 'assets/settings.css', $root ), [], (string) filemtime( $directory . '/assets/settings.css' ) );
		if ( in_array( Admin::current_page(), [ Admin::OVERVIEW, Admin::ROLES, Admin::ACTIVITY ], true ) ) {
			wp_enqueue_script( 'itc-abilities-mcp', plugins_url( 'assets/settings.js', $root ), [], (string) filemtime( $directory . '/assets/settings.js' ), true );
		}
	}

	public static function remove_grant( int $user_id, array $item ): void {
		$site_id = ClientRegistry::issuing_site( (string) ( $item['app_id'] ?? '' ) );
		if ( $site_id ) {
			delete_user_meta( $user_id, ConnectionPolicy::grant_key( $item['uuid'], $site_id ) );
			AccountAccess::remove_session( $user_id, $item['uuid'], $site_id );
		}
	}

	private static function account_id( array $input ): int {
		return isset( $input['user_id'] ) && is_scalar( $input['user_id'] ) ? absint( $input['user_id'] ) : get_current_user_id();
	}

	public static function revoke_all(): void {
		self::require_admin_post();
		check_admin_referer( 'itc_abilities_mcp_revoke_all' );
		if ( '1' !== ( $_POST['confirm'] ?? '' ) ) {
			wp_die( esc_html__( 'Confirm that you want to revoke all MCP connections.', 'itc-abilities-mcp' ), '', [ 'response' => 400 ] );
		}
		if ( ! AccountAccess::revoke_all() ) {
			wp_die( esc_html__( 'The connections could not be revoked.', 'itc-abilities-mcp' ), '', [ 'response' => 500 ] );
		}
		wp_safe_redirect( Admin::url( Admin::CONNECTIONS, [ 'revoked' => '1' ] ) );
		exit;
	}

	public static function user_url( int $user_id, array $args = [] ): string {
		return add_query_arg( [ 'page' => self::USER_PAGE, 'user_id' => $user_id ] + $args, admin_url( 'users.php' ) );
	}

	private static function role_url( array $args = [] ): string {
		return Admin::url( Admin::ROLES, $args );
	}

	public static function user_columns( array $columns ): array {
		if ( current_user_can( 'manage_options' ) ) {
			$columns['itc_mcp_access'] = __( 'MCP access', 'itc-abilities-mcp' );
		}
		return $columns;
	}

	public static function user_column( string $value, string $column, int $user_id ): string {
		if ( 'itc_mcp_access' !== $column || ! current_user_can( 'manage_options' ) ) {
			return $value;
		}
		$status = __( 'No connections', 'itc-abilities-mcp' );
		if ( AccountAccess::is_blocked( $user_id ) ) {
			$status = __( 'Blocked', 'itc-abilities-mcp' );
		} else {
			$connections = self::connections( $user_id );
			if ( $connections ) {
				$active = array_filter( $connections, static fn ( array $connection ): bool => (bool) AbilityAccess::connection_abilities( $user_id, $connection['uuid'] ) );
				$status = $active ? __( 'Connected', 'itc-abilities-mcp' ) : __( 'No abilities available', 'itc-abilities-mcp' );
			}
		}
		return '<a href="' . esc_url( self::user_url( $user_id ) ) . '">' . esc_html( $status ) . '</a>';
	}

	public static function user_actions( array $actions, \WP_User $user ): array {
		if ( current_user_can( 'manage_options' ) ) {
			$actions['itc_mcp_access'] = '<a href="' . esc_url( self::user_url( $user->ID ) ) . '">' . esc_html__( 'MCP access', 'itc-abilities-mcp' ) . '</a>';
		}
		return $actions;
	}

	public static function render_user(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$user = self::account( self::account_id( $_GET ) );
		if ( ! $user ) {
			wp_die( esc_html__( 'No user with that ID was found on this site.', 'itc-abilities-mcp' ), '', [ 'response' => 404 ] );
		}
		?>
		<div class="wrap itc-mcp-admin">
			<p><a href="<?php echo esc_url( admin_url( 'users.php' ) ); ?>"><?php esc_html_e( 'Back to Users', 'itc-abilities-mcp' ); ?></a></p>
			<h1><?php esc_html_e( 'MCP access', 'itc-abilities-mcp' ); ?></h1>
			<?php SiteContext::render(); ?>
			<p><strong><?php echo esc_html( $user->display_name ); ?></strong> · <?php echo esc_html( $user->user_login ); ?></p>
			<?php self::saved_notice(); ?>
			<div class="itc-mcp-stack">
				<section class="itc-mcp-card">
					<h2><?php esc_html_e( 'Connections', 'itc-abilities-mcp' ); ?></h2>
					<?php if ( AccountAccess::is_blocked( $user->ID ) ) : ?>
						<p><?php esc_html_e( 'This account is blocked from connecting.', 'itc-abilities-mcp' ); ?></p>
					<?php else : ?>
						<?php self::render_connections( $user->ID ); ?>
					<?php endif; ?>
				</section>
				<?php self::render_user_policy( $user ); ?>
				<section class="itc-mcp-card">
					<h2><?php esc_html_e( 'Account access', 'itc-abilities-mcp' ); ?></h2>
					<?php self::render_account( $user->ID ); ?>
				</section>
			</div>
		</div>
		<?php
	}

	private static function render_user_policy( \WP_User $user ): void {
		$override = AbilityAccess::user_override( $user->ID );
		$legacy = AbilityAccess::legacy_override( $user->ID );
		$effective = AbilityAccess::user_policy( $user->ID );
		$roles = wp_roles()->get_names();
		$role_labels = array_map( 'translate_user_role', array_intersect_key( $roles, array_flip( $user->roles ) ) );
		?>
		<section class="itc-mcp-card">
			<header class="itc-mcp-card-header">
				<h2><?php esc_html_e( 'User policy', 'itc-abilities-mcp' ); ?></h2>
				<a href="<?php echo esc_url( self::role_url() ); ?>"><?php esc_html_e( 'Role defaults', 'itc-abilities-mcp' ); ?></a>
			</header>
			<p><?php esc_html_e( 'This policy applies as soon as the user connects. Connection restrictions can limit which of these abilities a client can use.', 'itc-abilities-mcp' ); ?></p>
			<?php if ( null !== $legacy ) : ?>
				<p class="notice notice-warning inline"><?php esc_html_e( 'This override was saved before site memberships were tracked. Review its selections and save the user policy to restore access.', 'itc-abilities-mcp' ); ?></p>
			<?php endif; ?>
			<p><strong><?php echo null === $override ? esc_html__( 'Using role defaults', 'itc-abilities-mcp' ) : esc_html__( 'Using a user override', 'itc-abilities-mcp' ); ?></strong> · <?php echo esc_html( self::ability_count( count( $effective ) ) ); ?>
				<?php if ( $role_labels ) : ?> · <?php echo esc_html( implode( ', ', $role_labels ) ); ?><?php endif; ?>
			</p>
			<?php if ( $effective ) : ?>
				<ul class="itc-mcp-policy-summary">
					<?php foreach ( $effective as $name ) : ?>
						<?php $ability = wp_get_ability( $name ); ?>
						<li><?php echo esc_html( $ability->get_label() ); ?> <span class="description"><?php echo esc_html( self::ability_effect( $ability ) ); ?></span></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="itc_abilities_mcp_user_policy">
				<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $user->ID ); ?>">
				<?php wp_nonce_field( 'itc_mcp_user_policy_' . $user->ID ); ?>
				<fieldset class="itc-mcp-choices">
					<legend><?php esc_html_e( 'Policy source', 'itc-abilities-mcp' ); ?></legend>
					<label><input name="policy" type="radio" value="inherit" <?php checked( null === $override ); ?>> <?php esc_html_e( 'Use role defaults', 'itc-abilities-mcp' ); ?></label>
					<label><input name="policy" type="radio" value="override" <?php checked( null !== $override ); ?>> <?php esc_html_e( 'Choose abilities for this user', 'itc-abilities-mcp' ); ?></label>
				</fieldset>
				<div class="itc-mcp-custom-picks">
					<p class="description"><?php esc_html_e( 'An empty override removes access to all abilities for this user.', 'itc-abilities-mcp' ); ?></p>
					<?php self::render_ability_picker( $legacy ?? $effective ); ?>
				</div>
				<?php submit_button( __( 'Save user policy', 'itc-abilities-mcp' ), 'primary', 'submit', false ); ?>
			</form>
		</section>
		<?php
	}

	/** One role, ability by ability. Shown under the Roles table. */
	public static function render_role_access(): void {
		$roles = wp_roles()->get_names();
		$role  = self::selected_role( $_GET );
		$allowed = $role ? AbilityAccess::defaults( $role ) : [];
		?>
		<section class="itc-mcp-card" id="fine-tune">
			<h2><?php esc_html_e( 'Choose a WordPress role', 'itc-abilities-mcp' ); ?></h2>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="itc-mcp-actions">
				<input type="hidden" name="page" value="<?php echo esc_attr( Admin::ROLES ); ?>">
				<label for="itc-mcp-role"><?php esc_html_e( 'Role', 'itc-abilities-mcp' ); ?></label>
				<select name="role" id="itc-mcp-role" required>
					<option value=""><?php esc_html_e( 'Select a role', 'itc-abilities-mcp' ); ?></option>
					<?php foreach ( $roles as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $role, $key ); ?>><?php echo esc_html( translate_user_role( $label ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php submit_button( __( 'Show abilities', 'itc-abilities-mcp' ), 'secondary', '', false ); ?>
			</form>
			<?php if ( '' !== $role ) : ?>
				<?php RoleTemplate::network_form( $role ); ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="itc-mcp-policy-form" data-role-settings data-conflict="<?php esc_attr_e( 'The saved role changed in another session. Reload the page and review the current policy before saving.', 'itc-abilities-mcp' ); ?>" data-error="<?php esc_attr_e( 'Could not confirm the save. Your selections are still here.', 'itc-abilities-mcp' ); ?>">
					<input type="hidden" name="action" value="itc_abilities_mcp_role_policy">
					<input type="hidden" name="role" value="<?php echo esc_attr( $role ); ?>">
					<?php wp_nonce_field( 'itc_mcp_role_policy_' . $role ); ?>
					<input type="hidden" name="baseline" value="<?php echo esc_attr( self::role_baseline( $role ) ); ?>">
					<h3><?php echo esc_html( translate_user_role( $roles[ $role ] ) ); ?></h3>
					<p><?php esc_html_e( 'Choose the abilities this role can use on this site. WordPress also checks each person’s permissions.', 'itc-abilities-mcp' ); ?></p>
					<?php RoleTemplate::render( $role ); ?>
					<?php foreach ( Levels::groups() as $key => $group ) : ?>
						<details class="itc-mcp-card itc-mcp-ability-group" data-group="<?php echo esc_attr( $key ); ?>">
							<summary><strong><?php echo esc_html( $group['label'] ); ?></strong><span class="itc-mcp-toggle" aria-hidden="true"></span></summary>
							<?php foreach ( $group['abilities'] as $name => $ability ) : ?>
								<div class="itc-mcp-ability-row">
									<label><input type="checkbox" name="abilities[]" value="<?php echo esc_attr( $name ); ?>" <?php checked( in_array( $name, $allowed, true ) ); ?>> <?php echo esc_html( $ability->get_label() ); ?></label>
									<?php if ( '' !== trim( $ability->get_description() ) ) : ?>
										<details class="itc-mcp-ability-help">
											<summary><?php esc_html_e( 'Details', 'itc-abilities-mcp' ); ?><span class="screen-reader-text"> — <?php echo esc_html( $ability->get_label() ); ?></span></summary>
											<p class="description"><?php echo esc_html( $ability->get_description() ); ?></p>
										</details>
									<?php endif; ?>
								</div>
							<?php endforeach; ?>
						</details>
					<?php endforeach; ?>
					<?php if ( self::large_role( $role ) ) : ?>
						<p><label><input type="checkbox" name="confirm_large" value="1"> <?php esc_html_e( 'Confirm new access for this large role.', 'itc-abilities-mcp' ); ?></label></p>
					<?php endif; ?>
					<p hidden data-role-dirty><?php esc_html_e( 'There are unsaved role changes on this site.', 'itc-abilities-mcp' ); ?>
						<button type="button" class="button-link" data-role-discard><?php esc_html_e( 'Discard changes', 'itc-abilities-mcp' ); ?></button></p>
					<span role="status" data-save-status data-saved="<?php esc_attr_e( 'Role access saved.', 'itc-abilities-mcp' ); ?>"></span>
					<?php submit_button( sprintf( __( 'Save %s access', 'itc-abilities-mcp' ), translate_user_role( $roles[ $role ] ) ), 'primary', 'submit', false ); ?>
				</form>
			<?php endif; ?>
		</section>
		<?php
	}

	private static function selected_role( array $input ): string {
		$key = isset( $input['role'] ) && is_string( $input['role'] ) ? wp_unslash( $input['role'] ) : '';
		return wp_roles()->is_role( $key ) ? $key : '';
	}

	public static function ability_count( int $count ): string {
		/* translators: %s: number of MCP abilities. */
		return sprintf( _n( '%s ability', '%s abilities', $count, 'itc-abilities-mcp' ), number_format_i18n( $count ) );
	}

	private static function saved_notice(): void {
		if ( '1' === ( $_GET['saved'] ?? '' ) ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'MCP access settings saved.', 'itc-abilities-mcp' ) . '</p></div>';
		}
	}

	public static function save_user_policy(): void {
		self::require_admin_post();
		$user_id = self::account_id( $_POST );
		check_admin_referer( 'itc_mcp_user_policy_' . $user_id );
		$policy = $_POST['policy'] ?? '';
		if ( ! self::account( $user_id ) || ! in_array( $policy, [ 'inherit', 'override' ], true ) ) {
			wp_die( esc_html__( 'Choose a valid user policy.', 'itc-abilities-mcp' ), '', [ 'response' => 400 ] );
		}
		if ( 'inherit' === $policy ) {
			delete_user_meta( $user_id, AbilityAccess::override_key() );
		} elseif ( ! AbilityAccess::save_user_override( $user_id, self::submitted_abilities() ) ) {
			wp_die( esc_html__( 'The user policy could not be saved. Check that the person still has a role on this site.', 'itc-abilities-mcp' ), '', [ 'response' => 409 ] );
		}
		self::redirect_to_account( $user_id );
	}

	private static function large_role( string $role ): bool {
		return ( count_users()['avail_roles'][ $role ] ?? 0 ) > Admin::LARGE_ROLE;
	}

	private static function role_baseline( string $role ): string {
		return hash( 'sha256', wp_json_encode( RoleTemplate::document( $role ) ) );
	}

	public static function save_role_policy(): void {
		self::require_admin_post();
		$role = self::selected_role( $_POST );
		check_admin_referer( 'itc_mcp_role_policy_' . $role );
		if ( '' === $role ) {
			wp_die( esc_html__( 'Choose a valid WordPress role.', 'itc-abilities-mcp' ), '', [ 'response' => 400 ] );
		}
		if ( self::role_baseline( $role ) !== ( $_POST['baseline'] ?? '' ) ) {
			wp_die( esc_html__( 'The role changed. Reload the page to review the saved role before trying again.', 'itc-abilities-mcp' ), '', [ 'response' => 409, 'back_link' => true ] );
		}
		$abilities = self::submitted_abilities();
		if ( array_diff( $abilities, AbilityAccess::defaults( $role ) ) && self::large_role( $role ) && empty( $_POST['confirm_large'] ) ) {
			wp_die( esc_html__( 'Confirm new access for this large role.', 'itc-abilities-mcp' ), '', [ 'response' => 400, 'back_link' => true ] );
		}
		update_option( AbilityAccess::role_key( $role ), $abilities, false );
		Admin::mark_known( $abilities );
		wp_safe_redirect( self::role_url( [ 'role' => $role, 'saved' => '1' ] ) . '#fine-tune' );
		exit;
	}

	private static function submitted_abilities(): array {
		$names = isset( $_POST['abilities'] ) && is_array( $_POST['abilities'] ) ? wp_unslash( $_POST['abilities'] ) : [];
		return AbilityAccess::eligible_names( $names );
	}

	private static function account( int $user_id ): ?\WP_User {
		$user = $user_id ? get_userdata( $user_id ) : false;
		return $user && ( ! is_multisite() || is_user_member_of_blog( $user_id ) ) ? $user : null;
	}

	private static function render_account( int $user_id ): void {
		$blocked = AccountAccess::is_blocked( $user_id );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="itc_abilities_mcp_account_access">
			<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $user_id ); ?>">
			<input type="hidden" name="access" value="<?php echo esc_attr( $blocked ? 'unblock' : 'block' ); ?>">
			<?php wp_nonce_field( 'itc_abilities_mcp_account_' . $user_id ); ?>
			<p id="itc-mcp-account-help">
				<?php
				if ( $blocked ) {
					esc_html_e( 'MCP access is blocked for this user. Unblocking allows the user to connect again with their current policy.', 'itc-abilities-mcp' );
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

	private static function connections( int $user_id ): array {
		return array_filter(
			WP_Application_Passwords::get_user_application_passwords( $user_id ),
			static fn ( array $item ): bool => ConnectionPolicy::active_record( $user_id, $item )
		);
	}


	private static function render_connections( int $user_id ): void {
		$connections = self::connections( $user_id );
		if ( ! $connections ) {
			echo '<p>' . esc_html__( 'No browser connections for this user.', 'itc-abilities-mcp' ) . '</p>';
			return;
		}

		$policy = AbilityAccess::user_policy( $user_id );
		foreach ( $connections as $item ) {
			$uuid    = $item['uuid'];
			$allowed = AbilityAccess::connection_abilities( $user_id, $uuid );
			$mode = AbilityAccess::connection_mode( $user_id, $uuid );
			?>
			<details class="itc-mcp-connection" <?php echo 1 === count( $connections ) ? 'open' : ''; ?>>
			<summary>
				<span class="itc-mcp-summary-name"><strong><?php echo esc_html( $item['name'] ); ?></strong>
					<span class="description"><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $item['created'] ) . ' · ' . substr( $uuid, 0, 8 ) ); ?></span>
				</span>
				<span class="itc-mcp-badge"><?php echo esc_html( self::ability_count( count( $allowed ) ) ); ?></span>
			</summary>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="itc_abilities_mcp_save">
				<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $user_id ); ?>">
				<input type="hidden" name="connection" value="<?php echo esc_attr( $uuid ); ?>">
				<?php wp_nonce_field( 'itc_abilities_mcp_' . $uuid ); ?>
				<fieldset class="itc-mcp-choices">
					<legend><?php esc_html_e( 'Permission source', 'itc-abilities-mcp' ); ?></legend>
					<label><input type="radio" name="connection_policy" value="user-policy" <?php checked( 'custom' !== $mode ); ?>> <?php esc_html_e( 'Follow user policy', 'itc-abilities-mcp' ); ?></label>
					<label><input type="radio" name="connection_policy" value="custom" <?php checked( 'custom' === $mode ); ?>> <?php esc_html_e( 'Restrict this connection', 'itc-abilities-mcp' ); ?></label>
				</fieldset>
				<div class="itc-mcp-custom-picks"><?php self::render_ability_picker( $allowed, $policy ); ?></div>
				<p class="description itc-mcp-effective"><?php echo esc_html( self::ability_count( count( $policy ) ) ); ?> · <?php esc_html_e( 'Current user policy', 'itc-abilities-mcp' ); ?></p>

				<?php submit_button( __( 'Save connection access', 'itc-abilities-mcp' ), 'primary', 'save', false ); ?>
				<p><label><input type="checkbox" name="confirm_revoke" value="1"> <?php esc_html_e( 'Confirm that this connection should be revoked.', 'itc-abilities-mcp' ); ?></label></p>
				<?php submit_button( __( 'Revoke connection', 'itc-abilities-mcp' ), 'delete', 'revoke', false ); ?>
			</form>
			</details>
			<?php
		}
	}

	private static function render_ability_picker( array $allowed, ?array $available = null ): void {
		$abilities = function_exists( 'wp_get_abilities' ) ? array_filter( wp_get_abilities(), [ ConnectionPolicy::class, 'eligible' ] ) : [];
		if ( null !== $available ) {
			$abilities = array_intersect_key( $abilities, array_fill_keys( $available, true ) );
		}
		if ( ! $abilities ) {
			echo '<p class="description">' . esc_html__( 'No abilities to choose from.', 'itc-abilities-mcp' ) . '</p>';
			return;
		}
		ksort( $abilities );
		$groups = [];
		foreach ( $abilities as $name => $ability ) {
			$groups[ strstr( $name, '/', true ) ?: $name ][ $name ] = $ability;
		}
		?>
		<div class="itc-mcp-abilities">
				<?php foreach ( $groups as $namespace => $group ) : ?>
					<fieldset>
						<legend><strong><?php echo esc_html( $namespace ); ?></strong></legend>
						<?php foreach ( $group as $name => $ability ) : ?>
							<p><label><input type="checkbox" name="abilities[]" value="<?php echo esc_attr( $name ); ?>" <?php checked( in_array( $name, $allowed, true ) ); ?>>
								<?php echo esc_html( $ability->get_label() ); ?> · <?php echo esc_html( self::ability_effect( $ability ) ); ?> <code><?php echo esc_html( $name ); ?></code></label><br><?php echo esc_html( $ability->get_description() ); ?></p>
						<?php endforeach; ?>
					</fieldset>
				<?php endforeach; ?>
		</div>
		<?php
	}

	private static function ability_effect( \WP_Ability $ability ): string {
		$annotations = $ability->get_meta()['annotations'] ?? [];
		if ( true === ( $annotations['destructive'] ?? null ) ) {
			return __( 'Destructive', 'itc-abilities-mcp' );
		}
		if ( true === ( $annotations['readonly'] ?? null ) ) {
			return __( 'Read-only', 'itc-abilities-mcp' );
		}
		return false === ( $annotations['destructive'] ?? null )
			? __( 'Writes data', 'itc-abilities-mcp' )
			: __( 'Review behavior', 'itc-abilities-mcp' );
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
			if ( '1' === ( $_POST['edit_site_preference'] ?? '' ) && ! Readiness::problems() ) {
				update_option( ConnectionPolicy::ENABLED, isset( $_POST['enabled'] ), false );
			}
			update_option( DraftAbilities::OPTION, isset( $_POST['content_drafts'] ), false );
			wp_safe_redirect( Admin::url( Admin::OVERVIEW, [ 'saved' => '1' ] ) );
			exit;
		} else {
			check_admin_referer( 'itc_abilities_mcp_' . $uuid );
			if ( ! self::account( $user_id ) || ! wp_is_uuid( $uuid ) || null === ConnectionPolicy::connection( $user_id, $uuid ) ) {
				wp_die( esc_html__( 'This connection no longer exists.', 'itc-abilities-mcp' ), '', [ 'response' => 404 ] );
			}
			if ( isset( $_POST['revoke'] ) ) {
				if ( '1' !== ( $_POST['confirm_revoke'] ?? '' ) ) {
					wp_die( esc_html__( 'Confirm that you want to revoke this connection.', 'itc-abilities-mcp' ), '', [ 'response' => 400, 'back_link' => true ] );
				}
				$result = WP_Application_Passwords::delete_application_password( $user_id, $uuid );
				if ( is_wp_error( $result ) ) {
					wp_die( esc_html( $result->get_error_message() ) );
				}
			} else {
				$policy = $_POST['connection_policy'] ?? 'custom';
				if ( ! in_array( $policy, [ 'custom', AbilityAccess::FOLLOW_POLICY ], true ) ) {
					wp_die( esc_html__( 'Choose a valid permission source.', 'itc-abilities-mcp' ), '', [ 'response' => 400 ] );
				}
				$grant = AbilityAccess::FOLLOW_POLICY === $policy
					? AbilityAccess::FOLLOW_POLICY
					: array_values( array_intersect( self::submitted_abilities(), AbilityAccess::user_policy( $user_id ) ) );
				update_user_meta( $user_id, ConnectionPolicy::grant_key( $uuid ), $grant );
			}
		}
		self::redirect_to_account( $user_id );
	}

	private static function redirect_to_account( int $user_id ): never {
		wp_safe_redirect( self::user_url( $user_id, [ 'saved' => '1' ] ) );
		exit;
	}
}
