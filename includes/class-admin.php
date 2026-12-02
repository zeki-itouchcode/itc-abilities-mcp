<?php

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP_Application_Passwords;

/** The ITC MCP menu: Overview, Connections, Roles and Activity. */
final class Admin {
	public const OVERVIEW    = 'itc-mcp';
	public const CONNECTIONS = 'itc-mcp-connections';
	public const ROLES       = 'itc-mcp-roles';
	public const ACTIVITY    = 'itc-mcp-activity';
	private const KNOWN      = 'itc_abilities_mcp_known_abilities';

	public static function register(): void {
		add_action( 'admin_menu', [ self::class, 'menu' ] );
		// Before WordPress refuses the old page address, which happens ahead of admin_init.
		add_action( 'admin_menu', [ self::class, 'redirect_old_pages' ], 0 );
		add_action( 'admin_post_itc_mcp_group', [ self::class, 'save_group' ] );
		add_action( 'admin_post_itc_mcp_roles', [ self::class, 'save_roles' ] );
		add_action( 'admin_post_itc_mcp_activity', [ self::class, 'save_activity' ] );
		Activity::register();
	}

	public static function url( string $page, array $args = [] ): string {
		return add_query_arg( [ 'page' => $page ] + $args, admin_url( 'admin.php' ) );
	}

	/**
	 * The ITC MCP page being shown, or ''. Screen IDs are not used because
	 * WordPress derives them from the menu title, which carries a counter.
	 */
	public static function current_page(): string {
		$page = is_admin() && isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		return in_array( $page, [ self::OVERVIEW, self::CONNECTIONS, self::ROLES, self::ACTIVITY ], true ) ? $page : '';
	}

	public static function is_activity_screen(): bool {
		return self::ACTIVITY === self::current_page();
	}

	public static function menu(): void {
		$new   = count( self::new_abilities() );
		$badge = $new ? ' <span class="awaiting-mod">' . esc_html( number_format_i18n( $new ) ) . '</span>' : '';
		add_menu_page( __( 'ITC MCP: AI assistants', 'itc-abilities-mcp' ), 'ITC MCP' . $badge, 'manage_options', self::OVERVIEW, [ self::class, 'render_overview' ], 'dashicons-rest-api', 81 );
		add_submenu_page( self::OVERVIEW, __( 'ITC MCP: AI assistants', 'itc-abilities-mcp' ), __( 'Overview', 'itc-abilities-mcp' ), 'manage_options', self::OVERVIEW, [ self::class, 'render_overview' ] );
		add_submenu_page( self::OVERVIEW, __( 'Connections', 'itc-abilities-mcp' ), __( 'Connections', 'itc-abilities-mcp' ), 'manage_options', self::CONNECTIONS, [ self::class, 'render_connections' ] );
		add_submenu_page( self::OVERVIEW, __( 'Roles', 'itc-abilities-mcp' ), __( 'Roles', 'itc-abilities-mcp' ), 'manage_options', self::ROLES, [ self::class, 'render_roles' ] );
		add_submenu_page( self::OVERVIEW, __( 'Activity', 'itc-abilities-mcp' ), __( 'Activity', 'itc-abilities-mcp' ), 'manage_options', self::ACTIVITY, [ self::class, 'render_activity' ] );
	}

	/** Pages from beta 6 and earlier lead to their new place. */
	public static function redirect_old_pages(): void {
		global $pagenow;
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$map  = [
			'options-general.php' => [ 'itc-abilities-mcp' => self::OVERVIEW ],
			'users.php'           => [ 'itc-mcp-roles' => self::ROLES ],
			'upload.php'          => [ 'itc-mcp-media-review' => self::CONNECTIONS ],
		];
		if ( isset( $map[ $pagenow ][ $page ] ) && current_user_can( 'manage_options' ) ) {
			wp_safe_redirect( self::url( $map[ $pagenow ][ $page ] ) );
			exit;
		}
	}

	/** @return list<string> Eligible abilities nobody has turned on or dismissed yet. */
	public static function new_abilities(): array {
		$known = get_option( self::KNOWN, null );
		$all   = [];
		foreach ( Levels::groups() as $group ) {
			$all = array_merge( $all, array_keys( $group['abilities'] ) );
		}
		if ( ! is_array( $known ) ) {
			// First run: abilities already granted to a role count as known.
			$granted = [];
			foreach ( array_keys( wp_roles()->get_names() ) as $role ) {
				$granted = array_merge( $granted, AbilityAccess::defaults( $role ) );
			}
			$known = array_values( array_unique( $granted ) );
			update_option( self::KNOWN, $known, false );
		}
		return array_values( array_diff( $all, $known ) );
	}

	private static function mark_known( array $names ): void {
		$known = get_option( self::KNOWN, [] );
		update_option( self::KNOWN, array_values( array_unique( array_merge( is_array( $known ) ? $known : [], $names ) ) ), false );
	}

	/** Roles that have at least one ability of the group. */
	private static function roles_with( array $abilities ): array {
		$roles = [];
		foreach ( wp_roles()->get_names() as $role => $label ) {
			if ( array_intersect( array_keys( $abilities ), AbilityAccess::defaults( $role ) ) ) {
				$roles[] = translate_user_role( $label );
			}
		}
		return $roles;
	}

	private static function level_summary( array $abilities ): string {
		$counts = array_count_values( array_map( [ Levels::class, 'of' ], $abilities ) );
		$parts  = [];
		foreach ( Levels::labels() as $level => $label ) {
			if ( ! empty( $counts[ $level ] ) ) {
				$parts[] = number_format_i18n( $counts[ $level ] ) . ' ' . mb_strtolower( $label );
			}
		}
		return implode( ' · ', $parts );
	}

	private static function header( string $title ): void {
		echo '<h1>' . esc_html( $title ) . '</h1>';
		if ( '1' === ( $_GET['saved'] ?? '' ) ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Saved.', 'itc-abilities-mcp' ) . '</p></div>';
		}
	}

	public static function render_overview(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$connected = (bool) get_option( ConnectionPolicy::ENABLED );
		$problems  = Readiness::problems();
		$ready     = ! $problems;
		$new       = self::new_abilities();
		?>
		<div class="wrap itc-mcp-admin">
			<?php self::header( __( 'ITC MCP: AI assistants', 'itc-abilities-mcp' ) ); ?>
			<p><?php esc_html_e( 'Let AI assistants such as Claude or ChatGPT use selected abilities on this site. Each person signs in with their own WordPress account, and WordPress permissions apply to every request.', 'itc-abilities-mcp' ); ?></p>
			<div class="itc-mcp-stack">
				<section class="itc-mcp-card">
					<h2><?php esc_html_e( 'Connection', 'itc-abilities-mcp' ); ?></h2>
					<?php if ( ! $ready ) : ?>
						<div class="notice notice-error inline">
							<p><?php esc_html_e( 'Assistants cannot connect yet:', 'itc-abilities-mcp' ); ?></p>
							<ul>
								<?php foreach ( $problems as $problem ) : ?>
									<li><?php echo esc_html( $problem ); ?></li>
								<?php endforeach; ?>
							</ul>
						</div>
					<?php endif; ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="itc-mcp-actions">
						<input type="hidden" name="action" value="itc_abilities_mcp_save">
						<?php wp_nonce_field( 'itc_abilities_mcp_toggle' ); ?>
						<label><input type="checkbox" name="enabled" value="1" <?php checked( $connected ); disabled( ! $ready ); ?>> <?php esc_html_e( 'Allow assistants to connect', 'itc-abilities-mcp' ); ?></label>
						<?php submit_button( __( 'Save', 'itc-abilities-mcp' ), 'secondary', 'submit', false ); ?>
					</form>
					<?php if ( $connected && $ready ) : ?>
						<p><label for="itc-ability-url"><?php esc_html_e( 'MCP URL for your assistant', 'itc-abilities-mcp' ); ?></label></p>
						<p class="itc-mcp-actions">
							<input type="url" id="itc-ability-url" class="large-text code" readonly value="<?php echo esc_url( ConnectionPolicy::endpoint() ); ?>">
							<button type="button" class="button button-primary" id="itc-copy-mcp-url" hidden><?php esc_html_e( 'Copy', 'itc-abilities-mcp' ); ?></button>
							<span id="itc-copy-mcp-status" role="status" data-copied="<?php esc_attr_e( 'Copied.', 'itc-abilities-mcp' ); ?>" data-failed="<?php esc_attr_e( 'Copy the selected URL manually.', 'itc-abilities-mcp' ); ?>"></span>
						</p>
						<p><a href="<?php echo esc_url( admin_url( 'site-health.php' ) ); ?>"><?php esc_html_e( 'Test the connection in Site Health', 'itc-abilities-mcp' ); ?></a>
							· <a href="https://github.com/zeki-itouchcode/itc-abilities-mcp#connect"><?php esc_html_e( 'How to add the URL to your assistant', 'itc-abilities-mcp' ); ?></a></p>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'Turning this off pauses all assistants. Connections and permissions are kept.', 'itc-abilities-mcp' ); ?></p>
					<?php endif; ?>
				</section>

				<section class="itc-mcp-card">
					<header class="itc-mcp-card-header">
						<h2><?php esc_html_e( 'Abilities on this site', 'itc-abilities-mcp' ); ?></h2>
						<a href="<?php echo esc_url( self::url( self::ROLES ) ); ?>"><?php esc_html_e( 'Choose per role', 'itc-abilities-mcp' ); ?></a>
					</header>
					<p class="description"><?php esc_html_e( 'Plugins add abilities. New ones stay off until you turn them on.', 'itc-abilities-mcp' ); ?></p>
					<?php $groups = Levels::groups(); ?>
					<?php if ( ! $groups ) : ?>
						<p><?php esc_html_e( 'No plugin on this site offers abilities to assistants yet.', 'itc-abilities-mcp' ); ?></p>
					<?php endif; ?>
					<ul class="itc-mcp-groups">
						<?php foreach ( $groups as $key => $group ) : ?>
							<?php
							$names     = array_keys( $group['abilities'] );
							$fresh     = array_intersect( $names, $new );
							$roles     = self::roles_with( $group['abilities'] );
							?>
							<li class="itc-mcp-group">
								<div>
									<strong><?php echo esc_html( $group['label'] ); ?></strong>
									<?php if ( $fresh ) : ?>
										<span class="itc-mcp-badge is-new"><?php echo esc_html( sprintf( /* translators: %s: number of new abilities. */ _n( '%s new', '%s new', count( $fresh ), 'itc-abilities-mcp' ), number_format_i18n( count( $fresh ) ) ) ); ?></span>
									<?php endif; ?>
									<br><span class="description"><?php echo esc_html( self::level_summary( $group['abilities'] ) ); ?></span>
									<br><span class="description">
										<?php
										echo $roles
											/* translators: %s: comma-separated role names. */
											? esc_html( sprintf( __( 'On for: %s', 'itc-abilities-mcp' ), implode( ', ', $roles ) ) )
											: esc_html__( 'Off for all roles', 'itc-abilities-mcp' );
										?>
									</span>
								</div>
								<?php if ( $fresh || ! $roles ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="itc-mcp-actions">
										<input type="hidden" name="action" value="itc_mcp_group">
										<input type="hidden" name="group" value="<?php echo esc_attr( $key ); ?>">
										<?php wp_nonce_field( 'itc_mcp_group_' . $key ); ?>
										<?php submit_button( __( 'Turn on for administrators', 'itc-abilities-mcp' ), 'secondary', 'turn_on', false ); ?>
										<?php if ( $fresh ) : ?>
											<?php submit_button( __( 'Keep off', 'itc-abilities-mcp' ), 'link', 'dismiss', false ); ?>
										<?php endif; ?>
									</form>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</section>
			</div>
		</div>
		<?php
	}

	public static function save_group(): void {
		self::require_admin_post();
		$key = isset( $_POST['group'] ) && is_string( $_POST['group'] ) ? sanitize_text_field( wp_unslash( $_POST['group'] ) ) : '';
		check_admin_referer( 'itc_mcp_group_' . $key );
		$groups = Levels::groups();
		if ( ! isset( $groups[ $key ] ) ) {
			wp_die( esc_html__( 'These abilities are no longer available.', 'itc-abilities-mcp' ), '', [ 'response' => 404, 'back_link' => true ] );
		}
		$names = array_keys( $groups[ $key ]['abilities'] );
		if ( isset( $_POST['turn_on'] ) ) {
			$current = AbilityAccess::defaults( 'administrator' );
			update_option( AbilityAccess::role_key( 'administrator' ), array_values( array_unique( array_merge( $current, $names ) ) ), false );
		}
		self::mark_known( $names );
		wp_safe_redirect( self::url( self::OVERVIEW, [ 'saved' => '1' ] ) );
		exit;
	}

	public static function render_roles(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$groups  = Levels::groups();
		$roles   = wp_roles()->get_names();
		$options = [
			'off'  => __( 'Off', 'itc-abilities-mcp' ),
			'read' => __( 'Read', 'itc-abilities-mcp' ),
			'edit' => __( 'Read and edit', 'itc-abilities-mcp' ),
			'all'  => __( 'All', 'itc-abilities-mcp' ),
		];
		?>
		<div class="wrap itc-mcp-admin is-wide">
			<?php self::header( __( 'Roles', 'itc-abilities-mcp' ) ); ?>
			<p><?php esc_html_e( 'Choose what assistants may do for people with each role. Read only looks, Edit makes changes, All also publishes and changes settings. A person with several roles gets them combined. Each plugin still checks the person’s own WordPress permissions.', 'itc-abilities-mcp' ); ?></p>
			<?php if ( ! $groups ) : ?>
				<p><?php esc_html_e( 'No plugin on this site offers abilities to assistants yet.', 'itc-abilities-mcp' ); ?></p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="itc_mcp_roles">
					<?php wp_nonce_field( 'itc_mcp_roles' ); ?>
					<div class="itc-mcp-table-wrap">
						<table class="widefat striped itc-mcp-matrix">
							<thead>
								<tr>
									<th scope="col"><?php esc_html_e( 'Abilities from', 'itc-abilities-mcp' ); ?></th>
									<?php foreach ( $roles as $label ) : ?>
										<th scope="col"><?php echo esc_html( translate_user_role( $label ) ); ?></th>
									<?php endforeach; ?>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $groups as $key => $group ) : ?>
									<tr>
										<th scope="row"><?php echo esc_html( $group['label'] ); ?><br><span class="description"><?php echo esc_html( self::level_summary( $group['abilities'] ) ); ?></span></th>
										<?php foreach ( $roles as $role => $label ) : ?>
											<?php $current = Levels::setting( $group['abilities'], AbilityAccess::defaults( $role ) ); ?>
											<td>
												<select name="setting[<?php echo esc_attr( $role ); ?>][<?php echo esc_attr( $key ); ?>]" aria-label="<?php echo esc_attr( translate_user_role( $label ) . ' · ' . $group['label'] ); ?>">
													<?php foreach ( $options as $value => $text ) : ?>
														<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $current, $value ); ?>><?php echo esc_html( $text ); ?></option>
													<?php endforeach; ?>
													<?php if ( 'custom' === $current ) : ?>
														<option value="custom" selected><?php esc_html_e( 'Custom', 'itc-abilities-mcp' ); ?></option>
													<?php endif; ?>
												</select>
											</td>
										<?php endforeach; ?>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<?php submit_button( __( 'Save roles', 'itc-abilities-mcp' ) ); ?>
				</form>
				<?php Settings::render_role_fine_tune(); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function save_roles(): void {
		self::require_admin_post();
		check_admin_referer( 'itc_mcp_roles' );
		$input  = isset( $_POST['setting'] ) && is_array( $_POST['setting'] ) ? wp_unslash( $_POST['setting'] ) : [];
		$groups = Levels::groups();
		foreach ( array_keys( wp_roles()->get_names() ) as $role ) {
			$names = AbilityAccess::defaults( $role );
			foreach ( $groups as $key => $group ) {
				$setting = $input[ $role ][ $key ] ?? 'custom';
				if ( ! in_array( $setting, [ 'off', 'read', 'edit', 'all' ], true ) ) {
					continue; // Custom: keep the abilities chosen one by one.
				}
				$names = array_merge( array_diff( $names, array_keys( $group['abilities'] ) ), Levels::names( $group['abilities'], $setting ) );
				if ( 'off' !== $setting ) {
					self::mark_known( array_keys( $group['abilities'] ) );
				}
			}
			update_option( AbilityAccess::role_key( $role ), array_values( array_unique( $names ) ), false );
		}
		wp_safe_redirect( self::url( self::ROLES, [ 'saved' => '1' ] ) );
		exit;
	}

	/** @return list<array{user:\WP_User, item:array}> Assistant connections on this site, newest first. */
	private static function all_connections(): array {
		$rows  = [];
		$users = get_users( [ 'meta_key' => '_application_passwords', 'fields' => 'all' ] );
		foreach ( $users as $user ) {
			foreach ( WP_Application_Passwords::get_user_application_passwords( $user->ID ) as $item ) {
				if ( null !== ConnectionPolicy::connection( $user->ID, $item['uuid'] ) ) {
					$rows[] = [ 'user' => $user, 'item' => $item ];
				}
			}
		}
		usort( $rows, static fn ( array $a, array $b ): int => (int) $b['item']['created'] <=> (int) $a['item']['created'] );
		return $rows;
	}

	public static function render_connections(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$rows   = self::all_connections();
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		?>
		<div class="wrap itc-mcp-admin is-wide">
			<?php self::header( __( 'Connections', 'itc-abilities-mcp' ) ); ?>
			<?php if ( '1' === ( $_GET['revoked'] ?? '' ) ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'All connections on this site were ended.', 'itc-abilities-mcp' ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'Apps that people connected with their own WordPress account. Open a person to limit one connection or block their access.', 'itc-abilities-mcp' ); ?></p>
			<?php if ( ! $rows ) : ?>
				<p><?php esc_html_e( 'No assistant is connected yet.', 'itc-abilities-mcp' ); ?></p>
			<?php else : ?>
				<div class="itc-mcp-table-wrap">
					<table class="widefat striped">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'App', 'itc-abilities-mcp' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Person', 'itc-abilities-mcp' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Connected', 'itc-abilities-mcp' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Last used', 'itc-abilities-mcp' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Access', 'itc-abilities-mcp' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $rows as $row ) : ?>
								<?php $item = $row['item']; ?>
								<tr>
									<td><strong><?php echo esc_html( $item['name'] ); ?></strong></td>
									<td><a href="<?php echo esc_url( Settings::user_url( $row['user']->ID ) ); ?>"><?php echo esc_html( $row['user']->display_name ); ?></a></td>
									<td><?php echo esc_html( wp_date( $format, (int) $item['created'] ) ); ?></td>
									<td><?php echo $item['last_used'] ? esc_html( wp_date( $format, (int) $item['last_used'] ) ) : esc_html__( 'Never', 'itc-abilities-mcp' ); ?></td>
									<td><?php echo esc_html( Settings::ability_count( count( AbilityAccess::connection_abilities( $row['user']->ID, $item['uuid'] ) ) ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
			<section class="itc-mcp-card itc-mcp-danger">
				<h2><?php esc_html_e( 'End all connections', 'itc-abilities-mcp' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="itc_abilities_mcp_revoke_all">
					<?php wp_nonce_field( 'itc_abilities_mcp_revoke_all' ); ?>
					<p><label><input type="checkbox" name="confirm" value="1" required>
						<?php esc_html_e( 'End every assistant connection on this site. People need to connect again.', 'itc-abilities-mcp' ); ?>
					</label></p>
					<?php submit_button( __( 'End all connections', 'itc-abilities-mcp' ), 'delete', 'submit', false ); ?>
				</form>
			</section>
		</div>
		<?php
	}

	public static function render_activity(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = Activity::settings();
		$entries  = array_reverse( Activity::entries() );
		$format   = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$outcomes = [
			'done'   => __( 'Done', 'itc-abilities-mcp' ),
			'failed' => __( 'Failed', 'itc-abilities-mcp' ),
			'denied'  => __( 'Not allowed', 'itc-abilities-mcp' ),
			'preview' => __( 'Preview, nothing changed', 'itc-abilities-mcp' ),
		];
		Activity::mark_seen();
		?>
		<div class="wrap itc-mcp-admin is-wide">
			<?php self::header( __( 'Activity', 'itc-abilities-mcp' ) ); ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="itc-mcp-card itc-mcp-settings">
				<input type="hidden" name="action" value="itc_mcp_activity">
				<?php wp_nonce_field( 'itc_mcp_activity' ); ?>
				<fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'Activity settings', 'itc-abilities-mcp' ); ?></legend>
					<span class="itc-mcp-actions">
						<label><input type="checkbox" name="log" value="1" <?php checked( $settings['log'] ); ?>> <?php esc_html_e( 'Keep a log', 'itc-abilities-mcp' ); ?></label>
						<label for="itc-mcp-log-days"><?php esc_html_e( 'for', 'itc-abilities-mcp' ); ?></label>
						<input type="number" id="itc-mcp-log-days" name="days" class="small-text" min="1" max="<?php echo esc_attr( (string) Activity::MAX_DAYS ); ?>" step="1" value="<?php echo esc_attr( (string) $settings['days'] ); ?>" aria-describedby="itc-mcp-log-days-help">
						<span><?php esc_html_e( 'days', 'itc-abilities-mcp' ); ?></span>
					</span>
					<p class="description" id="itc-mcp-log-days-help"><?php esc_html_e( 'From 1 to 3650 days. Older entries are removed automatically, also right after you shorten the period.', 'itc-abilities-mcp' ); ?></p>
					<label><input type="checkbox" name="notice" value="1" <?php checked( $settings['notice'] ); ?>> <?php esc_html_e( 'Show a notice in wp-admin after a change', 'itc-abilities-mcp' ); ?></label>
					<label><input type="checkbox" name="email" value="1" <?php checked( $settings['email'] ); ?>> <?php esc_html_e( 'Email the site administrator after each change', 'itc-abilities-mcp' ); ?></label>
				</fieldset>
				<p class="description"><?php esc_html_e( 'The log keeps who, which action, when and the result. It never keeps what was sent or returned.', 'itc-abilities-mcp' ); ?></p>
				<p class="itc-mcp-actions">
					<?php submit_button( __( 'Save', 'itc-abilities-mcp' ), 'secondary', 'save', false ); ?>
					<?php if ( $entries ) : ?>
						<?php submit_button( __( 'Clear the log', 'itc-abilities-mcp' ), 'link-delete', 'clear', false ); ?>
					<?php endif; ?>
				</p>
			</form>
			<?php if ( ! $settings['log'] ) : ?>
				<p><?php esc_html_e( 'The log is off.', 'itc-abilities-mcp' ); ?></p>
			<?php elseif ( ! $entries ) : ?>
				<p><?php esc_html_e( 'No assistant activity yet.', 'itc-abilities-mcp' ); ?></p>
			<?php else : ?>
				<div class="itc-mcp-table-wrap">
					<table class="widefat striped">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'When', 'itc-abilities-mcp' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Action', 'itc-abilities-mcp' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Person', 'itc-abilities-mcp' ); ?></th>
								<th scope="col"><?php esc_html_e( 'App', 'itc-abilities-mcp' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Result', 'itc-abilities-mcp' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $entries as $entry ) : ?>
								<?php $user = get_userdata( (int) $entry['user'] ); ?>
								<tr>
									<td><?php echo esc_html( wp_date( $format, (int) $entry['time'] ) ); ?></td>
									<td><?php echo esc_html( Activity::label( (string) $entry['ability'] ) ); ?><br><code><?php echo esc_html( (string) $entry['ability'] ); ?></code></td>
									<td><?php echo esc_html( $user ? $user->display_name : '#' . (int) $entry['user'] ); ?></td>
									<td><?php echo esc_html( (string) $entry['app'] ); ?></td>
									<td><?php echo esc_html( $outcomes[ $entry['outcome'] ] ?? (string) $entry['outcome'] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function save_activity(): void {
		self::require_admin_post();
		check_admin_referer( 'itc_mcp_activity' );
		if ( isset( $_POST['clear'] ) ) {
			Activity::clear();
		} else {
			Activity::save_settings( wp_unslash( $_POST ) );
		}
		wp_safe_redirect( self::url( self::ACTIVITY, [ 'saved' => '1' ] ) );
		exit;
	}

	private static function require_admin_post(): void {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'Access denied.', 'itc-abilities-mcp' ), '', [ 'response' => 403 ] );
		}
	}
}
