<?php
/**
 * Manage individual account access and role grants.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP_Application_Passwords;

/**
 * Manage individual account access and role grants.
 */
final class Settings {
	private const USER_PAGE = 'itcabmc-user';

	/**
	 * Register the WordPress hooks for settings.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'load-users_page_' . self::USER_PAGE, array( self::class, 'user_screen_title' ) );
		add_filter( 'manage_users_columns', array( self::class, 'user_columns' ) );
		add_filter( 'manage_users_custom_column', array( self::class, 'user_column' ), 10, 3 );
		add_filter( 'user_row_actions', array( self::class, 'user_actions' ), 10, 2 );
		add_action( 'admin_post_itcabmc_user_policy', array( self::class, 'save_user_policy' ) );
		add_action( 'admin_post_itcabmc_network_template', array( RoleTemplate::class, 'save_network_template' ) );
		add_action( 'admin_post_itcabmc_role_policy', array( self::class, 'save_role_policy' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_post_itcabmc_save', array( self::class, 'save' ) );
		add_action( 'admin_post_itcabmc_account_access', array( self::class, 'save_account_access' ) );
		add_action( 'admin_post_itcabmc_revoke_all', array( self::class, 'revoke_all' ) );
		if ( is_multisite() ) {
			add_action( 'added_user_meta', array( AccountAccess::class, 'forget_membership' ), 10, 3 );
			add_action( 'deleted_user_meta', array( AccountAccess::class, 'forget_membership' ), 10, 3 );
			add_action( 'remove_user_from_blog', array( AccountAccess::class, 'leave_site' ), 10, 2 );
		} else {
			add_action( 'delete_user', array( AccountAccess::class, 'before_user_deletion' ) );
			add_action( 'deleted_user', array( AccountAccess::class, 'user_deleted' ) );
		}
		add_action( 'wp_delete_application_password', array( self::class, 'remove_grant' ), 10, 2 );
	}

	/**
	 * Register the screen with the WordPress admin menu.
	 */
	public static function menu(): void {
		add_users_page( __( 'User MCP access', 'itc-abilities-mcp' ), __( 'User MCP access', 'itc-abilities-mcp' ), 'manage_options', self::USER_PAGE, array( self::class, 'render_user' ) );
		remove_submenu_page( 'users.php', self::USER_PAGE );
	}

	/**
	 * Supply the title for the hidden individual access screen.
	 */
	public static function user_screen_title(): void {
		// The Users submenu entry is hidden, so core cannot recover its page title.
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Core reads this global during load of the hidden Users screen.
		$GLOBALS['title'] = __( 'User MCP access', 'itc-abilities-mcp' );
	}

	/**
	 * Enqueue the connector assets on its administration screens.
	 *
	 * @param string $hook WordPress screen hook suffix.
	 */
	public static function assets( string $hook ): void {
		$personal = PersonalAccess::is_screen( $hook );
		if ( ! $personal && '' === Admin::current_page() && 'users_page_' . self::USER_PAGE !== $hook ) {
			return;
		}
		$directory = dirname( __DIR__ );
		$root      = $directory . '/itc-abilities-mcp.php';
		wp_enqueue_style( 'itcabmc-admin', plugins_url( 'assets/settings.css', $root ), array(), (string) filemtime( $directory . '/assets/settings.css' ) );
		if ( $personal || 'users_page_' . self::USER_PAGE === $hook || in_array( Admin::current_page(), array( Admin::OVERVIEW, Admin::CONNECTIONS, Admin::ROLES, Admin::ACTIVITY, Admin::SETTINGS ), true ) ) {
			wp_enqueue_script( 'itcabmc-admin', plugins_url( 'assets/settings.js', $root ), array(), (string) filemtime( $directory . '/assets/settings.js' ), true );
		}
	}

	/**
	 * Remove the connector grant when WordPress deletes its credential.
	 *
	 * @param int   $user_id WordPress user ID.
	 * @param array $item WordPress credential record.
	 */
	public static function remove_grant( int $user_id, array $item ): void {
		$site_id = ClientRegistry::issuing_site( (string) ( $item['app_id'] ?? '' ) );
		if ( $site_id ) {
			delete_user_meta( $user_id, ConnectionPolicy::grant_key( $item['uuid'], $site_id ) );
			delete_user_meta( $user_id, ConnectionPolicy::discovery_key( $item['uuid'], $site_id ) );
			AccountAccess::remove_session( $user_id, $item['uuid'], $site_id );
		}
	}


	/**
	 * Revoke the connector credentials issued by this site.
	 */
	public static function revoke_all(): void {
		self::require_admin_post();
		check_admin_referer( 'itcabmc_revoke_all' );
		if ( '1' !== Request::field( 'confirm' ) ) {
			wp_die( esc_html__( 'Confirm that you want to revoke all MCP connections.', 'itc-abilities-mcp' ), '', array( 'response' => 400 ) );
		}
		if ( ! AccountAccess::revoke_all() ) {
			wp_die( esc_html__( 'The connections could not be revoked.', 'itc-abilities-mcp' ), '', array( 'response' => 500 ) );
		}
		Activity::access_change( 'ended_all' );
		wp_safe_redirect( self::ended_url( Admin::url( Admin::CONNECTIONS ), '' ) );
		exit;
	}

	/**
	 * Bind the return notice to the current session and site without exposing a credential ID.
	 *
	 * @param string $url  Local destination after successful removal.
	 * @param string $uuid Removed connection, or empty for a site-wide disconnect.
	 */
	public static function ended_url( string $url, string $uuid ): string {
		$key = '' === $uuid ? 'all' : wp_hash( $uuid );
		return add_query_arg(
			array(
				'ended'     => $key,
				'end_check' => wp_create_nonce( 'itcabmc_ended_' . get_current_blog_id() . '_' . $key ),
			),
			$url
		);
	}

	/**
	 * Confirm against the refreshed connection list. A query flag alone proves nothing.
	 *
	 * @param array $items Current connections on the screen.
	 */
	public static function ended_notice( array $items ): void {
		$key = Request::query( 'ended' );
		if ( ! $key || ! wp_verify_nonce( Request::query( 'end_check' ), 'itcabmc_ended_' . get_current_blog_id() . '_' . $key ) ) {
			return;
		}
		foreach ( $items as $item ) {
			if ( 'all' === $key || wp_hash( $item['uuid'] ) === $key ) {
				return;
			}
		}
		?>
		<div class="notice notice-success inline" role="status">
			<p><strong><?php echo 'all' === $key ? esc_html__( 'All connections on this site were ended.', 'itc-abilities-mcp' ) : esc_html__( 'Connection ended on this site.', 'itc-abilities-mcp' ); ?></strong>
				<?php esc_html_e( 'Refresh the tool list in the disconnected app. The old session should ask you to sign in again. Cancel to stay disconnected.', 'itc-abilities-mcp' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Build the administration URL for one user's MCP access.
	 *
	 * @param int   $user_id WordPress user ID.
	 * @param array $args Arguments supplied by the caller.
	 */
	public static function user_url( int $user_id, array $args = array() ): string {
		return add_query_arg(
			array(
				'page'    => self::USER_PAGE,
				'user_id' => $user_id,
			) + $args,
			admin_url( 'users.php' )
		);
	}

	/**
	 * Build the URL for the site's role policy editor.
	 *
	 * @param array $args Arguments supplied by the caller.
	 */
	private static function role_url( array $args = array() ): string {
		return Admin::url( Admin::ROLES, $args );
	}

	/**
	 * Add an MCP access column to the Users table.
	 *
	 * @param array $columns Existing administration table columns.
	 */
	public static function user_columns( array $columns ): array {
		if ( current_user_can( 'manage_options' ) ) {
			$columns['itcabmc_access'] = __( 'MCP access', 'itc-abilities-mcp' );
		}
		return $columns;
	}

	/**
	 * Render the MCP access summary for a user.
	 *
	 * @param string $value Value.
	 * @param string $column Column.
	 * @param int    $user_id WordPress user ID.
	 */
	public static function user_column( string $value, string $column, int $user_id ): string {
		if ( 'itcabmc_access' !== $column || ! current_user_can( 'manage_options' ) ) {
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

	/**
	 * Add the access editor to the user's row actions.
	 *
	 * @param array    $actions Actions.
	 * @param \WP_User $user WordPress user record.
	 */
	public static function user_actions( array $actions, \WP_User $user ): array {
		if ( current_user_can( 'manage_options' ) ) {
			$actions['itcabmc_access'] = '<a href="' . esc_url( self::user_url( $user->ID ) ) . '">' . esc_html__( 'MCP access', 'itc-abilities-mcp' ) . '</a>';
		}
		return $actions;
	}

	/**
	 * Show the selected user's effective access and connections.
	 */
	public static function render_user(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$user = self::account( absint( Request::query( 'user_id', (string) get_current_user_id() ) ) );
		if ( ! $user ) {
			wp_die( esc_html__( 'No user with that ID was found on this site.', 'itc-abilities-mcp' ), '', array( 'response' => 404 ) );
		}
		?>
		<div class="wrap itcabmc-admin itcabmc-user" data-user-access>
			<p><a href="<?php echo esc_url( admin_url( 'users.php' ) ); ?>"><?php esc_html_e( 'Back to Users', 'itc-abilities-mcp' ); ?></a></p>
			<h1><?php printf( /* translators: %s: WordPress display name. */ esc_html__( 'MCP access for %s', 'itc-abilities-mcp' ), esc_html( $user->display_name ) ); ?></h1>
			<?php SiteContext::render(); ?>
			<?php if ( $user->display_name !== $user->user_login ) : ?>
				<p class="description"><?php esc_html_e( 'Username', 'itc-abilities-mcp' ); ?> <code><?php echo esc_html( $user->user_login ); ?></code></p>
			<?php endif; ?>
			<?php if ( AccountAccess::is_blocked( $user->ID ) ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'MCP access is blocked for this user. Previous connections have ended. Unblocking allows a new sign-in with the saved abilities.', 'itc-abilities-mcp' ); ?> <a href="#itcabmc-account"><?php esc_html_e( 'Manage account access', 'itc-abilities-mcp' ); ?></a></p></div>
			<?php endif; ?>
			<?php self::saved_notice(); ?>
			<?php if ( Activity::settings()['log'] ) : ?>
				<p><a href="<?php echo esc_url( Admin::url( Admin::ACTIVITY, array( 'person' => $user->ID ) ) ); ?>"><?php esc_html_e( 'View activity for this person', 'itc-abilities-mcp' ); ?></a></p>
			<?php endif; ?>
			<div class="itcabmc-stack">
				<?php self::render_user_policy( $user ); ?>
				<?php if ( current_user_can( 'edit_user', $user->ID ) ) : ?>
					<p><a href="<?php echo esc_url( Admin::url( AdapterScreen::PAGE, array( 'adapter_user' => $user->ID ) ) ); ?>"><?php esc_html_e( 'Review default server limits for this user', 'itc-abilities-mcp' ); ?></a></p>
				<?php endif; ?>
				<section class="itcabmc-card" id="itcabmc-connections">
					<h2><?php esc_html_e( 'Connections', 'itc-abilities-mcp' ); ?></h2>
					<?php if ( AccountAccess::is_blocked( $user->ID ) ) : ?>
						<p><?php esc_html_e( 'This account is blocked from connecting.', 'itc-abilities-mcp' ); ?></p>
					<?php else : ?>
						<?php self::render_connections( $user->ID ); ?>
					<?php endif; ?>
				</section>
				<section class="itcabmc-card" id="itcabmc-account">
					<h2><?php esc_html_e( 'Account access', 'itc-abilities-mcp' ); ?></h2>
					<?php self::render_account( $user->ID ); ?>
				</section>
			</div>
		</div>
		<?php
	}

	/**
	 * Render inheritance and custom access controls for the user.
	 *
	 * @param \WP_User $user WordPress user record.
	 */
	private static function render_user_policy( \WP_User $user ): void {
		$override  = AbilityAccess::user_override( $user->ID );
		$legacy    = AbilityAccess::legacy_override( $user->ID );
		$inherited = AbilityAccess::role_defaults( $user->roles );
		$roles     = array_intersect_key( wp_roles()->get_names(), array_flip( $user->roles ) );
		?>
		<section class="itcabmc-card">
			<h2><?php esc_html_e( 'User abilities', 'itc-abilities-mcp' ); ?></h2>
			<p><?php esc_html_e( 'Choose what assistants can do for this person on this site. WordPress checks their permissions on every request.', 'itc-abilities-mcp' ); ?></p>
			<?php if ( $roles ) : ?>
				<p class="itcabmc-role-links"><?php esc_html_e( 'Role settings', 'itc-abilities-mcp' ); ?>
					<?php foreach ( $roles as $key => $label ) : ?>
						<a href="<?php echo esc_url( self::role_url( array( 'role' => $key ) ) . '#fine-tune' ); ?>"><?php echo esc_html( translate_user_role( $label ) ); ?></a>
					<?php endforeach; ?>
				</p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="itcabmc-user-abilities" data-access-editor="user"
				data-storage="<?php echo esc_attr( self::storage_message( false ) ); ?>"
				data-error="<?php esc_attr_e( 'Could not confirm all permission changes. Reload and verify access before trying again.', 'itc-abilities-mcp' ); ?>"
				data-conflict="<?php esc_attr_e( 'Access changed since you opened this page. Reload and review the current settings before saving.', 'itc-abilities-mcp' ); ?>"
				data-connection-draft="<?php esc_attr_e( 'Save or discard the pending connection changes below before saving user access.', 'itc-abilities-mcp' ); ?>">
				<input type="hidden" name="action" value="itcabmc_user_policy">
				<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $user->ID ); ?>">
				<input type="hidden" name="baseline" value="<?php echo esc_attr( self::access_baseline( $user->ID, $inherited, $override, $legacy, self::adapter_state( $user ) ) ); ?>">
				<?php self::user_form_nonce( 'itcabmc_user_policy_' . $user->ID ); ?>
				<?php self::storage_notice( false ); ?>
				<?php if ( null !== $legacy ) : ?>
					<p class="notice notice-warning inline"><?php esc_html_e( 'This override was saved before site memberships were tracked. Review its selections and save user access to restore it.', 'itc-abilities-mcp' ); ?></p>
				<?php endif; ?>
				<fieldset class="itcabmc-choices">
					<legend><?php esc_html_e( 'How should this user get abilities?', 'itc-abilities-mcp' ); ?></legend>
					<label><input name="policy" type="radio" value="inherit" <?php checked( null === $override ); ?>> <?php esc_html_e( 'Use role defaults', 'itc-abilities-mcp' ); ?></label>
					<label><input name="policy" type="radio" value="override" <?php checked( null !== $override ); ?>> <?php esc_html_e( 'Choose abilities for this user', 'itc-abilities-mcp' ); ?></label>
				</fieldset>
				<div class="itcabmc-effective">
					<?php if ( AdapterLimits::personal( $user->ID ) ) : ?>
						<p class="notice notice-warning inline"><?php esc_html_e( 'Saving role defaults also clears this person’s tool blocks on the default MCP Adapter server. Tools allowed by the site and their roles may become available again.', 'itc-abilities-mcp' ); ?></p>
					<?php endif; ?>
					<?php if ( $inherited ) : ?>
						<p class="description"><?php printf( /* translators: %s: number of abilities. */ esc_html( _n( '%s ability from this user’s roles.', '%s abilities from this user’s roles.', count( $inherited ), 'itc-abilities-mcp' ) ), esc_html( number_format_i18n( count( $inherited ) ) ) ); ?></p>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'This user’s roles currently grant no ITC sign-in abilities.', 'itc-abilities-mcp' ); ?></p>
					<?php endif; ?>
					<?php AbilityPicker::render( 'user-roles', array(), $inherited, true, self::adapter_state( $user, true ), $user ); ?>
				</div>
				<div class="itcabmc-custom-picks">
					<p class="description"><?php esc_html_e( 'These selections replace role defaults for this person. Leave all abilities unchecked to grant none.', 'itc-abilities-mcp' ); ?></p>
					<?php AbilityPicker::render( 'user-override', $legacy ?? $override ?? $inherited, null, false, self::adapter_state( $user ), $user ); ?>
				</div>
				<?php self::access_actions( __( 'Save user access', 'itc-abilities-mcp' ), __( 'User access saved.', 'itc-abilities-mcp' ) ); ?>
				<p hidden data-connection-review><a href="#itcabmc-connections"><?php esc_html_e( 'Review connection changes', 'itc-abilities-mcp' ); ?></a></p>
			</form>
		</section>
		<?php
	}

	/**
	 * One role, ability by ability. Shown under the Roles table.
	 */
	public static function render_role_access(): void {
		$roles   = wp_roles()->get_names();
		$role    = self::selected_role( Request::query( 'role' ) );
		$allowed = $role ? AbilityAccess::defaults( $role ) : array();
		?>
		<section class="itcabmc-card" id="fine-tune">
			<h2><?php esc_html_e( 'Choose a WordPress role', 'itc-abilities-mcp' ); ?></h2>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="itcabmc-actions">
				<input type="hidden" name="page" value="<?php echo esc_attr( Admin::ROLES ); ?>">
				<label for="itcabmc-role"><?php esc_html_e( 'Role', 'itc-abilities-mcp' ); ?></label>
				<select name="role" id="itcabmc-role" required>
					<option value=""><?php esc_html_e( 'Select a role', 'itc-abilities-mcp' ); ?></option>
					<?php foreach ( $roles as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $role, $key ); ?>><?php echo esc_html( translate_user_role( $label ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php submit_button( __( 'Show abilities', 'itc-abilities-mcp' ), 'secondary', '', false ); ?>
			</form>
			<?php if ( '' !== $role ) : ?>
				<?php RoleTemplate::network_form( $role ); ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="itcabmc-policy-form" id="itcabmc-role-abilities" data-access-editor="role" data-role-settings
					data-storage="<?php echo esc_attr( self::storage_message( true ) ); ?>"
					data-conflict="<?php esc_attr_e( 'The saved role changed in another session. Reload the page and review the current policy before saving.', 'itc-abilities-mcp' ); ?>"
					data-error="<?php esc_attr_e( 'Could not confirm all permission changes. Reload and verify access before trying again.', 'itc-abilities-mcp' ); ?>">
					<?php self::storage_notice( true ); ?>
					<input type="hidden" name="action" value="itcabmc_role_policy">
					<input type="hidden" name="role" value="<?php echo esc_attr( $role ); ?>">
					<?php wp_nonce_field( 'itcabmc_role_policy_' . $role ); ?>
					<input type="hidden" name="baseline" value="<?php echo esc_attr( self::role_baseline( $role ) ); ?>">
					<h3><?php echo esc_html( translate_user_role( $roles[ $role ] ) ); ?></h3>
					<p><?php esc_html_e( 'Choose the abilities this role can use on this site. WordPress also checks each person’s permissions.', 'itc-abilities-mcp' ); ?></p>
					<?php AssistantGuide::role_endpoints( $role, $allowed ); ?>
					<?php RoleTemplate::render( $role ); ?>
					<?php AbilityPicker::render( 'role-abilities', $allowed, null, false, self::adapter_state( $role ), get_role( $role ) ); ?>
					<?php if ( self::large_role( $role ) ) : ?>
						<p><label><input type="checkbox" name="confirm_large" value="1"> <?php esc_html_e( 'Confirm new access for this large role.', 'itc-abilities-mcp' ); ?></label></p>
					<?php endif; ?>
					<?php self::access_actions( sprintf( /* translators: %s: WordPress role. */ __( 'Save %s access', 'itc-abilities-mcp' ), translate_user_role( $roles[ $role ] ) ), __( 'Role access saved.', 'itc-abilities-mcp' ) ); ?>
				</form>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Return a registered role key or an empty string.
	 *
	 * @param string $key Lookup key.
	 */
	private static function selected_role( string $key ): string {
		return wp_roles()->is_role( $key ) ? $key : '';
	}

	/**
	 * Format the translated number of abilities.
	 *
	 * @param int $count Count.
	 */
	public static function ability_count( int $count ): string {
		/* translators: %s: number of MCP abilities. */
		return sprintf( _n( '%s ability', '%s abilities', $count, 'itc-abilities-mcp' ), number_format_i18n( $count ) );
	}

	/**
	 * Display the save control and its status message.
	 *
	 * @param string $label Human-readable label.
	 * @param string $saved Saved.
	 * @param string $style Style.
	 */
	private static function access_actions( string $label, string $saved, string $style = 'primary' ): void {
		?>
		<p hidden data-access-dirty><?php esc_html_e( 'Unsaved changes.', 'itc-abilities-mcp' ); ?>
			<button type="button" class="button-link" data-access-discard><?php esc_html_e( 'Discard changes', 'itc-abilities-mcp' ); ?></button></p>
		<div class="itcabmc-actions">
			<?php submit_button( $label, $style, '', false, array( 'data-access-save' => '1' ) ); ?>
			<span role="status" data-save-status data-saved="<?php echo esc_attr( $saved ); ?>"></span>
		</div>
		<?php
	}

	/**
	 * Display the confirmation after a successful settings redirect.
	 */
	private static function saved_notice(): void {
		if ( '1' === Request::query( 'saved' ) ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'MCP access settings saved.', 'itc-abilities-mcp' ) . '</p></div>';
		}
	}

	/**
	 * Save a reviewed user override or restore role inheritance.
	 */
	public static function save_user_policy(): void {
		self::require_admin_post();
		$user_id = absint( Request::field( 'user_id', (string) get_current_user_id() ) );
		check_admin_referer( 'itcabmc_user_policy_' . $user_id );
		$policy = Request::field( 'policy' );
		$user   = self::account( $user_id );
		if ( ! $user || ! in_array( $policy, array( 'inherit', 'override' ), true ) ) {
			wp_die( esc_html__( 'Choose a valid user policy.', 'itc-abilities-mcp' ), '', array( 'response' => 400 ) );
		}
		self::check_access_baseline( self::user_baseline( $user ) );
		self::save_access( $user, 'inherit' === $policy ? null : self::submitted_abilities() );
		Activity::access_change( 'user_access', $user_id );
		self::redirect_to_account( $user_id, 'itcabmc-user-abilities' );
	}

	/**
	 * Check whether granting a role affects enough users to require confirmation.
	 *
	 * @param string $role WordPress role key.
	 */
	private static function large_role( string $role ): bool {
		return ( count_users()['avail_roles'][ $role ] ?? 0 ) > Admin::LARGE_ROLE;
	}

	/**
	 * Fingerprint the current saved role selection.
	 *
	 * @param string $role WordPress role key.
	 */
	private static function role_baseline( string $role ): string {
		return hash( 'sha256', wp_json_encode( array( RoleTemplate::document( $role ), self::adapter_state( $role ) ) ) );
	}

	/**
	 * Bind the user form to both sets of permissions.
	 *
	 * @param \WP_User $user Selected user.
	 */
	private static function user_baseline( \WP_User $user ): string {
		return self::access_baseline( $user->ID, AbilityAccess::role_defaults( $user->roles ), AbilityAccess::user_override( $user->ID ), AbilityAccess::legacy_override( $user->ID ), self::adapter_state( $user ) );
	}

	/**
	 * Include the site membership so a returning member's new policy must be reviewed.
	 *
	 * @param int   $user_id WordPress user ID.
	 * @param mixed ...$policy Policy values included in the fingerprint.
	 */
	private static function access_baseline( int $user_id, mixed ...$policy ): string {
		return hash( 'sha256', wp_json_encode( array( AccountAccess::membership_id( $user_id ), $policy ) ) );
	}

	/**
	 * Reject a stale access form before it overwrites another edit.
	 *
	 * @param string $baseline Fingerprint of the reviewed permissions.
	 */
	private static function check_access_baseline( string $baseline ): void {
		if ( Request::field( 'baseline' ) !== $baseline ) {
			wp_die(
				esc_html__( 'Access changed since you opened this page. Reload and review the current settings before saving.', 'itc-abilities-mcp' ),
				'',
				array(
					'response'  => 409,
					'back_link' => true,
				)
			);
		}
	}

	/**
	 * Persist the checked abilities for the selected role.
	 */
	public static function save_role_policy(): void {
		self::require_admin_post();
		$role = self::selected_role( Request::field( 'role' ) );
		check_admin_referer( 'itcabmc_role_policy_' . $role );
		if ( '' === $role ) {
			wp_die( esc_html__( 'Choose a valid WordPress role.', 'itc-abilities-mcp' ), '', array( 'response' => 400 ) );
		}
		if ( self::role_baseline( $role ) !== Request::field( 'baseline' ) ) {
			wp_die(
				esc_html__( 'The role changed. Reload the page to review the saved role before trying again.', 'itc-abilities-mcp' ),
				'',
				array(
					'response'  => 409,
					'back_link' => true,
				)
			);
		}
		$abilities = self::submitted_abilities();
		if ( array_diff( $abilities, AbilityAccess::defaults( $role ) ) && self::large_role( $role ) && empty( $_POST['confirm_large'] ) ) {
			wp_die(
				esc_html__( 'Confirm new access for this large role.', 'itc-abilities-mcp' ),
				'',
				array(
					'response'  => 400,
					'back_link' => true,
				)
			);
		}
		self::save_access( $role, $abilities );
		Activity::access_change( 'role_access', 0, 0, $role );
		Admin::mark_known( $abilities );
		wp_safe_redirect(
			self::role_url(
				array(
					'role'  => $role,
					'saved' => '1',
				)
			) . '#fine-tune'
		);
		exit;
	}

	/**
	 * Collect only default server controls. Never merge these names into OAuth permissions.
	 *
	 * @param string|\WP_User $subject Role key or user.
	 * @param bool            $inherit Show the user's role defaults.
	 */
	private static function adapter_state( string|\WP_User $subject, bool $inherit = false ): array {
		$tools   = AdapterLimits::inventory( false, true );
		$blocked = is_string( $subject ) ? AdapterLimits::role_blocks( $subject ) : AdapterLimits::personal( $subject->ID );
		$locked  = array();
		if ( ! is_string( $subject ) ) {
			$locked = array_fill_keys( AdapterLimits::blocked( $subject, true ), __( 'Blocked by role', 'itc-abilities-mcp' ) );
		}
		foreach ( AdapterLimits::disabled_tools() as $name ) {
			$locked[ $name ] = __( 'Off for this site', 'itc-abilities-mcp' );
		}
		if ( AdapterLimits::active() ) {
			foreach ( array_diff_key( $tools, AdapterLimits::tools() ) as $name => $label ) {
				$locked[ $name ] = __( 'Blocked by strict limits', 'itc-abilities-mcp' );
			}
		}
		return array(
			'tools'   => $tools,
			'locked'  => $locked,
			'blocked' => $inherit ? array() : array_fill_keys( $blocked, true ),
		);
	}

	/**
	 * Validate the complete submission before starting either write.
	 *
	 * @param string|\WP_User $subject Role key or user.
	 * @param array|null      $abilities OAuth selection, or null to restore a user's role defaults.
	 */
	private static function save_access( string|\WP_User $subject, ?array $abilities ): void {
		if ( 'yes' !== Request::field( 'adapter_complete' ) ) {
			wp_die( esc_html__( 'Incomplete selection. Reload the page and try again.', 'itc-abilities-mcp' ), '', array( 'response' => 400 ) );
		}
		$state = self::adapter_state( $subject );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Enclosing handler verifies the nonce. Only registered keys are matched below.
		$pass     = isset( $_POST['adapter_pass'] ) && is_array( $_POST['adapter_pass'] ) ? array_filter( wp_unslash( $_POST['adapter_pass'] ), 'is_string' ) : array();
		$editable = array_diff_key( $state['tools'], $state['locked'] );
		$keep     = array_diff_key( $state['blocked'], $editable );
		$blocks   = null === $abilities ? array() : array_keys( $keep + array_diff_key( $editable, array_fill_keys( $pass, true ) ) );
		$role     = is_string( $subject );
		if ( ! self::transactional_storage( $role ) ) {
			wp_die( esc_html( self::storage_message( $role ) ), '', array( 'response' => 422 ) );
		}
		$result = self::commit_access( $subject, $abilities, $blocks );
		if ( 'stale' === $result ) {
			wp_die( esc_html__( 'Access changed since you opened this page. Reload and review the current settings before saving.', 'itc-abilities-mcp' ), '', array( 'response' => 409 ) );
		}
		if ( 'saved' !== $result ) {
			wp_die( esc_html__( 'Could not confirm all permission changes. Reload and verify access before trying again.', 'itc-abilities-mcp' ), '', array( 'response' => 500 ) );
		}
	}

	/**
	 * Check only the tables this editor writes or locks. Sign-in and revocation remain available.
	 *
	 * @param bool $role Whether this is the role editor.
	 */
	private static function transactional_storage( bool $role ): bool {
		global $wpdb;
		if ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE ) {
			return true;
		}
		$tables   = $role ? array( $wpdb->options ) : array( $wpdb->usermeta, $wpdb->users );
		$previous = $wpdb->suppress_errors();
		try {
			foreach ( $tables as $table ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Check transaction and row-lock support before every save.
				if ( 'InnoDB' !== $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) ) ) {
					return false;
				}
			}
			return true;
		} finally {
			$wpdb->suppress_errors( $previous );
		}
	}

	/**
	 * Explain the table requirement without assuming the engine lookup succeeded.
	 *
	 * @param bool $role Whether this is the role editor.
	 */
	private static function storage_message( bool $role ): string {
		return $role
			? __( 'Role changes are unavailable. Ask your host to verify InnoDB for the WordPress options table. Existing access is unchanged.', 'itc-abilities-mcp' )
			: __( 'User changes are unavailable. Ask your host to verify InnoDB for the WordPress users and usermeta tables. Existing access is unchanged.', 'itc-abilities-mcp' );
	}

	/**
	 * Warn before the administrator starts editing.
	 *
	 * @param bool $role Whether this is the role editor.
	 */
	private static function storage_notice( bool $role ): void {
		if ( ! self::transactional_storage( $role ) ) {
			echo '<p class="notice notice-warning inline">' . esc_html( self::storage_message( $role ) ) . '</p>';
		}
	}

	/**
	 * Discard stale reads before the locked check and tentative values after rollback or commit.
	 *
	 * @param string|\WP_User $subject Role key or user.
	 */
	private static function clear_access_cache( string|\WP_User $subject ): void {
		if ( is_string( $subject ) ) {
			wp_cache_delete( AbilityAccess::role_key( $subject ), 'options' );
			wp_cache_delete( AdapterLimits::BLOCKS . $subject, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( 'alloptions', 'options' );
		} else {
			wp_cache_delete( $subject->ID, 'user_meta' );
		}
	}

	/**
	 * Verify both records together, including after commit. A hook can report a save without writing.
	 *
	 * @param string|\WP_User $subject   Role key or user.
	 * @param array|null      $abilities Null restores role defaults.
	 * @param array           $blocks    Personal or role restrictions.
	 */
	private static function access_matches( string|\WP_User $subject, ?array $abilities, array $blocks ): bool {
		if ( is_string( $subject ) ) {
			return get_option( AbilityAccess::role_key( $subject ) ) === AbilityAccess::selection( $abilities )
				&& AdapterLimits::role_blocks( $subject ) === $blocks;
		}
		return ( null !== $abilities ) === metadata_exists( 'user', $subject->ID, AbilityAccess::override_key() )
			&& AbilityAccess::user_override( $subject->ID ) === $abilities
			&& null === AbilityAccess::legacy_override( $subject->ID )
			&& AdapterLimits::personal( $subject->ID ) === $blocks;
	}

	/**
	 * Keep OAuth grants and default-server restrictions separate, but commit them together.
	 *
	 * @param string|\WP_User $subject   Role key or user.
	 * @param array|null      $abilities Null restores role defaults.
	 * @param array           $blocks    Personal or role restrictions.
	 */
	private static function commit_access( string|\WP_User $subject, ?array $abilities, array $blocks ): string {
		global $wpdb;
		$role = is_string( $subject );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- WordPress has no transaction or row-lock API.
		if ( ! defined( 'DB_ENGINE' ) || 'sqlite' !== DB_ENGINE ) {
			// A next-transaction setting fails inside an active transaction. Starting a new one there would commit the caller's work.
			$previous = $wpdb->suppress_errors();
			try {
				if ( false === $wpdb->query( 'SET TRANSACTION ISOLATION LEVEL READ COMMITTED' ) ) {
					return 'failed';
				}
			} finally {
				$wpdb->suppress_errors( $previous );
			}
		}
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return 'failed';
		}
		$committed = false;
		$suspended = wp_suspend_cache_addition();
		wp_suspend_cache_addition( true );
		try {
			// Lock an existing identity even if neither setting has a row yet.
			$locked = $role
				? $wpdb->get_var( "SELECT option_id FROM {$wpdb->options} WHERE option_name = 'siteurl' FOR UPDATE" )
				: $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE ID = %d FOR UPDATE", $subject->ID ) );
			if ( ! $locked ) {
				return 'failed';
			}
			self::clear_access_cache( $subject );
			if ( $role ) {
				if ( self::role_baseline( $subject ) !== Request::field( 'baseline' ) ) {
					return 'stale';
				}
				$key       = AbilityAccess::role_key( $subject );
				$selection = AbilityAccess::selection( $abilities );
				update_option( $key, $selection, false );
				if ( get_option( $key ) !== $selection ) {
					return 'failed';
				}
				update_option( AdapterLimits::BLOCKS . $subject, $blocks, false );
			} else {
				$id   = $subject->ID;
				$user = self::account( $id );
				if ( ! $user || self::user_baseline( $user ) !== Request::field( 'baseline' ) ) {
					return 'stale';
				}
				if ( null === $abilities ) {
					delete_user_meta( $id, AbilityAccess::override_key() );
					if ( metadata_exists( 'user', $id, AbilityAccess::override_key() ) ) {
						return 'failed';
					}
				} elseif ( ! AbilityAccess::save_user_override( $id, $abilities ) || AbilityAccess::user_override( $id ) !== $abilities ) {
					return 'failed';
				}
				update_user_meta( $id, AdapterLimits::personal_key(), $blocks );
			}
			self::clear_access_cache( $subject );
			$committed = self::access_matches( $subject, $abilities, $blocks ) && false !== $wpdb->query( 'COMMIT' );
		} finally {
			if ( ! $committed ) {
				$wpdb->query( 'ROLLBACK' );
			}
			wp_suspend_cache_addition( $suspended );
			self::clear_access_cache( $subject );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		return $committed && self::access_matches( $subject, $abilities, $blocks ) ? 'saved' : 'failed';
	}

	/**
	 * Read submitted ability names and verify them against the registry.
	 */
	private static function submitted_abilities(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Save handlers verify the nonce; eligible_names only accepts exact registered ability names.
		$names = isset( $_POST['abilities'] ) && is_array( $_POST['abilities'] ) ? wp_unslash( $_POST['abilities'] ) : array();
		return AbilityAccess::eligible_names( $names );
	}

	/**
	 * Resolve a user eligible for management on this site.
	 *
	 * @param int $user_id WordPress user ID.
	 */
	private static function account( int $user_id ): ?\WP_User {
		$user = $user_id ? get_userdata( $user_id ) : false;
		return $user && ( ! is_multisite() || is_user_member_of_blog( $user_id ) ) ? $user : null;
	}

	/**
	 * All forms use the standard nonce field name, without duplicate HTML IDs on the user screen.
	 *
	 * @param string $action Requested operation.
	 */
	private static function user_form_nonce( string $action ): void {
		echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( $action ) ) . '">';
		wp_referer_field();
	}

	/**
	 * Display the block and unblock controls for an account.
	 *
	 * @param int $user_id WordPress user ID.
	 */
	private static function render_account( int $user_id ): void {
		$blocked = AccountAccess::is_blocked( $user_id );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="itcabmc_account_access">
			<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $user_id ); ?>">
			<input type="hidden" name="access" value="<?php echo esc_attr( $blocked ? 'unblock' : 'block' ); ?>">
			<?php self::user_form_nonce( 'itcabmc_account_' . $user_id ); ?>
			<p id="itcabmc-account-help">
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
				array( 'aria-describedby' => 'itcabmc-account-help' )
			);
			?>
		</form>
		<?php
	}

	/**
	 * Apply the selected site's account block action.
	 */
	public static function save_account_access(): void {
		self::require_admin_post();
		$user_id = absint( Request::field( 'user_id', (string) get_current_user_id() ) );
		check_admin_referer( 'itcabmc_account_' . $user_id );
		$access = Request::field( 'access' );
		if ( ! self::account( $user_id ) || ! in_array( $access, array( 'block', 'unblock' ), true ) ) {
			wp_die( esc_html__( 'Choose a valid user and access action.', 'itc-abilities-mcp' ), '', array( 'response' => 400 ) );
		}
		if ( ! AccountAccess::set_blocked( $user_id, 'block' === $access ) ) {
			wp_die( esc_html__( 'MCP access could not be updated.', 'itc-abilities-mcp' ), '', array( 'response' => 500 ) );
		}
		self::redirect_to_account( $user_id, 'itcabmc-account' );
	}

	/**
	 * List the user's active credentials issued by this site.
	 *
	 * @param int $user_id WordPress user ID.
	 */
	public static function connections( int $user_id ): array {
		return array_filter(
			WP_Application_Passwords::get_user_application_passwords( $user_id ),
			static fn ( array $item ): bool => ConnectionPolicy::active_record( $user_id, $item )
		);
	}


	/**
	 * Display the active assistant connections and their controls.
	 *
	 * @param int $user_id WordPress user ID.
	 */
	private static function render_connections( int $user_id ): void {
		$connections = self::connections( $user_id );
		self::ended_notice( $connections );
		if ( ! $connections ) {
			echo '<p>' . esc_html__( 'This user has no connected assistants yet.', 'itc-abilities-mcp' ) . '</p>';
			return;
		}

		$policy = AbilityAccess::user_policy( $user_id );
		foreach ( $connections as $item ) {
			$uuid     = $item['uuid'];
			$allowed  = AbilityAccess::unscoped_abilities( $user_id, $uuid );
			$assigned = null !== WorkQueue::scope( $user_id, $uuid );
			$choices  = $assigned ? array_intersect( $policy, array_merge( WorkTools::names(), WorkTools::requests() ) ) : $policy;
			$mode     = AbilityAccess::connection_mode( $user_id, $uuid );
			?>
			<details class="itcabmc-connection" id="<?php echo esc_attr( 'itcabmc-session-' . $uuid ); ?>">
			<summary id="<?php echo esc_attr( 'itcabmc-connection-' . $uuid ); ?>">
				<span class="itcabmc-summary-name"><strong><?php echo esc_html( $item['name'] ); ?></strong>
					<span class="description"><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $item['created'] ) . ' · ' . substr( $uuid, 0, 8 ) ); ?></span>
				</span>
				<span class="itcabmc-connection-count"><?php echo 'custom' === $mode ? esc_html__( 'Restricted', 'itc-abilities-mcp' ) : esc_html__( 'Follows user access', 'itc-abilities-mcp' ); ?> · <?php echo esc_html( self::ability_count( count( $allowed ) ) ); ?></span>
			</summary>
			<p class="description"><?php esc_html_e( 'The list is the connection’s permission ceiling. An assignment can limit it further. Use the Overview simulator to check what works now.', 'itc-abilities-mcp' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="<?php echo esc_attr( 'itcabmc-grant-' . $uuid ); ?>" data-access-editor="connection"
				data-error="<?php esc_attr_e( 'Could not confirm the save. Your selections are still here.', 'itc-abilities-mcp' ); ?>"
				data-conflict="<?php esc_attr_e( 'Access changed since you opened this page. Reload and review the current settings before saving.', 'itc-abilities-mcp' ); ?>">
				<input type="hidden" name="action" value="itcabmc_save">
				<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $user_id ); ?>">
				<input type="hidden" name="connection" value="<?php echo esc_attr( $uuid ); ?>">
				<input type="hidden" name="baseline" value="<?php echo esc_attr( self::access_baseline( $user_id, $policy, $mode, $allowed ) ); ?>">
				<input type="hidden" name="scope_revision" value="<?php echo esc_attr( WorkQueue::revision( $user_id, $uuid ) ); ?>">
				<?php self::user_form_nonce( 'itcabmc_' . $uuid ); ?>
				<fieldset class="itcabmc-choices">
					<legend><?php esc_html_e( 'What can this connection use?', 'itc-abilities-mcp' ); ?></legend>
					<?php if ( $assigned ) : ?>
						<p><?php esc_html_e( 'This connection is reserved for assignments. Direct actions require a new sign-in.', 'itc-abilities-mcp' ); ?></p>
					<?php else : ?>
					<label><input type="radio" name="connection_policy" value="user-policy" <?php checked( 'custom' !== $mode ); ?>> <?php esc_html_e( 'Follow user access', 'itc-abilities-mcp' ); ?></label>
					<?php endif; ?>
					<label><input type="radio" name="connection_policy" value="custom" <?php checked( 'custom' === $mode ); ?>> <?php esc_html_e( 'Restrict this connection', 'itc-abilities-mcp' ); ?></label>
				</fieldset>
				<div class="itcabmc-custom-picks">
					<?php if ( $policy ) : ?>
						<p class="description"><?php esc_html_e( 'Choose from the abilities saved for this user. Leaving all unchecked gives this connection no abilities.', 'itc-abilities-mcp' ); ?></p>
						<?php AbilityPicker::render( 'grant-' . $uuid, $allowed, $choices ); ?>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'This user has no abilities to assign to this connection.', 'itc-abilities-mcp' ); ?> <a href="#itcabmc-user-abilities"><?php esc_html_e( 'Review user abilities', 'itc-abilities-mcp' ); ?></a></p>
					<?php endif; ?>
				</div>
				<?php self::access_actions( __( 'Save connection access', 'itc-abilities-mcp' ), __( 'Connection access saved.', 'itc-abilities-mcp' ), 'secondary' ); ?>
			</form>
			<details class="itcabmc-connection itcabmc-revoke" id="<?php echo esc_attr( 'itcabmc-revoke-' . $uuid ); ?>">
				<summary><?php esc_html_e( 'Revoke this connection', 'itc-abilities-mcp' ); ?></summary>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="itcabmc_save">
					<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $user_id ); ?>">
					<input type="hidden" name="connection" value="<?php echo esc_attr( $uuid ); ?>">
					<?php self::user_form_nonce( 'itcabmc_' . $uuid ); ?>
					<p><label><input type="checkbox" name="confirm_revoke" value="1" required> <?php esc_html_e( 'End this connection and require a new sign-in.', 'itc-abilities-mcp' ); ?></label></p>
					<?php submit_button( __( 'Revoke connection', 'itc-abilities-mcp' ), 'delete', 'revoke', false, array( 'id' => '' ) ); ?>
				</form>
			</details>
			</details>
			<?php
		}
	}

	/**
	 * Require a POST request from a site administrator.
	 */
	private static function require_admin_post(): void {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== Request::method() ) {
			wp_die( esc_html__( 'Access denied.', 'itc-abilities-mcp' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Persist the authorized connector or connection setting.
	 */
	public static function save(): void {
		self::require_admin_post();
		$user_id = absint( Request::field( 'user_id', (string) get_current_user_id() ) );
		$uuid    = Request::field( 'connection' );
		if ( '' === $uuid ) {
			check_admin_referer( 'itcabmc_toggle' );
			// A failed prerequisite must never prevent an administrator from turning connections off.
			$enable = isset( $_POST['enabled'] );
			$args   = array( 'itcabmc_person' => '%23' . $user_id );
			if ( '1' !== Request::field( 'edit_site_preference' ) || ( $enable && ( '1' !== Request::field( 'enabled' ) || Readiness::problems() ) ) ) {
				wp_safe_redirect( Admin::url( Admin::OVERVIEW, $args ) . '#itcabmc-connection-setup' );
				exit;
			}
			$changed = (bool) get_option( ConnectionPolicy::ENABLED ) !== $enable;
			update_option( ConnectionPolicy::ENABLED, $enable, false );
			if ( (bool) get_option( ConnectionPolicy::ENABLED ) !== $enable ) {
				wp_die( esc_html__( 'Could not save this change.', 'itc-abilities-mcp' ), '', array( 'response' => 500 ) );
			}
			if ( $changed ) {
				Activity::access_change( $enable ? 'site_enabled' : 'site_disabled' );
			}
			$args['saved'] = '1';
			wp_safe_redirect( Admin::url( Admin::OVERVIEW, $args ) );
			exit;
		} else {
			check_admin_referer( 'itcabmc_' . $uuid );
			if ( ! self::account( $user_id ) || ! wp_is_uuid( $uuid ) || null === ConnectionPolicy::connection( $user_id, $uuid ) ) {
				wp_die( esc_html__( 'This connection no longer exists.', 'itc-abilities-mcp' ), '', array( 'response' => 404 ) );
			}
			if ( isset( $_POST['revoke'] ) ) {
				if ( '1' !== Request::field( 'confirm_revoke' ) ) {
					wp_die(
						esc_html__( 'Confirm that you want to revoke this connection.', 'itc-abilities-mcp' ),
						'',
						array(
							'response'  => 400,
							'back_link' => true,
						)
					);
				}
				$result = WP_Application_Passwords::delete_application_password( $user_id, $uuid );
				if ( true !== $result ) {
					wp_die( esc_html__( 'The connection could not be revoked.', 'itc-abilities-mcp' ), '', array( 'response' => 500 ) );
				}
				Activity::access_change( 'disconnected', $user_id );
				$destination = isset( $_POST['from_connections'] ) ? Admin::url( Admin::CONNECTIONS ) : self::user_url( $user_id ) . '#itcabmc-connections';
				wp_safe_redirect( self::ended_url( $destination, $uuid ) );
				exit;
			} else {
				$user_policy = AbilityAccess::user_policy( $user_id );
				self::check_access_baseline( self::access_baseline( $user_id, $user_policy, AbilityAccess::connection_mode( $user_id, $uuid ), AbilityAccess::unscoped_abilities( $user_id, $uuid ) ) );
				$policy = Request::field( 'connection_policy', 'custom' );
				if ( ! in_array( $policy, array( 'custom', AbilityAccess::FOLLOW_POLICY ), true ) ) {
					wp_die( esc_html__( 'Choose a valid permission source.', 'itc-abilities-mcp' ), '', array( 'response' => 400 ) );
				}
				$grant    = AbilityAccess::FOLLOW_POLICY === $policy
					? AbilityAccess::FOLLOW_POLICY
					: array_values( array_intersect( self::submitted_abilities(), $user_policy ) );
				$expected = Request::field( 'scope_revision' );
				if ( '' === $expected ) {
					wp_die( esc_html__( 'Reload and review the current scope.', 'itc-abilities-mcp' ), '', array( 'response' => 409 ) );
				}
				$saved = WorkQueue::save_grant( $user_id, $uuid, is_array( $grant ) ? AbilityAccess::selection( $grant ) : $grant, $expected );
				if ( is_wp_error( $saved ) ) {
					wp_die( esc_html( $saved->get_error_message() ), '', array( 'response' => 409 ) );
				}
				Activity::access_change( 'connection_access', $user_id );
			}
		}
		self::redirect_to_account( $user_id, 'itcabmc-connection-' . $uuid );
	}

	/**
	 * Return to the matching section of the account access screen.
	 *
	 * @param int    $user_id WordPress user ID.
	 * @param string $section Section.
	 */
	private static function redirect_to_account( int $user_id, string $section ): never {
		wp_safe_redirect( self::user_url( $user_id, array( 'saved' => '1' ) ) . '#' . $section );
		exit;
	}
}
