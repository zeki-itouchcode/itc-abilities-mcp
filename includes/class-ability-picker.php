<?php
/**
 * Render grouped ability selections for administrators.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP_Ability;

/** The same per-plugin groups are used for role, user and connection access. */
final class AbilityPicker {
	/**
	 * Render grouped ability selections for administrators.
	 *
	 * @param string                 $scope Form field and control identifier prefix.
	 * @param array                  $selected Selected ability names.
	 * @param array|null             $available Eligible abilities, when supplied.
	 * @param bool                   $read_only Whether the picker is for inspection only.
	 * @param array|null             $adapter Default server restrictions for role and user editors only.
	 * @param \WP_Role|\WP_User|null $subject Role or person whose minimum permissions are shown.
	 */
	public static function render( string $scope, array $selected, ?array $available = null, bool $read_only = false, ?array $adapter = null, \WP_Role|\WP_User|null $subject = null ): void {
		$filter = null === $available ? null : array_fill_keys( $available, true );
		$shown  = false;
		$groups = null === $adapter ? Levels::groups() : Levels::display_groups();
		foreach ( $groups as $key => $group ) {
			$external  = isset( $group['adapter'] );
			$selection = $external ? array_diff_key( $group['abilities'], $adapter['blocked'], $adapter['locked'] ) : array_fill_keys( $selected, true );
			$abilities = $external || null === $filter ? $group['abilities'] : array_intersect_key( $group['abilities'], $filter );
			if ( ! $abilities ) {
				continue;
			}
			$shown = true;
			/* translators: 1: selected abilities, 2: available abilities in this group. */
			$count_format = __( '%1$s of %2$s selected', 'itc-abilities-mcp' );
			/* translators: 1: saved abilities, 2: available abilities in this group. */
			$saved_format = __( '%1$s of %2$s saved', 'itc-abilities-mcp' );
			$count        = count( array_intersect_key( $abilities, $selection ) );
			if ( $external ) {
				/* translators: 1: blocked tools, 2: all tools in this group. */
				$count_format = __( '%1$s of %2$s blocked', 'itc-abilities-mcp' );
				$saved_format = $count_format;
				$count        = count( $abilities ) - $count;
			}
			?>
			<details class="itcabmc-card itcabmc-ability-group" id="<?php echo esc_attr( $scope . '/' . $key ); ?>" data-group="<?php echo esc_attr( $key ); ?>" data-count-mode="<?php echo $external ? 'blocked' : 'selected'; ?>">
				<summary>
					<span class="itcabmc-provider-name"><strong><?php echo esc_html( $group['label'] ); ?></strong>
						<?php if ( null !== $adapter ) : ?>
							<span class="itcabmc-route"><?php echo ! empty( $group['pending'] ) ? esc_html__( 'Off in plugin settings', 'itc-abilities-mcp' ) : ( $external ? esc_html__( 'MCP Adapter', 'itc-abilities-mcp' ) : esc_html__( 'ITC sign-in', 'itc-abilities-mcp' ) ); ?></span>
						<?php endif; ?>
					</span>
					<?php if ( $read_only && ! $external ) : ?>
						<span class="description itcabmc-group-count"><?php echo esc_html( Settings::ability_count( count( $abilities ) ) ); ?></span>
					<?php else : ?>
						<span class="description itcabmc-group-count" data-count-format="<?php echo esc_attr( $count_format ); ?>"><?php echo esc_html( sprintf( $saved_format, number_format_i18n( $count ), number_format_i18n( count( $abilities ) ) ) ); ?></span>
					<?php endif; ?>
					<span class="itcabmc-toggle" aria-hidden="true"></span>
				</summary>
				<?php if ( ! empty( $group['pending'] ) ) : ?>
					<p class="description itcabmc-group-help"><?php esc_html_e( 'Uncheck tools to block them before connecting the plugin. Saving here does not turn them on.', 'itc-abilities-mcp' ); ?></p>
				<?php elseif ( $external ) : ?>
					<p class="description itcabmc-group-help"><?php esc_html_e( 'Uncheck a tool to block it on the default server. Checked tools still require the plugin’s permission.', 'itc-abilities-mcp' ); ?></p>
				<?php endif; ?>
				<?php if ( 'itcabmc-content' === $key ) : ?>
					<p class="description"><?php esc_html_e( 'Choose which actions to allow. Saving access does not edit or publish content.', 'itc-abilities-mcp' ); ?></p>
				<?php endif; ?>
				<?php if ( 'itcabmc-content' === $key ) : ?>
					<?php uasort( $abilities, static fn ( $a, $b ): int => strcmp( $a->get_meta()['itcabmc_post_type'] ?? '', $b->get_meta()['itcabmc_post_type'] ?? '' ) ); ?>
				<?php endif; ?>
				<?php $previous_type = ''; ?>
				<?php foreach ( $abilities as $name => $ability ) : ?>
					<?php $type = $ability->get_meta()['itcabmc_post_type'] ?? ''; ?>
					<?php if ( 'itcabmc-content' === $key && $type !== $previous_type && get_post_type_object( $type ) ) : ?>
						<h4><?php echo esc_html( get_post_type_object( $type )->labels->name ); ?></h4>
						<?php $previous_type = $type; ?>
					<?php endif; ?>
					<?php $effect = $ability->get_meta()['itcabmc_access_effect'] ?? ''; ?>
					<div class="itcabmc-ability-row">
						<?php if ( $external ) : ?>
							<label><input type="checkbox" name="adapter_pass[]" value="<?php echo esc_attr( $name ); ?>" aria-describedby="<?php echo esc_attr( $scope . '/' . $name . '-impact' ); ?>" <?php checked( isset( $selection[ $name ] ) ); ?> <?php disabled( $read_only || isset( $adapter['locked'][ $name ] ) ); ?>> <?php echo esc_html( $ability->get_label() ); ?></label>
							<span class="itcabmc-impact" id="<?php echo esc_attr( $scope . '/' . $name . '-impact' ); ?>">
								<?php self::impact( $ability ); ?>
								<?php if ( isset( $adapter['locked'][ $name ] ) ) : ?>
									<strong><?php echo esc_html( $adapter['locked'][ $name ] ); ?></strong>
								<?php endif; ?>
							</span>
						<?php elseif ( $read_only ) : ?>
							<span class="itcabmc-ability-name"><?php echo esc_html( $ability->get_label() ); ?></span>
						<?php else : ?>
							<label><input type="checkbox" name="abilities[]" value="<?php echo esc_attr( $name ); ?>"
							<?php
							if ( is_string( $effect ) && '' !== $effect ) :
								?>
								aria-describedby="<?php echo esc_attr( $scope . '/' . $name . '-effect' ); ?>"<?php endif; ?> <?php checked( isset( $selection[ $name ] ) ); ?>> <?php echo esc_html( $ability->get_label() ); ?></label>
						<?php endif; ?>
						<details class="itcabmc-ability-help" id="<?php echo esc_attr( $scope . '/' . $name ); ?>">
							<summary><?php esc_html_e( 'Details', 'itc-abilities-mcp' ); ?><span class="screen-reader-text"> — <?php echo esc_html( $ability->get_label() ); ?></span></summary>
							<?php if ( '' !== trim( $ability->get_description() ) ) : ?>
								<p class="description"><?php echo esc_html( $ability->get_description() ); ?></p>
							<?php endif; ?>
							<p class="description">
							<?php
							if ( ! $external ) :
								?>
								<?php echo esc_html( self::effect( $ability ) ); ?> · <?php endif; ?><code><?php echo esc_html( $name ); ?></code></p>
							<?php if ( $subject ) : ?>
								<?php $hint = PermissionHint::describe( $ability, $subject ); ?>
								<?php if ( $hint['message'] ) : ?>
									<p class="description <?php echo $hint['missing'] ? 'itcabmc-hint-missing' : ''; ?>"><?php echo esc_html( $hint['message'] ); ?> <?php esc_html_e( 'The plugin may check more when the tool runs.', 'itc-abilities-mcp' ); ?></p>
								<?php elseif ( $external ) : ?>
									<p class="description"><?php esc_html_e( 'WordPress does not list the required permissions for this tool. Selecting it does not guarantee access.', 'itc-abilities-mcp' ); ?></p>
								<?php endif; ?>
							<?php endif; ?>
							<?php if ( ! $external && ! $read_only && isset( $adapter['tools'][ $name ] ) ) : ?>
								<label><input type="checkbox" name="adapter_pass[]" value="<?php echo esc_attr( $name ); ?>" <?php checked( ! isset( $adapter['blocked'][ $name ] ) && ! isset( $adapter['locked'][ $name ] ) ); ?> <?php disabled( isset( $adapter['locked'][ $name ] ) ); ?>> <?php esc_html_e( 'Use plugin permissions on the separate MCP Adapter server', 'itc-abilities-mcp' ); ?></label>
							<?php endif; ?>
						</details>
						<?php if ( is_string( $effect ) && '' !== $effect ) : ?>
							<p class="description itcabmc-row-effect" id="<?php echo esc_attr( $scope . '/' . $name . '-effect' ); ?>"><?php echo esc_html( $effect ); ?></p>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</details>
			<?php
		}
		if ( null !== $adapter && ! $read_only ) {
			echo '<input type="hidden" name="adapter_complete" value="yes">';
		}
		if ( ! $shown && ! $read_only ) {
			echo '<p class="description">' . esc_html__( 'No abilities to choose from.', 'itc-abilities-mcp' ) . '</p>';
		}
	}

	/**
	 * Show the effect supplied by the tool alongside its control.
	 *
	 * @param WP_Ability $ability Registered ability.
	 */
	public static function impact( WP_Ability $ability ): void {
		$annotation = $ability->get_meta()['annotations'] ?? array();
		$warning    = true === ( $annotation['destructive'] ?? null );
		?>
		<span class="itcabmc-effect<?php echo $warning ? ' is-destructive' : ''; ?>"><?php echo esc_html( self::effect( $ability ) ); ?></span>
		<?php
	}

	/**
	 * Describe the ability's effect using its annotations.
	 *
	 * @param WP_Ability $ability Ability being evaluated.
	 */
	private static function effect( WP_Ability $ability ): string {
		$annotations = $ability->get_meta()['annotations'] ?? array();
		if ( true === ( $annotations['destructive'] ?? null ) ) {
			return __( 'Destructive', 'itc-abilities-mcp' );
		}
		if ( true === ( $annotations['readonly'] ?? null ) ) {
			return __( 'Read-only', 'itc-abilities-mcp' );
		}
		return false === ( $annotations['readonly'] ?? null )
			? __( 'Writes data', 'itc-abilities-mcp' )
			: __( 'Review behavior', 'itc-abilities-mcp' );
	}
}
