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
	use ItouchCode\AbilitiesMcp\Activity;
	use ItouchCode\AbilitiesMcp\Levels;

	final class WP_Ability {
		protected $execute_callback;
		protected $permission_callback;
		public function __construct( private string $name, private array $meta ) {
			if ( preg_match( '~^itcabmc-content/(edit-draft|publish)-(post|page)$~', $name, $match ) ) {
				$operation = new \ItouchCode\AbilitiesMcp\ContentChange( $match[2], $match[1] );
				$this->execute_callback = [ $operation, 'execute' ];
				$this->permission_callback = [ $operation, 'permitted' ];
			}
		}
		public function get_name(): string { return $this->name; }
		public function get_meta(): array { return $this->meta; }
		public function get_label(): string { return $this->name; }
	}
	final class WP_Application_Passwords {
		public static function get_user_application_password( int $user, string $uuid ): ?array {
			return isset( $GLOBALS['passwords'][$user][$uuid] ) ? $GLOBALS['passwords'][$user][$uuid] + [ 'uuid' => $uuid ] : null;
		}
	}
	final class WP_REST_Request {
		public function __construct( private string $route, private array $headers, private string $body = '' ) {}
		public function get_body(): string { return $this->body; }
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

	function get_userdata( int $id ): object { return (object) [ 'roles' => [ 'editor', 'author' ], 'display_name' => 'Test editor' ]; }
	function wp_get_current_user(): object { return (object) [ 'user_login' => 'writer%2$s' ]; }
	function wp_specialchars_decode( string $text, int $quotes ): string { return $text; }
	function get_bloginfo( string $show ): string { return 'Test site'; }
	function admin_url( string $path ): string { return home_url() . '/wp-admin/' . $path; }
	function add_query_arg( array $args, string $url ): string { return $url . '?' . http_build_query( $args ); }
	function get_current_user_id(): int { return 7; }
	function get_option( string $name, mixed $default = false ): mixed { return $GLOBALS['options'][$name] ?? $default; }
	function get_current_blog_id(): int { return 1; }
	function is_multisite(): bool { return false; }
	function sanitize_text_field( mixed $text ): string { return is_scalar( $text ) ? trim( (string) $text ) : ''; }
	function home_url(): string { return 'https://test.example'; }
	function rest_url( string $path ): string { return home_url() . '/wp-json/' . $path; }
	function add_user_meta( int $user, string $key, mixed $value, bool $unique ): bool {
		if ( $unique && isset( $GLOBALS['grants'][ $key ] ) ) { return false; }
		$GLOBALS['grants'][ $key ] = $value;
		return true;
	}
	function get_user_meta( int $user, string $key, bool $single ): mixed { return $GLOBALS['grants'][$key] ?? null; }
	function wp_get_ability( string $name ): ?WP_Ability { return $GLOBALS['abilities'][$name] ?? null; }
	function wp_is_uuid( string $uuid ): bool { return (bool) preg_match( '/^[0-9a-f-]{36}$/D', $uuid ); }
	function is_wp_error( mixed $value ): bool { return $value instanceof WP_Error; }
	function untrailingslashit( string $value ): string { return rtrim( $value, '/' ); }
	function __( string $message, string $domain ): string { return $message; }

	function wp_remote_retrieve_response_code( array $response ): int { return $response['status']; }
	function wp_remote_retrieve_body( array $response ): string { return $response['body']; }
	function wp_json_encode( mixed $value, int $flags ): string { return json_encode( $value, $flags, 512 ); }
	function wp_parse_url( string $url, int $component = -1 ): mixed { return parse_url( $url, $component ); }

	const DAY_IN_SECONDS = 86400;
	function update_option( string $name, mixed $value, bool $autoload = true ): bool { $GLOBALS['options'][$name] = $value; return true; }
	function delete_option( string $name ): bool { unset( $GLOBALS['options'][$name] ); return true; }
	function apply_filters( string $hook, mixed $value, mixed ...$args ): mixed {
		return isset( $GLOBALS['filters'][$hook] ) ? ( $GLOBALS['filters'][$hook] )( $value, ...$args ) : $value;
	}
	function wp_mail( string $to, string $subject, string $body ): bool { $GLOBALS['mail'][] = $subject; return true; }

	function get_query_var( string $name ): string { return $GLOBALS['query'][$name] ?? ''; }
	function nocache_headers(): void {}
	function wp_send_json( array $value, int $status ): never { throw new RuntimeException( $value['error'], $status ); }

	function do_action( string $hook, mixed ...$args ): void { $GLOBALS['observed'][ $hook ] = $args; }
	function wp_unslash( mixed $value ): mixed { return $value; }
	// The guarded study module exits before the assertions outside the WordPress bootstrap.
	define( 'ABSPATH', __DIR__ . '/' );
	$complete = false;
	register_shutdown_function( static function () use ( &$complete ): void {
		if ( ! $complete ) {
			fwrite( STDERR, "Connection policy checks exited before completion.\n" );
			exit( 1 );
		}
	} );
	require dirname( __DIR__ ) . '/includes/class-editorial-scope.php';
require dirname( __DIR__ ) . '/includes/class-protection-policy.php';
require dirname( __DIR__ ) . '/includes/class-draft-abilities.php';
require dirname( __DIR__ ) . '/includes/class-content-change.php';
require dirname( __DIR__ ) . '/includes/class-request.php';
	require dirname( __DIR__ ) . '/includes/class-site-context.php';
	require dirname( __DIR__ ) . '/includes/class-account-access.php';
	require dirname( __DIR__ ) . '/includes/class-ability-access.php';
    require dirname( __DIR__ ) . '/includes/class-work-queue.php';
    require dirname( __DIR__ ) . '/includes/class-work-tools.php';
    $GLOBALS['wpdb'] = new class {
        public string $options = 'wp_options';
        public string $last_error = '';
        public function prepare(string $sql,string $key):string{return $key;}
        public function get_var(string $key):?string{return null;}
    };
	require dirname( __DIR__ ) . '/includes/class-levels.php';
	require dirname( __DIR__ ) . '/includes/class-editorial-activity.php';
	require dirname( __DIR__ ) . '/includes/class-repeat-study.php';
	require dirname( __DIR__ ) . '/includes/class-activity.php';
	require dirname( __DIR__ ) . '/includes/class-admin.php';
	require dirname( __DIR__ ) . '/includes/class-client-registry.php';
	require dirname( __DIR__ ) . '/includes/class-connection-policy.php';
	require dirname( __DIR__ ) . '/includes/class-oauth-access-guard.php';

	function expect( bool $passed, string $message ): void {
		if ( ! $passed ) {
			throw new RuntimeException( $message );
		}
	}

	// Reading inputs must never turn a malformed account selector into the current user's ID.
	expect( '7' === \ItouchCode\AbilitiesMcp\Request::field( 'user_id', '7' ), 'Missing account selection uses its default.' );
	$_POST['user_id'] = [ '7' ];
	expect( '' === \ItouchCode\AbilitiesMcp\Request::field( 'user_id', '7' ), 'An explicitly malformed account ID must fail closed.' );
	unset( $_POST['user_id'] );
	$_GET['client_id'] = 'https://example.test/our%20site/client';
	expect( $_GET['client_id'] === \ItouchCode\AbilitiesMcp\Request::query( 'client_id' ), 'Keep percent-encoded client IDs exact for the allowlist.' );
	$_GET['client_id'] .= "\n";
	expect( '' === \ItouchCode\AbilitiesMcp\Request::query( 'client_id' ), 'Reject a control character instead of silently rewriting a client ID.' );
	unset( $_GET['client_id'] );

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
	expect( null === ConnectionPolicy::connection( 7, $uuid ), 'A credential without a current session binding stays disconnected.' );
	$GLOBALS['grants']['itcabmc_access_1_' . $uuid] = 'initial';
	$GLOBALS['grants']['itcabmc_access_1_' . $other_uuid] = 'initial';
	$GLOBALS['abilities'] = [
		'itcabmc-content/edit-draft-post' => new WP_Ability( 'itcabmc-content/edit-draft-post', [ 'mcp' => [ 'public' => true ] ] ),
		'itcabmc-content/edit-draft-page' => new WP_Ability( 'itcabmc-content/edit-draft-page', [ 'public' => true ] ),
		'itcabmc-content/publish-post' => new WP_Ability( 'itcabmc-content/publish-post', [ 'public' => true, 'mcp' => [ 'public' => false ] ] ),
		'mcp-adapter/execute-ability' => new WP_Ability( 'mcp-adapter/execute-ability', [ 'public' => true ] ),
	];
	$other_server = new Server( 'mcp-adapter-default-server' );
	$execute = 'mcp-adapter-execute-ability';
	$draft = [ 'ability_name' => 'itcabmc-content/edit-draft-post' ];
	$route = '/mcp/' . ConnectionPolicy::SERVER;
	$catalog = [ 'abilities' => array_map( static fn ( string $name ): array => [ 'name' => $name ], array_keys( $GLOBALS['abilities'] ) ) ];
	$discover = 'mcp-adapter-discover-abilities';

	expect( ConnectionPolicy::check_tool( $draft, $execute, null, $other_server ) === $draft, 'Unrelated servers must keep their policy.' );
	expect( is_wp_error( ConnectionPolicy::capture_request( null, [], new WP_REST_Request( $route, [ 'origin' => 'https://outside.example' ] ) ) ), 'Cross-origin browser requests must fail.' );
	ConnectionPolicy::capture_request( null, [], new WP_REST_Request( $route, [ 'authorization' => 'Bearer valid' ] ) );
	expect( is_wp_error( ConnectionPolicy::check_tool( $draft, $execute, null, $server ) ), 'A new connection must have no grants.' );
	$empty = ConnectionPolicy::filter_catalog( $catalog, [], $discover, null, $server );
	expect( [] === $empty['abilities'] && str_contains( $empty['message'], 'Ask your WordPress administrator' ), 'An unconfigured role must have an empty catalog with next steps.' );

	$GLOBALS['options'][AbilityAccess::role_key( 'editor' )] = [ 'itcabmc-content/edit-draft-post', 'itcabmc-content/publish-post' ];
	$GLOBALS['options'][AbilityAccess::role_key( 'author' )] = [ 'itcabmc-content/edit-draft-page' ];
	expect( $draft === ConnectionPolicy::check_tool( $draft, $execute, null, $server ), 'A new connection automatically uses role defaults.' );
	$unreviewed = 'example/site-setting';
	$GLOBALS['abilities'][$unreviewed] = new WP_Ability( $unreviewed, [ 'mcp' => [ 'public' => true ] ] );
	$GLOBALS['options'][AbilityAccess::role_key( 'editor' )][] = $unreviewed;
	$call = [ 'method' => 'tools/call', 'params' => [ 'name' => $execute, 'arguments' => [ 'ability_name' => $unreviewed ] ] ];
	$raw = new WP_REST_Request( $route, [ 'authorization' => 'Bearer valid' ], json_encode( $call ) );
	expect( is_wp_error( ConnectionPolicy::capture_request( null, [], $raw ) ), 'An old grant cannot reach an unreviewed provider permission callback.' );
	expect( is_wp_error( ConnectionPolicy::check_tool( $call['params']['arguments'], $execute, null, $server ) ), 'Execution denies a granted but unreviewed tool.' );
	expect( is_wp_error( ConnectionPolicy::check_tool( $call['params']['arguments'], 'mcp-adapter-get-ability-info', null, $server ) ), 'Inspection denies a granted but unreviewed tool.' );
	$raw = new WP_REST_Request( $route, [ 'authorization' => 'Bearer valid' ], json_encode( [ $call ] ) );
	expect( is_wp_error( ConnectionPolicy::capture_request( null, [], $raw ) ), 'Batch admission enforces the same boundary.' );
	// Arbitrary result IDs from another provider must never turn into WordPress edit links.
	$unrelated = [ 'ability_name' => 'itcabmc-content/edit-draft-page' ];
	ConnectionPolicy::check_tool( $unrelated, $execute, null, $server );
	ConnectionPolicy::filter_catalog( [ 'id' => 999, 'revision' => 123 ], $unrelated, $execute, null, $server );
	$logged = \ItouchCode\AbilitiesMcp\Activity::entries();
	expect( ! isset( $logged[ array_key_last( $logged ) ]['post'] ), 'Foreign result IDs are never used as editorial reference metadata.' );
	$verified_at = get_user_meta( 7, ConnectionPolicy::discovery_key( $uuid ), true );
	expect( is_int( $verified_at ) && $verified_at > 0, 'An authenticated discovery confirms the connection even when no tools are assigned.' );
	$available = ConnectionPolicy::filter_catalog( $catalog, [], $discover, null, $server );
	expect( [ 7, $uuid, array_column( $available['abilities'], 'name' ) ] === $GLOBALS['observed']['itcabmc_catalog_observed'], 'Test AI access observes only the authenticated user, connection and returned ability names.' );
	expect( $verified_at === get_user_meta( 7, ConnectionPolicy::discovery_key( $uuid ), true ), 'Later discovery keeps the first confirmed check.' );
	expect( [ 'itcabmc-content/edit-draft-post', 'itcabmc-content/edit-draft-page' ] === array_column( $available['abilities'], 'name' ), 'Discovery exposes only eligible role abilities.' );
	expect( str_contains( $available['message'], 'itcabmc-content/edit-draft-post, itcabmc-content/edit-draft-page' ) && ! str_contains( $available['message'], 'itcabmc-content/publish-post' ), 'The summary names only abilities visible to this connection.' );
	expect( str_contains( $available['message'], 'assigned these abilities to this connection' ) && str_contains( $available['message'], 'WordPress checks your permission when you use each one.' ), 'Discovery distinguishes an assignment from permission to perform an action.' );
	$GLOBALS['grants'][ConnectionPolicy::grant_key( $uuid )] = [];
	expect( [] === AbilityAccess::connection_abilities( 7, $uuid ), 'An explicit empty connection restriction must not fall back to role grants.' );
	$GLOBALS['grants'][ConnectionPolicy::grant_key( $uuid )] = AbilityAccess::FOLLOW_POLICY;
	expect( [ 'itcabmc-content/edit-draft-post', 'itcabmc-content/edit-draft-page' ] === AbilityAccess::connection_abilities( 7, $uuid ), 'An existing follow-policy connection combines eligible role defaults.' );
	$GLOBALS['grants'][AbilityAccess::override_key()] = [ 'itcabmc-content/edit-draft-page' ];
	expect( is_wp_error( ConnectionPolicy::check_tool( $draft, $execute, null, $server ) ), 'A user override replaces the role policy.' );
	$GLOBALS['grants'][AbilityAccess::override_key()] = [];
	expect( [] === AbilityAccess::connection_abilities( 7, $uuid ), 'An empty override must not fall back to role grants.' );
	unset( $GLOBALS['grants'][AbilityAccess::override_key()] );
	expect( $draft === ConnectionPolicy::check_tool( $draft, $execute, null, $server ), 'Removing the override restores the current role policy.' );

	expect( Levels::READ === Levels::of( new WP_Ability( 'x/read', [ 'annotations' => [ 'readonly' => true ] ] ) ), 'Read-only abilities are the Read level.' );
	expect( Levels::EDIT === Levels::of( new WP_Ability( 'x/edit', [ 'annotations' => [ 'readonly' => false, 'destructive' => false ] ] ) ), 'Non-destructive writes are the Edit level.' );
	expect( Levels::ADMIN === Levels::of( new WP_Ability( 'x/admin', [ 'annotations' => [ 'destructive' => true ] ] ) ), 'Destructive abilities are the highest level.' );
	expect( Levels::ADMIN === Levels::of( new WP_Ability( 'x/unknown', [] ) ), 'Abilities without annotations are treated as the highest level.' );
	$group = [ 'x/read' => new WP_Ability( 'x/read', [ 'annotations' => [ 'readonly' => true ] ] ), 'x/edit' => new WP_Ability( 'x/edit', [ 'annotations' => [ 'destructive' => false ] ] ) ];
	expect( [ 'x/read' ] === Levels::names( $group, 'read' ) && [ 'x/read', 'x/edit' ] === Levels::names( $group, 'all' ), 'A role setting selects the abilities of its levels.' );
	expect( 'edit' === Levels::setting( $group, [ 'x/edit', 'x/read' ] ) && 'custom' === Levels::setting( $group, [ 'x/edit' ] ) && 'off' === Levels::setting( $group, [] ), 'The role table shows the current setting.' );

	$GLOBALS['grants'][ConnectionPolicy::grant_key( $uuid )] = [ 'workflow' => 'media-alt-review', 'collection_id' => 11 ];
	expect( [] === AbilityAccess::connection_abilities( 7, $uuid ), 'A retired collection review grant must not widen to the user policy.' );
	$GLOBALS['grants'][ConnectionPolicy::grant_key( $uuid )] = AbilityAccess::FOLLOW_POLICY;

	$GLOBALS['options'] = array_diff_key( $GLOBALS['options'], [ 'itcabmc_activity' => true ] );
	$GLOBALS['filters']['itcabmc_tool_args'] = static fn ( array $args, string $name, int $user, string $connection ): mixed =>
		isset( $args['parameters']['collection_id'] ) && 11 !== $args['parameters']['collection_id'] ? new WP_Error( 'scope', 'Only collection 11.' ) : $args;
	expect( is_wp_error( ConnectionPolicy::check_tool( $draft + [ 'parameters' => [ 'collection_id' => 14 ] ], $execute, null, $server ) ), 'A provider can limit a connection through the filter.' );
	expect( $draft === ConnectionPolicy::check_tool( $draft, $execute, null, $server ), 'The filter passes calls it allows.' );
	$GLOBALS['filters']['itcabmc_tool_args'] = static fn () => [ 'ability_name' => 'example/other' ];
	expect( is_wp_error( ConnectionPolicy::check_tool( $draft, $execute, null, $server ) ), 'A provider filter cannot replace the authorized operation.' );
	unset( $GLOBALS['filters']['itcabmc_tool_args'] );
	expect( 'denied' === end( $GLOBALS['options']['itcabmc_activity'] )['outcome'], 'A call the provider refuses is logged as not allowed.' );
	ConnectionPolicy::filter_catalog( [ 'ok' => true ], $draft, $execute, null, $server );
	$last = end( $GLOBALS['options']['itcabmc_activity'] );
	expect( 'done' === $last['outcome'] && 'itcabmc-content/edit-draft-post' === $last['ability'] && 7 === $last['user'] && ! isset( $last['parameters'] ), 'A finished call is logged without its input.' );
	ConnectionPolicy::filter_catalog( [ 'success' => true, 'data' => [ 'preview' => true, 'confirm' => 'x' ] ], $draft, $execute, null, $server );
	expect( 'preview' === end( $GLOBALS['options']['itcabmc_activity'] )['outcome'], 'A preview is logged as a preview, not as a change.' );
	ConnectionPolicy::filter_catalog( new WP_Error( 'failed', 'No.' ), $draft, $execute, null, $server );
	expect( 'failed' === end( $GLOBALS['options']['itcabmc_activity'] )['outcome'], 'A failed call is logged as failed.' );
	$GLOBALS['options'][Activity::SETTINGS] = [ 'log' => false, 'email' => true ];
	$GLOBALS['mail'] = [];
	$before = count( $GLOBALS['options']['itcabmc_activity'] );
	Activity::record( 7, 'Test app', 'itcabmc-content/edit-draft-post', 'done' );
	expect( $before === count( $GLOBALS['options']['itcabmc_activity'] ) && 1 === count( $GLOBALS['mail'] ), 'With the log off nothing is stored, and the change email still goes out.' );
	$GLOBALS['abilities']['x/read'] = $group['x/read'];
	Activity::record( 7, 'Test app', 'x/read', 'done' );
	unset( $GLOBALS['abilities']['x/read'] );
	expect( 1 === count( $GLOBALS['mail'] ), 'Read calls never send an email.' );
	unset( $GLOBALS['options'][Activity::SETTINGS] );
	expect( 90 === Activity::settings()['days'], 'The log keeps 90 days by default.' );
	foreach ( [ [ '30', 30 ], [ 0, 90 ], [ 5000, 90 ], [ 'x', 90 ], [ 3650, 3650 ] ] as [ $input, $expected ] ) {
		expect( $expected === Activity::days( $input ), 'The number of days stays between 1 and 3650.' );
	}
	$GLOBALS['options']['itcabmc_activity'] = [
		[ 'time' => time() - 40 * DAY_IN_SECONDS, 'user' => 7, 'app' => 'a', 'ability' => 'itcabmc-content/edit-draft-post', 'outcome' => 'done' ],
		[ 'time' => time() - DAY_IN_SECONDS, 'user' => 7, 'app' => 'a', 'ability' => 'itcabmc-content/edit-draft-post', 'outcome' => 'done' ],
	];
	Activity::save_settings( [ 'log' => '1', 'days' => '30' ] );
	expect( 30 === Activity::settings()['days'] && 1 === count( $GLOBALS['options']['itcabmc_activity'] ), 'Shortening the period removes older entries straight away.' );
	unset( $GLOBALS['options'][Activity::SETTINGS] );

	$GLOBALS['grants'][ConnectionPolicy::grant_key( $uuid )] = [ 'itcabmc-content/edit-draft-post', 'forms/archive', 'itcabmc-content/publish-post', 'mcp-adapter/execute-ability' ];
	$GLOBALS['abilities']['forms/archive'] = new WP_Ability( 'forms/archive', [ 'public' => true ] );
	expect( [ 'itcabmc-content/edit-draft-post' ] === AbilityAccess::connection_abilities( 7, $uuid ), 'A custom restriction must intersect the current user policy.' );
	$GLOBALS['grants'][ConnectionPolicy::grant_key( $other_uuid )] = [ 'itcabmc-content/edit-draft-page' ];
	expect( $draft === ConnectionPolicy::check_tool( $draft, $execute, null, $server ), 'Explicitly approved eligible ability should pass the connection policy.' );
	expect( is_wp_error( ConnectionPolicy::check_tool( [ 'ability_name' => 'itcabmc-content/publish-post' ], $execute, null, $server ) ), 'Ability-owner opt-outs must remain effective.' );
	expect( is_wp_error( ConnectionPolicy::check_tool( [ 'ability_name' => 'mcp-adapter/execute-ability' ], $execute, null, $server ) ), 'An adapter helper must not be callable as an ability.' );
	expect( is_wp_error( ConnectionPolicy::check_tool( [ 'ability_name' => 'itcabmc-content/edit-draft-page' ], 'mcp-adapter-get-ability-info', null, $server ) ), 'One grant cannot inspect a different grant’s ability.' );
	$GLOBALS['claims']['app_pass_id'] = $other_uuid;
	ConnectionPolicy::capture_request( null, [], new WP_REST_Request( $route, [ 'authorization' => 'Bearer valid' ] ) );
	expect( is_wp_error( ConnectionPolicy::check_tool( $draft, $execute, null, $server ) ), 'Connections of one user must have separate abilities.' );
	$GLOBALS['grants']['itcabmc_access_1'] = 'blocked';
	$blocked_request = new WP_REST_Request( $route, [ 'authorization' => 'Bearer valid' ] );
	expect( 401 === ConnectionPolicy::capture_request( null, [], $blocked_request )->data['status'], 'A blocked account must lose access even if a credential still exists.' );
	$GLOBALS['grants']['itcabmc_access_1'] = 'new-generation';
	expect( 401 === ConnectionPolicy::capture_request( null, [], $blocked_request )->data['status'], 'Unblocking must not reactivate an old credential.' );
	$GLOBALS['grants']['itcabmc_access_1_' . $other_uuid] = 'new-generation';
	expect( null === ConnectionPolicy::capture_request( null, [], $blocked_request ), 'A newly issued credential may authenticate after unblocking.' );
	$GLOBALS['options']['itcabmc_site_generation'] = 'site-revoked';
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

	$guard = new OAuthAccessGuard();
	$consent = $guard->consent_copy( 'original', '%1$s is requesting access to the MCP tools of %2$s on your behalf.' );
	$page = sprintf( htmlspecialchars( $consent ), 'Test app', 'Test site', 'Test app' );
	expect( str_contains( $page, 'Signed in as writer%2$s.' ) && str_contains( $page, 'choose Deny' ) && str_contains( $page, 'Connect Test app to Test site.' ), 'Consent identifies the signed-in user without interpreting username placeholders.' );
	expect( 'unrelated' === $guard->consent_copy( 'unrelated', 'other copy' ), 'Other OAuth strings are unchanged.' );
	$complete = true;
	echo "Connection policy checks passed.\n";
}
