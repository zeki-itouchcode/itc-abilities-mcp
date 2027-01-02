<?php
/**
 * Configure default-server limits separately from ITC sign-in.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

/** Manage site, role and personal limits for the default server. */
final class AdapterScreen {
	public const PAGE    = 'itcabmc-adapter';
	private const ACTION = 'itcabmc_save_adapter_limits';

	/** Register the administrator form handler. */
	public static function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'save' ) );
	}

	/** Get the role labels on this site. */
	private static function roles(): array {
		return wp_roles()->get_names();
	}

	/**
	 * Identify the account or role being edited.
	 *
	 * @param string $role WordPress role key.
	 * @param int    $id User ID or zero for a role.
	 */
	private static function subject( string $role, int $id ): string {
		return $id ? 'user-' . $id : 'role-' . $role;
	}

	/**
	 * Bind the nonce to this site, selection, inventory and current switch state.
	 *
	 * @param string $role WordPress role key.
	 * @param int    $id User ID or zero for a role.
	 */
	private static function action( string $role, int $id ): string {
		$selection = $id ? get_user_meta( $id, AdapterLimits::user_key(), true ) : AdapterLimits::role( $role );
		return self::ACTION . '-' . self::subject( $role, $id ) . '-' . hash( 'sha256', (string) wp_json_encode( array( AdapterLimits::active(), $selection, AdapterLimits::tools(), get_current_blog_id() ) ) );
	}

	/** Save one verified selection and redirect to the same subject. */
	public static function save(): void {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== Request::method() ) {
			wp_die( esc_html__( 'Access denied.', 'itc-abilities-mcp' ), '', array( 'response' => 403 ) );
		}
		$role = Request::field( 'adapter_role' );
		$id   = absint( Request::field( 'adapter_user' ) );
		check_admin_referer( self::action( $role, $id ) );
		if ( 'yes' !== Request::field( 'complete' ) || ( $id ? ! current_user_can( 'edit_user', $id ) || ! is_user_member_of_blog( $id ) : ! isset( self::roles()[ $role ] ) ) ) {
			wp_die( esc_html__( 'Check the selection and try again.', 'itc-abilities-mcp' ) );
		}
		$names = array();
		foreach ( AdapterLimits::tools() as $name => $label ) {
			if ( '1' === Request::field( 'tool_' . hash( 'sha256', $name ) ) ) {
				$names[] = $name;
			}
		}
		if ( $id ) {
			$key     = AdapterLimits::user_key();
			$inherit = 'inherit' === Request::field( 'mode' );
			$before  = metadata_exists( 'user', $id, $key ) ? get_user_meta( $id, $key, true ) : null;
			if ( $inherit ) {
				delete_user_meta( $id, $key );
				$ok = ! metadata_exists( 'user', $id, $key );
			} else {
				update_user_meta( $id, $key, $names );
				$ok = get_user_meta( $id, $key, true ) === $names;
			}
			if ( $ok && ( $inherit ? null : $names ) !== $before ) {
				Activity::access_change( 'limits_user', $id );
			}
			$url = Admin::url( self::PAGE, array( 'adapter_user' => $id ) );
		} else {
			$key    = AdapterLimits::role_key( $role );
			$before = AdapterLimits::role( $role );
			$active = AdapterLimits::active();
			update_option( $key, $names, false );
			$ok = get_option( $key ) === $names;
			// The role selection and the site switch are separate changes. A failed switch must not hide a saved role edit.
			if ( $ok && $before !== $names ) {
				Activity::access_change( 'limits_role', 0, 0, $role );
			}
			if ( $ok && '1' === Request::field( 'disable' ) && AdapterLimits::active() ) {
				delete_option( AdapterLimits::OPTION );
				$ok = ! AdapterLimits::active();
			} elseif ( $ok && '1' === Request::field( 'enable' ) ) {
				update_option( AdapterLimits::OPTION, '1', false );
				$ok = AdapterLimits::active();
			}
			if ( $ok && AdapterLimits::active() !== $active ) {
				Activity::access_change( $active ? 'limits_disabled' : 'limits_enabled', 0, 0, $role );
			}
			$url = Admin::url( self::PAGE, array( 'adapter_role' => $role ) );
		}
		if ( ! $ok ) {
			wp_die( esc_html__( 'Could not save the limits. Reload and check your settings.', 'itc-abilities-mcp' ) );
		}
		wp_safe_redirect( add_query_arg( 'saved', '1', $url ) );
		exit;
	}

	/** Display the current limits and the available tool inventory. */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$roles = self::roles();
		$role  = Request::query( 'adapter_role', 'editor' );
		$role  = isset( $roles[ $role ] ) ? $role : (string) array_key_first( $roles );
		$id    = absint( Request::query( 'adapter_user' ) );
		if ( $id && ( ! current_user_can( 'edit_user', $id ) || ! is_user_member_of_blog( $id ) ) ) {
			return;
		}
		$subject = $id ? get_userdata( $id ) : get_role( $role );
		if ( ! $subject ) {
			return;
		}
		$tools    = AdapterLimits::tools();
		$inherit  = $id && ! metadata_exists( 'user', $id, AdapterLimits::user_key() );
		$selected = $id ? get_user_meta( $id, AdapterLimits::user_key(), true ) : AdapterLimits::role( $role );
		$selected = is_array( $selected ) ? $selected : array();
		?>
		<div class="wrap itcabmc-admin itcabmc-limits">
			<h1><?php esc_html_e( 'Default server limits', 'itc-abilities-mcp' ); ?></h1>
			<?php SiteContext::render(); ?>
			<?php if ( '1' === Request::query( 'saved' ) ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'Saved.', 'itc-abilities-mcp' ); ?></p></div>
			<?php endif; ?>
			<p><strong><?php echo AdapterLimits::active() ? esc_html__( 'Role limits on', 'itc-abilities-mcp' ) : esc_html__( 'Role limits off', 'itc-abilities-mcp' ); ?></strong></p><p>
			<?php esc_html_e( 'These limits apply to the MCP Adapter default server. ITC sign-in, other endpoints, resources and prompts have separate permissions.', 'itc-abilities-mcp' ); ?></p>
			<p><?php esc_html_e( 'Checking a box never grants WordPress permissions. Only permissions declared by the tool appear below. Other checks depend on the plugin and the specific request.', 'itc-abilities-mcp' ); ?></p>
			<?php if ( Readiness::adapter_problem() ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'The Adapter could not be verified. Role limits block this endpoint when verification fails. Do not rely on site blocks alone with an unsupported Adapter.', 'itc-abilities-mcp' ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! $id ) : ?>
				<p><a href="<?php echo esc_url( Admin::url( Admin::ROLES, array( 'role' => $role ) ) . '#fine-tune' ); ?>"><?php esc_html_e( 'Block individual plugin tools for this role', 'itc-abilities-mcp' ); ?></a></p>
				<h2 id="itcabmc-role-limits"><?php esc_html_e( 'Optional role limits for reviewed tools', 'itc-abilities-mcp' ); ?></h2>
			<?php endif; ?>
			<?php if ( $id ) : ?>
				<h2><?php echo esc_html( get_userdata( $id )->display_name ); ?></h2>
				<p><a href="<?php echo esc_url( Admin::url( self::PAGE ) ); ?>"><?php esc_html_e( 'Review role limits', 'itc-abilities-mcp' ); ?></a></p>
			<?php else : ?>
				<p><?php esc_html_e( 'Users get the combined selection of their roles. To narrow access for one person, open their MCP access under Users.', 'itc-abilities-mcp' ); ?></p>
				<ul class="itcabmc-role-links">
				<?php foreach ( $roles as $key => $label ) : ?>
					<li><a <?php echo $role === $key ? 'aria-current="page"' : ''; ?> href="<?php echo esc_url( Admin::url( self::PAGE, array( 'adapter_role' => $key ) ) . '#itcabmc-role-limits' ); ?>"><?php echo esc_html( translate_user_role( $label ) ); ?></a></li>
				<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<form class="itcabmc-card" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<input type="hidden" name="adapter_user" value="<?php echo esc_attr( (string) $id ); ?>">
				<input type="hidden" name="adapter_role" value="<?php echo esc_attr( $role ); ?>">
				<?php wp_nonce_field( self::action( $role, $id ) ); ?>
				<?php if ( $id ) : ?>
					<p><strong><?php echo $inherit ? esc_html__( 'Currently using role limits', 'itc-abilities-mcp' ) : esc_html__( 'Personal limits in effect when enabled', 'itc-abilities-mcp' ); ?></strong></p>
					<p><?php esc_html_e( 'Saving a personal selection keeps only tools also allowed by this person’s roles. An empty selection blocks every tool.', 'itc-abilities-mcp' ); ?></p>
				<?php else : ?>
					<h2><?php echo esc_html( translate_user_role( $roles[ $role ] ) ); ?></h2>
				<?php endif; ?>
				<?php if ( ! $tools ) : ?>
					<p><?php esc_html_e( 'No reviewed tools are available.', 'itc-abilities-mcp' ); ?></p>
				<?php endif; ?>
				<?php $group = ''; ?>
				<?php foreach ( $tools as $name => $label ) : ?>
					<?php if ( explode( '/', $name, 2 )[0] !== $group ) : ?>
						<?php $group = explode( '/', $name, 2 )[0]; ?>
						<h3><?php echo esc_html( $group ); ?></h3>
					<?php endif; ?>
					<?php
					$hint = PermissionHint::describe( wp_get_ability( $name ), $subject );
					$key  = hash( 'sha256', $name );
					?>
					<label class="itcabmc-role-choice">
						<input type="checkbox" name="tool_<?php echo esc_attr( $key ); ?>"
						<?php
						if ( $hint['message'] ) :
							?>
							aria-describedby="itcabmc-hint-<?php echo esc_attr( $key ); ?>"<?php endif; ?> value="1" <?php checked( in_array( $name, $selected, true ) ); ?>>
						<?php echo esc_html( $label ); ?> <code><?php echo esc_html( $name ); ?></code>
					</label>
					<?php if ( $hint['message'] ) : ?>
						<p id="itcabmc-hint-<?php echo esc_attr( $key ); ?>" class="itcabmc-hint <?php echo $hint['missing'] ? 'itcabmc-hint-missing' : ''; ?>"><?php echo esc_html( $hint['message'] ); ?></p>
					<?php endif; ?>
				<?php endforeach; ?>
				<?php if ( ! $id && ! AdapterLimits::active() ) : ?>
					<p><label><input type="checkbox" name="enable" value="1"> <strong><?php esc_html_e( 'Apply limits to all roles on this site', 'itc-abilities-mcp' ); ?></strong></label></p>
					<p class="description"><?php esc_html_e( 'Save each role first. Once enabled, unselected tools are blocked for everyone, including administrators. New tools start blocked.', 'itc-abilities-mcp' ); ?></p>
				<?php elseif ( ! $id ) : ?>
					<details>
						<summary><?php esc_html_e( 'Remove role restrictions', 'itc-abilities-mcp' ); ?></summary>
						<p><label><input type="checkbox" name="disable" value="1"> <?php esc_html_e( 'Turn off role and user limits. Individual tool blocks still apply. The Adapter may expose additional tools immediately. Saved selections will be kept.', 'itc-abilities-mcp' ); ?></label></p>
					</details>
				<?php endif; ?>
				<input type="hidden" name="complete" value="yes">
				<?php submit_button( $id ? __( 'Save personal selection', 'itc-abilities-mcp' ) : __( 'Save limits', 'itc-abilities-mcp' ) ); ?>
				<?php if ( $id && ! $inherit ) : ?>
					<button class="button" type="submit" name="mode" value="inherit"><?php esc_html_e( 'Remove personal limits and follow roles', 'itc-abilities-mcp' ); ?></button>
				<?php endif; ?>
			</form>
		</div>
		<?php
	}
}
