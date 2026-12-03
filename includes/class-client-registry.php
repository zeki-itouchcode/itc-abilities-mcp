<?php

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp;

use WP_Error;
use WP_REST_Request;
use WPMedia\MCP\OAuth\Auth\Rewrite;
use WPMedia\MCP\OAuth\Auth\TokenEndpoint;

final class ClientRegistry {
	private const CHATGPT = 'https://chatgpt.com/oauth/client.json';

	private const PUBLISHERS = [
		'claude'      => [
			'https://claude.ai/oauth/claude-code-client-metadata',
			'https://claude.ai/oauth/mcp-oauth-client-metadata',
		],
		'openai'      => [ 'https://chatgpt.com/oauth/codex/client.json', self::CHATGPT ],
		'vscode'      => [ 'https://vscode.dev/oauth/client-metadata.json' ],
		'cursor'      => [ 'https://cursor.com/oauth/mcp-client.json' ],
		'antigravity' => [ 'https://antigravity.google/oauth/client-metadata.json' ],
	];

	private const REST_NAMESPACE = 'itc-abilities-mcp/v1';
	private const CLIENTS_ROUTE = '/clients/';
	private const SITE_CLIENTS = [
		'gemini-cli' => 'Gemini CLI',
		'mcp-remote' => 'MCP Remote',
		'cline'       => 'Cline (MCP Remote)',
		'continue'    => 'Continue (MCP Remote)',
		'lm-studio'   => 'LM Studio (MCP Remote)',
	];

	public static function register(): void {
		if ( is_multisite() ) {
			add_filter( TokenEndpoint::APPLICATION_ID_FILTER, [ self::class, 'application_id' ] );
		}
		add_filter( 'wpmedia_mcp_oauth_trusted_publishers', [ self::class, 'trusted_publishers' ] );
		add_action( 'rest_api_init', [ self::class, 'register_routes' ] );
		add_action( 'template_redirect', [ self::class, 'check_authorization_client' ], 9 );
	}

	public static function trusted_publishers( array $publishers ): array {
		foreach ( self::PUBLISHERS as $name => $client_ids ) {
			$publishers[ $name ] = [
				'host'       => wp_parse_url( $client_ids[0], PHP_URL_HOST ),
				'client_ids' => $client_ids,
			];
		}

		$site_ids = array_map( [ self::class, 'site_client_id' ], array_keys( self::SITE_CLIENTS ) );
		$publishers['local-setup'] = [
			'host'       => wp_parse_url( $site_ids[0], PHP_URL_HOST ),
			'client_ids' => $site_ids,
		];

		return $publishers;
	}

	public static function includes( string $client_id ): bool {
		foreach ( self::trusted_publishers( [] ) as $publisher ) {
			if ( in_array( $client_id, $publisher['client_ids'], true ) ) {
				return true;
			}
		}

		return false;
	}

	/** Core stores Application Passwords per person across the entire network. */
	public static function application_id( string $client_id ): string {
		return is_multisite() ? 'itc-mcp:' . get_current_blog_id() . ':' . $client_id : $client_id;
	}

	public static function local_application( string $app_id ): bool {
		$prefix = self::application_id( '' );
		return str_starts_with( $app_id, $prefix ) && self::includes( substr( $app_id, strlen( $prefix ) ) );
	}

	/** When WordPress deletes a shared user's credential, clean up on its issuing site. */
	public static function issuing_site( string $app_id ): int {
		if ( ! is_multisite() ) {
			return self::includes( $app_id ) ? get_current_blog_id() : 0;
		}
		return preg_match( '~^itc-mcp:([1-9][0-9]*):https://~', $app_id, $match ) ? (int) $match[1] : 0;
	}

	/** Reject unknown IDs before the OAuth dependency attempts to fetch metadata. */
	public static function check_authorization_client(): void {
		if ( 'authorize' !== get_query_var( Rewrite::OAUTH_QUERY_VAR ) ) {
			return;
		}

		$client_id = isset( $_GET['client_id'] ) && is_string( $_GET['client_id'] ) ? wp_unslash( $_GET['client_id'] ) : '';
		if ( ! self::includes( $client_id ) ) {
			nocache_headers();
			wp_die( esc_html__( 'Unknown OAuth client.', 'itc-abilities-mcp' ), '', [ 'response' => 400 ] );
		}

		if ( self::CHATGPT === $client_id ) {
			add_filter( 'http_response', [ self::class, 'select_chatgpt_auth' ], 10, 3 );
		}
	}

	/**
	 * Select the public exchange advertised by ChatGPT for this server.
	 * The dependency currently reads only the document's preferred auth method.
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
		$body = wp_json_encode( $document, JSON_UNESCAPED_SLASHES );
		if ( is_string( $body ) ) {
			$response['body'] = $body;
		}

		return $response;
	}

	public static function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			self::CLIENTS_ROUTE . '(?P<client>' . implode( '|', array_keys( self::SITE_CLIENTS ) ) . ')',
			[
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => [ self::class, 'metadata' ],
			]
		);
	}

	public static function metadata( WP_REST_Request $request ): array|WP_Error {
		$slug = $request->get_url_params()['client'] ?? '';
		if ( ! isset( self::SITE_CLIENTS[ $slug ] ) ) {
			return new WP_Error( 'itc_abilities_mcp_unknown_client', __( 'Unknown OAuth client.', 'itc-abilities-mcp' ), [ 'status' => 404 ] );
		}

		return [
			'client_id'                  => self::site_client_id( $slug ),
			'client_name'                => self::SITE_CLIENTS[ $slug ],
			'redirect_uris'              => [
				'http://localhost/oauth/callback', // phpcs:ignore PluginCheck.CodeAnalysis.Localhost.Found -- Native OAuth client loopback redirect (RFC 8252).
				'http://127.0.0.1/oauth/callback', // phpcs:ignore PluginCheck.CodeAnalysis.Localhost.Found -- Native OAuth client loopback redirect (RFC 8252).
			],
			'response_types'             => [ 'code' ],
			'grant_types'                => [ 'authorization_code', 'refresh_token' ],
			'token_endpoint_auth_method' => 'none',
		];
	}

	public static function site_client_id( string $slug ): string {
		return rest_url( self::REST_NAMESPACE . self::CLIENTS_ROUTE . $slug );
	}
}
