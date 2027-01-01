<?php
/**
 * Manage assistant setup, roles, connections and activity screens.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP_Application_Passwords;

/** Manage the ITC MCP menu and screens. */
final class Admin {
	public const OVERVIEW    = 'itcabmc';
	public const SETTINGS    = 'itcabmc-settings';
	public const CONNECTIONS = 'itcabmc-connections';
	public const ROLES       = 'itcabmc-roles';
	public const ACTIVITY    = 'itcabmc-activity';
	private const KNOWN      = 'itcabmc_known_abilities';

	/**
	 * Register the WordPress hooks for admin.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		// Before WordPress refuses the old page address, which happens ahead of admin_init.
		add_action( 'admin_menu', array( self::class, 'redirect_old_pages' ), 0 );
		add_action( 'admin_post_itcabmc_provider', array( self::class, 'save_provider' ) );
		add_action( 'admin_post_itcabmc_group', array( self::class, 'save_group' ) );
		add_action( 'admin_post_itcabmc_activity', array( self::class, 'save_activity' ) );
		Activity::register();
	}

	/**
	 * Build the URL for this administration screen.
	 *
	 * @param string $page Page.
	 * @param array  $args Arguments supplied by the caller.
	 */
	public static function url( string $page, array $args = array() ): string {
		return add_query_arg( array( 'page' => $page ) + $args, admin_url( 'admin.php' ) );
	}

	/**
	 * The ITC MCP page being shown, or ''. Screen IDs are not used because
	 * WordPress derives them from the menu title, which carries a counter.
	 */
	public static function current_page(): string {
		$page = is_admin() ? sanitize_key( Request::query( 'page' ) ) : '';
		return in_array( $page, array( self::OVERVIEW, self::CONNECTIONS, self::ROLES, AdapterScreen::PAGE, self::ACTIVITY, self::SETTINGS, RepeatStudy::PAGE, WorkAdmin::PAGE ), true ) ? $page : '';
	}

	/**
	 * Check whether the current page shows assistant activity.
	 */
	public static function is_activity_screen(): bool {
		return self::ACTIVITY === self::current_page();
	}

	/**
	 * Register the screen with the WordPress admin menu.
	 */
	public static function menu(): void {
		$new   = count( self::new_abilities() );
		$badge = $new ? ' <span class="awaiting-mod">' . esc_html( number_format_i18n( $new ) ) . '</span>' : '';
		add_menu_page( __( 'ITC MCP: AI assistants', 'itc-abilities-mcp' ), 'ITC MCP' . $badge, 'manage_options', self::OVERVIEW, array( self::class, 'render_overview' ), 'dashicons-rest-api', 81 );
		add_submenu_page( self::OVERVIEW, __( 'ITC MCP: AI assistants', 'itc-abilities-mcp' ), __( 'Overview', 'itc-abilities-mcp' ), 'manage_options', self::OVERVIEW, array( self::class, 'render_overview' ) );
		add_submenu_page( self::OVERVIEW, __( 'Connections', 'itc-abilities-mcp' ), __( 'Connections', 'itc-abilities-mcp' ), 'manage_options', self::CONNECTIONS, array( self::class, 'render_connections' ) );
		add_submenu_page( self::OVERVIEW, __( 'Permissions', 'itc-abilities-mcp' ), __( 'Permissions', 'itc-abilities-mcp' ), 'manage_options', self::ROLES, array( self::class, 'render_roles' ) );
		add_submenu_page( '', __( 'Default server limits', 'itc-abilities-mcp' ), __( 'Default server limits', 'itc-abilities-mcp' ), 'manage_options', AdapterScreen::PAGE, array( AdapterScreen::class, 'render' ) );
		add_submenu_page( self::OVERVIEW, __( 'Activity', 'itc-abilities-mcp' ), __( 'Activity', 'itc-abilities-mcp' ), 'manage_options', self::ACTIVITY, array( self::class, 'render_activity' ) );
		add_submenu_page( self::OVERVIEW, __( 'Settings', 'itc-abilities-mcp' ), __( 'Settings', 'itc-abilities-mcp' ), 'manage_options', self::SETTINGS, array( self::class, 'render_settings' ) );
	}

	/**
	 * Pages from beta 6 and earlier lead to their new place.
	 */
	public static function redirect_old_pages(): void {
		global $pagenow;
		$page = sanitize_key( Request::query( 'page' ) );
		$map  = array(
			'admin.php'           => array(
				'itc-mcp'             => self::OVERVIEW,
				'itc-mcp-connections' => self::CONNECTIONS,
				'itc-mcp-roles'       => self::ROLES,
				'itc-mcp-activity'    => self::ACTIVITY,
			),
			'options-general.php' => array( 'itc-abilities-mcp' => self::OVERVIEW ),
			'users.php'           => array( 'itc-mcp-roles' => self::ROLES ),
			'upload.php'          => array( 'itc-mcp-media-review' => self::CONNECTIONS ),
		);
		if ( isset( $map[ $pagenow ][ $page ] ) && current_user_can( 'manage_options' ) ) {
			wp_safe_redirect( self::url( $map[ $pagenow ][ $page ] ) );
			exit;
		}
	}

	/**
	 * List registered abilities still awaiting administrator review.
	 *
	 * @return list<string> Eligible abilities nobody has turned on or dismissed yet.
	 */
	public static function new_abilities(): array {
		$known = get_option( self::KNOWN, null );
		$all   = array();
		foreach ( Levels::groups() as $group ) {
			$all = array_merge( $all, array_keys( $group['abilities'] ) );
		}
		if ( ! is_array( $known ) ) {
			// First run: abilities already granted to a role count as known.
			$granted = array();
			foreach ( array_keys( wp_roles()->get_names() ) as $role ) {
				$granted = array_merge( $granted, AbilityAccess::defaults( $role ) );
			}
			$known = array_values( array_unique( $granted ) );
			update_option( self::KNOWN, $known, false );
		}
		return array_values( array_diff( $all, $known ) );
	}

	/**
	 * Remember which abilities an administrator has reviewed.
	 *
	 * @param array $names Registered ability names.
	 */
	public static function mark_known( array $names ): void {
		$known = get_option( self::KNOWN, array() );
		update_option( self::KNOWN, array_values( array_unique( array_merge( is_array( $known ) ? $known : array(), $names ) ) ), false );
	}

	/**
	 * Roles that have at least one ability of the group.
	 *
	 * @param array $abilities Abilities included in the operation.
	 */
	private static function roles_with( array $abilities ): array {
		$roles = array();
		foreach ( wp_roles()->get_names() as $role => $label ) {
			if ( array_intersect( array_keys( $abilities ), AbilityAccess::defaults( $role ) ) ) {
				$roles[] = translate_user_role( $label );
			}
		}
		return $roles;
	}

	/**
	 * Summarize the access levels represented in a set of abilities.
	 *
	 * @param array $abilities Abilities included in the operation.
	 */
	private static function level_summary( array $abilities ): string {
		$counts = array_count_values( array_map( array( Levels::class, 'of' ), $abilities ) );
		$parts  = array();
		foreach ( Levels::labels() as $level => $label ) {
			if ( ! empty( $counts[ $level ] ) ) {
				$parts[] = number_format_i18n( $counts[ $level ] ) . ' ' . mb_strtolower( $label );
			}
		}
		return implode( ' · ', $parts );
	}

	/**
	 * Print the screen heading and current site identity.
	 *
	 * @param string $title Title.
	 */
	private static function header( string $title ): void {
		echo '<h1>' . esc_html( $title ) . '</h1>';
		SiteContext::render();
		if ( '1' === Request::query( 'saved' ) ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Saved.', 'itc-abilities-mcp' ) . '</p></div>';
		}
	}

	/**
	 * Display setup instructions and connector readiness.
	 */
	public static function render_overview(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$connected = (bool) get_option( ConnectionPolicy::ENABLED );
		$problems  = Readiness::problems();
		$ready     = ! $problems;
		?>
		<div class="wrap itcabmc-admin">
			<?php self::header( __( 'ITC MCP: AI assistants', 'itc-abilities-mcp' ) ); ?>
			<p><?php esc_html_e( 'Choose what each person or role can do through an assistant.', 'itc-abilities-mcp' ); ?></p>
			<div class="itcabmc-stack">
				<?php WorkAdmin::notice(); ?>
				<?php GuidedSetup::render(); ?>
				<?php AbilityWatch::render(); ?>
				<section id="itcabmc-connection-setup" class="itcabmc-card">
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
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="itcabmc-actions">
						<input type="hidden" name="action" value="itcabmc_save">
						<?php wp_nonce_field( 'itcabmc_toggle' ); ?>
						<?php
						if ( $ready ) :
							?>
							<input type="hidden" name="edit_site_preference" value="1"><?php endif; ?>
						<label><input type="checkbox" name="enabled" value="1"
						<?php
						checked( $connected );
						disabled( ! $ready );
						?>
						> <?php esc_html_e( 'Allow assistants to connect on this site', 'itc-abilities-mcp' ); ?></label>
						<?php if ( $ready ) : ?>
							<?php submit_button( __( 'Save', 'itc-abilities-mcp' ), 'secondary', 'submit', false ); ?>
						<?php endif; ?>
					</form>
					<?php if ( $connected && $ready && ! NetworkSettings::paused() ) : ?>
						<?php AssistantGuide::setup(); ?>
						<p><a href="<?php echo esc_url( self::url( self::CONNECTIONS ) ); ?>"><?php esc_html_e( 'Check who connected', 'itc-abilities-mcp' ); ?></a> ·
							<a href="<?php echo esc_url( self::url( self::ROLES ) ); ?>"><?php esc_html_e( 'Review role permissions', 'itc-abilities-mcp' ); ?></a> ·
							<a href="<?php echo esc_url( admin_url( 'site-health.php' ) ); ?>"><?php esc_html_e( 'Troubleshoot the connection', 'itc-abilities-mcp' ); ?></a></p>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'Turning this site off pauses its assistants. Its connections and permissions are kept.', 'itc-abilities-mcp' ); ?></p>
					<?php endif; ?>
				</section>
				<?php RepeatStudy::invitation(); ?>
				<p><a href="<?php echo esc_url( self::url( self::SETTINGS ) ); ?>"><?php esc_html_e( 'Advanced settings and provider controls', 'itc-abilities-mcp' ); ?></a></p>
			</div>
		</div>
		<?php
	}

	/** Advanced controls affect more than a single connection. */
	public static function render_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$new = self::new_abilities();
		?>
		<div class="wrap itcabmc-admin">
			<?php self::header( __( 'Settings', 'itc-abilities-mcp' ) ); ?>
			<div class="itcabmc-stack">
				<?php ProtectionPolicy::render(); ?>
				<section class="itcabmc-card">
					<h2><?php esc_html_e( 'Site and sign-in', 'itc-abilities-mcp' ); ?></h2>
					<a href="<?php echo esc_url( self::url( self::OVERVIEW ) . '#itcabmc-connection-setup' ); ?>"><?php esc_html_e( 'Configure assistant connections', 'itc-abilities-mcp' ); ?></a>
					<p><?php esc_html_e( 'Reviewed Adapter builds', 'itc-abilities-mcp' ); ?> · <?php echo esc_html( implode( ', ', AdapterPolicy::versions() ) ); ?></p>
					<?php if ( ! is_multisite() ) : ?>
						<a href="<?php echo esc_url( self::url( RepeatStudy::PAGE ) ); ?>"><?php esc_html_e( 'Product research and sharing preferences', 'itc-abilities-mcp' ); ?></a>
					<?php endif; ?>
				</section>

				<section class="itcabmc-card">
					<header class="itcabmc-card-header">
						<h2><?php esc_html_e( 'Abilities on this site', 'itc-abilities-mcp' ); ?></h2>
						<a href="<?php echo esc_url( self::url( self::ROLES ) ); ?>"><?php esc_html_e( 'Choose per role', 'itc-abilities-mcp' ); ?></a>
					</header>
					<p class="description"><?php esc_html_e( 'ITC sign-in lets you choose abilities. MCP Adapter controls only block tools that plugins already provide. Neither changes WordPress permissions.', 'itc-abilities-mcp' ); ?></p>
					<?php $groups = Levels::display_groups(); ?>
					<?php if ( ! $groups ) : ?>
						<p><?php esc_html_e( 'No plugin on this site offers abilities to assistants yet.', 'itc-abilities-mcp' ); ?></p>
					<?php endif; ?>
					<ul class="itcabmc-groups">
						<?php foreach ( $groups as $key => $group ) : ?>
							<?php
							if ( isset( $group['adapter'] ) ) {
								self::adapter_row( $group );
								continue;
							}
							$names = array_keys( $group['abilities'] );
							$fresh = array_intersect( $names, $new );
							$roles = self::roles_with( $group['abilities'] );
							?>
							<li class="itcabmc-group">
								<div>
									<strong><?php echo esc_html( $group['label'] ); ?></strong> <span class="itcabmc-route"><?php esc_html_e( 'ITC sign-in', 'itc-abilities-mcp' ); ?></span>
									<?php if ( $fresh ) : ?>
										<span class="itcabmc-badge is-new"><?php echo esc_html( sprintf( /* translators: %s: number of new abilities. */ _n( '%s new', '%s new', count( $fresh ), 'itc-abilities-mcp' ), number_format_i18n( count( $fresh ) ) ) ); ?></span>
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
								<?php if ( in_array( $key, array( 'itcabmc-content', 'itc-work' ), true ) ) : ?>
									<a href="<?php echo esc_url( self::url( self::ROLES ) ); ?>"><?php esc_html_e( 'Manage in Permissions', 'itc-abilities-mcp' ); ?></a>
								<?php elseif ( $fresh || ! $roles ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="itcabmc-actions">
										<input type="hidden" name="action" value="itcabmc_group">
										<input type="hidden" name="group" value="<?php echo esc_attr( $key ); ?>">
										<?php wp_nonce_field( 'itcabmc_group_' . $key ); ?>
										<?php submit_button( __( 'Turn on for administrators', 'itc-abilities-mcp' ), 'secondary', 'turn_on', false ); ?>
										<?php if ( $fresh ) : ?>
											<?php submit_button( __( 'Keep off', 'itc-abilities-mcp' ), 'link', 'dismiss', false ); ?>
										<?php endif; ?>
									</form>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
					<details><summary><?php esc_html_e( 'Advanced', 'itc-abilities-mcp' ); ?></summary>
						<p><a href="<?php echo esc_url( self::url( AdapterScreen::PAGE ) ); ?>"><?php esc_html_e( 'Review strict default server limits', 'itc-abilities-mcp' ); ?></a></p>
					</details>
				</section>
			</div>
		</div>
		<?php
	}

	/**
	 * Existing Adapter tools have a site veto only, never an OAuth grant.
	 *
	 * @param array $group Provider inventory.
	 */
	private static function adapter_row( array $group ): void {
		$provider = $group['adapter'];
		$pending  = ! empty( $group['pending'] );
		$settings = reset( $group['abilities'] )->get_meta()['itcabmc_settings'] ?? '';
		$off      = in_array( $provider, AdapterLimits::providers(), true );
		$intent   = $off ? 'restore' : 'block';
		?>
		<li class="itcabmc-group itcabmc-provider">
			<div>
				<strong><?php echo esc_html( $group['label'] ); ?></strong> <span class="itcabmc-route"><?php esc_html_e( 'MCP Adapter', 'itc-abilities-mcp' ); ?></span>
				<p class="description">
					<strong><?php echo $pending ? esc_html__( 'Off in plugin settings', 'itc-abilities-mcp' ) : ( $off ? esc_html__( 'Off for everyone', 'itc-abilities-mcp' ) : esc_html__( 'On', 'itc-abilities-mcp' ) ); ?></strong>
					· <?php echo esc_html( Settings::ability_count( count( $group['abilities'] ) ) ); ?>
					<?php if ( ! $off && ! $pending ) : ?>
						· <?php echo AdapterLimits::active() ? esc_html__( 'Strict limits apply', 'itc-abilities-mcp' ) : esc_html__( 'Plugin permissions still apply', 'itc-abilities-mcp' ); ?>
					<?php endif; ?>
				</p>
			</div>
			<?php if ( $pending ) : ?>
				<div class="itcabmc-actions">
					<a href="<?php echo esc_url( self::url( self::ROLES ) ); ?>"><?php esc_html_e( 'Manage in Permissions', 'itc-abilities-mcp' ); ?></a>
					<?php if ( is_string( $settings ) && preg_match( '/^options-[a-z]+\.php#[a-z0-9-]+$/D', $settings ) ) : ?>
						<a class="button" href="<?php echo esc_url( admin_url( $settings ) ); ?>"><?php esc_html_e( 'Review settings', 'itc-abilities-mcp' ); ?></a>
					<?php endif; ?>
				</div>
			<?php else : ?>
			<form class="itcabmc-actions" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="itcabmc_provider">
				<input type="hidden" name="provider" value="<?php echo esc_attr( $provider ); ?>">
				<input type="hidden" name="intent" value="<?php echo esc_attr( $intent ); ?>">
				<?php wp_nonce_field( 'itcabmc_provider_' . $intent . '_' . $provider, 'itcabmc_nonce_' . $provider ); ?>
				<?php submit_button( $off ? __( 'Turn on', 'itc-abilities-mcp' ) : __( 'Turn off', 'itc-abilities-mcp' ), 'secondary', '', false ); ?>
				<a href="<?php echo esc_url( self::url( self::ROLES ) ); ?>"><?php esc_html_e( 'Manage in Permissions', 'itc-abilities-mcp' ); ?></a>
			</form>
			<?php endif; ?>
			<details class="itcabmc-provider-info">
					<summary><?php esc_html_e( 'What can these tools do?', 'itc-abilities-mcp' ); ?></summary>
					<?php if ( $pending ) : ?>
						<p class="description"><?php esc_html_e( 'You can block tools before connecting the plugin. Saving a role does not enable these tools.', 'itc-abilities-mcp' ); ?></p>
					<?php else : ?>
					<p class="description"><?php esc_html_e( 'Turning this off blocks all these tools on the default server. Turning it back on keeps role and user restrictions. Descriptions and effects come from the plugin.', 'itc-abilities-mcp' ); ?></p>
					<?php endif; ?>
					<ul>
						<?php foreach ( $group['abilities'] as $ability ) : ?>
							<li><strong><?php echo esc_html( $ability->get_label() ); ?></strong> <?php AbilityPicker::impact( $ability ); ?>
								<?php if ( '' !== trim( $ability->get_description() ) ) : ?>
									<br><span class="description"><?php echo esc_html( $ability->get_description() ); ?></span>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</details>
		</li>
		<?php
	}

	/** Apply a single provider veto without changing any saved selections. */
	public static function save_provider(): void {
		self::require_admin_post();
		$provider = Request::field( 'provider' );
		$disabled = AdapterLimits::providers();
		$off      = in_array( $provider, $disabled, true );
		$intent   = $off ? 'restore' : 'block';
		check_admin_referer( 'itcabmc_provider_' . $intent . '_' . $provider, 'itcabmc_nonce_' . $provider );
		if ( Request::field( 'intent' ) !== $intent || ! in_array( $provider, array_column( array_filter( Levels::display_groups(), static fn( $group ) => empty( $group['pending'] ) ), 'adapter' ), true ) ) {
			wp_die( esc_html__( 'Reload and review this provider.', 'itc-abilities-mcp' ) );
		}
		$next = $off ? array_values( array_diff( $disabled, array( $provider ) ) ) : array_merge( $disabled, array( $provider ) );
		update_option( 'itcabmc_disabled_providers', $next, false );
		if ( AdapterLimits::providers() !== $next ) {
			wp_die( esc_html__( 'Could not save this change.', 'itc-abilities-mcp' ) );
		}
		wp_safe_redirect( self::url( self::SETTINGS, array( 'saved' => '1' ) ) );
		exit;
	}

	/**
	 * Apply a reviewed change to a group of abilities.
	 */
	public static function save_group(): void {
		self::require_admin_post();
		$key = isset( $_POST['group'] ) && is_string( $_POST['group'] ) ? sanitize_text_field( wp_unslash( $_POST['group'] ) ) : '';
		check_admin_referer( 'itcabmc_group_' . $key );
		$groups = Levels::groups();
		if ( 'itcabmc-content' === $key || ! isset( $groups[ $key ] ) ) {
			wp_die(
				esc_html__( 'These abilities are no longer available.', 'itc-abilities-mcp' ),
				'',
				array(
					'response'  => 404,
					'back_link' => true,
				)
			);
		}
		$names = array_keys( $groups[ $key ]['abilities'] );
		if ( isset( $_POST['turn_on'] ) ) {
			$current = AbilityAccess::defaults( 'administrator' );
			update_option( AbilityAccess::role_key( 'administrator' ), AbilityAccess::selection( array_unique( array_merge( $current, $names ) ) ), false );
		}
		self::mark_known( $names );
		wp_safe_redirect( self::url( self::SETTINGS, array( 'saved' => '1' ) ) );
		exit;
	}

	/** Roles with more people than this need an extra confirmation. */
	public const LARGE_ROLE = 50;

	/**
	 * Display the site's role policy editor.
	 */
	public static function render_roles(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="wrap itcabmc-admin">';
		self::header( __( 'Permissions', 'itc-abilities-mcp' ) );
		echo '<p>' . esc_html__( 'Set defaults by role. Limit individual connections separately.', 'itc-abilities-mcp' ) . ' <a href="' . esc_url( self::url( self::CONNECTIONS ) ) . '">' . esc_html__( 'Connections', 'itc-abilities-mcp' ) . '</a></p>';
		Settings::render_role_access();
		echo '</div>';
	}

	/**
	 * Collect active connections belonging to users on this site.
	 *
	 * @return list<array{user:\WP_User, item:array}> Assistant connections on this site, newest first.
	 */
	public static function all_connections(): array {
		$rows  = array();
		$users = get_users(
			array(
				'meta_key' => '_application_passwords', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only accounts with Application Passwords can have OAuth connections.
				'fields'   => 'all',
			)
		);
		foreach ( $users as $user ) {
			foreach ( WP_Application_Passwords::get_user_application_passwords( $user->ID ) as $item ) {
				if ( ConnectionPolicy::active_record( $user->ID, $item ) ) {
					$rows[] = array(
						'user' => $user,
						'item' => $item,
					);
				}
			}
		}
		usort( $rows, static fn ( array $a, array $b ): int => (int) $b['item']['created'] <=> (int) $a['item']['created'] );
		return $rows;
	}

	/**
	 * Display the active assistant connections and their controls.
	 */
	public static function render_connections(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$rows   = self::all_connections();
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		?>
		<div class="wrap itcabmc-admin is-wide">
			<?php self::header( __( 'Connections', 'itc-abilities-mcp' ) ); ?>
			<?php AccessCheck::report( $rows ); ?>
			<p><?php esc_html_e( 'Test AI access checks the next authenticated discovery response. Use the simulator for individual restrictions. Other clients and the default Adapter endpoint have separate permissions.', 'itc-abilities-mcp' ); ?></p>
			<p><a class="button" href="<?php echo esc_url( self::url( WorkAdmin::PAGE ) . '#itc-assign' ); ?>"><?php esc_html_e( 'Assign selected content', 'itc-abilities-mcp' ); ?></a></p>
			<?php if ( '' !== Request::query( 'ended' ) ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'Connection ended on this site.', 'itc-abilities-mcp' ); ?></p></div>
			<?php endif; ?>
			<?php if ( '1' === Request::query( 'revoked' ) ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'All connections on this site were ended.', 'itc-abilities-mcp' ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'Apps that people connected with their own WordPress account. Open a person to limit one connection or block their access.', 'itc-abilities-mcp' ); ?></p>
			<?php if ( ! $rows ) : ?>
				<p><?php esc_html_e( 'No assistant is connected yet.', 'itc-abilities-mcp' ); ?></p>
			<?php else : ?>
				<div class="itcabmc-table-wrap">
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
									<td><strong><?php echo esc_html( $item['name'] ); ?></strong><br><?php echo esc_html( ConnectionPolicy::discovery_status( $row['user']->ID, $item['uuid'] ) ); ?>
									<details class="itcabmc-connection"><summary><?php esc_html_e( 'End connection', 'itc-abilities-mcp' ); ?></summary>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
											<input type="hidden" name="action" value="itcabmc_save">
											<input type="hidden" name="connection" value="<?php echo esc_attr( $item['uuid'] ); ?>">
											<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $row['user']->ID ); ?>">
											<input type="hidden" name="from_connections" value="1">
											<?php wp_nonce_field( 'itcabmc_' . $item['uuid'] ); ?>
											<label><input required type="checkbox" name="confirm_revoke" value="1"> <?php esc_html_e( 'Require a new sign-in for this connection.', 'itc-abilities-mcp' ); ?></label>
											<?php submit_button( __( 'End connection', 'itc-abilities-mcp' ), 'delete', 'revoke', false, array( 'id' => '' ) ); ?>
										</form>
									</details></td>
							<td><a href="<?php echo esc_url( Settings::user_url( $row['user']->ID ) . '#itcabmc-connection-' . $item['uuid'] ); ?>"><?php echo esc_html( $row['user']->display_name ); ?></a></td>
									<td><?php echo esc_html( wp_date( $format, (int) $item['created'] ) ); ?></td>
									<td><?php echo $item['last_used'] ? esc_html( wp_date( $format, (int) $item['last_used'] ) ) : esc_html__( 'No recorded use', 'itc-abilities-mcp' ); ?></td>
									<td><?php echo esc_html( Settings::ability_count( count( AbilityAccess::connection_abilities( $row['user']->ID, $item['uuid'] ) ) ) ); ?>
									<?php AccessCheck::button( $row['user']->ID, $item['uuid'] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
			<section class="itcabmc-card itcabmc-danger">
				<h2><?php esc_html_e( 'End all connections', 'itc-abilities-mcp' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="itcabmc_revoke_all">
					<?php wp_nonce_field( 'itcabmc_revoke_all' ); ?>
					<p><label><input type="checkbox" name="confirm" value="1" required>
						<?php esc_html_e( 'End every assistant connection on this site. People need to connect again.', 'itc-abilities-mcp' ); ?>
					</label></p>
					<?php submit_button( __( 'End all connections', 'itc-abilities-mcp' ), 'delete', 'submit', false ); ?>
				</form>
			</section>
		</div>
		<?php
	}

	/**
	 * Display the site's activity history, filters and settings.
	 */
	public static function render_activity(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = Activity::settings();
		$entries  = array_reverse( Activity::entries() );
		$format   = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$outcomes = array(
			'requested'  => __( 'Access requested, no grant issued', 'itc-abilities-mcp' ),
			'done'       => __( 'Done', 'itc-abilities-mcp' ),
			'failed'     => __( 'Failed', 'itc-abilities-mcp' ),
			'denied'     => __( 'Not allowed', 'itc-abilities-mcp' ),
			'correction' => __( 'Correction requested, nothing saved', 'itc-abilities-mcp' ),
			'proposed'   => __( 'Sent for review, page unchanged', 'itc-abilities-mcp' ),
			'preview'    => __( 'Preview, nothing changed', 'itc-abilities-mcp' ),
		);
		Activity::mark_seen();
		?>
		<div class="wrap itcabmc-admin is-wide">
			<?php self::header( __( 'Activity', 'itc-abilities-mcp' ) ); ?>

			<?php if ( ! $settings['log'] ) : ?>
				<p><?php esc_html_e( 'The log is off.', 'itc-abilities-mcp' ); ?></p>
			<?php elseif ( ! $entries ) : ?>
				<p><?php esc_html_e( 'No assistant activity or access changes recorded yet.', 'itc-abilities-mcp' ); ?></p>
			<?php else : ?>
				<?php
				$people = array();
				foreach ( array_filter( array_unique( array_merge( array_column( $entries, 'user' ), array_column( $entries, 'actor' ) ) ) ) as $id ) {
					$person        = get_userdata( (int) $id );
					$people[ $id ] = $person ? $person->display_name : '#' . $id;
				}
				natcasesort( $people );
				?>
				<div id="itcabmc-activity-filters" hidden>
					<div class="itcabmc-actions">
						<label><?php esc_html_e( 'Person', 'itc-abilities-mcp' ); ?>
							<select name="person"><option value=""><?php esc_html_e( 'All users', 'itc-abilities-mcp' ); ?></option>
								<?php foreach ( $people as $id => $name ) : ?>
									<option value="<?php echo esc_attr( (string) $id ); ?>" <?php selected( (string) $id, absint( Request::query( 'person' ) ) ); ?>><?php echo esc_html( $name . ' (#' . $id . ')' ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
						<label><?php esc_html_e( 'From', 'itc-abilities-mcp' ); ?> <input name="from" type="datetime-local"></label>
						<label><?php esc_html_e( 'Through', 'itc-abilities-mcp' ); ?> <input name="through" type="datetime-local"></label>
						<button type="button" class="button"><?php esc_html_e( 'Clear filters', 'itc-abilities-mcp' ); ?></button>
					</div>
					<p class="description"><?php echo esc_html( sprintf( /* translators: %s: site timezone. */ __( 'Site timezone: %s', 'itc-abilities-mcp' ), wp_timezone_string() ) ); ?></p>
					<p role="status" data-none="<?php esc_attr_e( 'No activity matches these filters.', 'itc-abilities-mcp' ); ?>" data-range="<?php esc_attr_e( 'Choose an end time at or after the start time.', 'itc-abilities-mcp' ); ?>" data-count="<?php /* translators: %s: number of matching events. */ esc_attr_e( 'Matching events: %s', 'itc-abilities-mcp' ); ?>"></p>
				</div>
				<div class="itcabmc-table-wrap">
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
								<?php $event = isset( $entry['event'] ); ?>
								<tr data-activity-actor="<?php echo esc_attr( (string) ( $entry['actor'] ?? '' ) ); ?>" data-activity-person="<?php echo esc_attr( (string) $entry['user'] ); ?>" data-minute="<?php echo esc_attr( wp_date( 'Y-m-d\TH:i', (int) $entry['time'] ) ); ?>">
									<td><?php echo esc_html( wp_date( $format, (int) $entry['time'] ) ); ?></td>
									<td><?php if ( $event ) : ?>
										<?php echo esc_html( Activity::access_label( $entry['event'] ) ); ?><br>
										<span class="description"><?php printf( /* translators: %s: actor. */ esc_html__( 'By %s', 'itc-abilities-mcp' ), esc_html( $people[ $entry['actor'] ] ?? __( 'System', 'itc-abilities-mcp' ) ) ); ?></span>
									<?php else : ?>
										<?php echo esc_html( Activity::label( $entry['ability'] ) ); ?><br><code><?php echo esc_html( $entry['ability'] ); ?></code>
										<?php EditorialActivity::render( $entry ); ?>
									<?php endif; ?></td>
									<td><?php echo esc_html( $people[ $entry['user'] ] ?? '—' ); ?></td>
									<td><?php echo esc_html( $entry['app'] ?? '—' ); ?></td>
									<td><?php echo esc_html( $outcomes[ $entry['outcome'] ] ?? (string) $entry['outcome'] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
			<details class="itcabmc-connection">
				<summary><?php esc_html_e( 'Activity settings', 'itc-abilities-mcp' ); ?></summary>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="itcabmc-card itcabmc-settings">
				<input type="hidden" name="action" value="itcabmc_activity">
				<?php wp_nonce_field( 'itcabmc_activity' ); ?>
				<fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'Activity settings', 'itc-abilities-mcp' ); ?></legend>
					<span class="itcabmc-actions">
						<label><input type="checkbox" name="log" value="1" <?php checked( $settings['log'] ); ?>> <?php esc_html_e( 'Keep a log', 'itc-abilities-mcp' ); ?></label>
						<label for="itcabmc-log-days"><?php esc_html_e( 'for', 'itc-abilities-mcp' ); ?></label>
						<input type="number" id="itcabmc-log-days" name="days" class="small-text" min="1" max="<?php echo esc_attr( (string) Activity::MAX_DAYS ); ?>" step="1" value="<?php echo esc_attr( (string) $settings['days'] ); ?>" aria-describedby="itcabmc-log-days-help">
						<span><?php esc_html_e( 'days', 'itc-abilities-mcp' ); ?></span>
					</span>
					<p class="description" id="itcabmc-log-days-help"><?php esc_html_e( 'Keeps up to 1,000 events for the number of days you choose. Turning off logging clears the history.', 'itc-abilities-mcp' ); ?></p>
					<label><input type="checkbox" name="notice" value="1" <?php checked( $settings['notice'] ); ?>> <?php esc_html_e( 'Show a notice in wp-admin after a change', 'itc-abilities-mcp' ); ?></label>
					<label><input type="checkbox" name="email" value="1" <?php checked( $settings['email'] ); ?>> <?php esc_html_e( 'Email the site administrator after each change', 'itc-abilities-mcp' ); ?></label>
				</fieldset>
				<p class="description"><?php esc_html_e( 'The log records the person, action, time and outcome. Editorial saves can include post and revision IDs. Prompts and content are never stored in the log.', 'itc-abilities-mcp' ); ?></p>
				<p class="itcabmc-actions">
					<?php submit_button( __( 'Save', 'itc-abilities-mcp' ), 'secondary', 'save', false ); ?>
					<?php if ( $entries ) : ?>
						<label><input type="checkbox" name="confirm_clear" value="1"> <?php esc_html_e( 'Confirm deleting the recorded history', 'itc-abilities-mcp' ); ?></label>
						<?php submit_button( __( 'Clear the log', 'itc-abilities-mcp' ), 'link-delete', 'clear', false ); ?>
					<?php endif; ?>
				</p>
			</form>
			</details>
		</div>
		<?php
	}

	/**
	 * Validate and save the selected activity settings or clear the log.
	 */
	public static function save_activity(): void {
		self::require_admin_post();
		check_admin_referer( 'itcabmc_activity' );
		$clearing = isset( $_POST['clear'] ) || empty( $_POST['log'] );
		if ( $clearing && Activity::entries() && '1' !== Request::field( 'confirm_clear' ) ) {
			wp_die(
				esc_html__( 'Confirm deleting the recorded history first.', 'itc-abilities-mcp' ),
				'',
				array(
					'response'  => 400,
					'back_link' => true,
				)
			);
		}
		if ( isset( $_POST['clear'] ) ) {
			Activity::clear();
			Activity::access_change( 'cleared' );
		} else {
			Activity::save_settings(
				array(
					'log'    => Request::field( 'log' ),
					'notice' => Request::field( 'notice' ),
					'email'  => Request::field( 'email' ),
					'days'   => Request::field( 'days' ),
				)
			);
		}
		wp_safe_redirect( self::url( self::ACTIVITY, array( 'saved' => '1' ) ) );
		exit;
	}

	/**
	 * Require a POST request from a site administrator.
	 */
	private static function require_admin_post(): void {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== Request::method() ) {
			wp_die( esc_html__( 'Access denied.', 'itc-abilities-mcp' ), '', array( 'response' => 403 ) );
		}
	}
}
