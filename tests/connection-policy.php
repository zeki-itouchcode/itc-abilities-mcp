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
}

namespace {
	use ItouchCode\AbilitiesMcp\ConnectionPolicy;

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
	final class WP_Error {
		public function __construct( public string $code, public string $message, public array $data = [] ) {}
	}
	final class Server {
		public function __construct( private string $id ) {}
		public function get_server_id(): string { return $this->id; }
	}

	function get_current_user_id(): int { return 7; }
	function get_current_blog_id(): int { return 1; }
	function home_url(): string { return 'https://test.example'; }
	function rest_url( string $path ): string { return home_url() . '/wp-json/' . $path; }
	function get_user_meta( int $user, string $key, bool $single ): mixed { return $GLOBALS['grants'][$key] ?? null; }
	function wp_get_ability( string $name ): ?WP_Ability { return $GLOBALS['abilities'][$name] ?? null; }
	function wp_is_uuid( string $uuid ): bool { return (bool) preg_match( '/^[0-9a-f-]{36}$/D', $uuid ); }
	function is_wp_error( mixed $value ): bool { return $value instanceof WP_Error; }
	function untrailingslashit( string $value ): string { return rtrim( $value, '/' ); }
	function __( string $message, string $domain ): string { return $message; }

	require dirname( __DIR__ ) . '/includes/class-connection-policy.php';

	function expect( bool $passed, string $message ): void {
		if ( ! $passed ) {
			throw new RuntimeException( $message );
		}
	}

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
	expect( [] === ConnectionPolicy::filter_catalog( $catalog, [], $discover, null, $server )['abilities'], 'A new catalog must be empty.' );

	$GLOBALS['grants'][ConnectionPolicy::grant_key( $uuid )] = [ 'forms/draft', 'forms/publish', 'mcp-adapter/execute-ability' ];
	$GLOBALS['grants'][ConnectionPolicy::grant_key( $other_uuid )] = [ 'media/list' ];
	expect( $draft === ConnectionPolicy::check_tool( $draft, $execute, null, $server ), 'Explicitly approved eligible ability should pass the connection policy.' );
	expect( is_wp_error( ConnectionPolicy::check_tool( [ 'ability_name' => 'forms/publish' ], $execute, null, $server ) ), 'Ability-owner opt-outs must remain effective.' );
	expect( is_wp_error( ConnectionPolicy::check_tool( [ 'ability_name' => 'mcp-adapter/execute-ability' ], $execute, null, $server ) ), 'An adapter helper must not be callable as an ability.' );
	expect( is_wp_error( ConnectionPolicy::check_tool( [ 'ability_name' => 'media/list' ], 'mcp-adapter-get-ability-info', null, $server ) ), 'One grant cannot inspect a different grant’s ability.' );
	$GLOBALS['claims']['app_pass_id'] = $other_uuid;
	expect( is_wp_error( ConnectionPolicy::check_tool( $draft, $execute, null, $server ) ), 'Connections of one user must have separate abilities.' );
	unset( $GLOBALS['passwords'][7][$other_uuid] );
	expect( [] === ConnectionPolicy::filter_catalog( $catalog, [], $discover, null, $server )['abilities'], 'A revoked connection must lose discovery.' );
	echo "Connection policy checks passed.\n";
}
