<?php

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP_Application_Passwords;

final class Settings {
	private const PAGE = 'itc-abilities-mcp';

	public static function register(): void {
		add_action( 'admin_menu', [ self::class, 'menu' ] );
		add_action( 'admin_enqueue_scripts', [ self::class, 'assets' ] );
		add_action( 'admin_post_itc_abilities_mcp_save', [ self::class, 'save' ] );
		add_action( 'admin_post_itc_abilities_mcp_account_access', [ self::class, 'save_account_access' ] );
		add_action( 'admin_post_itc_abilities_mcp_revoke_all', [ self::class, 'revoke_all' ] );
		add_action( 'wp_delete_application_password', [ self::class, 'remove_grant' ], 10, 2 );
	}

	public static function menu(): void {
		add_options_page( 'ITC Abilities MCP', 'ITC Abilities MCP', 'manage_options', self::PAGE, [ self::class, 'render' ] );
	}

	public static function assets( string $hook ): void {
		if ( 'settings_page_' . self::PAGE !== $hook ) {
			return;
		}
		$file = 'assets/settings.js';
		$root = dirname( __DIR__ ) . '/itc-abilities-mcp.php';
		wp_enqueue_script( self::PAGE, plugins_url( $file, $root ), [], (string) filemtime( dirname( __DIR__ ) . '/' . $file ), true );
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
		$problems  = Readiness::problems();
		$ready     = ! $problems;
		?>
		<div class="wrap">
			<h1>ITC Abilities MCP</h1>
			<?php if ( '1' === ( $_GET['revoked'] ?? '' ) ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'All MCP connections on this site were revoked.', 'itc-abilities-mcp' ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'Connect a supported MCP client with browser approval. Select abilities for each connection below.', 'itc-abilities-mcp' ); ?></p>
			<?php self::render_connection_index(); ?>
			<details <?php echo $connected && $ready ? '' : 'open'; ?>>
				<summary><?php esc_html_e( 'Connection setup', 'itc-abilities-mcp' ); ?></summary>
			<?php if ( ! $ready ) : ?>
				<div class="notice notice-error inline">
					<p><?php esc_html_e( 'MCP connections are unavailable.', 'itc-abilities-mcp' ); ?></p>
					<ul>
						<?php foreach ( $problems as $problem ) : ?>
							<li><?php echo esc_html( $problem ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="itc_abilities_mcp_save">
				<?php wp_nonce_field( 'itc_abilities_mcp_toggle' ); ?>
				<p><label><input type="checkbox" name="enabled" value="1" <?php checked( $connected ); disabled( ! $ready ); ?>> <?php esc_html_e( 'Enable browser connections', 'itc-abilities-mcp' ); ?></label></p>
				<p class="description"><?php esc_html_e( 'Turning this off pauses MCP access. Saved connections and permissions remain available when you turn it back on.', 'itc-abilities-mcp' ); ?></p>
				<?php submit_button( __( 'Save connection settings', 'itc-abilities-mcp' ) ); ?>
			</form>
			<?php if ( $connected && $ready ) : ?>
				<p><label for="itc-ability-url"><?php esc_html_e( 'MCP URL', 'itc-abilities-mcp' ); ?></label><br>
					<input type="url" id="itc-ability-url" class="large-text code" readonly value="<?php echo esc_url( ConnectionPolicy::endpoint() ); ?>">
					<button type="button" class="button" id="itc-copy-mcp-url" hidden><?php esc_html_e( 'Copy MCP URL', 'itc-abilities-mcp' ); ?></button>
					<span id="itc-copy-mcp-status" role="status" data-copied="<?php esc_attr_e( 'MCP URL copied.', 'itc-abilities-mcp' ); ?>" data-failed="<?php esc_attr_e( 'Copy the selected URL manually.', 'itc-abilities-mcp' ); ?>"></span>
				</p>
				<p><a href="<?php echo esc_url( admin_url( 'site-health.php' ) ); ?>"><?php esc_html_e( 'Check OAuth discovery in Site Health', 'itc-abilities-mcp' ); ?></a>
					· <a href="https://github.com/zeki-itouchcode/itc-abilities-mcp#connect"><?php esc_html_e( 'Client setup instructions', 'itc-abilities-mcp' ); ?></a></p>
			<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="itc_abilities_mcp_revoke_all">
					<?php wp_nonce_field( 'itc_abilities_mcp_revoke_all' ); ?>
					<p><label><input type="checkbox" name="confirm" value="1" required>
						<?php esc_html_e( 'End all MCP connections on this site. Users will need to connect again and obtain fresh approval.', 'itc-abilities-mcp' ); ?>
					</label></p>
					<?php submit_button( __( 'Revoke all connections', 'itc-abilities-mcp' ), 'delete', 'submit', false ); ?>
				</form>
			</details>
			<?php if ( isset( $_GET['user_id'] ) ) : ?>
				<h2 id="itc-mcp-account"><?php esc_html_e( 'Manage user access', 'itc-abilities-mcp' ); ?></h2>
				<?php self::render_account( $user_id ); ?>
			<?php endif; ?>
		</div>
		<?php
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
		wp_safe_redirect( self::account_url( [ 'revoked' => '1' ] ) );
		exit;
	}

	private static function account_url( array $args = [] ): string {
		return add_query_arg( [ 'page' => self::PAGE ] + $args, admin_url( 'options-general.php' ) );
	}

	private static function render_connection_index(): void {
		$search = isset( $_GET['mcp_search'] ) && is_string( $_GET['mcp_search'] ) ? sanitize_text_field( wp_unslash( $_GET['mcp_search'] ) ) : '';
		$page   = isset( $_GET['mcp_page'] ) && is_scalar( $_GET['mcp_page'] ) ? max( 1, absint( $_GET['mcp_page'] ) ) : 1;
		$filters = [ 'relation' => 'OR', [ 'key' => AccountAccess::state_key(), 'value' => 'blocked' ] ];
		foreach ( ClientRegistry::trusted_publishers( [] ) as $publisher ) {
			foreach ( $publisher['client_ids'] as $client_id ) {
				$filters[] = [
					'key'     => WP_Application_Passwords::USERMETA_KEY_APPLICATION_PASSWORDS,
					'value'   => '"' . $client_id . '"',
					'compare' => 'LIKE',
				];
			}
		}
		$pagination_args = [ 'number' => 20, 'paged' => $page, 'orderby' => 'login', 'meta_query' => $filters ];
		if ( '' !== $search ) {
			// Search all current site users so an admin can block someone before they connect.
			unset( $pagination_args['meta_query'] );
			$pagination_args['search'] = '*' . $search . '*';
			$pagination_args['search_columns'] = [ 'user_login', 'display_name' ];
		}
		$query = new \WP_User_Query( $pagination_args );
		?>
		<h2><?php esc_html_e( 'Connections', 'itc-abilities-mcp' ); ?></h2>
		<form method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
			<label for="itc-mcp-search"><?php esc_html_e( 'WordPress name or username', 'itc-abilities-mcp' ); ?></label>
			<input type="search" id="itc-mcp-search" name="mcp_search" value="<?php echo esc_attr( $search ); ?>">
			<?php submit_button( __( 'Search users', 'itc-abilities-mcp' ), 'secondary', '', false ); ?>
			<?php if ( '' !== $search ) : ?>
				<a href="<?php echo esc_url( self::account_url() ); ?>"><?php esc_html_e( 'Clear search', 'itc-abilities-mcp' ); ?></a>
			<?php endif; ?>
		</form>
		<table class="widefat striped">
			<thead><tr>
				<th scope="col"><?php esc_html_e( 'WordPress user', 'itc-abilities-mcp' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Client', 'itc-abilities-mcp' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Access', 'itc-abilities-mcp' ); ?></th>
			</tr></thead>
			<tbody>
			<?php
			$rows = 0;
			foreach ( $query->get_results() as $user ) {
				$blocked = AccountAccess::is_blocked( $user->ID );
				$items   = self::connections( $user->ID );
				if ( ! $items && ! $blocked && '' === $search ) {
					continue;
				}
				foreach ( $items ?: [ [] ] as $item ) {
					$rows++;
					$allowed = isset( $item['uuid'] ) ? self::approved_abilities( $user->ID, $item['uuid'] ) : [];
					?>
					<tr>
						<th scope="row"><a href="<?php echo esc_url( self::account_url( [ 'user_id' => $user->ID ] ) . '#itc-mcp-account' ); ?>"><?php echo esc_html( $user->user_login ); ?></a></th>
						<td><?php echo isset( $item['name'] ) ? esc_html( $item['name'] ) : '—'; ?></td>
						<td>
							<?php
							if ( $blocked ) {
								esc_html_e( 'Blocked', 'itc-abilities-mcp' );
							} elseif ( $allowed ) {
								/* translators: %s: number of approved WordPress abilities. */
								printf( esc_html( _n( '%s ability approved', '%s abilities approved', count( $allowed ), 'itc-abilities-mcp' ) ), esc_html( number_format_i18n( count( $allowed ) ) ) );
							} elseif ( $item ) {
								esc_html_e( 'Awaiting approval', 'itc-abilities-mcp' );
							} else {
								esc_html_e( 'No connections', 'itc-abilities-mcp' );
							}
							?>
						</td>
					</tr>
					<?php
				}
			}
			if ( 0 === $rows ) {
				echo '<tr><td colspan="3">' . esc_html__( 'No connections or blocked users found on this page.', 'itc-abilities-mcp' ) . '</td></tr>';
			}
			?>
			</tbody>
		</table>
		<?php
		echo wp_kses_post( paginate_links( [
			'base'    => self::account_url( [ 'mcp_search' => $search ] ) . '%_%',
			'format'  => '&mcp_page=%#%',
			'current' => $page,
			'total'   => (int) ceil( $query->get_total() / 20 ),
		] ) ?? '' );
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

	private static function connections( int $user_id ): array {
		return array_filter(
			WP_Application_Passwords::get_user_application_passwords( $user_id ),
			static fn ( array $item ): bool => null !== ConnectionPolicy::connection( $user_id, $item['uuid'] )
		);
	}

	private static function approved_abilities( int $user_id, string $uuid ): array {
		$grant = (array) get_user_meta( $user_id, ConnectionPolicy::grant_key( $uuid ), true );
		return function_exists( 'wp_get_ability' ) ? array_filter( $grant, static function ( string $name ): bool {
			$ability = wp_get_ability( $name );
			return $ability && ConnectionPolicy::eligible( $ability );
		} ) : [];
	}

	private static function render_connections( int $user_id ): void {
		$connections = self::connections( $user_id );
		if ( ! $connections ) {
			echo '<p>' . esc_html__( 'No browser connections for this user.', 'itc-abilities-mcp' ) . '</p>';
			return;
		}
		$abilities = function_exists( 'wp_get_abilities' ) ? array_filter( wp_get_abilities(), [ ConnectionPolicy::class, 'eligible' ] ) : [];
		ksort( $abilities );
		$groups = [];
		foreach ( $abilities as $name => $ability ) {
			$groups[ strstr( $name, '/', true ) ?: $name ][ $name ] = $ability;
		}
		foreach ( $connections as $item ) {
			$uuid    = $item['uuid'];
			$allowed = self::approved_abilities( $user_id, $uuid );
			?>
			<h3><?php echo esc_html( $item['name'] ); ?></h3>
			<p><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $item['created'] ) ); ?> · <code><?php echo esc_html( substr( $uuid, 0, 8 ) ); ?></code></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="itc_abilities_mcp_save">
				<input type="hidden" name="user_id" value="<?php echo esc_attr( (string) $user_id ); ?>">
				<input type="hidden" name="connection" value="<?php echo esc_attr( $uuid ); ?>">
				<?php wp_nonce_field( 'itc_abilities_mcp_' . $uuid ); ?>
				<?php foreach ( $groups as $namespace => $group ) : ?>
					<fieldset>
						<legend><strong><?php echo esc_html( $namespace ); ?></strong></legend>
						<?php foreach ( $group as $name => $ability ) : ?>
							<p><label><input type="checkbox" name="abilities[]" value="<?php echo esc_attr( $name ); ?>" <?php checked( in_array( $name, $allowed, true ) ); ?>>
								<?php echo esc_html( $ability->get_label() ); ?> · <?php echo esc_html( self::ability_effect( $ability ) ); ?> <code><?php echo esc_html( $name ); ?></code></label><br><?php echo esc_html( $ability->get_description() ); ?></p>
						<?php endforeach; ?>
					</fieldset>
				<?php endforeach; ?>
				<?php submit_button( __( 'Save abilities', 'itc-abilities-mcp' ), 'primary', 'save', false ); ?>
				<?php
				$sources = array_filter( $connections, static fn ( array $source ): bool => $source['uuid'] !== $uuid
					&& $source['app_id'] === $item['app_id'] && self::approved_abilities( $user_id, $source['uuid'] ) );
				if ( ! $allowed && $sources ) :
					?>
					<p>
						<label for="itc-copy-<?php echo esc_attr( $uuid ); ?>"><?php esc_html_e( 'Copy approved abilities from', 'itc-abilities-mcp' ); ?></label>
						<select id="itc-copy-<?php echo esc_attr( $uuid ); ?>" name="copy_from">
							<option value=""><?php esc_html_e( 'Choose a previous connection', 'itc-abilities-mcp' ); ?></option>
							<?php foreach ( $sources as $source ) : ?>
								<option value="<?php echo esc_attr( $source['uuid'] ); ?>"><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $source['created'] ) . ' · ' . substr( $source['uuid'], 0, 8 ) ); ?></option>
							<?php endforeach; ?>
						</select>
						<?php submit_button( __( 'Copy and approve', 'itc-abilities-mcp' ), 'secondary', 'copy_grant', false ); ?>
					</p>
				<?php endif; ?>
				<p><label><input type="checkbox" name="confirm_revoke" value="1"> <?php esc_html_e( 'Confirm that this connection should be revoked.', 'itc-abilities-mcp' ); ?></label></p>
				<?php submit_button( __( 'Revoke connection', 'itc-abilities-mcp' ), 'delete', 'revoke', false ); ?>
			</form>
			<?php
		}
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
			update_option( ConnectionPolicy::ENABLED, isset( $_POST['enabled'] ) && ! Readiness::problems(), false );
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
				if ( isset( $_POST['copy_grant'] ) ) {
					$source = isset( $_POST['copy_from'] ) && is_string( $_POST['copy_from'] ) ? wp_unslash( $_POST['copy_from'] ) : '';
					$original = wp_is_uuid( $source ) && $source !== $uuid ? ConnectionPolicy::connection( $user_id, $source ) : null;
					$target = ConnectionPolicy::connection( $user_id, $uuid );
					if ( ! $original || ! $target || $original['app_id'] !== $target['app_id'] || self::approved_abilities( $user_id, $uuid ) ) {
						wp_die( esc_html__( 'Choose another connection for this user and client.', 'itc-abilities-mcp' ), '', [ 'response' => 400, 'back_link' => true ] );
					}
					update_user_meta( $user_id, ConnectionPolicy::grant_key( $uuid ), array_values( self::approved_abilities( $user_id, $source ) ) );
					self::redirect_to_account( $user_id );
				}
				$selected = isset( $_POST['abilities'] ) && is_array( $_POST['abilities'] ) ? wp_unslash( $_POST['abilities'] ) : [];
				$eligible = function_exists( 'wp_get_abilities' ) ? array_filter( wp_get_abilities(), [ ConnectionPolicy::class, 'eligible' ] ) : [];
				$allowed  = array_intersect( array_keys( $eligible ), array_filter( $selected, 'is_string' ) );
				update_user_meta( $user_id, ConnectionPolicy::grant_key( $uuid ), array_values( $allowed ) );
			}
		}
		self::redirect_to_account( $user_id );
	}

	private static function redirect_to_account( int $user_id ): never {
		wp_safe_redirect( self::account_url( [ 'user_id' => $user_id ] ) . '#itc-mcp-account' );
		exit;
	}
}
