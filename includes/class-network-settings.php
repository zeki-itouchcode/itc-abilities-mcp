<?php
/**
 * Manage network-level availability and site discovery.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

/** The network can pause its sites. Each site owns its connections and role choices. */
final class NetworkSettings {
	public const PAUSED = 'itcabmc_paused';

	/**
	 * Register the WordPress hooks for network settings.
	 */
	public static function register(): void {
		if ( ! is_multisite() ) {
			return;
		}
		add_action( 'template_redirect', array( self::class, 'route_discovery' ), 1 );
	}

	/**
	 * Register the network administration hooks.
	 */
	public static function register_admin(): void {
		if ( ! is_network_admin() || ! self::active_for_network() ) {
			return;
		}
		add_filter( 'wpmu_blogs_columns', array( self::class, 'site_columns' ) );
		add_action( 'manage_sites_custom_column', array( self::class, 'site_column' ), 10, 2 );
		add_action( 'wpmu_options', array( self::class, 'network_field' ) );
		add_action( 'update_wpmu_options', array( self::class, 'save_network_field' ) );
	}

	/**
	 * Check whether the connector is network activated.
	 */
	public static function active_for_network(): bool {
		if ( ! is_multisite() ) {
			return false;
		}
		$plugins = get_network_option( get_current_network_id(), 'active_sitewide_plugins', array() );
		return isset( $plugins[ plugin_basename( dirname( __DIR__ ) . '/itc-abilities-mcp.php' ) ] );
	}

	/**
	 * Check the network-wide pause switch.
	 */
	public static function paused(): bool {
		return is_multisite() && (bool) get_network_option( get_current_network_id(), self::PAUSED, false );
	}

	/**
	 * Add the connector status column to the network site list.
	 *
	 * @param array $columns Existing administration table columns.
	 */
	public static function site_columns( array $columns ): array {
		if ( current_user_can( 'manage_sites' ) ) {
			$columns['itcabmc'] = __( 'MCP access', 'itc-abilities-mcp' );
		}
		return $columns;
	}

	/**
	 * Print this site's connector status and management link.
	 *
	 * @param string $column Column.
	 * @param int    $site_id WordPress site ID.
	 */
	public static function site_column( string $column, int $site_id ): void {
		if ( 'itcabmc' !== $column || ! current_user_can( 'manage_sites' ) ) {
			return;
		}
		$site = get_site( $site_id );
		if ( ! self::available_site( $site ) ) {
			esc_html_e( 'Site unavailable', 'itc-abilities-mcp' );
			return;
		}
		$enabled = (bool) get_blog_option( $site_id, ConnectionPolicy::ENABLED, false );
		echo esc_html( $enabled ? __( 'Enabled on site', 'itc-abilities-mcp' ) : __( 'Off on site', 'itc-abilities-mcp' ) );
		if ( $enabled && self::paused() ) {
			echo '<br>' . esc_html__( 'Paused by network', 'itc-abilities-mcp' );
		}
		if ( current_user_can_for_site( $site_id, 'manage_options' ) ) {
			$url = add_query_arg( 'page', $enabled ? Admin::ROLES : Admin::OVERVIEW, get_admin_url( $site_id, 'admin.php' ) );
			echo '<br><a href="' . esc_url( $url ) . '">' . esc_html( $enabled ? __( 'Manage role access', 'itc-abilities-mcp' ) : __( 'Set up MCP', 'itc-abilities-mcp' ) ) . '</a>';
		}
	}

	/**
	 * Render the network-wide pause control.
	 */
	public static function network_field(): void {
		if ( ! current_user_can( 'manage_network_options' ) ) {
			return;
		}
		?>
		<h2><?php esc_html_e( 'ITC MCP', 'itc-abilities-mcp' ); ?></h2>
		<?php wp_nonce_field( 'itcabmc_network_pause', 'itcabmc_network_nonce', false ); ?>
		<label><input type="checkbox" name="itcabmc_pause" value="1" <?php checked( self::paused() ); ?> aria-describedby="itcabmc-network-help">
			<?php esc_html_e( 'Pause assistant access across this network', 'itc-abilities-mcp' ); ?></label>
		<p class="description" id="itcabmc-network-help"><?php esc_html_e( 'Pausing stops new sign-ins and existing assistants on every site. Resuming restores each site’s own settings.', 'itc-abilities-mcp' ); ?></p>
		<?php
	}

	/**
	 * Save the authorized network pause selection.
	 */
	public static function save_network_field(): void {
		if ( ! current_user_can( 'manage_network_options' ) || ! isset( $_POST['itcabmc_network_nonce'] ) ) {
			return;
		}
		check_admin_referer( 'itcabmc_network_pause', 'itcabmc_network_nonce' );
		$pause = '1' === Request::field( 'itcabmc_pause' );
		if ( self::paused() === $pause ) {
			return;
		}
		update_network_option( get_current_network_id(), self::PAUSED, $pause );
		if ( self::paused() !== $pause ) {
			wp_die( esc_html__( 'Could not save this change.', 'itc-abilities-mcp' ), '', array( 'response' => 500 ) );
		}
		// Record a single network decision under the main site's logging preferences.
		$site = get_main_site_id( get_current_network_id() );
		if ( $site ) {
			switch_to_blog( $site );
			try {
				Activity::access_change( $pause ? 'network_paused' : 'network_resumed' );
			} finally {
				restore_current_blog();
			}
		}
	}

	/**
	 * Check that a site is available on the current network.
	 *
	 * @param \WP_Site|null $site WordPress site record.
	 */
	private static function available_site( ?\WP_Site $site ): bool {
		return $site && get_current_network_id() === (int) $site->network_id && ! $site->archived && ! $site->spam && ! $site->deleted;
	}

	/**
	 * RFC 8414 and RFC 9728 put /.well-known/ before the path of a subdirectory site.
	 *
	 * @param string $path Path.
	 */
	public static function discovery_target( string $path ): string {
		if ( ! preg_match( '~^/\.well-known/oauth-(authorization-server|protected-resource)(/[^?#]+)$~D', $path, $match ) || self::paused() ) {
			return '';
		}
		$site = get_site_by_path( wp_parse_url( home_url(), PHP_URL_HOST ), $match[2] );
		if ( ! $site || ! self::available_site( $site ) || ! get_blog_option( (int) $site->blog_id, ConnectionPolicy::ENABLED, false ) ) {
			return '';
		}
		$home     = untrailingslashit( get_home_url( (int) $site->blog_id ) );
		$resource = 'protected-resource' === $match[1] ? get_rest_url( (int) $site->blog_id, 'mcp/' . ConnectionPolicy::SERVER ) : $home;
		if ( SiteContext::origin() . $match[2] !== $resource ) {
			return '';
		}
		return $home . '/.well-known/oauth-' . $match[1];
	}

	/**
	 * Redirect subdirectory discovery to the issuing site's metadata.
	 */
	public static function route_discovery(): void {
		$uri = wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- discovery_target validates the exact resource path.
		if ( ! str_starts_with( $uri, '/.well-known/oauth-' ) || ! in_array( Request::method(), array( 'GET', 'HEAD' ), true ) ) {
			return;
		}
		$target = self::discovery_target( explode( '?', $uri, 2 )[0] );
		if ( '' !== $target ) {
			nocache_headers();
			wp_safe_redirect( $target, 307 );
			exit;
		}
	}
}
