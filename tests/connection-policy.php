<?php

declare(strict_types=1);

namespace WPMedia\MCP\OAuth\Auth {
	final class JWT {
		public static function decode( string $token, string $secret ): ?array {
			return 'valid' === $token ? $GLOBALS['claims'] : null;
		}
	}
	final class SecretManager {
		public static function get_secret(): string {
			return 'test-only';
		}
	}
	final class Rewrite {
		public const OAUTH_QUERY_VAR = 'mcp_oauth_endpoint';
	}
	trait ParseBodyTrait {
		private function parse_body(): array { return $GLOBALS['oauth_body']; }
	}

}

namespace {
	use ItouchCode\AbilitiesMcp\AbilityAccess;
	use ItouchCode\AbilitiesMcp\ClientRegistry;
	use ItouchCode\AbilitiesMcp\ConnectionPolicy;
	use ItouchCode\AbilitiesMcp\OAuthAccessGuard;
	use ItouchCode\AbilitiesMcp\MediaReview;

	final class WP_Ability {
		public function __construct( private string $name, private array $meta ) {}
		public function get_name(): string { return $this->name; }
		public function get_meta(): array { return $this->meta; }
	}
	final class WP_Application_Passwords {
		public static function get_user_application_password( int $user, string $uuid ): ?array {
			return $GLOBALS['passwords'][$user][$uuid] ?? null;
		}
	}
	final class WP_REST_Request {
		public function __construct( private string $route, private array $headers ) {}
		public function get_route(): string { return $this->route; }
		public function get_header( string $name ): ?string { return $this->headers[$name] ?? null; }
	}
	final class WP_Term {
		public function __construct( public string $name ) {}
	}

	final class WP_Error {
		public function __construct( public string $code, public string $message, public array $data = [] ) {}
	}
	final class Server {
		public function __construct( private string $id ) {}
		public function get_server_id(): string { return $this->id; }
	}

	function get_userdata( int $id ): object { return (object) [ 'roles' => [ 'editor', 'author' ] ]; }
	function get_current_user_id(): int { return 7; }
	function get_option( string $name, mixed $default = false ): mixed { return $GLOBALS['options'][$name] ?? $default; }
	function get_current_blog_id(): int { return 1; }
	function home_url(): string { return 'https://test.example'; }
	function rest_url( string $path ): string { return home_url() . '/wp-json/' . $path; }
	function get_user_meta( int $user, string $key, bool $single ): mixed { return $GLOBALS['grants'][$key] ?? null; }
	function wp_get_ability( string $name ): ?WP_Ability { return $GLOBALS['abilities'][$name] ?? null; }
	function wp_is_uuid( string $uuid ): bool { return (bool) preg_match( '/^[0-9a-f-]{36}$/D', $uuid ); }
	function is_wp_error( mixed $value ): bool { return $value instanceof WP_Error; }
	function untrailingslashit( string $value ): string { return rtrim( $value, '/' ); }
	function __( string $message, string $domain ): string { return $message; }

	function wp_remote_retrieve_response_code( array $response ): int { return $response['status']; }
	function wp_remote_retrieve_body( array $response ): string { return $response['body']; }
	function wp_json_encode( mixed $value, int $flags ): string { return json_encode( $value, $flags, 512 ); }
	function wp_parse_url( string $url, int $component ): mixed { return parse_url( $url, $component ); }

	function get_term( int $id, string $taxonomy ): ?WP_Term { return 11 === $id ? new WP_Term( 'Review collection' ) : null; }
	function get_term_children( int $id, string $taxonomy ): array { return 11 === $id ? [ 12 ] : []; }
	function has_term( array $terms, string $taxonomy, int $id ): bool { return in_array( $id, $terms, true ); }

	function get_query_var( string $name ): string { return $GLOBALS['query'][$name] ?? ''; }
	function nocache_headers(): void {}
	function wp_send_json( array $value, int $status ): never { throw new RuntimeException( $value['error'], $status ); }

	require dirname( __DIR__ ) . '/includes/class-account-access.php';
	require dirname( __DIR__ ) . '/includes/class-ability-access.php';
	require dirname( __DIR__ ) . '/includes/class-media-review.php';
	require dirname( __DIR__ ) . '/includes/class-client-registry.php';
	require dirname( __DIR__ ) . '/includes/class-connection-policy.php';
	require dirname( __DIR__ ) . '/includes/class-oauth-access-guard.php';

	function expect( bool $passed, string $message ): void {
		if ( ! $passed ) {
			throw new RuntimeException( $message );
		}
	}

	$publishers = ClientRegistry::trusted_publishers( [ 'external' => [] ] );
	foreach ( [ 'claude', 'openai', 'vscode', 'cursor', 'antigravity', 'local-setup' ] as $publisher ) {
		foreach ( $publishers[ $publisher ]['client_ids'] as $client_id ) {
			expect( ClientRegistry::includes( $client_id ), 'Every advertised client must be eligible for a connection grant.' );
			expect( wp_parse_url( $client_id, PHP_URL_HOST ) === $publishers[ $publisher ]['host'], 'The registered host must match the client document.' );
		}
	}
	expect( isset( $publishers['external'] ), 'Keep publishers configured by other integrations.' );
	expect( ! ClientRegistry::includes( 'https://vscode.dev/oauth/unapproved.json' ), 'An approved hostname must not grant an unapproved client access.' );

	$chatgpt = 'https://chatgpt.com/oauth/client.json';
	$document = [ 'client_id' => $chatgpt, 'token_endpoint_auth_method' => 'private_key_jwt' ];
	$response = [ 'status' => 200, 'body' => json_encode( $document ) ];
	expect( $response === ClientRegistry::select_chatgpt_auth( $response, [], $chatgpt ), 'A signed-only client must not be changed into a public client.' );
	$document['token_endpoint_auth_methods_supported'] = [ 'none', 'private_key_jwt' ];
	$response['body'] = json_encode( $document );
	expect( $response === ClientRegistry::select_chatgpt_auth( $response, [], 'https://example.test/other.json' ), 'Other HTTP responses must not be changed.' );
	$selected = json_decode( ClientRegistry::select_chatgpt_auth( $response, [], $chatgpt )['body'], true );
	expect( 'none' === $selected['token_endpoint_auth_method'], 'ChatGPT explicitly offers the public exchange.' );

	$server = new Server( ConnectionPolicy::SERVER );
	$uuid = 'b72d04b1-d12c-4283-9edb-885d991a43d3';
	$other_uuid = '91fcc6e4-92ac-4f3e-b583-770b696d66e8';
	$client = 'https://chatgpt.com/oauth/codex/client.json';
	$GLOBALS['claims'] = [
		'iss' => home_url(),
		'aud' => ConnectionPolicy::endpoint(),
		'sub' => '7',
		'app_pass_id' => $uuid,
		'client_id' => $client,
	];
	$GLOBALS['passwords'] = [ 7 => [ $uuid => [ 'app_id' => $client ], $other_uuid => [ 'app_id' => $client ] ] ];
	$GLOBALS['abilities'] = [
		'forms/draft' => new WP_Ability( 'forms/draft', [ 'mcp' => [ 'public' => true ] ] ),
		'media/list' => new WP_Ability( 'media/list', [ 'public' => true ] ),
		'forms/publish' => new WP_Ability( 'forms/publish', [ 'public' => true, 'mcp' => [ 'public' => false ] ] ),
		'mcp-adapter/execute-ability' => new WP_Ability( 'mcp-adapter/execute-ability', [ 'public' => true ] ),
	];
	$other_server = new Server( 'mcp-adapter-default-server' );
	$execute = 'mcp-adapter-execute-ability';
	$draft = [ 'ability_name' => 'forms/draft' ];
	$route = '/mcp/' . ConnectionPolicy::SERVER;
	$catalog = [ 'abilities' => array_map( static fn ( string $name ): array => [ 'name' => $name ], array_keys( $GLOBALS['abilities'] ) ) ];
	$discover = 'mcp-adapter-discover-abilities';

	expect( ConnectionPolicy::check_tool( $draft, $execute, null, $other_server ) === $draft, 'Unrelated servers must keep their policy.' );
	expect( is_wp_error( ConnectionPolicy::capture_request( null, [], new WP_REST_Request( $route, [ 'origin' => 'https://outside.example' ] ) ) ), 'Cross-origin browser requests must fail.' );
	ConnectionPolicy::capture_request( null, [], new WP_REST_Request( $route, [ 'authorization' => 'Bearer valid' ] ) );
	expect( is_wp_error( ConnectionPolicy::check_tool( $draft, $execute, null, $server ) ), 'A new connection must have no grants.' );
	$empty = ConnectionPolicy::filter_catalog( $catalog, [], $discover, null, $server );
	expect( [] === $empty['abilities'] && str_contains( $empty['message'], 'Ask your WordPress administrator' ), 'An unconfigured role must have an empty catalog with next steps.' );

	$GLOBALS['options'][AbilityAccess::role_key( 'editor' )] = [ 'forms/draft', 'forms/publish' ];
	$GLOBALS['options'][AbilityAccess::role_key( 'author' )] = [ 'media/list' ];
	expect( $draft === ConnectionPolicy::check_tool( $draft, $execute, null, $server ), 'A new connection automatically uses role defaults.' );
	$available = ConnectionPolicy::filter_catalog( $catalog, [], $discover, null, $server );
	expect( [ 'forms/draft', 'media/list' ] === array_column( $available['abilities'], 'name' ), 'Discovery exposes only eligible role abilities.' );
	expect( str_contains( $available['message'], 'forms/draft, media/list' ) && ! str_contains( $available['message'], 'forms/publish' ), 'The summary names only available abilities.' );
	$GLOBALS['grants'][ConnectionPolicy::grant_key( $uuid )] = [];
	expect( [] === AbilityAccess::connection_abilities( 7, $uuid ), 'An explicit empty connection restriction must not fall back to role grants.' );
	$GLOBALS['grants'][ConnectionPolicy::grant_key( $uuid )] = AbilityAccess::FOLLOW_POLICY;
	expect( [ 'forms/draft', 'media/list' ] === AbilityAccess::connection_abilities( 7, $uuid ), 'An existing follow-policy connection combines eligible role defaults.' );
	$GLOBALS['grants'][AbilityAccess::override_key()] = [ 'media/list' ];
	expect( is_wp_error( ConnectionPolicy::check_tool( $draft, $execute, null, $server ) ), 'A user override replaces the role policy.' );
	$GLOBALS['grants'][AbilityAccess::override_key()] = [];
	expect( [] === AbilityAccess::connection_abilities( 7, $uuid ), 'An empty override must not fall back to role grants.' );
	unset( $GLOBALS['grants'][AbilityAccess::override_key()] );
	expect( $draft === ConnectionPolicy::check_tool( $draft, $execute, null, $server ), 'Removing the override restores the current role policy.' );

	$GLOBALS['abilities'][MediaReview::ABILITY] = new WP_Ability( MediaReview::ABILITY, [ 'public' => true, 'annotations' => [ 'readonly' => true ] ] );
	$GLOBALS['grants'][ConnectionPolicy::grant_key( $uuid )] = MediaReview::grant( 11 );
	$review = [ 'ability_name' => MediaReview::ABILITY ];
	expect( is_wp_error( ConnectionPolicy::check_tool( $review, $execute, null, $server ) ), 'A collection scope cannot grant an ability outside the user policy.' );
	$GLOBALS['options'][AbilityAccess::role_key( 'editor' )][] = MediaReview::ABILITY;
	expect( [ 'collection_id' => 11 ] === ConnectionPolicy::check_tool( $review, $execute, null, $server )['parameters'], 'A scoped call uses its approved collection when the app omits the ID.' );
	expect( is_wp_error( ConnectionPolicy::check_tool( $review + [ 'parameters' => [ 'collection_id' => 14 ] ], $execute, null, $server ) ), 'Other collections must be denied.' );
	expect( is_wp_error( ConnectionPolicy::check_tool( $draft, $execute, null, $server ) ), 'A media task cannot call another ability.' );
	$results = ConnectionPolicy::filter_catalog( [ 'items' => [ [ 'id' => 11 ], [ 'id' => 12 ], [ 'id' => 14 ] ], 'next_cursor' => 'scope-test' ], $review, $execute, null, $server );
	expect( [ 'items' => [ [ 'id' => 11 ], [ 'id' => 12 ] ], 'next_cursor' => '' ] === $results, 'Stale results must not expose out-of-scope images or their cursor.' );

	$GLOBALS['grants'][ConnectionPolicy::grant_key( $uuid )] = [ 'forms/draft', 'forms/archive', 'forms/publish', 'mcp-adapter/execute-ability' ];
	$GLOBALS['abilities']['forms/archive'] = new WP_Ability( 'forms/archive', [ 'public' => true ] );
	expect( [ 'forms/draft' ] === AbilityAccess::connection_abilities( 7, $uuid ), 'A custom restriction must intersect the current user policy.' );
	$GLOBALS['grants'][ConnectionPolicy::grant_key( $other_uuid )] = [ 'media/list' ];
	expect( $draft === ConnectionPolicy::check_tool( $draft, $execute, null, $server ), 'Explicitly approved eligible ability should pass the connection policy.' );
	expect( is_wp_error( ConnectionPolicy::check_tool( [ 'ability_name' => 'forms/publish' ], $execute, null, $server ) ), 'Ability-owner opt-outs must remain effective.' );
	expect( is_wp_error( ConnectionPolicy::check_tool( [ 'ability_name' => 'mcp-adapter/execute-ability' ], $execute, null, $server ) ), 'An adapter helper must not be callable as an ability.' );
	expect( is_wp_error( ConnectionPolicy::check_tool( [ 'ability_name' => 'media/list' ], 'mcp-adapter-get-ability-info', null, $server ) ), 'One grant cannot inspect a different grant’s ability.' );
	$GLOBALS['claims']['app_pass_id'] = $other_uuid;
	ConnectionPolicy::capture_request( null, [], new WP_REST_Request( $route, [ 'authorization' => 'Bearer valid' ] ) );
	expect( is_wp_error( ConnectionPolicy::check_tool( $draft, $execute, null, $server ) ), 'Connections of one user must have separate abilities.' );
	$GLOBALS['grants']['itc_abilities_mcp_access_1'] = 'blocked';
	$blocked_request = new WP_REST_Request( $route, [ 'authorization' => 'Bearer valid' ] );
	expect( 401 === ConnectionPolicy::capture_request( null, [], $blocked_request )->data['status'], 'A blocked account must lose access even if a credential still exists.' );
	$GLOBALS['grants']['itc_abilities_mcp_access_1'] = 'new-generation';
	expect( 401 === ConnectionPolicy::capture_request( null, [], $blocked_request )->data['status'], 'Unblocking must not reactivate an old credential.' );
	$GLOBALS['grants']['itc_abilities_mcp_access_1_' . $other_uuid] = 'new-generation';
	expect( null === ConnectionPolicy::capture_request( null, [], $blocked_request ), 'A newly issued credential may authenticate after unblocking.' );
	$GLOBALS['options']['itc_abilities_mcp_site_generation'] = 'site-revoked';
	expect( 401 === ConnectionPolicy::capture_request( null, [], $blocked_request )->data['status'], 'Revoking all connections must invalidate a current session.' );
	unset( $GLOBALS['passwords'][7][$other_uuid] );
	expect( [] === ConnectionPolicy::filter_catalog( $catalog, [], $discover, null, $server )['abilities'], 'A revoked connection must lose discovery.' );
	// The bundled OAuth library puts an issuer and type in refresh tokens, without an audience.
	$GLOBALS['claims'] = [
		'iss' => home_url(),
		'type' => 'refresh',
		'sub' => '7',
		'app_pass_id' => $other_uuid,
	];
	$GLOBALS['query']['mcp_oauth_endpoint'] = 'token';
	$GLOBALS['oauth_body'] = [ 'grant_type' => 'refresh_token', 'refresh_token' => 'valid' ];
	$_SERVER['REQUEST_METHOD'] = 'POST';
	try {
		( new OAuthAccessGuard() )->check_request();
		throw new RuntimeException( 'A stale refresh token was passed to the OAuth library.' );
	} catch ( RuntimeException $error ) {
		expect( 400 === $error->getCode() && 'invalid_grant' === $error->getMessage(), $error->getMessage() );
	}

	echo "Connection policy checks passed.\n";
}
