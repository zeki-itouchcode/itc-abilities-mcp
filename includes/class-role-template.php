<?php
/**
 * Share and adopt site role selections across installations.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

/** A template describes one role's selections. Only the normal Roles save grants access. */
final class RoleTemplate {
	private const PREFIX = 'itc_abilities_mcp_role_template_';

	/**
	 * Build the portable selection document for a role.
	 *
	 * @param string $role WordPress role key.
	 */
	public static function document( string $role ): array {
		$abilities = AbilityAccess::defaults( $role );
		sort( $abilities, SORT_STRING );
		return array(
			'format'    => 'itc-mcp-role',
			'version'   => 1,
			'role'      => $role,
			'abilities' => $abilities,
		);
	}

	/**
	 * Share and adopt site role selections across installations.
	 *
	 * @param string $role WordPress role key.
	 */
	public static function render( string $role ): void {
		$policy         = self::document( $role );
		$network_active = NetworkSettings::active_for_network();
		$shared         = $network_active ? get_network_option( get_current_network_id(), self::PREFIX . $role, null ) : null;
		$can_share      = $network_active && current_user_can( 'manage_network_options' );
		?>
		<details class="itc-mcp-connection itc-mcp-template" id="itc-mcp-role-template" data-template
			data-saved-policy="<?php echo esc_attr( wp_json_encode( $policy ) ); ?>"
			<?php
			if ( is_array( $shared ) ) :
				?>
				data-shared-policy="<?php echo esc_attr( wp_json_encode( $shared ) ); ?>"<?php endif; ?>
			data-invalid="<?php esc_attr_e( 'Paste a valid ITC MCP role policy.', 'itc-abilities-mcp' ); ?>"
			data-wrong-role="<?php esc_attr_e( 'This policy is for a different role. Choose its role first.', 'itc-abilities-mcp' ); ?>"
			data-no-match="<?php esc_attr_e( 'None of these abilities is available on this site. Your selections are unchanged.', 'itc-abilities-mcp' ); ?>"
			data-match="<?php esc_attr_e( 'The available abilities already match the saved role.', 'itc-abilities-mcp' ); ?>"
			data-ready="<?php esc_attr_e( 'Review the differences from this site’s saved role.', 'itc-abilities-mcp' ); ?>"
			data-staged="<?php esc_attr_e( 'Selections updated. Save role access to apply them on this site.', 'itc-abilities-mcp' ); ?>"
			data-copied="<?php esc_attr_e( 'Saved role policy copied.', 'itc-abilities-mcp' ); ?>"
			data-manual="<?php esc_attr_e( 'Copy the selected policy text.', 'itc-abilities-mcp' ); ?>"
			<?php
			if ( '1' === Request::query( 'template_updated' ) ) :
				?>
				open<?php endif; ?>>
			<summary><?php esc_html_e( 'Reuse a role policy', 'itc-abilities-mcp' ); ?></summary>
			<div class="itc-mcp-template-body">
				<p><?php esc_html_e( 'Copy this role’s saved abilities to another client site, or preview a policy here. People, connections and user overrides stay on their site.', 'itc-abilities-mcp' ); ?></p>
				<noscript><label for="itc-mcp-export"><?php esc_html_e( 'Saved role policy', 'itc-abilities-mcp' ); ?></label>
					<textarea id="itc-mcp-export" class="large-text code" readonly><?php echo esc_textarea( wp_json_encode( $policy ) ); ?></textarea></noscript>
				<div class="hide-if-no-js">
					<p><button type="button" class="button" data-template-copy><?php esc_html_e( 'Copy saved policy', 'itc-abilities-mcp' ); ?></button></p>
					<label for="itc-mcp-import"><?php esc_html_e( 'Policy from another site', 'itc-abilities-mcp' ); ?></label>
					<textarea id="itc-mcp-import" class="large-text code" rows="3" maxlength="131072" data-template-input spellcheck="false"></textarea>
					<p class="itc-mcp-actions">
						<button type="button" class="button" data-template-review><?php esc_html_e( 'Preview pasted policy', 'itc-abilities-mcp' ); ?></button>
						<?php if ( is_array( $shared ) ) : ?>
							<button type="button" class="button" data-template-network><?php esc_html_e( 'Preview network template', 'itc-abilities-mcp' ); ?></button>
						<?php endif; ?>
					</p>
					<p role="status" data-template-status></p>
					<div data-template-diff hidden>
						<?php
						foreach ( array(
							'add'     => __( 'Would gain access', 'itc-abilities-mcp' ),
							'remove'  => __( 'Would lose access', 'itc-abilities-mcp' ),
							'missing' => __( 'Unavailable on this site', 'itc-abilities-mcp' ),
						) as $key => $label ) :
							?>
							<div data-change="<?php echo esc_attr( $key ); ?>" hidden><strong><?php echo esc_html( $label ); ?></strong><ul></ul></div>
						<?php endforeach; ?>
						<button type="button" class="button" data-template-use hidden><?php esc_html_e( 'Use these selections', 'itc-abilities-mcp' ); ?></button>
					</div>
				</div>
				<?php if ( $can_share ) : ?>
					<p><?php esc_html_e( 'Network administrators can share the saved policy as a template. Each site decides when to adopt it.', 'itc-abilities-mcp' ); ?></p>
					<p class="itc-mcp-actions">
						<button type="submit" class="button" form="itc-mcp-share-template" name="operation" value="share"><?php esc_html_e( 'Share saved policy with this network', 'itc-abilities-mcp' ); ?></button>
						<?php
						if ( is_array( $shared ) ) :
							?>
							<button type="submit" class="button-link" form="itc-mcp-share-template" name="operation" value="retire"><?php esc_html_e( 'Withdraw network template', 'itc-abilities-mcp' ); ?></button><?php endif; ?>
					</p>
					<?php
					if ( '1' === Request::query( 'template_updated' ) ) :
						?>
						<p role="status"><?php esc_html_e( 'Network template updated. Site permissions are unchanged.', 'itc-abilities-mcp' ); ?></p><?php endif; ?>
				<?php endif; ?>
			</div>
		</details>
		<?php
	}

	/**
	 * Outside the role editor form so publishing a template cannot save pending site edits.
	 *
	 * @param string $role WordPress role key.
	 */
	public static function network_form( string $role ): void {
		if ( ! NetworkSettings::active_for_network() || ! current_user_can( 'manage_network_options' ) ) {
			return;
		}
		?>
		<form id="itc-mcp-share-template" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="itc_abilities_mcp_network_template">
			<input type="hidden" name="role" value="<?php echo esc_attr( $role ); ?>">
			<?php wp_nonce_field( 'itc_abilities_mcp_template_' . $role, 'itc_abilities_mcp_template_nonce', false ); ?>
		</form>
		<?php
	}

	/**
	 * Share or withdraw a role template after network authorization.
	 */
	public static function save_network_template(): void {
		if ( 'POST' !== Request::method() || ! NetworkSettings::active_for_network()
			|| ! current_user_can( 'manage_network_options' ) || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied.', 'itc-abilities-mcp' ), '', array( 'response' => 403 ) );
		}
		$role = Request::field( 'role' );
		check_admin_referer( 'itc_abilities_mcp_template_' . $role, 'itc_abilities_mcp_template_nonce' );
		$operation = Request::field( 'operation' );
		if ( ! wp_roles()->is_role( $role ) || ! in_array( $operation, array( 'share', 'retire' ), true ) ) {
			wp_die( esc_html__( 'Choose a valid role and template action.', 'itc-abilities-mcp' ), '', array( 'response' => 400 ) );
		}
		if ( 'share' === $operation ) {
			update_network_option( get_current_network_id(), self::PREFIX . $role, self::document( $role ) );
		} else {
			delete_network_option( get_current_network_id(), self::PREFIX . $role );
		}
		wp_safe_redirect(
			Admin::url(
				Admin::ROLES,
				array(
					'role'             => $role,
					'template_updated' => '1',
				)
			) . '#itc-mcp-role-template'
		);
		exit;
	}
}
