<?php
/**
 * Identify supported OAuth clients and serve their metadata.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP_Error;
use WP_REST_Request;
use WPMedia\MCP\OAuth\Auth\Discovery\Endpoints;
use WPMedia\MCP\OAuth\Auth\Rewrite;
use WPMedia\MCP\OAuth\Auth\TokenEndpoint;

/**
 * Identify supported OAuth clients and serve their metadata.
 */
final class ClientRegistry {
	private const CHATGPT = 'https://chatgpt.com/oauth/client.json';

	private const PUBLISHERS = array(
		'claude'      => array(
			'https://claude.ai/oauth/claude-code-client-metadata',
			'https://claude.ai/oauth/mcp-oauth-client-metadata',
		),
		'openai'      => array( 'https://chatgpt.com/oauth/codex/client.json', self::CHATGPT ),
		'vscode'      => array( 'https://vscode.dev/oauth/client-metadata.json' ),
		'cursor'      => array( 'https://cursor.com/oauth/mcp-client.json' ),
		'antigravity' => array( 'https://antigravity.google/oauth/client-metadata.json' ),
	);

	private const REST_NAMESPACE = 'itc-abilities-mcp/v1';
	private const CLIENTS_ROUTE  = '/clients/';
	private const SITE_CLIENTS   = array(
		'gemini-cli' => 'Gemini CLI',
		'mcp-remote' => 'MCP Remote',
		'cline'      => 'Cline (MCP Remote)',
		'continue'   => 'Continue (MCP Remote)',
		'lm-studio'  => 'LM Studio (MCP Remote)',
	);

	/**
	 * Register the WordPress hooks for client registry.
	 */
	public static function register(): void {
		if ( is_multisite() ) {
			add_filter( TokenEndpoint::APPLICATION_ID_FILTER, array( self::class, 'application_id' ) );
		}
		add_filter( 'wpmedia_mcp_oauth_trusted_publishers', array( self::class, 'trusted_publishers' ) );
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
		add_action( 'template_redirect', array( self::class, 'check_authorization_client' ), 9 );
		add_filter( 'redirect_canonical', array( self::class, 'preserve_oauth_url' ), 10, 2 );
	}

	/**
	 * Skip WordPress's homepage slash redirect on the exact URLs served by the OAuth router.
	 *
	 * @param mixed  $redirect Proposed canonical URL or an earlier filter result.
	 * @param string $requested Original request including its query string.
	 */
	public static function preserve_oauth_url( mixed $redirect, string $requested ): mixed {
		if ( ! is_string( $redirect ) || ! str_contains( $requested, '/oauth' ) ) {
			return $redirect;
		}
		$base = explode( '?', $requested, 2 )[0];
		// Core lowercases percent escapes on the requested URL only. Never change case-sensitive state or client IDs.
		$octets = static fn ( string $url ): string => preg_replace_callback( '/%[0-9a-f]{2}/i', static fn ( array $escape ): string => strtolower( $escape[0] ), $url );
		if ( $octets( $redirect ) !== $octets( $base . '/' . substr( $requested, strlen( $base ) ) ) ) {
			return $redirect;
		}
		$discovery = get_query_var( Endpoints::QUERY_VAR );
		if ( in_array( $discovery, array( 'authorization-server', 'protected-resource' ), true ) && home_url( '/.well-known/oauth-' . $discovery ) === $base ) {
			return false;
		}
		$endpoint = get_query_var( Rewrite::OAUTH_QUERY_VAR );
		if ( in_array( $endpoint, array( 'authorize', 'authorize-callback' ), true ) && home_url( '/oauth/' . $endpoint ) === $base ) {
			return false;
		}
		return $redirect;
	}

	/**
	 * Add the supported OAuth clients to the metadata trust list.
	 *
	 * @param array $publishers Publishers.
	 */
	public static function trusted_publishers( array $publishers ): array {
		foreach ( self::PUBLISHERS as $name => $client_ids ) {
			$publishers[ $name ] = array(
				'host'       => wp_parse_url( $client_ids[0], PHP_URL_HOST ),
				'client_ids' => $client_ids,
			);
		}

		$site_ids                  = array_map( array( self::class, 'site_client_id' ), array_keys( self::SITE_CLIENTS ) );
		$publishers['local-setup'] = array(
			'host'       => wp_parse_url( $site_ids[0], PHP_URL_HOST ),
			'client_ids' => $site_ids,
		);

		return $publishers;
	}

	/**
	 * Check an exact OAuth client identifier against the allowlist.
	 *
	 * @param string $client_id OAuth client identifier.
	 */
	public static function includes( string $client_id ): bool {
		foreach ( self::trusted_publishers( array() ) as $publisher ) {
			if ( in_array( $client_id, $publisher['client_ids'], true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Core stores Application Passwords per person across the entire network.
	 *
	 * @param string $client_id OAuth client identifier.
	 */
	public static function application_id( string $client_id ): string {
		return is_multisite() ? 'itc-mcp:' . get_current_blog_id() . ':' . $client_id : $client_id;
	}

	/**
	 * Check whether a stored credential belongs to the current site.
	 *
	 * @param string $app_id Stored application identifier.
	 */
	public static function local_application( string $app_id ): bool {
		$prefix = self::application_id( '' );
		return str_starts_with( $app_id, $prefix ) && self::includes( substr( $app_id, strlen( $prefix ) ) );
	}

	/**
	 * When WordPress deletes a shared user's credential, clean up on its issuing site.
	 *
	 * @param string $app_id Stored application identifier.
	 */
	public static function issuing_site( string $app_id ): int {
		if ( ! is_multisite() ) {
			return self::includes( $app_id ) ? get_current_blog_id() : 0;
		}
		return preg_match( '~^itc-mcp:([1-9][0-9]*):https://~', $app_id, $match ) ? (int) $match[1] : 0;
	}

	/**
	 * Reject unknown IDs before the OAuth dependency attempts to fetch metadata.
	 */
	public static function check_authorization_client(): void {
		if ( 'authorize' !== get_query_var( Rewrite::OAUTH_QUERY_VAR ) ) {
			return;
		}

		$client_id = Request::query( 'client_id' );
		if ( ! self::includes( $client_id ) ) {
			nocache_headers();
			wp_die( esc_html__( 'Unknown OAuth client.', 'itc-abilities-mcp' ), '', array( 'response' => 400 ) );
		}

		if ( self::CHATGPT === $client_id ) {
			add_filter( 'http_response', array( self::class, 'select_chatgpt_auth' ), 10, 3 );
		}
	}

	/**
	 * Select the public exchange advertised by ChatGPT for this server.
	 * The dependency currently reads only the document's preferred auth method.
	 *
	 * @param array  $response Response supplied by the preceding handler.
	 * @param array  $args Arguments supplied by the caller.
	 * @param string $url Request URL.
	 */
	public static function select_chatgpt_auth( array $response, array $args, string $url ): array {
		if ( self::CHATGPT !== $url || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return $response;
		}

		$document = json_decode( wp_remote_retrieve_body( $response ), true );
		$methods  = $document['token_endpoint_auth_methods_supported'] ?? null;
		if ( self::CHATGPT !== ( $document['client_id'] ?? null ) || ! is_array( $methods ) || ! in_array( 'none', $methods, true ) ) {
			return $response;
		}

		$document['token_endpoint_auth_method'] = 'none';
		$body                                   = wp_json_encode( $document, JSON_UNESCAPED_SLASHES );
		if ( is_string( $body ) ) {
			$response['body'] = $body;
		}

		return $response;
	}

	/**
	 * Register metadata endpoints for the supported static clients.
	 */
	public static function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			self::CLIENTS_ROUTE . '(?P<client>' . implode( '|', array_keys( self::SITE_CLIENTS ) ) . ')',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( self::class, 'metadata' ),
			)
		);
	}

	/**
	 * Return the public client metadata for the requested profile.
	 *
	 * @param WP_REST_Request $request Incoming REST request.
	 */
	public static function metadata( WP_REST_Request $request ): array|WP_Error {
		$slug = $request->get_url_params()['client'] ?? '';
		if ( ! isset( self::SITE_CLIENTS[ $slug ] ) ) {
			return new WP_Error( 'itcabmc_unknown_client', __( 'Unknown OAuth client.', 'itc-abilities-mcp' ), array( 'status' => 404 ) );
		}

		return array(
			'client_id'                  => self::site_client_id( $slug ),
			'client_name'                => self::SITE_CLIENTS[ $slug ],
			'redirect_uris'              => array(
				'http://localhost/oauth/callback', // phpcs:ignore PluginCheck.CodeAnalysis.Localhost.Found -- Native OAuth client loopback redirect (RFC 8252).
				'http://127.0.0.1/oauth/callback', // phpcs:ignore PluginCheck.CodeAnalysis.Localhost.Found -- Native OAuth client loopback redirect (RFC 8252).
			),
			'response_types'             => array( 'code' ),
			'grant_types'                => array( 'authorization_code', 'refresh_token' ),
			'token_endpoint_auth_method' => 'none',
		);
	}

	/**
	 * Build the metadata URL for a site-hosted client.
	 *
	 * @param string $slug Client profile slug.
	 */
	public static function site_client_id( string $slug ): string {
		return rest_url( self::REST_NAMESPACE . self::CLIENTS_ROUTE . $slug );
	}
}
