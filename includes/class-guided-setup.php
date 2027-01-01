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
			'researcher'    => array( __( 'Read-only researcher', 'itc-abilities-mcp' ), __( 'Find and inspect assigned items.', 'itc-abilities-mcp' ), $research ),
			'writer'        => array( __( 'Writer', 'itc-abilities-mcp' ), __( 'Find assigned items and suggest revisions for review.', 'itc-abilities-mcp' ), array_merge( $research, array( 'itc-work/propose' ) ) ),
			'seo'           => array( __( 'SEO', 'itc-abilities-mcp' ), __( 'Find, inspect and analyze assigned content.', 'itc-abilities-mcp' ), $analysis ),
			'accessibility' => array( __( 'Accessibility', 'itc-abilities-mcp' ), __( 'Inspect assigned items, analyze issues and suggest fixes.', 'itc-abilities-mcp' ), array( 'itc-work/inspect', 'itc-work/analyze', 'itc-work/propose' ) ),
			'marketing'     => array( __( 'Marketing', 'itc-abilities-mcp' ), __( 'Find and analyze assigned content, then propose changes.', 'itc-abilities-mcp' ), $proposal ),
			'agency'        => array( __( 'Agency', 'itc-abilities-mcp' ), __( 'Review assigned content, propose changes and check integrations.', 'itc-abilities-mcp' ), array_merge( $proposal, array( 'itc-work/integrations' ) ) ),
			'draft'         => array( __( 'Draft-only writer', 'itc-abilities-mcp' ), __( 'Create new draft posts directly, without an assignment.', 'itc-abilities-mcp' ), array( 'itcabmc-content/create-draft-post' ) ),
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

	/** Check the same local gates as the transport, then look for its POST route. */
	private static function site_issues(): array {
		$issues = Readiness::problems();
		if ( NetworkSettings::paused() ) {
			$issues[] = __( 'Ask a network administrator to resume MCP access in Network Admin → Settings.', 'itc-abilities-mcp' );
		}
		if ( ! get_option( ConnectionPolicy::ENABLED ) ) {
			$issues[] = __( 'In Connection, select “Allow assistants to connect on this site” and save.', 'itc-abilities-mcp' );
		}
		if ( ! $issues ) {
			$routes = rest_get_server()->get_routes();
			foreach ( $routes[ '/mcp/' . ConnectionPolicy::SERVER ] ?? array() as $handler ) {
				if ( ! empty( $handler['methods']['POST'] ) ) {
					return array();
				}
			}
			$issues[] = __( 'WordPress did not register the MCP sign-in route. Check that the adapter is active and only one plugin owns this route.', 'itc-abilities-mcp' );
		}
		return $issues;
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
		$identifier  = trim( Request::query( 'itcabmc_person', '#' . get_current_user_id() ) );
		$user        = self::person( $identifier );
		$issues      = self::site_issues();
		$tools       = self::catalog();
		$policy      = $user ? AbilityAccess::user_policy( $user->ID ) : array();
		$connections = $user ? Settings::connections( $user->ID ) : array();
		$reviewing   = '' !== Request::query( 'itcabmc_preset' );
		$simulating  = '' !== Request::query( 'itcabmc_session' ) || ( '1' === Request::query( 'saved' ) && '' !== Request::query( 'itcabmc_person' ) );
		?>
		<section class="itcabmc-card itcabmc-setup" id="itcabmc-setup" aria-labelledby="itcabmc-setup-title">
			<header class="itcabmc-card-header">
				<h2 id="itcabmc-setup-title"><?php esc_html_e( 'Guided setup', 'itc-abilities-mcp' ); ?></h2>
				<span class="itcabmc-route"><?php esc_html_e( 'ITC sign-in', 'itc-abilities-mcp' ); ?></span>
			</header>
			<p><?php esc_html_e( 'Check this site, choose access for one person and verify their connection.', 'itc-abilities-mcp' ); ?></p>
			<details class="itcabmc-step" <?php echo $issues && ! $reviewing && ! $simulating ? 'open' : ''; ?>>
				<summary>
					<span class="itcabmc-step-number" aria-hidden="true">1</span>
					<strong><?php esc_html_e( 'Check the site', 'itc-abilities-mcp' ); ?></strong>
					<span class="itcabmc-state <?php echo $issues ? 'needs-review' : 'is-ready'; ?>"><?php echo $issues ? esc_html__( 'Action needed', 'itc-abilities-mcp' ) : esc_html__( 'Local checks passed', 'itc-abilities-mcp' ); ?></span>
				</summary>
				<div class="itcabmc-step-body">
					<?php if ( $issues ) : ?>
						<ul class="ul-disc">
							<?php foreach ( $issues as $issue ) : ?>
								<li><?php echo esc_html( $issue ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php else : ?>
						<p><?php esc_html_e( 'HTTPS, permalinks, Application Passwords, adapter checks and the local MCP route are ready.', 'itc-abilities-mcp' ); ?></p>
					<?php endif; ?>
					<p class="description"><?php esc_html_e( 'To test browser sign-in, connect an app and request its list of tools. If discovery fails, ask your host to forward Authorization headers and OAuth discovery URLs to WordPress.', 'itc-abilities-mcp' ); ?></p>
					<p class="itcabmc-actions">
						<a href="#itcabmc-connection-setup"><?php esc_html_e( 'Connection settings and client instructions', 'itc-abilities-mcp' ); ?></a>
						<a href="<?php echo esc_url( admin_url( 'site-health.php' ) ); ?>"><?php esc_html_e( 'Site Health', 'itc-abilities-mcp' ); ?></a>
					</p>
				</div>
			</details>
			<form class="itcabmc-actions itcabmc-lookup" action="<?php echo esc_url( admin_url( 'admin.php' ) . '#itcabmc-setup' ); ?>" method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( Admin::OVERVIEW ); ?>">
				<label for="itcabmc-person"><?php esc_html_e( 'Username or #ID', 'itc-abilities-mcp' ); ?></label>
				<input type="text" id="itcabmc-person" name="itcabmc_person" value="<?php echo esc_attr( $identifier ); ?>" required>
				<button class="button" type="submit"><?php esc_html_e( 'Load user', 'itc-abilities-mcp' ); ?></button>
			</form>
			<p data-setup-pending hidden><?php esc_html_e( 'Load the user to see their settings and check access.', 'itc-abilities-mcp' ); ?></p>
			<?php if ( ! $user ) : ?>
				<p role="alert"><?php esc_html_e( 'No matching user on this site. Enter a username or a user ID beginning with #.', 'itc-abilities-mcp' ); ?></p>
			<?php else : ?>
				<div class="itcabmc-actions itcabmc-person">
					<strong><?php echo esc_html( $user->display_name . ' · ' . $user->user_login . ' (#' . $user->ID . ')' ); ?></strong>
					<a href="<?php echo esc_url( Settings::user_url( $user->ID ) ); ?>"><?php esc_html_e( 'Manage user access', 'itc-abilities-mcp' ); ?></a>
				</div>
				<details class="itcabmc-step" id="itcabmc-presets" <?php echo $reviewing || ( ! $issues && ! $connections && ! $policy && ! $simulating ) ? 'open' : ''; ?>>
					<summary>
						<span class="itcabmc-step-number" aria-hidden="true">2</span>
						<strong><?php esc_html_e( 'Choose a starting preset', 'itc-abilities-mcp' ); ?></strong>
						<span class="itcabmc-state"><?php echo esc_html( Settings::ability_count( count( $policy ) ) ); ?></span>
					</summary>
					<div class="itcabmc-step-body">
						<?php self::choices( $user, $policy, $tools ); ?>
					</div>
				</details>
				<details class="itcabmc-step" id="itcabmc-simulator" <?php echo $simulating ? 'open' : ''; ?>>
					<summary>
						<span class="itcabmc-step-number" aria-hidden="true">3</span>
						<strong><?php esc_html_e( 'Permission simulator', 'itc-abilities-mcp' ); ?></strong>
						<span class="itcabmc-state"><?php echo $connections ? esc_html__( 'Check connection', 'itc-abilities-mcp' ) : esc_html__( 'No connected apps', 'itc-abilities-mcp' ); ?></span>
					</summary>
					<div class="itcabmc-step-body">
						<?php self::simulate( $user, $policy, $tools, $connections, ! empty( $issues ) ); ?>
					</div>
				</details>
			<?php endif; ?>
		</section>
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
	 * Collect only the exact, visible choices and offer a separate confirmation.
	 *
	 * @param WP_User $user Selected person.
	 * @param array   $policy Saved policy.
	 * @param array   $tools Reviewed catalog.
	 */
	private static function choices( WP_User $user, array $policy, array $tools ): void {
		$presets = self::presets();
		$choice  = Request::query( 'itcabmc_preset' );
		$names   = $presets[ $choice ][2] ?? array();
		?>
		<p><?php esc_html_e( 'Assignment tools work only on items you assign after sign-in. Direct draft tools create unpublished content immediately. No preset grants publishing or live edits.', 'itc-abilities-mcp' ); ?></p>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) . '#itcabmc-review' ); ?>" data-setup-choices>
			<?php self::subject_fields( $user ); ?>
			<fieldset class="itcabmc-presets">
				<legend class="screen-reader-text"><?php esc_html_e( 'Choose a preset to review', 'itc-abilities-mcp' ); ?></legend>
				<?php foreach ( $presets as $key => $preset ) : ?>
					<label class="itcabmc-preset">
						<input type="radio" name="itcabmc_preset" value="<?php echo esc_attr( $key ); ?>" <?php checked( $choice, $key ); ?> required>
						<span><strong><?php echo esc_html( $preset[0] ); ?></strong><span class="description"><?php echo esc_html( $preset[1] ); ?></span></span>
					</label>
				<?php endforeach; ?>
			</fieldset>
			<fieldset class="itcabmc-custom" data-setup-custom>
				<legend><?php esc_html_e( 'Custom tools', 'itc-abilities-mcp' ); ?></legend>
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
			<button class="button" type="submit"><?php esc_html_e( 'Review selection', 'itc-abilities-mcp' ); ?></button>
		</form>
		<?php
		if ( ! isset( $presets[ $choice ] ) ) {
			return;
		}
		$reason = self::restriction( $user, $names, $tools );
		?>
		<div class="itcabmc-review" id="itcabmc-review" tabindex="-1" data-setup-review>
			<h3><?php echo esc_html( $presets[ $choice ][0] . ' · ' . $user->user_login ); ?></h3>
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
						printf( esc_html__( 'Replace MCP access for %s with this individual selection. Future role changes will no longer update this person’s grants.', 'itc-abilities-mcp' ), esc_html( $user->user_login ) );
						?>
					</label>
					<p><button class="button button-primary" type="submit"><?php esc_html_e( 'Save individual access', 'itc-abilities-mcp' ); ?></button></p>
				</form>
			<?php endif; ?>
		</div>
		<?php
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
		$allowed  = $uuid ? AbilityAccess::connection_abilities( $user->ID, $uuid ) : $policy;
		$scope    = $uuid ? WorkQueue::scope( $user->ID, $uuid ) : null;
		$rows     = array();
		foreach ( $tools as $name => $tool ) {
			$hint = PermissionHint::describe( $tool, $user );
			$work = in_array( $name, WorkTools::names(), true );
			$why  = match ( true ) {
				$blocked => __( 'MCP access is blocked for this user.', 'itc-abilities-mcp' ),
				! in_array( $name, $policy, true ) => $override
					? __( 'Excluded by the individual selection, which replaces role defaults.', 'itc-abilities-mcp' )
					: __( 'None of this person’s roles grant this tool.', 'itc-abilities-mcp' ),
				! in_array( $name, $granted, true ) => __( 'Excluded by this app’s connection restriction.', 'itc-abilities-mcp' ),
				$hint['missing'] => $hint['message'],
				$work && null === $scope => __( 'Requires an assignment on a connected app.', 'itc-abilities-mcp' ),
				! empty( $scope['revoked'] ) => __( 'The assignment was revoked.', 'itc-abilities-mcp' ),
				isset( $scope['expires'] ) && time() >= $scope['expires'] => __( 'The assignment expired.', 'itc-abilities-mcp' ),
				$work && ! $scope => __( 'The assignment is unavailable. Review this connection under Assignments.', 'itc-abilities-mcp' ),
				! in_array( $name, $allowed, true ) => $work
					? __( 'Outside the tools allowed by this assignment.', 'itc-abilities-mcp' )
					: __( 'An assigned app can only use assignment tools.', 'itc-abilities-mcp' ),
				$paused => __( 'ITC sign-in is unavailable. Check the site in step 1.', 'itc-abilities-mcp' ),
				default => '',
			};
			$rows[ $name ] = array(
				'withheld' => '' !== $why,
				'reason'   => $why ? $why : ( $hint['message'] ? $hint['message'] : __( 'WordPress checks access when the tool runs.', 'itc-abilities-mcp' ) ),
			);
		}
		return $rows;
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
		$key  = Request::query( 'itcabmc_session', (string) array_key_first( $sessions ) );
		$uuid = $sessions[ $key ]['uuid'] ?? '';
		?>
		<?php if ( $sessions ) : ?>
			<form class="itcabmc-actions" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) . '#itcabmc-simulator' ); ?>" data-setup-session>
				<?php self::subject_fields( $user ); ?>
				<label for="itcabmc-session"><?php esc_html_e( 'Connection', 'itc-abilities-mcp' ); ?></label>
				<select id="itcabmc-session" name="itcabmc_session">
					<?php foreach ( $sessions as $value => $item ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $key ); ?>><?php echo esc_html( $item['name'] . ' · ' . substr( $item['uuid'], 0, 8 ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<button class="button" type="submit"><?php esc_html_e( 'Check access', 'itc-abilities-mcp' ); ?></button>
			</form>
		<?php endif; ?>
		<?php
		if ( ( '' !== $key || $sessions ) && ( ! $uuid || ! ConnectionPolicy::connection( $user->ID, $uuid ) ) ) {
			echo '<p class="itcabmc-setup-warning">' . esc_html__( 'This connection is unavailable for this person. Load the user again to see current apps.', 'itc-abilities-mcp' ) . '</p>';
			return;
		}
		$rows  = self::results( $user, $policy, $tools, $uuid, $paused );
		$roles = array_intersect_key( wp_roles()->get_names(), array_flip( $user->roles ) );
		?>
		<div data-setup-results>
			<p>
				<strong><?php echo null === AbilityAccess::user_override( $user->ID ) ? esc_html__( 'Role defaults', 'itc-abilities-mcp' ) : esc_html__( 'Individual selection replaces role defaults', 'itc-abilities-mcp' ); ?></strong>
				<?php if ( $roles ) : ?>
					· <?php echo esc_html( implode( ', ', array_map( 'translate_user_role', $roles ) ) ); ?>
				<?php endif; ?>
			</p>
			<?php if ( $uuid ) : ?>
				<p>
					<strong><?php echo esc_html( $sessions[ $key ]['name'] ); ?></strong> ·
					<?php echo 'custom' === AbilityAccess::connection_mode( $user->ID, $uuid ) ? esc_html__( 'Restricted connection', 'itc-abilities-mcp' ) : esc_html__( 'Follows user access', 'itc-abilities-mcp' ); ?>
					· <?php echo esc_html( ConnectionPolicy::discovery_status( $user->ID, $uuid ) ); ?>
				</p>
			<?php elseif ( AccountAccess::is_blocked( $user->ID ) ) : ?>
				<p class="itcabmc-setup-warning"><?php esc_html_e( 'This account is blocked. Review the block under Manage user access.', 'itc-abilities-mcp' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'User policy preview only. Connect an app to check its individual restrictions.', 'itc-abilities-mcp' ); ?></p>
			<?php endif; ?>
			<?php if ( array_intersect( $policy, WorkTools::names() ) ) : ?>
				<p><?php esc_html_e( 'For assignment tools, open Assignments after sign-in. Choose this connection, the items to review and an expiry time. Assigned connections cannot create drafts directly.', 'itc-abilities-mcp' ); ?></p>
			<?php endif; ?>
			<p class="itcabmc-actions">
				<a href="#itcabmc-connection-setup"><?php esc_html_e( 'Connect an app', 'itc-abilities-mcp' ); ?></a>
				<a href="<?php echo esc_url( Admin::url( WorkAdmin::PAGE ) ); ?>"><?php esc_html_e( 'Manage assignments', 'itc-abilities-mcp' ); ?></a>
				<a href="<?php echo esc_url( Admin::url( Admin::ROLES ) ); ?>"><?php esc_html_e( 'Review role permissions', 'itc-abilities-mcp' ); ?></a>
			</p>
			<?php if ( ! $rows ) : ?>
				<p><?php esc_html_e( 'No reviewed tools are registered. Check the installed plugins and their MCP settings.', 'itc-abilities-mcp' ); ?></p>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'This checks saved access and declared WordPress capabilities. Each provider can still refuse a request for a specific item. No tool runs during this check.', 'itc-abilities-mcp' ); ?></p>
				<ul class="itcabmc-results">
					<?php foreach ( $rows as $name => $row ) : ?>
						<li>
							<span>
								<strong><?php echo esc_html( $tools[ $name ]->get_label() ); ?></strong>
								<code dir="ltr"><?php echo esc_html( $name ); ?></code>
							</span>
							<span>
								<strong class="itcabmc-state <?php echo $row['withheld'] ? '' : 'is-ready'; ?>">
									<?php echo $row['withheld'] ? esc_html__( 'Withheld', 'itc-abilities-mcp' ) : ( $uuid ? esc_html__( 'Passes access checks', 'itc-abilities-mcp' ) : esc_html__( 'In user policy', 'itc-abilities-mcp' ) ); ?>
								</strong>
								<span class="description"><?php echo esc_html( $row['reason'] ); ?></span>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
		<?php
	}
}
