<?php
/** Two logical sites share the same WordPress user and Application Password store. No WordPress installation is created. */
declare(strict_types=1);

use ItouchCode\AbilitiesMcp\AbilityAccess;
use ItouchCode\AbilitiesMcp\AccountAccess;
use ItouchCode\AbilitiesMcp\Activity;
use ItouchCode\AbilitiesMcp\ClientRegistry;
use ItouchCode\AbilitiesMcp\ConnectionPolicy;
use ItouchCode\AbilitiesMcp\NetworkSettings;
use ItouchCode\AbilitiesMcp\OAuthAccessGuard;
use ItouchCode\AbilitiesMcp\RoleTemplate;
use ItouchCode\AbilitiesMcp\Settings;
use ItouchCode\AbilitiesMcp\SiteContext;
use WPMedia\MCP\OAuth\Auth\JWT;
use WPMedia\MCP\OAuth\Auth\RevokeEndpoint;
use WPMedia\MCP\OAuth\Auth\SecretManager;
use WPMedia\MCP\OAuth\Auth\TokenEndpoint;

require __DIR__ . '/completion-guard.php';
require dirname( __DIR__ ) . '/vendor/autoload.php';
require dirname( __DIR__ ) . '/includes/class-editorial-scope.php';
require dirname( __DIR__ ) . '/includes/class-protection-policy.php';
require dirname( __DIR__ ) . '/includes/class-draft-abilities.php';
require dirname( __DIR__ ) . '/includes/class-content-change.php';
require dirname( __DIR__ ) . '/includes/class-request.php';
require dirname( __DIR__ ) . '/includes/class-adapter-limits.php';
foreach ( [ 'site-context', 'network-settings', 'account-access', 'client-registry', 'connection-policy', 'ability-access', 'settings', 'editorial-activity', 'activity', 'oauth-access-guard', 'role-template', 'admin' ] as $class ) {
	require dirname( __DIR__ ) . '/includes/class-' . $class . '.php';
}

const DAY_IN_SECONDS = 86400;
const HOUR_IN_SECONDS = 3600;
const CLIENT = 'https://claude.ai/oauth/mcp-oauth-client-metadata';
const PERSON = 7;

final class WP_Site {
	public int $network_id = 1;
	public bool $archived = false;
	public bool $spam = false;
	public bool $deleted = false;
	public function __construct( public int $blog_id, public string $url ) {}
}
final class WP_Ability {
	protected $execute_callback;
		protected $permission_callback;
		public function __construct( private string $name ) {
			if ( preg_match( '~^itcabmc-content/(edit-draft|publish)-(post|page)$~', $name, $match ) ) {
				$operation = new \ItouchCode\AbilitiesMcp\ContentChange( $match[2], $match[1] );
				$this->execute_callback = [ $operation, 'execute' ];
				$this->permission_callback = [ $operation, 'permitted' ];
			}
		}
	public function get_name(): string { return $this->name; }
	public function get_meta(): array { return [ 'mcp' => [ 'public' => true ] ]; }
}
final class WP_Application_Passwords {
	public static array $records = [];
	private static int $number = 0;
	public static function get_user_application_password( int $user, string $uuid ): ?array { return self::$records[$user][$uuid] ?? null; }
	public static function get_user_application_passwords( int $user ): array { return array_values( self::$records[$user] ?? [] ); }
	public static function create_new_application_password( int $user, array $fields ): array {
		$uuid = wp_generate_uuid4();
		$item = $fields + [ 'uuid' => $uuid, 'created' => ++self::$number ];
		self::$records[$user][$uuid] = $item;
		foreach ( $GLOBALS['on_create'] as $callback ) { $callback( $user, $item ); }
		return [ 'discarded-test-value', $item ];
	}
	public static function delete_application_password( int $user, string $uuid ): bool {
		$item = self::get_user_application_password( $user, $uuid );
		if ( ! $item ) { return false; }
		unset( self::$records[$user][$uuid] );
		Settings::remove_grant( $user, $item );
		( new TokenEndpoint() )->purge_refresh_jti_meta( $user, $item );
		return true;
	}
}
final class Output extends RuntimeException {
	public function __construct( public mixed $body, int $status ) { parent::__construct( 'WordPress response', $status ); }
}

// The membership row is WordPress's native per-site capabilities row. Core changes its ID on re-add.
$GLOBALS['wpdb'] = new class {
	public string $usermeta = 'wp_usermeta';
	public function get_blog_prefix( int $site ): string { return 1 === $site ? 'wp_' : 'wp_' . $site . '_'; }
	public function prepare( string $query, int $user, string $key ): array { return [ $user, $key ]; }
	public function get_var( array $lookup ): ?int { return $GLOBALS['membership_rows'][$lookup[0]][$lookup[1]] ?? null; }
};
function is_multisite(): bool { return true; }
function get_current_network_id(): int { return 1; }
function get_current_blog_id(): int { return $GLOBALS['blog']; }
function get_current_user_id(): int { return PERSON; }
function get_userdata( int $id ): object { return (object) [ 'roles' => [ 'editor' ] ]; }
function is_user_member_of_blog( int $user, int $site ): bool { return ! empty( $GLOBALS['members'][$site][$user] ); }
function get_site_by_path( string $host, string $path ): ?WP_Site {
	foreach ( $GLOBALS['sites'] as $site ) {
		if ( wp_parse_url( $site->url, PHP_URL_HOST ) === $host && str_starts_with( $path . '/', wp_parse_url( $site->url, PHP_URL_PATH ) . '/' ) ) { return $site; }
	}
	return null;
}
function home_url(): string { return get_home_url( get_current_blog_id() ); }
function get_home_url( int $id ): string { return $GLOBALS['sites'][$id]->url; }
function rest_url( string $path ): string { return get_rest_url( null, $path ); }
function get_rest_url( ?int $id, string $path ): string { return get_home_url( $id ?? get_current_blog_id() ) . '/wp-json/' . $path; }
function wp_parse_url( string $url, int $component = -1 ): mixed { return parse_url( $url, $component ); }
function untrailingslashit( string $text ): string { return rtrim( $text, '/' ); }
function get_option( string $key, mixed $default = false ): mixed { return get_blog_option( get_current_blog_id(), $key, $default ); }
function get_blog_option( int $id, string $key, mixed $default = false ): mixed { return $GLOBALS['options'][$id][$key] ?? $default; }
function add_option( string $key, mixed $value, string $deprecated = '', bool $autoload = false ): bool { return update_option( $key, $value ); }
function update_option( string $key, mixed $value, bool $autoload = false ): bool { $GLOBALS['options'][get_current_blog_id()][$key] = $value; return true; }
function get_network_option( int $id, string $key, mixed $default ): mixed { return $GLOBALS['network'][$id][$key] ?? $default; }
function update_network_option( int $id, string $key, mixed $value ): bool { $GLOBALS['network'][$id][$key] = $value; return true; }
function delete_network_option( int $id, string $key ): bool { unset( $GLOBALS['network'][$id][$key] ); return true; }
function get_user_meta( int $user, string $key, bool $single ): mixed { return $GLOBALS['meta'][$user][$key] ?? ''; }
function update_user_meta( int $user, string $key, mixed $value ): bool { $GLOBALS['meta'][$user][$key] = $value; return true; }
function delete_user_meta( int $user, string $key ): bool { unset( $GLOBALS['meta'][$user][$key] ); return true; }
function get_transient( string $key ): mixed { return $GLOBALS['transients'][get_current_blog_id()][$key] ?? false; }
function set_transient( string $key, mixed $value, int $expiration ): bool {
	$GLOBALS['transients'][get_current_blog_id()][$key] = $value;
	foreach ( $GLOBALS['on_transient'] as $callback ) { $callback( $key, $value, $expiration ); }
	return true;
}
function delete_transient( string $key ): bool { unset( $GLOBALS['transients'][get_current_blog_id()][$key] ); return true; }
function wp_generate_uuid4(): string { return sprintf( '00000000-0000-4000-8000-%012d', ++$GLOBALS['sequence'] ); }
function wp_is_uuid( string $uuid ): bool { return (bool) preg_match( '/^[0-9a-f-]{36}$/D', $uuid ); }
function get_query_var( string $key ): string { return $GLOBALS['endpoint']; }
function __( string $s, string $domain ): string { return $s; }
function esc_html__( string $s, string $domain ): string { return $s; }
function wp_unslash( mixed $s ): mixed { return $s; }
function sanitize_text_field( mixed $s ): string { return is_scalar( $s ) ? trim( (string) $s ) : ''; }
function esc_url_raw( string $s ): string { return $s; }
function is_wp_error( mixed $value ): bool { return false; }
function status_header( int $code ): void { $GLOBALS['status'] = $code; }
function nocache_headers(): void {}
function wp_send_json( mixed $value, ?int $status = null ): never { throw new Output( $value, $status ?? $GLOBALS['status'] ); }
function wp_json_encode( mixed $value ): string { return json_encode( $value, JSON_THROW_ON_ERROR ); }
function add_filter( string $hook, callable $fn, int $priority = 10 ): void { $GLOBALS['filters'][$hook] = $fn; }
function apply_filters( string $hook, mixed $value ): mixed { return isset( $GLOBALS['filters'][$hook] ) ? $GLOBALS['filters'][$hook]( $value ) : $value; }
function add_action( string $hook, callable $fn, int $priority = 10, int $args = 1 ): void {
	if ( 'set_transient' === $hook ) { $GLOBALS['on_transient'][] = $fn; }
	if ( 'wp_create_application_password' === $hook ) { $GLOBALS['on_create'][] = $fn; }
}
function wp_get_ability( string $name ): ?WP_Ability { return in_array( $name, $GLOBALS['available'][get_current_blog_id()], true ) ? new WP_Ability( $name ) : null; }
function wp_roles(): object { return new class { public function is_role( string $role ): bool { return 'editor' === $role; } }; }
function current_user_can( string $cap ): bool { return 'manage_network_options' !== $cap || $GLOBALS['network_admin']; }
function plugin_basename( string $file ): string { return basename( dirname( $file ) ) . '/' . basename( $file ); }
function check_admin_referer( string $action, string $arg = '' ): void {}
function wp_die( string $message, string $title, array $args ): never { throw new Output( $message, $args['response'] ); }
function wp_safe_redirect( string $url ): never { throw new Output( $url, 302 ); }
function admin_url( string $path ): string { return home_url() . '/wp-admin/' . $path; }
function add_query_arg( array $args, string $url ): string { return $url . '?' . http_build_query( $args ); }

function check( bool $ok, string $description ): void {
	if ( ! $ok ) { throw new RuntimeException( $description ); }
	echo 'Pass: ' . $description . "\n";
}
function call_endpoint( string $kind, array $data ): Output {
	$GLOBALS['endpoint'] = $kind;
	$GLOBALS['status'] = 200;
	$GLOBALS['on_create'] = [];
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_POST = $data;
	try {
		( new OAuthAccessGuard() )->check_request();
		if ( 'revoke' === $kind ) { ( new RevokeEndpoint() )->handle_request(); }
		else { ( new TokenEndpoint() )->handle_request(); }
	} catch ( Output $result ) {
		return $result;
	}
	throw new RuntimeException( 'Endpoint did not return a response.' );
}
function connect(): array {
	$code = bin2hex( random_bytes( 32 ) );
	$verifier = bin2hex( random_bytes( 32 ) );
	$callback = 'http://localhost/oauth/callback';
	$GLOBALS['endpoint'] = 'consent';
	$GLOBALS['on_transient'] = [];
	$_SERVER['REQUEST_METHOD'] = 'POST';
	( new OAuthAccessGuard() )->check_request();
	set_transient( 'mcp_oauth_code_' . $code, [
		'client_id' => CLIENT, 'user_id' => PERSON, 'client_name' => 'Agency client', 'redirect_uri' => $callback,
		'code_challenge' => JWT::base64url_encode( hash( 'sha256', $verifier, true ) ),
	], 60 );
	$response = call_endpoint( 'token', [ 'grant_type' => 'authorization_code', 'code' => $code, 'code_verifier' => $verifier, 'redirect_uri' => $callback ] );
	if ( 200 !== $response->getCode() ) { throw new RuntimeException( 'Authorized fixture exchange failed.' ); }
	$claims = JWT::decode( $response->body['access_token'], SecretManager::get_secret() );
	return [ 'uuid' => $claims['app_pass_id'], 'client' => $claims['client_id'], 'refresh' => $response->body['refresh_token'] ];
}
function network_template_action( string $operation ): int {
	$_POST = [ 'role' => 'editor', 'operation' => $operation ];
	try { RoleTemplate::save_network_template(); }
	catch ( Output $result ) { return $result->getCode(); }
	throw new RuntimeException( 'Template action did not return.' );
}

$GLOBALS['sequence'] = 0;
$GLOBALS['sites'] = [ 1 => new WP_Site( 1, 'https://agency.example/client-a' ), 2 => new WP_Site( 2, 'https://agency.example/client-b' ) ];
$GLOBALS['members'] = [ 1 => [ PERSON => true ], 2 => [ PERSON => true ] ];
$GLOBALS['available'] = [ 1 => [ 'itcabmc-content/edit-draft-page', 'itcabmc-content/edit-draft-post' ], 2 => [ 'itcabmc-content/edit-draft-page' ] ];
$GLOBALS['membership_rows'][PERSON] = [ 'wp_capabilities' => 100, 'wp_2_capabilities' => 200 ];
$GLOBALS['blog'] = 1;
ClientRegistry::register();
$a = connect();
$alias = SiteContext::client_alias();
check( CLIENT === $a['client'] && null !== ConnectionPolicy::connection( PERSON, $a['uuid'] ), 'The real token exchange binds the credential to A and preserves the public client ID.' );
update_option( AbilityAccess::role_key( 'editor' ), [ 'itcabmc-content/edit-draft-post' ] );
update_option( ConnectionPolicy::ENABLED, true );
Activity::mark_seen();
$seen = array_keys( $GLOBALS['meta'][PERSON] );

$GLOBALS['blog'] = 2;
check( null === ConnectionPolicy::connection( PERSON, $a['uuid'] ), 'B does not list a shared user’s connection on A.' );
check( SiteContext::client_alias() !== $alias && 'https://agency.example' === SiteContext::origin(), 'Two subsites have distinct connector names and the correct browser origin.' );
$b = connect();
for ( $i = 0; $i < TokenEndpoint::MAX_SESSIONS_PER_CLIENT; $i++ ) { $last = connect(); }
check( null === ConnectionPolicy::connection( PERSON, $b['uuid'] ) && null !== ConnectionPolicy::connection( PERSON, $last['uuid'] ), 'The sixth B session retires its own oldest session.' );
check( null !== WP_Application_Passwords::get_user_application_password( PERSON, $a['uuid'] ), 'Session limits on B preserve the active A credential.' );
WP_Application_Passwords::create_new_application_password( PERSON, [ 'name' => 'Legacy', 'app_id' => CLIENT ] );
$legacy = array_values( WP_Application_Passwords::$records[PERSON] );
check( null === ConnectionPolicy::connection( PERSON, end( $legacy )['uuid'] ), 'Unscoped credentials from previous Multisite betas require reconnecting.' );
update_option( ConnectionPolicy::ENABLED, true );
update_option( AbilityAccess::role_key( 'editor' ), [ 'itcabmc-content/edit-draft-page' ] );
Activity::mark_seen();
check( (bool) array_diff( array_keys( $GLOBALS['meta'][PERSON] ), $seen ) && isset( $GLOBALS['meta'][PERSON]['itcabmc_activity_seen_2'] ), 'Viewing activity on B has a site-specific read marker.' );

$GLOBALS['blog'] = 1;
$GLOBALS['network_admin'] = false;
$plugin_file = realpath( dirname( __DIR__ ) . '/itc-abilities-mcp.php' );
update_network_option( 1, 'active_sitewide_plugins', [ plugin_basename( $plugin_file ) => 1 ] );
check( 403 === network_template_action( 'share' ), 'A site administrator cannot publish network templates.' );
$GLOBALS['network_admin'] = true;
check( 302 === network_template_action( 'share' ) && [ 'itcabmc-content/edit-draft-post' ] === get_network_option( 1, 'itcabmc_role_template_editor', [] )['abilities'], 'A network administrator shares saved role IDs.' );
check( [ 'itcabmc-content/edit-draft-page' ] === get_blog_option( 2, AbilityAccess::role_key( 'editor' ) ), 'Publishing a template does not update another site’s grants.' );
check( [ 'format', 'version', 'role', 'abilities' ] === array_keys( RoleTemplate::document( 'editor' ) ), 'A portable template contains only policy fields.' );
check( 302 === network_template_action( 'retire' ) && null === get_network_option( 1, 'itcabmc_role_template_editor', null ), 'Withdrawing a template keeps the source and destination roles independent.' );
$path = '/.well-known/oauth-authorization-server/client-b';
$metadata = 'https://agency.example/client-b/.well-known/oauth-authorization-server';
check( $metadata === NetworkSettings::discovery_target( $path ) && '' === NetworkSettings::discovery_target( $path . '/other' ), 'Authorization discovery resolves only the exact subsite issuer.' );
check( 'https://agency.example/client-b/.well-known/oauth-protected-resource' === NetworkSettings::discovery_target( '/.well-known/oauth-protected-resource/client-b/wp-json/mcp/mcp-oauth-server' ), 'Resource discovery resolves the exact resource path.' );
$GLOBALS['sites'][2]->archived = true;
check( '' === NetworkSettings::discovery_target( $path ), 'Archived sites are excluded from network discovery.' );
$GLOBALS['sites'][2]->archived = false;
update_network_option( 1, NetworkSettings::PAUSED, true );
check( NetworkSettings::paused() && '' === NetworkSettings::discovery_target( $path ) && get_blog_option( 2, ConnectionPolicy::ENABLED ), 'Network pause suppresses discovery while preserving site preferences.' );
update_network_option( 1, NetworkSettings::PAUSED, false );
check( ! NetworkSettings::paused() && $metadata === NetworkSettings::discovery_target( $path ), 'Resuming restores site preference.' );
$refresh = call_endpoint( 'token', [ 'grant_type' => 'refresh_token', 'refresh_token' => $a['refresh'] ] );
check( 200 === $refresh->getCode(), 'A can refresh after repeated sign-ins on B.' );
$GLOBALS['blog'] = 2;
update_user_meta( PERSON, AbilityAccess::override_key(), [] );
AccountAccess::leave_site( PERSON, 2 );
$events = Activity::entries();
check( 'membership_ended' === end( $events )['event'] && PERSON === end( $events )['actor'] && PERSON === end( $events )['user'], 'A membership removal records its actor and target on the departing site.' );
$GLOBALS['members'][2][PERSON] = false;
check( ! AccountAccess::can_connect( PERSON ) && [] === AbilityAccess::user_policy( PERSON ) && '' === get_user_meta( PERSON, AbilityAccess::override_key(), true ), 'Offboarding on B clears its override and requires local membership.' );
$GLOBALS['members'][2][PERSON] = true;
check( 400 === call_endpoint( 'token', [ 'grant_type' => 'refresh_token', 'refresh_token' => $last['refresh'] ] )->getCode(), 'Rejoining B cannot reactivate a former session.' );
$new = connect();
check( null !== ConnectionPolicy::connection( PERSON, $new['uuid'] ), 'A returning B member can start a fresh session.' );
AccountAccess::set_blocked( PERSON, true );
check( null === ConnectionPolicy::connection( PERSON, $new['uuid'] ), 'Blocking on B removes its own connection.' );
$GLOBALS['blog'] = 1;
check( ! in_array( 'membership_ended', array_column( Activity::entries(), 'event' ), true ), 'Site A does not see site B’s offboarding record.' );
check( null !== ConnectionPolicy::connection( PERSON, $a['uuid'] ) && [ 'itcabmc-content/edit-draft-post' ] === AbilityAccess::user_policy( PERSON ), 'Offboarding and blocking on B leave A’s session and role intact.' );
check( 200 === call_endpoint( 'revoke', [ 'token' => $refresh->body['refresh_token'] ] )->getCode() && null === ConnectionPolicy::connection( PERSON, $a['uuid'] ), 'A can revoke its own connection with the packaged OAuth endpoint.' );

$GLOBALS['blog'] = 2;
AccountAccess::set_blocked( PERSON, false );
$before_departure = connect();
AbilityAccess::save_user_override( PERSON, [] );
check( [] === AbilityAccess::user_policy( PERSON ), 'An explicitly empty override remains restrictive.' );
// The site-only plugin missed both lifecycle hooks. A new request sees the new core row ID.
$GLOBALS['membership_rows'][PERSON]['wp_2_capabilities'] = 301;
AccountAccess::forget_membership( [], PERSON, 'wp_2_capabilities' );
check( null === ConnectionPolicy::connection( PERSON, $before_departure['uuid'] ) && 400 === call_endpoint( 'token', [ 'grant_type' => 'refresh_token', 'refresh_token' => $before_departure['refresh'] ] )->getCode(), 'A re-created WordPress membership cannot use the previous session, even when site lifecycle hooks were missed.' );
check( null === AbilityAccess::user_override( PERSON ) && [ 'itcabmc-content/edit-draft-page' ] === AbilityAccess::user_policy( PERSON ), 'The new membership inherits its new role policy, including when offboarding happened outside the plugin.' );
update_user_meta( PERSON, AbilityAccess::override_key(), [ 'itcabmc-content/edit-draft-page' ] );
check( [] === AbilityAccess::user_policy( PERSON ) && [ 'itcabmc-content/edit-draft-page' ] === AbilityAccess::legacy_override( PERSON ), 'An older unbound user override stays closed and its original selections are available for administrator review.' );
AbilityAccess::save_user_override( PERSON, [ 'itcabmc-content/edit-draft-page' ] );
check( [ 'itcabmc-content/edit-draft-page' ] === AbilityAccess::user_policy( PERSON ) && null === AbilityAccess::legacy_override( PERSON ), 'Saving the reviewed override binds it to the current membership.' );

// Identical numeric IDs on another site must never be attached to a tool result there.
$name = 'itcabmc-content/edit-published-page';
$GLOBALS['blog'] = 1;
\ItouchCode\AbilitiesMcp\EditorialActivity::begin( $name );
( new \ItouchCode\AbilitiesMcp\EditorialActivity() )->committed( $name, 123 );
$GLOBALS['blog'] = 2;
check( [] === \ItouchCode\AbilitiesMcp\EditorialActivity::finish( $name, 'done' ), 'Editorial references stay on the site that saved the item.' );
$checks_finished = true;
