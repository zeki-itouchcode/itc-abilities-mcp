<?php
/**
 * Local setup checks, individual access presets and a read-only permission simulator.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP_User;

/** Guide site administrators through one person's first connection. */
final class GuidedSetup {
	/** Keep the three common tasks visible, with more specific choices under Advanced. */
	private const STARTERS = array( 'researcher', 'writer', 'draft' );

	/** Custom choices are a closed list. New registrations never expand a preset. */
	private const OPTIONS = array(
		'itc-work/find',
		'itc-work/inspect',
		'itc-work/analyze',
		'itc-work/propose',
		'itc-work/integrations',
		'itcabmc-content/create-draft-post',
		'itcabmc-content/create-draft-page',
	);

	/** Register admin-only setup controls. */
	public static function register(): void {
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_post_itcabmc_apply_preset', array( self::class, 'save' ) );
	}

	/** Load the progressive enhancements on Overview only. */
	public static function assets(): void {
		if ( Admin::OVERVIEW !== Admin::current_page() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$base = dirname( __DIR__ );
		$root = $base . '/itc-abilities-mcp.php';
		$css  = 'assets/css/guided-setup.css';
		$js   = 'assets/js/guided-setup.js';
		wp_enqueue_style( 'itcabmc-setup', plugins_url( $css, $root ), array( 'itcabmc-admin' ), (string) filemtime( $base . '/' . $css ) );
		wp_enqueue_script( 'itcabmc-setup', plugins_url( $js, $root ), array(), (string) filemtime( $base . '/' . $js ), true );
	}

	/** Explicit starting selections. These never change the user's WordPress role. */
	private static function presets(): array {
		$research = array( 'itc-work/find', 'itc-work/inspect' );
		$analysis = array_merge( $research, array( 'itc-work/analyze' ) );
		$proposal = array_merge( $analysis, array( 'itc-work/propose' ) );
		return array(
			'researcher'    => array( __( 'Read selected pages', 'itc-abilities-mcp' ), __( 'Find and read only the pages or posts you assign. No changes or suggestions.', 'itc-abilities-mcp' ), $research ),
			'writer'        => array( __( 'Suggest edits to selected pages', 'itc-abilities-mcp' ), __( 'Read assigned pages or posts and suggest text changes. An administrator decides what to apply.', 'itc-abilities-mcp' ), array_merge( $research, array( 'itc-work/propose' ) ) ),
			'draft'         => array( __( 'Create new drafts', 'itc-abilities-mcp' ), __( 'Save new draft posts directly, without an assignment. Existing pages and posts stay unchanged.', 'itc-abilities-mcp' ), array( 'itcabmc-content/create-draft-post' ) ),
			'seo'           => array( __( 'SEO', 'itc-abilities-mcp' ), __( 'Find, inspect and analyze assigned content.', 'itc-abilities-mcp' ), $analysis ),
			'accessibility' => array( __( 'Accessibility', 'itc-abilities-mcp' ), __( 'Inspect assigned items, analyze issues and suggest fixes.', 'itc-abilities-mcp' ), array( 'itc-work/inspect', 'itc-work/analyze', 'itc-work/propose' ) ),
			'marketing'     => array( __( 'Marketing', 'itc-abilities-mcp' ), __( 'Find and analyze assigned content, then propose changes.', 'itc-abilities-mcp' ), $proposal ),
			'agency'        => array( __( 'Agency', 'itc-abilities-mcp' ), __( 'Review assigned content, propose changes and check integrations.', 'itc-abilities-mcp' ), array_merge( $proposal, array( 'itc-work/integrations' ) ) ),
			'custom'        => array( __( 'Custom', 'itc-abilities-mcp' ), __( 'Choose individual assignment or draft creation tools.', 'itc-abilities-mcp' ), array() ),
		);
	}

	/** Include only reviewed, registered ITC sign-in tools. */
	private static function catalog(): array {
		$tools = array();
		foreach ( Levels::groups() as $group ) {
			$tools += $group['abilities'];
		}
		return $tools;
	}

	/**
	 * Resolve a site member without silently falling back to the administrator.
	 *
	 * @param string $identifier Username or #ID.
	 */
	private static function person( string $identifier ): ?WP_User {
		if ( str_starts_with( $identifier, '#' ) ) {
			$id = (int) substr( $identifier, 1 );
			if ( $id < 1 || '#' . $id !== $identifier ) {
				return null;
			}
			$user = get_userdata( $id );
		} else {
			$user = get_user_by( 'login', $identifier );
		}
		return $user && AccountAccess::is_site_member( $user->ID ) ? $user : null;
	}

	/** Only offer the sign-in URL when WordPress has registered a local POST route. */
	private static function has_route(): bool {
		$routes = rest_get_server()->get_routes();
		foreach ( $routes[ '/mcp/' . ConnectionPolicy::SERVER ] ?? array() as $handler ) {
			if ( ! empty( $handler['methods']['POST'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Show the site preference separately from whether an app can sign in now.
	 *
	 * @param ?WP_User $user Person to return to after saving the site preference.
	 * @return bool Whether local checks passed for ITC sign-in.
	 */
	private static function site_step( ?WP_User $user ): bool {
		$enabled = (bool) get_option( ConnectionPolicy::ENABLED );
		$issues  = Readiness::problems();
		$ready   = ! $issues;
		// Network pauses leave each site's preference editable.
		if ( NetworkSettings::paused() ) {
			$issues[] = __( 'Ask a network administrator to resume MCP access in Network Admin → Settings.', 'itc-abilities-mcp' );
		}
		if ( $enabled && ! $issues && ! self::has_route() ) {
			$issues[] = __( 'WordPress did not register the MCP sign-in route. Check that the adapter is active and only one plugin owns this route.', 'itc-abilities-mcp' );
		}
		$available = $enabled && ! $issues;
		$status    = match ( true ) {
			(bool) $issues => __( 'Action needed', 'itc-abilities-mcp' ),
			! $enabled     => __( 'Off', 'itc-abilities-mcp' ),
			default        => __( 'Local checks passed', 'itc-abilities-mcp' ),
		};
		?>
		<details class="itcabmc-step" id="itcabmc-connection-setup" <?php echo $available ? '' : 'open'; ?>>
			<summary>
				<span class="itcabmc-step-number" aria-hidden="true">1</span>
				<strong><?php esc_html_e( 'Set up assistant sign-in', 'itc-abilities-mcp' ); ?></strong>
				<span class="itcabmc-state <?php echo $available ? 'is-ready' : 'needs-review'; ?>"><?php echo esc_html( $status ); ?></span>
			</summary>
			<div class="itcabmc-step-body">
				<?php if ( $issues ) : ?>
					<ul class="ul-disc">
						<?php foreach ( $issues as $issue ) : ?>
							<li><?php echo esc_html( $issue ); ?></li>
						<?php endforeach; ?>
					</ul>
					<p><a href="<?php echo esc_url( admin_url( 'site-health.php' ) ); ?>"><?php esc_html_e( 'Site Health', 'itc-abilities-mcp' ); ?></a></p>
				<?php endif; ?>
				<?php if ( $ready || $enabled ) : ?>
					<p class="description">
						<?php
						if ( ! $enabled ) {
							esc_html_e( 'Turn on sign-in and save. Existing connections can resume with their saved permissions. This adds no new tools.', 'itc-abilities-mcp' );
						} elseif ( $issues ) {
							esc_html_e( 'Sign-in is enabled but unavailable. Turn it off to keep connections paused when the issue is resolved.', 'itc-abilities-mcp' );
						} else {
							esc_html_e( 'Turning off sign-in pauses existing connections and keeps their permissions. Turn it back on to resume access.', 'itc-abilities-mcp' );
						}
						?>
					</p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="itcabmc-actions">
						<input type="hidden" name="action" value="itcabmc_save">
						<input type="hidden" name="edit_site_preference" value="1">
						<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) ( $user->ID ?? 0 ) ); ?>">
						<?php wp_nonce_field( 'itcabmc_toggle' ); ?>
						<?php if ( $ready ) : ?>
							<label><input type="checkbox" name="enabled" value="1" <?php checked( $enabled ); ?>> <?php esc_html_e( 'Allow assistants to connect on this site', 'itc-abilities-mcp' ); ?></label>
						<?php endif; ?>
						<button class="button <?php echo $enabled ? '' : 'button-primary'; ?>" type="submit" name="submit"><?php echo $ready ? esc_html__( 'Save connection settings', 'itc-abilities-mcp' ) : esc_html__( 'Turn off connections', 'itc-abilities-mcp' ); ?></button>
					</form>
				<?php endif; ?>
				<?php if ( $available ) : ?>
					<p><a href="#itcabmc-app-guide"><?php esc_html_e( 'MCP URL and app instructions', 'itc-abilities-mcp' ); ?></a></p>
				<?php endif; ?>
			</div>
		</details>
		<?php
		return $available;
	}

	/**
	 * Bind the confirmation to the target, membership, saved policy and exact reviewed tools.
	 *
	 * @param WP_User $user Selected person.
	 * @param array   $names Proposed tool names.
	 */
	private static function review_key( WP_User $user, array $names ): string {
		$state = array(
			get_current_blog_id(),
			$user->ID,
			AccountAccess::authorization_state( $user->ID ),
			$user->roles,
			AbilityAccess::role_defaults( $user->roles ),
			get_user_meta( $user->ID, AbilityAccess::override_key(), true ),
			$names,
		);
		return 'itcabmc_apply_' . hash( 'sha256', (string) wp_json_encode( $state ) );
	}

	/**
	 * Check the preview and repeat every guard at save time. Existing sessions can follow
	 * user grants automatically, so setup only applies before the person connects.
	 *
	 * @param WP_User $user Selected person.
	 * @param array   $names Proposed tool names.
	 * @param array   $tools Reviewed catalog.
	 */
	private static function restriction( WP_User $user, array $names, array $tools ): string {
		if ( ! $names ) {
			return __( 'Choose at least one tool to review.', 'itc-abilities-mcp' );
		}
		if ( array_diff( $names, self::OPTIONS ) || array_diff( $names, array_keys( $tools ) ) ) {
			return __( 'Some tools are unavailable. Review the installed plugins or choose available tools under Custom.', 'itc-abilities-mcp' );
		}
		if ( ! AccountAccess::can_connect( $user->ID ) ) {
			return __( 'Review the account block or site membership before assigning access.', 'itc-abilities-mcp' );
		}
		foreach ( $names as $name ) {
			if ( PermissionHint::describe( $tools[ $name ], $user )['missing'] ) {
				/* translators: %s: name of the tool the selected WordPress account cannot use. */
				return sprintf( __( 'WordPress does not let this account use “%s”. Choose another account or remove this tool.', 'itc-abilities-mcp' ), $tools[ $name ]->get_label() );
			}
		}
		if ( Settings::connections( $user->ID ) ) {
			return __( 'This person already has connected apps. Presets cannot change their access. Review each connection under Manage user access.', 'itc-abilities-mcp' );
		}
		$override = AbilityAccess::user_override( $user->ID );
		$saved    = get_user_meta( $user->ID, AbilityAccess::override_key(), true );
		// Avoid replacing older or currently unavailable grants that the preview cannot show.
		$unknown = null !== $override && ( is_multisite() ? ( $saved['abilities'] ?? null ) : $saved ) !== AbilityAccess::selection( $override );
		if ( $unknown || array_diff( AbilityAccess::user_policy( $user->ID ), self::OPTIONS ) ) {
			return __( 'This person has permissions outside guided setup. Review them under Manage user access to preserve those choices.', 'itc-abilities-mcp' );
		}
		return '';
	}

	/** Apply a reviewed, nonce-bound set of individual grants. */
	public static function save(): void {
		if ( 'POST' !== Request::method() || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied.', 'itc-abilities-mcp' ), '', array( 'response' => 403 ) );
		}
		$user  = self::person( '#' . Request::field( 'itcabmc_user' ) );
		$names = explode( ',', Request::field( 'itcabmc_selection' ) );
		if ( ! $user || '1' !== Request::field( 'itcabmc_confirm' ) || ! wp_verify_nonce( Request::field( 'itcabmc_review' ), self::review_key( $user, $names ) ) ) {
			wp_die(
				esc_html__( 'Review and confirm the current selection for this user before saving.', 'itc-abilities-mcp' ),
				'',
				array(
					'response'  => 409,
					'back_link' => true,
				)
			);
		}
		$reason = self::restriction( $user, $names, self::catalog() );
		if ( $reason ) {
			wp_die(
				esc_html( $reason ),
				'',
				array(
					'response'  => 409,
					'back_link' => true,
				)
			);
		}
		if ( ! AbilityAccess::save_user_override( $user->ID, $names ) ) {
			wp_die( esc_html__( 'Could not save access. Check this person’s site membership and try again.', 'itc-abilities-mcp' ), '', array( 'response' => 409 ) );
		}
		Activity::access_change( 'guided_access', $user->ID );
		wp_safe_redirect(
			Admin::url(
				Admin::OVERVIEW,
				array(
					'itcabmc_person' => '%23' . $user->ID,
					'saved'          => '1',
				)
			) . '#itcabmc-simulator'
		);
		exit;
	}

	/** Render a site check and the selected person's setup and simulator. */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$identifier = trim( Request::query( 'itcabmc_person', '#' . get_current_user_id() ) );
		$user       = self::person( $identifier );
		// Avoid rendering a site directory on large sites or to users who cannot list accounts.
		$members     = $user && current_user_can( 'list_users' ) ? get_users(
			array(
				'fields'  => array( 'ID', 'display_name', 'user_login' ),
				'orderby' => 'display_name',
				'number'  => 51,
			)
		) : array();
		$tools       = self::catalog();
		$policy      = $user ? AbilityAccess::user_policy( $user->ID ) : array();
		$connections = $user ? Settings::connections( $user->ID ) : array();
		$reviewing   = '' !== Request::query( 'itcabmc_preset' );
		$simulating  = '' !== Request::query( 'itcabmc_session' ) || ( ! $reviewing && ( $connections || $policy ) );
		?>
		<section class="itcabmc-card itcabmc-setup" id="itcabmc-setup" aria-labelledby="itcabmc-setup-title">
			<header class="itcabmc-card-header">
				<h2 id="itcabmc-setup-title"><?php esc_html_e( 'Guided setup', 'itc-abilities-mcp' ); ?></h2>
				<span class="itcabmc-route"><?php esc_html_e( 'ITC sign-in', 'itc-abilities-mcp' ); ?></span>
			</header>
			<p><?php esc_html_e( 'Set up one WordPress account at a time. Use a dedicated account with only the permissions needed for the task.', 'itc-abilities-mcp' ); ?></p>
			<?php $available = self::site_step( $user ); ?>
			<div class="itcabmc-account-tip" id="itcabmc-account-tip">
				<strong><?php esc_html_e( 'For a first post draft', 'itc-abilities-mcp' ); ?></strong>
				<?php esc_html_e( 'Load a separate account with the standard Contributor role. It can write drafts without publishing. Custom roles may differ. Keep your own role unchanged.', 'itc-abilities-mcp' ); ?>
				<?php if ( current_user_can( 'create_users' ) ) : ?>
					<a href="<?php echo esc_url( admin_url( 'user-new.php' ) ); ?>"><?php esc_html_e( 'Add a WordPress user', 'itc-abilities-mcp' ); ?></a>
				<?php endif; ?>
			</div>
			<form class="itcabmc-actions itcabmc-lookup" action="<?php echo esc_url( admin_url( 'admin.php' ) . '#itcabmc-setup' ); ?>" method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( Admin::OVERVIEW ); ?>">
				<?php if ( $members && count( $members ) <= 50 && in_array( $user->ID, array_map( 'intval', array_column( $members, 'ID' ) ), true ) ) : ?>
					<label for="itcabmc-person"><?php esc_html_e( 'WordPress account', 'itc-abilities-mcp' ); ?></label>
					<select id="itcabmc-person" name="itcabmc_person" aria-describedby="itcabmc-account-tip" required>
						<?php foreach ( $members as $member ) : ?>
							<option value="#<?php echo esc_attr( (string) $member->ID ); ?>" <?php selected( $user->ID, $member->ID ); ?>><?php echo esc_html( $member->display_name === $member->user_login ? $member->user_login : $member->display_name . ' (' . $member->user_login . ')' ); ?></option>
						<?php endforeach; ?>
					</select>
				<?php else : ?>
					<label for="itcabmc-person"><?php esc_html_e( 'Username or #ID', 'itc-abilities-mcp' ); ?></label>
					<input type="text" id="itcabmc-person" name="itcabmc_person" aria-describedby="itcabmc-account-tip" value="<?php echo esc_attr( $identifier ); ?>" required>
				<?php endif; ?>
				<button class="button" type="submit"><?php esc_html_e( 'Load user', 'itc-abilities-mcp' ); ?></button>
			</form>
			<p data-setup-pending hidden><?php esc_html_e( 'Load the user to see their settings and check access.', 'itc-abilities-mcp' ); ?></p>
			<?php if ( ! $user ) : ?>
				<p role="alert"><?php esc_html_e( 'No matching user on this site. Enter a username or a user ID beginning with #.', 'itc-abilities-mcp' ); ?></p>
			<?php else : ?>
				<div class="itcabmc-actions itcabmc-person">
					<?php $label = $user->display_name && $user->display_name !== $user->user_login ? $user->display_name . ' · ' : ''; ?>
					<strong><?php echo esc_html( $label . $user->user_login . ' (#' . $user->ID . ')' ); ?></strong>
					<?php if ( get_current_user_id() === $user->ID ) : ?>
						<span class="itcabmc-state needs-review"><?php esc_html_e( 'Your signed-in account', 'itc-abilities-mcp' ); ?></span>
					<?php endif; ?>
					<?php $roles = array_intersect_key( wp_roles()->get_names(), array_flip( $user->roles ) ); ?>
					<?php if ( $roles ) : ?>
						<span><?php echo esc_html( implode( ', ', array_map( 'translate_user_role', $roles ) ) ); ?></span>
					<?php endif; ?>
					<a href="<?php echo esc_url( Settings::user_url( $user->ID ) ); ?>"><?php esc_html_e( 'Manage user access', 'itc-abilities-mcp' ); ?></a>
				</div>
				<details class="itcabmc-step" id="itcabmc-presets" <?php echo $reviewing || ! $simulating ? 'open' : ''; ?>>
					<summary>
						<span class="itcabmc-step-number" aria-hidden="true">2</span>
						<strong><?php esc_html_e( 'Choose a task', 'itc-abilities-mcp' ); ?></strong>
						<span class="itcabmc-state"><?php echo $policy ? esc_html( Settings::ability_count( count( $policy ) ) ) : esc_html__( 'No access yet', 'itc-abilities-mcp' ); ?></span>
					</summary>
					<div class="itcabmc-step-body">
						<?php if ( $connections ) : ?>
							<p class="itcabmc-setup-warning"><?php esc_html_e( 'Preview only. This person has connected apps. Use Manage user access to change their permissions.', 'itc-abilities-mcp' ); ?></p>
						<?php endif; ?>
						<?php self::choices( $user, $policy, $tools ); ?>
					</div>
				</details>
				<details class="itcabmc-step" id="itcabmc-simulator" <?php echo $simulating ? 'open' : ''; ?>>
					<summary>
						<span class="itcabmc-step-number" aria-hidden="true">3</span>
						<strong><?php esc_html_e( 'Connect and check permissions', 'itc-abilities-mcp' ); ?></strong>
						<span class="itcabmc-state">
							<?php
							/* translators: %s: number of connected apps for this person. */
							printf( esc_html( _n( '%s connected app', '%s connected apps', count( $connections ), 'itc-abilities-mcp' ) ), esc_html( number_format_i18n( count( $connections ) ) ) );
							?>
						</span>
					</summary>
					<div class="itcabmc-step-body">
						<?php self::simulate( $user, $policy, $tools, $connections, ! $available ); ?>
					</div>
				</details>
			<?php endif; ?>
		</section>
		<?php if ( $available ) : ?>
			<section id="itcabmc-app-guide" class="itcabmc-card">
				<h2><?php esc_html_e( 'MCP URL and app instructions', 'itc-abilities-mcp' ); ?></h2>
				<?php AssistantGuide::setup(); ?>
				<p><a href="<?php echo esc_url( Admin::url( Admin::CONNECTIONS ) ); ?>"><?php esc_html_e( 'Check who connected', 'itc-abilities-mcp' ); ?></a> ·
					<a href="<?php echo esc_url( Admin::url( Admin::ROLES ) ); ?>"><?php esc_html_e( 'Review role permissions', 'itc-abilities-mcp' ); ?></a> ·
					<a href="<?php echo esc_url( admin_url( 'site-health.php' ) ); ?>"><?php esc_html_e( 'Troubleshoot the connection', 'itc-abilities-mcp' ); ?></a></p>
				<p class="description"><?php esc_html_e( 'If sign-in fails, ask your host to forward Authorization headers and OAuth discovery URLs to WordPress.', 'itc-abilities-mcp' ); ?></p>
			</section>
		<?php endif; ?>
		<?php
	}

	/**
	 * Start a read-only form on Overview. A preview never saves access.
	 *
	 * @param WP_User $user Selected person.
	 */
	private static function subject_fields( WP_User $user ): void {
		?>
		<input type="hidden" name="page" value="<?php echo esc_attr( Admin::OVERVIEW ); ?>">
		<input type="hidden" name="itcabmc_person" value="<?php echo esc_attr( '#' . $user->ID ); ?>">
		<?php
	}

	/**
	 * Render one group of mutually exclusive actions.
	 *
	 * @param array  $presets Action labels, explanations and tool names.
	 * @param string $choice  Action being reviewed.
	 */
	private static function actions( array $presets, string $choice ): void {
		?>
		<div class="itcabmc-presets">
			<?php foreach ( $presets as $key => $preset ) : ?>
				<label class="itcabmc-preset">
					<input type="radio" name="itcabmc_preset" value="<?php echo esc_attr( $key ); ?>" <?php checked( $choice, $key ); ?> <?php echo 'researcher' === $key ? 'required' : ''; ?>>
					<span><strong><?php echo esc_html( $preset[0] ); ?></strong><span class="description"><?php echo esc_html( $preset[1] ); ?></span></span>
				</label>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Collect only the exact, visible choices and offer a separate confirmation.
	 *
	 * @param WP_User $user Selected person.
	 * @param array   $policy Saved policy.
	 * @param array   $tools Reviewed catalog.
	 */
	private static function choices( WP_User $user, array $policy, array $tools ): void {
		$presets = self::presets();
		$first   = array_intersect_key( $presets, array_flip( self::STARTERS ) );
		$other   = array_diff_key( $presets, $first );
		$choice  = Request::query( 'itcabmc_preset' );
		$names   = $presets[ $choice ][2] ?? array();
		?>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) . '#itcabmc-review' ); ?>" data-setup-choices>
			<?php self::subject_fields( $user ); ?>
			<fieldset>
				<legend class="screen-reader-text"><?php esc_html_e( 'Choose one action to review', 'itc-abilities-mcp' ); ?></legend>
				<?php self::actions( $first, $choice ); ?>
				<details class="itcabmc-advanced" <?php echo isset( $other[ $choice ] ) ? 'open' : ''; ?>>
					<summary><?php esc_html_e( 'Advanced options', 'itc-abilities-mcp' ); ?><span data-setup-choice></span></summary>
					<?php self::actions( $other, $choice ); ?>
					<fieldset class="itcabmc-custom" data-setup-custom>
						<legend><?php esc_html_e( 'Individual tools apply only to Custom', 'itc-abilities-mcp' ); ?></legend>
						<?php foreach ( self::OPTIONS as $index => $name ) : ?>
							<?php
							if ( ! isset( $tools[ $name ] ) ) {
								continue;
							}
							$field = 'itcabmc_pick_' . $index;
							$pick  = 'custom' === $choice && Request::query( $field ) === $name;
							if ( $pick ) {
								$names[] = $name;
							}
							?>
							<label><input type="checkbox" name="<?php echo esc_attr( $field ); ?>" value="<?php echo esc_attr( $name ); ?>" <?php checked( $pick ); ?>> <?php echo esc_html( $tools[ $name ]->get_label() ); ?></label>
						<?php endforeach; ?>
					</fieldset>
					<p class="description">
						<?php esc_html_e( 'Optional access requests need both request tools, Find and Inspect. For suggestions, also select the proposal tool. An administrator must approve access to one page or post for 30 minutes.', 'itc-abilities-mcp' ); ?>
						<a href="<?php echo esc_url( Settings::user_url( $user->ID ) ); ?>"><?php esc_html_e( 'Manage user access', 'itc-abilities-mcp' ); ?></a>
					</p>
				</details>
			</fieldset>
			<p class="description"><?php esc_html_e( 'For reading or suggestions, assign content in Requests after sign-in. These tasks cannot publish or directly edit published posts or pages.', 'itc-abilities-mcp' ); ?></p>
			<button class="button button-primary" type="submit"><?php esc_html_e( 'Review selection', 'itc-abilities-mcp' ); ?></button>
		</form>
		<?php
		if ( ! isset( $presets[ $choice ] ) ) {
			return;
		}
		$reason = self::restriction( $user, $names, $tools );
		?>
		<div class="itcabmc-review" id="itcabmc-review" tabindex="-1" data-setup-review>
			<h3><?php echo esc_html( $presets[ $choice ][0] . ' · ' . $user->user_login ); ?></h3>
			<?php if ( ! $reason && array_intersect( $names, WorkTools::names() ) ) : ?>
				<p><?php esc_html_e( 'No content is selected yet. After sign-in, open Requests and assign up to 20 posts or pages for 5 minutes to 7 days. At expiry this connection stays closed until reassigned.', 'itc-abilities-mcp' ); ?></p>
			<?php endif; ?>
			<?php if ( ! $reason && in_array( 'itc-work/propose', $names, true ) ) : ?>
				<p><?php esc_html_e( 'Approving a suggestion on a published post or page changes the live text immediately.', 'itc-abilities-mcp' ); ?></p>
			<?php endif; ?>
			<?php if ( ! $reason && array_diff( $names, WorkTools::names() ) ) : ?>
				<p><?php esc_html_e( 'An unassigned app can save new drafts as soon as it connects. Draft creation has no assignment expiry.', 'itc-abilities-mcp' ); ?></p>
			<?php endif; ?>
			<?php if ( ! $reason ) : ?>
				<?php self::recommend( $names, $tools ); ?>
			<?php endif; ?>
			<ul class="itcabmc-compare">
				<?php foreach ( array_unique( array_merge( $names, $policy ) ) as $name ) : ?>
					<?php
					$change = match ( true ) {
						! isset( $tools[ $name ] )         => __( 'Unavailable', 'itc-abilities-mcp' ),
						! in_array( $name, $names, true )  => __( 'Remove', 'itc-abilities-mcp' ),
						! in_array( $name, $policy, true ) => __( 'Add', 'itc-abilities-mcp' ),
						default                            => __( 'Keep', 'itc-abilities-mcp' ),
					};
					$hint = isset( $tools[ $name ] ) ? PermissionHint::describe( $tools[ $name ], $user ) : array();
	?>
					<li>
						<strong><?php echo esc_html( $change ); ?></strong>
						<span><?php echo esc_html( isset( $tools[ $name ] ) ? $tools[ $name ]->get_label() : $name ); ?>
							<?php if ( ! empty( $hint['message'] ) ) : ?>
								<span class="description"><?php echo esc_html( $hint['message'] ); ?></span>
							<?php endif; ?>
						</span>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( $reason ) : ?>
				<p class="itcabmc-setup-warning"><?php echo esc_html( $reason ); ?></p>
			<?php elseif ( ! array_diff( $policy, $names ) && ! array_diff( $names, $policy ) ) : ?>
				<p><?php esc_html_e( 'The saved policy already matches this selection.', 'itc-abilities-mcp' ); ?></p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="itcabmc_apply_preset">
					<input type="hidden" name="itcabmc_user" value="<?php echo esc_attr( (string) $user->ID ); ?>">
					<input type="hidden" name="itcabmc_selection" value="<?php echo esc_attr( implode( ',', $names ) ); ?>">
					<?php wp_nonce_field( self::review_key( $user, $names ), 'itcabmc_review', false ); ?>
					<label><input type="checkbox" name="itcabmc_confirm" value="1" required>
						<?php
						/* translators: %s: WordPress username. */
						printf( esc_html__( 'Replace MCP access for %s with this selection. Future changes to role defaults will no longer update this person’s MCP access.', 'itc-abilities-mcp' ), esc_html( $user->user_login ) );
						?>
					</label>
					<p><button class="button button-primary" type="submit"><?php esc_html_e( 'Save individual access', 'itc-abilities-mcp' ); ?></button></p>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Suggest a reduction only when the reviewed selection includes the wider option.
	 *
	 * @param array $names Proposed or effective tools.
	 * @param array $tools Reviewed catalog.
	 */
	private static function recommend( array $names, array $tools ): void {
		$selection = array_intersect_key( $tools, array_flip( $names ) );
		$levels    = array_map( array( Levels::class, 'of' ), $selection );
		$drafts    = array_intersect( $names, array( 'itcabmc-content/create-draft-post', 'itcabmc-content/create-draft-page' ) );
		$advice    = match ( true ) {
			in_array( Levels::ADMIN, $levels, true ) => __( 'For draft or review work, remove tools marked “Publish or change live content”.', 'itc-abilities-mcp' ),
			$drafts && array_intersect( $names, WorkTools::names() ) => __( 'For review work, remove draft creation. An app without an assignment could otherwise save drafts directly.', 'itc-abilities-mcp' ),
			count( $drafts ) > 1 => __( 'Keep draft creation only for the content type you need.', 'itc-abilities-mcp' ),
			isset( $selection['itc-work/integrations'] ) => __( 'Leave integration checks off unless the task needs information from other plugins.', 'itc-abilities-mcp' ),
			isset( $selection['itc-work/propose'] ) => __( 'If the task only needs reading, leave out the proposal tool.', 'itc-abilities-mcp' ),
			default => '',
		};
		if ( $advice ) {
			?>
			<p class="itcabmc-advice"><strong><?php esc_html_e( 'Narrower access', 'itc-abilities-mcp' ); ?></strong> <?php echo esc_html( $advice ); ?></p>
			<?php
		}
	}

	/**
	 * Only display scope details for the exact connection on this site.
	 * The dispatcher remains responsible for authorization.
	 *
	 * @param ?array $scope Stored assignment, including closed assignments.
	 * @param int    $user  Selected person.
	 * @param string $uuid Validated connection.
	 */
	private static function scope_issue( ?array $scope, int $user, string $uuid ): string {
		if ( null === $scope ) {
			return '';
		}
		$unavailable = __( 'The assignment cannot be verified. Review this connection under Requests.', 'itc-abilities-mcp' );
		if ( ( $scope['site'] ?? '' ) !== home_url() || ( $scope['user'] ?? 0 ) !== $user || ( $scope['uuid'] ?? '' ) !== $uuid ||
			! is_bool( $scope['revoked'] ?? null ) || ! is_int( $scope['expires'] ?? null ) ) {
			return $unavailable;
		}
		if ( $scope['revoked'] ) {
			return __( 'The assignment was revoked. Access stays blocked until reassigned.', 'itc-abilities-mcp' );
		}
		if ( time() >= $scope['expires'] ) {
			/* translators: %s: assignment expiry in the site timezone. */
			return sprintf( __( 'The assignment expired on %s. Access stays blocked until reassigned.', 'itc-abilities-mcp' ), wp_date( 'Y-m-d H:i T', $scope['expires'] ) );
		}
		$ids = $scope['ids'] ?? null;
		if ( ! is_array( $ids ) || ! $ids || ! array_is_list( $ids ) || count( $ids ) > 20 || ! is_array( $scope['names'] ?? null ) ||
			( ! empty( $scope['once'] ) && ( ! is_string( $scope['id'] ?? null ) || 1 !== count( $ids ) ) ) ||
			! in_array( $scope['mode'] ?? null, array( 'inspect', 'propose' ), true ) ) {
			return $unavailable;
		}
		foreach ( $ids as $id ) {
			if ( ! is_int( $id ) || $id < 1 ) {
				return $unavailable;
			}
		}
		return '';
	}

	/**
	 * Explain the intersection without running callbacks or switching the current user.
	 *
	 * @param WP_User $user Selected person.
	 * @param array   $policy Saved policy.
	 * @param array   $tools Reviewed catalog.
	 * @param string  $uuid Previously validated connection, or empty for a policy preview.
	 * @param bool    $paused Whether the site's transport is unavailable.
	 */
	private static function results( WP_User $user, array $policy, array $tools, string $uuid, bool $paused ): array {
		$override = null !== AbilityAccess::user_override( $user->ID );
		$blocked  = AccountAccess::is_blocked( $user->ID );
		$granted  = $uuid ? AbilityAccess::unscoped_abilities( $user->ID, $uuid ) : $policy;
		$scope    = $uuid ? WorkQueue::scope( $user->ID, $uuid ) : null;
		$issue    = self::scope_issue( $scope, $user->ID, $uuid );
		$allowed  = $issue ? array() : ( $uuid ? AbilityAccess::connection_abilities( $user->ID, $uuid ) : $policy );
		$spent    = ! $issue && ! empty( $scope['once'] ) && WorkQueue::spent( $scope );
		$missing  = array_diff( array_merge( WorkTools::requests(), array( 'itc-work/find', 'itc-work/inspect' ) ), $granted );
		$review   = DraftAbilities::blocked();
		$rows     = array();
		foreach ( $tools as $name => $tool ) {
			$hint = PermissionHint::describe( $tool, $user );
			$work = in_array( $name, WorkTools::names(), true );
			$why  = match ( true ) {
				$blocked => __( 'MCP access is blocked for this user.', 'itc-abilities-mcp' ),
				$paused => __( 'ITC sign-in is unavailable. Check the site in step 1.', 'itc-abilities-mcp' ),
				! in_array( $name, $policy, true ) => $override
					? __( 'Excluded by the individual selection, which replaces role defaults.', 'itc-abilities-mcp' )
					: __( 'None of this person’s roles grant this tool.', 'itc-abilities-mcp' ),
				! in_array( $name, $granted, true ) => __( 'Excluded by this app’s connection restriction.', 'itc-abilities-mcp' ),
				'' !== $issue => $issue,
				in_array( $name, $review, true ) => __( 'Blocked by “Require review in WordPress”.', 'itc-abilities-mcp' ),
				$work && $spent => __( 'The single proposal was used. Content access has ended.', 'itc-abilities-mcp' ),
				$work && null === $scope => __( 'Requires an assignment on a connected app.', 'itc-abilities-mcp' ),
				'itc-work/request-access' === $name && $scope => __( 'This connection already has an assignment.', 'itc-abilities-mcp' ),
				! $scope && $missing && in_array( $name, WorkTools::requests(), true ) => __( 'Requests need both request tools, Find and Inspect on this connection.', 'itc-abilities-mcp' ),
				! in_array( $name, $allowed, true ) => $scope
					? __( 'Outside the tools allowed by this assignment.', 'itc-abilities-mcp' )
					: __( 'Unavailable under the current connection limits.', 'itc-abilities-mcp' ),
				$hint['missing'] => $hint['message'],
				default => '',
			};
			// A grant alone never proves that an item or a provider will accept the request.
			$status = match ( true ) {
				'' !== $why => __( 'Blocked', 'itc-abilities-mcp' ),
				! $uuid => __( 'In user policy', 'itc-abilities-mcp' ),
				'' === $hint['message'] => __( 'Granted · outcome unknown', 'itc-abilities-mcp' ),
				default => __( 'Meets declared minimum', 'itc-abilities-mcp' ),
			};
			$rows[ $name ] = array(
				'status'  => $status,
				'blocked' => '' !== $why,
				'reason'  => $why ? $why : ( $hint['message'] ? $hint['message'] : __( 'The provider checks the request when the tool runs.', 'itc-abilities-mcp' ) ),
			);
		}
		return array(
			'rows'    => $rows,
			'granted' => $granted,
			'scope'   => $scope,
			'issue'   => $issue,
			'spent'   => $spent,
			'review'  => (bool) $review,
		);
	}

	/**
	 * Show the decision for each tool with its exact name for comparison with discovery.
	 *
	 * @param array $rows  Decisions for this group.
	 * @param array $tools Reviewed catalog.
	 */
	private static function tool_list( array $rows, array $tools ): void {
		if ( ! $rows ) {
			return;
		}
		?>
		<ul class="itcabmc-results">
			<?php foreach ( $rows as $name => $row ) : ?>
				<li>
					<span>
						<strong><?php echo esc_html( $tools[ $name ]->get_label() ); ?></strong>
						<code dir="ltr"><?php echo esc_html( $name ); ?></code>
					</span>
					<span>
						<strong class="itcabmc-state <?php echo $row['blocked'] ? '' : 'in-policy'; ?>"><?php echo esc_html( $row['status'] ); ?></strong>
						<span class="description"><?php echo esc_html( $row['reason'] ); ?></span>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/**
	 * Select a verified, site-bound connection. Never interpret a stale selection as access.
	 *
	 * @param WP_User $user Selected person.
	 * @param array   $policy Saved policy.
	 * @param array   $tools Reviewed catalog.
	 * @param array   $connections Active credentials on this site.
	 * @param bool    $paused Whether the site's transport is unavailable.
	 */
	private static function simulate( WP_User $user, array $policy, array $tools, array $connections, bool $paused ): void {
		$sessions = array();
		foreach ( $connections as $connection ) {
			$sessions[ wp_hash( $connection['uuid'] ) ] = $connection;
		}
		$key  = Request::query( 'itcabmc_session', 1 === count( $sessions ) ? (string) array_key_first( $sessions ) : '' );
		$uuid = $sessions[ $key ]['uuid'] ?? '';
		?>
		<?php if ( $sessions ) : ?>
			<form class="itcabmc-actions" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) . '#itcabmc-simulator' ); ?>" data-setup-session>
				<?php self::subject_fields( $user ); ?>
				<label for="itcabmc-session"><?php esc_html_e( 'Connection', 'itc-abilities-mcp' ); ?></label>
				<select id="itcabmc-session" name="itcabmc_session" required>
					<option value=""><?php esc_html_e( 'Choose a connection', 'itc-abilities-mcp' ); ?></option>
					<?php foreach ( $sessions as $value => $item ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $key ); ?>><?php echo esc_html( $item['name'] . ' · ' . substr( $item['uuid'], -6 ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<button class="button" type="submit"><?php esc_html_e( 'Check access', 'itc-abilities-mcp' ); ?></button>
			</form>
		<?php endif; ?>
		<?php
		if ( $sessions && '' === $key ) {
			echo '<p>' . esc_html__( 'Choose the exact app and connection to check its restrictions and assignment.', 'itc-abilities-mcp' ) . '</p>';
			return;
		}
		if ( '' !== $key && ( ! $uuid || ! ConnectionPolicy::connection( $user->ID, $uuid ) ) ) {
			echo '<p class="itcabmc-setup-warning">' . esc_html__( 'This connection is unavailable for this person. Load the user again to see current apps.', 'itc-abilities-mcp' ) . '</p>';
			return;
		}
		$check     = self::results( $user, $policy, $tools, $uuid, $paused );
		$scope     = $check['scope'];
		$work      = array_intersect( $check['granted'], WorkTools::names() );
		$blocked   = AccountAccess::is_blocked( $user->ID );
		$available = array_keys( array_filter( $check['rows'], static fn( $row ) => ! $row['blocked'] ) );
		?>
		<div data-setup-results>
			<p>
				<strong><?php echo null === AbilityAccess::user_override( $user->ID ) ? esc_html__( 'Role defaults', 'itc-abilities-mcp' ) : esc_html__( 'Individual selection replaces role defaults', 'itc-abilities-mcp' ); ?></strong>
			</p>
			<?php if ( $uuid ) : ?>
				<p>
					<strong><?php echo esc_html( $sessions[ $key ]['name'] . ' · ' . substr( $uuid, -6 ) ); ?></strong> ·
					<?php echo 'custom' === AbilityAccess::connection_mode( $user->ID, $uuid ) ? esc_html__( 'Restricted connection', 'itc-abilities-mcp' ) : esc_html__( 'Follows user access', 'itc-abilities-mcp' ); ?>
					· <?php echo esc_html( ConnectionPolicy::discovery_status( $user->ID, $uuid ) ); ?>
				</p>
			<?php endif; ?>
			<?php if ( $blocked ) : ?>
				<p class="itcabmc-setup-warning"><?php esc_html_e( 'This account is blocked. Review the block under Manage user access.', 'itc-abilities-mcp' ); ?></p>
			<?php elseif ( $paused ) : ?>
				<p><a href="#itcabmc-connection-setup"><?php esc_html_e( 'Return to step 1 to restore sign-in.', 'itc-abilities-mcp' ); ?></a></p>
			<?php elseif ( ! $uuid && ! $policy ) : ?>
				<p><a href="#itcabmc-presets"><?php esc_html_e( 'Choose a task in step 2.', 'itc-abilities-mcp' ); ?></a> <?php esc_html_e( 'This account has no tools yet.', 'itc-abilities-mcp' ); ?></p>
			<?php elseif ( ! $uuid ) : ?>
				<ol>
					<li>
						<?php
						/* translators: %s: WordPress username. */
						printf( esc_html__( 'Have %s sign in to WordPress in the browser their app opens before starting the connection.', 'itc-abilities-mcp' ), esc_html( $user->user_login ) );
						?>
					</li>
					<li><a href="#itcabmc-app-guide"><?php esc_html_e( 'Copy the MCP URL and follow the instructions for your app.', 'itc-abilities-mcp' ); ?></a></li>
					<?php if ( $work ) : ?>
						<li><a href="<?php echo esc_url( Admin::url( WorkAdmin::PAGE ) . '#itc-assign' ); ?>"><?php esc_html_e( 'In Requests, assign posts or pages to this app and set a time limit.', 'itc-abilities-mcp' ); ?></a></li>
					<?php endif; ?>
					<li><a href="<?php echo esc_url( Admin::url( Admin::CONNECTIONS ) ); ?>"><?php esc_html_e( 'In Connections, select Test AI access for this app.', 'itc-abilities-mcp' ); ?></a></li>
				</ol>
			<?php endif; ?>
			<?php if ( ! $scope && array( DraftAbilities::name( 'create-draft', 'post' ) ) === $available && $check['granted'] === $available ) : ?>
				<?php AssistantGuide::first_draft( $user->user_login, $uuid ); ?>
			<?php endif; ?>
			<?php if ( $check['issue'] ) : ?>
				<p class="itcabmc-setup-warning"><?php echo esc_html( $check['issue'] ); ?></p>
			<?php elseif ( $scope ) : ?>
				<div class="itcabmc-scope">
					<strong><?php echo 'propose' === $scope['mode'] ? esc_html__( 'Assigned for suggestions', 'itc-abilities-mcp' ) : esc_html__( 'Assigned for reading', 'itc-abilities-mcp' ); ?></strong>
					<span><?php echo esc_html( '#' . implode( ', #', $scope['ids'] ) ); ?></span>
					<?php if ( ! empty( $scope['once'] ) ) : ?>
						<strong><?php echo $check['spent'] ? esc_html__( 'Single proposal used · content access ended', 'itc-abilities-mcp' ) : esc_html__( 'Content access ends after one proposal or at expiry', 'itc-abilities-mcp' ); ?></strong>
					<?php endif; ?>
					<span>
						<?php
						/* translators: %s: assignment expiry in the site timezone. */
						printf( esc_html__( 'Expires %s', 'itc-abilities-mcp' ), esc_html( wp_date( 'Y-m-d H:i T', $scope['expires'] ) ) );
						?>
					</span>
					<span class="description"><?php esc_html_e( 'Direct writes are blocked. At expiry all tools on this connection stay blocked until reassigned. Other connections are separate.', 'itc-abilities-mcp' ); ?></span>
				</div>
			<?php elseif ( $uuid && $work ) : ?>
				<p class="itcabmc-scope"><?php esc_html_e( 'No content assigned. In Requests, choose this app, the posts or pages and a time limit. An assignment blocks direct writes on this connection.', 'itc-abilities-mcp' ); ?></p>
			<?php endif; ?>
			<?php if ( ! $blocked && ! $paused && ! $check['issue'] ) : ?>
				<?php self::recommend( $scope ? $available : $check['granted'], $tools ); ?>
			<?php endif; ?>
			<p class="itcabmc-actions">
				<?php if ( $uuid && ( $work || $scope ) ) : ?>
					<a class="button" href="<?php echo esc_url( Admin::url( WorkAdmin::PAGE ) . '#itc-assign' ); ?>"><?php echo $scope ? esc_html__( 'Review assignment', 'itc-abilities-mcp' ) : esc_html__( 'Assign content', 'itc-abilities-mcp' ); ?></a>
				<?php endif; ?>
				<?php if ( $uuid && ! $blocked && ! $paused ) : ?>
					<a href="<?php echo esc_url( Admin::url( Admin::CONNECTIONS ) . '#itcabmc-check-' . $uuid ); ?>"><?php esc_html_e( 'Test AI access in Connections', 'itc-abilities-mcp' ); ?></a>
				<?php endif; ?>
				<a href="<?php echo esc_url( Settings::user_url( $user->ID ) ); ?>"><?php esc_html_e( 'Review user and app access', 'itc-abilities-mcp' ); ?></a>
				<a href="<?php echo esc_url( Admin::url( Admin::ROLES ) ); ?>"><?php esc_html_e( 'Review role permissions', 'itc-abilities-mcp' ); ?></a>
			</p>
			<?php if ( ! $check['rows'] ) : ?>
				<p><?php esc_html_e( 'No reviewed tools are registered. Check the installed plugins and their MCP settings.', 'itc-abilities-mcp' ); ?></p>
			<?php else : ?>
				<h3><?php esc_html_e( 'Permission simulator', 'itc-abilities-mcp' ); ?></h3>
				<p class="description"><?php esc_html_e( 'This preview checks ITC sign-in permissions without running any tools. WordPress and the plugin still check each request.', 'itc-abilities-mcp' ); ?></p>
				<?php if ( $check['review'] ) : ?>
					<p class="description"><?php esc_html_e( '“Require review in WordPress” blocks direct publishing and edits to published posts and pages. Separately granted Media Workspace tools can still change image alt text.', 'itc-abilities-mcp' ); ?></p>
				<?php endif; ?>
				<?php
				$selected = array_intersect_key( $check['rows'], array_flip( $policy ) );
				$others   = array_diff_key( $check['rows'], $selected );
				$requests = array_intersect_key( $selected, array_flip( WorkTools::requests() ) );
				self::tool_list( array_diff_key( $selected, $requests ), $tools );
				?>
				<?php if ( $requests ) : ?>
					<h4><?php esc_html_e( 'Temporary access requests', 'itc-abilities-mcp' ); ?></h4>
					<p class="description"><?php esc_html_e( 'Approval covers one post or page for 30 minutes within existing user and app permissions. A request alone gives no access.', 'itc-abilities-mcp' ); ?></p>
					<?php self::tool_list( $requests, $tools ); ?>
				<?php endif; ?>
				<?php if ( $others ) : ?>
					<details class="itcabmc-advanced">
						<summary>
							<?php
							/* translators: %s: number of tools outside the user's policy. */
							printf( esc_html__( 'Outside user policy (%s)', 'itc-abilities-mcp' ), esc_html( number_format_i18n( count( $others ) ) ) );
							?>
						</summary>
						<?php self::tool_list( $others, $tools ); ?>
					</details>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}
}
