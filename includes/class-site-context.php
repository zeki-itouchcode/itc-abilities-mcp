<?php
/**
 * Identify the current site in client setup and discovery.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

/**
 * Identify the current site in client setup and discovery.
 */
final class SiteContext {
	/**
	 * An agency can have sites with the same title on different domains or paths.
	 */
	public static function label(): string {
		/* translators: 1: WordPress site name, 2: canonical domain and path. */
		return sprintf( __( '%1$s (%2$s)', 'itc-abilities-mcp' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), self::address() );
	}

	/**
	 * Identify the current site in client setup and discovery.
	 */
	public static function render(): void {
		echo '<p class="description itc-mcp-site">' . esc_html( self::label() ) . '</p>';
		if ( NetworkSettings::paused() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Assistant access is paused across this network. Each site’s saved settings take effect when a network administrator resumes access.', 'itc-abilities-mcp' ) . '</p></div>';
		}
	}

	/**
	 * A stable CLI server name, including for two sites on the same host.
	 */
	public static function client_alias(): string {
		$address = self::address();
		$slug    = trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( $address ) ), '-' );
		return 'wp-' . rtrim( substr( $slug, 0, 40 ), '-' ) . '-' . substr( hash( 'sha256', home_url() ), 0, 8 );
	}

	/**
	 * Build the scheme and authority used for discovery URLs.
	 */
	public static function origin(): string {
		$parts   = wp_parse_url( home_url() );
		$port    = $parts['port'] ?? null;
		$default = 'https' === $parts['scheme'] ? 443 : 80;
		return strtolower( $parts['scheme'] . '://' . $parts['host'] ) . ( $port && $port !== $default ? ':' . $port : '' );
	}

	/**
	 * Return the site's address for display.
	 */
	private static function address(): string {
		return untrailingslashit( preg_replace( '~^https?://~i', '', home_url() ) );
	}
}
