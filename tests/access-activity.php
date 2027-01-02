<?php
/** Offline checks for successful, refused and interrupted settings writes. */
declare(strict_types=1);

use ItouchCode\AbilitiesMcp\AbilityAccess;
use ItouchCode\AbilitiesMcp\AccountAccess;
use ItouchCode\AbilitiesMcp\Activity;
use ItouchCode\AbilitiesMcp\AdapterLimits;
use ItouchCode\AbilitiesMcp\AdapterScreen;
use ItouchCode\AbilitiesMcp\Admin;
use ItouchCode\AbilitiesMcp\ClientRegistry;
use ItouchCode\AbilitiesMcp\NetworkSettings;
use ItouchCode\AbilitiesMcp\WorkAdmin;
use ItouchCode\AbilitiesMcp\WorkQueue;
use ItouchCode\AbilitiesMcp\WorkTools;

const DAY_IN_SECONDS = 86400;
require __DIR__ . '/completion-guard.php';
foreach ( [ 'activity', 'adapter-limits', 'adapter-screen', 'admin', 'network-settings', 'ability-access', 'levels', 'connection-policy', 'editorial-scope', 'request', 'work-tools', 'draft-abilities', 'work-admin', 'work-queue', 'access-requests', 'account-access', 'client-registry' ] as $part ) {
	require dirname( __DIR__ ) . '/includes/class-' . $part . '.php';
}
function check( bool $ok, string $reason ) { if ( ! $ok ) throw new RuntimeException( $reason ); }
final class WP_Ability {
	private $permission_callback;
	private $execute_callback;
	public function __construct( private string $name, private array $args ) {
		$this->permission_callback = $args['permission_callback'] ?? null;
		$this->execute_callback = $args['execute_callback'] ?? null;
	}
	public function get_name() { return $this->name; }
	public function get_label() { return $this->args['label']; }
	public function get_meta() { return $this->args['meta']; }
}
final class WP_Abilities_Registry {
	public function register( $name, $args ) { $GLOBALS['tools'][ $name ] = new WP_Ability( $name, $args ); }
}
final class WP_Error {
	public function __construct( $code, private string $message ) {}
	public function get_error_message() { return $this->message; }
}
final class WP_Application_Passwords {
	public static function get_user_application_password( $user, $uuid ) { return $GLOBALS['apps'][ $user ][ $uuid ] ?? null; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function get_userdata( $user ) { return (object) [ 'roles' => [ 'editor' ] ]; }
function home_url() { return 'https://test.invalid'; }
function rest_url( $path ) { return home_url() . '/wp-json/' . $path; }
function wp_parse_url( $url, $component ) { return parse_url( $url, $component ); }
function wp_is_uuid( $id ) { return 36 === strlen( $id ); }
function wp_hash( $value ) { return md5( $value ); }
function wp_cache_delete( $key, $group ) {}
function maybe_serialize( $value ) { return $value; }
function maybe_unserialize( $value ) { return $value; }
function esc_html( $text ) { return $text; }
function wp_get_abilities() { return $GLOBALS['tools']; }
function wp_get_ability( $name ) { return $GLOBALS['tools'][ $name ] ?? null; }
function wp_roles() { return new class() { public function get_names() { return [ 'editor' => 'Editor' ]; } }; }
function current_user_can( $cap ) { return $GLOBALS['admin']; }
function get_current_user_id() { return 73; }
function is_multisite() { return true; }
function is_user_member_of_blog( $id ) { return 7 === $id; }
function get_current_blog_id() { return $GLOBALS['site']; }
function get_current_network_id() { return 4; }
function get_main_site_id( $id ) { return 4 === $id ? 19 : 0; }
function switch_to_blog( $id ) { $GLOBALS['original'] = get_current_blog_id(); $GLOBALS['site'] = $id; }
function restore_current_blog() { $GLOBALS['site'] = $GLOBALS['original']; }
function get_network_option( $id, $key, $default ) { return $GLOBALS['network_options'][ $id ][ $key ] ?? $default; }
function update_network_option( $id, $key, $value ) { if ( $key !== $GLOBALS['fail'] ) $GLOBALS['network_options'][ $id ][ $key ] = $value; }
function get_option( $key, $default = false ) { return $GLOBALS['options'][ get_current_blog_id() ][ $key ] ?? $default; }
function update_option( $key, $value, $autoload ) { if ( $key !== $GLOBALS['fail'] ) $GLOBALS['options'][ get_current_blog_id() ][ $key ] = $value; }
function delete_option( $key ) { if ( $key !== $GLOBALS['fail'] ) unset( $GLOBALS['options'][ get_current_blog_id() ][ $key ] ); }
function metadata_exists( $type, $id, $key ) { return isset( $GLOBALS['meta'][ $id ][ $key ] ); }
function get_user_meta( $id, $key, $single ) { return $GLOBALS['meta'][ $id ][ $key ] ?? ''; }
function update_user_meta( $id, $key, $value ) { if ( $key !== $GLOBALS['fail'] ) $GLOBALS['meta'][ $id ][ $key ] = $value; }
function delete_user_meta( $id, $key ) { if ( $key !== $GLOBALS['fail'] ) unset( $GLOBALS['meta'][ $id ][ $key ] ); }
function sanitize_key( $text ) { return $text; }
function sanitize_text_field( $text ) { return $text; }
function wp_unslash( $text ) { return $text; }
function wp_json_encode( $data ) { return json_encode( $data ); }
function __( $text ) { return $text; }
function esc_html__( $text ) { return $text; }
function absint( $id ) { return abs( (int) $id ); }
function admin_url( $page ) { return 'https://test.invalid/' . $page; }
function add_query_arg( ...$args ) { return end( $args ); }
function check_admin_referer( $action, $field = '_wpnonce' ) { if ( 'valid' !== ( $_POST[ $field ] ?? '' ) ) wp_die( 'Missing nonce' ); }
function wp_die( $message, $title = '', $args = [] ) { throw new RuntimeException( $message, $args['response'] ?? 400 ); }
function wp_safe_redirect( $url ) { throw new RuntimeException( 'Redirect', 302 ); }

function submit( callable $handler, array $fields, int $expected, ?string $event = null ): ?array {
	$_POST = $fields + [ '_wpnonce' => 'valid' ];
	$before = Activity::entries();
	$status = 200;
	try {
		$handler();
	} catch ( RuntimeException $error ) {
		$status = $error->getCode();
	}
	check( $status === $expected, $handler[1] . ' returned ' . $status );
	$after = Activity::entries();
	if ( $event ) {
		$row = array_pop( $after );
		check( $event === ( $row['event'] ?? '' ) && 73 === $row['actor'] && 'done' === $row['outcome'], 'Missing confirmed event ' . $event );
		check( Activity::access_label( $event ) !== 'Access changed', 'Missing label for ' . $event );
	}
	check( $after === $before, 'Unexpected activity for ' . $handler[1] );
	return $row ?? null;
}

$registry = new WP_Abilities_Registry();
WorkTools::abilities( $registry );
$registry->register( 'demo/read', [ 'label' => 'Synthetic', 'meta' => [ 'mcp' => [ 'public' => true ] ] ] );
$_SERVER['REQUEST_METHOD'] = 'POST';
$site = 26;
$admin = true;
$provider = [ Admin::class, 'save_provider' ];
$block = [ 'provider' => 'demo', 'intent' => 'block', 'itcabmc_nonce_demo' => 'valid' ];
$fail = 'itcabmc_disabled_providers';
submit( $provider, $block, 400 );
$fail = '';
submit( $provider, $block, 302, 'provider_blocked' );
submit( $provider, $block, 400 );
submit( $provider, [ 'intent' => 'restore' ] + $block, 302, 'provider_restored' );
check( 'demo' === Activity::entries()[0]['subject'], 'Provider is identified.' );

$group = [ Admin::class, 'save_group' ];
$grant = [ 'group' => 'itc-work', 'turn_on' => '1' ];
$fail = AbilityAccess::role_key( 'administrator' );
submit( $group, $grant, 500 );
$fail = '';
submit( $group, [ 'group' => 'itc-work' ], 302 );
submit( $group, $grant, 302, 'admin_grant' );
submit( $group, $grant, 302 );
check( 'itc-work' === Activity::entries()[2]['subject'] && ! str_contains( json_encode( Activity::entries() ), 'itc-work/' ), 'No permission list stored.' );

$limits = [ AdapterScreen::class, 'save' ];
$editor = [ 'adapter_role' => 'editor', 'complete' => 'yes' ];
$on = [ 'enable' => '1' ] + $editor;
$fail = AdapterLimits::OPTION;
submit( $limits, $on, 400 );
$fail = '';
$enabled = submit( $limits, $on, 302, 'limits_enabled' );
submit( $limits, $on, 302 );
submit( $limits, [ 'tool_' . hash( 'sha256', 'itc-work/find' ) => '1' ] + $editor, 302, 'limits_role' );
$user = [ 'adapter_user' => '7' ] + $editor;
submit( $limits, $user, 302, 'limits_user' );
submit( $limits, $user, 302 );
$inherit = [ 'mode' => 'inherit' ] + $user;
$fail = AdapterLimits::user_key();
submit( $limits, $inherit, 400 );
$fail = '';
submit( $limits, $inherit, 302, 'limits_user' );
// The role is saved even if the global switch fails. Record only the decision that actually took effect.
$fail = AdapterLimits::OPTION;
submit( $limits, [ 'disable' => '1' ] + $editor, 400, 'limits_role' );
check( [] === AdapterLimits::role( 'editor' ) && AdapterLimits::active(), 'Role changed while strict limits stayed active.' );
$fail = '';
$disabled = submit( $limits, [ 'disable' => '1' ] + $editor, 302, 'limits_disabled' );
check( 7 === Activity::entries()[5]['user'] && 'editor' === Activity::entries()[4]['subject'], 'Distinct role and personal subjects.' );
foreach ( [ $enabled, $disabled ] as $entry ) {
	check( 0 === $entry['user'] && ! isset( $entry['subject'] ), 'The strict limits switch applies site-wide.' );
}

// Exercise the real decision and admin redirect with one synthetic request and no active assignment.
$wpdb = new class() {
	public string $options = 'test_options';
	public string $usermeta = 'test_usermeta';
	public string $last_error = '';
	public array $request;
	public bool $fail = false;
	public function get_blog_prefix( $site ) { return 'test_' . $site . '_'; }
	public function prepare( $query, $key ) { return $key; }
	public function get_var( $key ) { return is_int( $key ) ? $key : null; }
	public function esc_like( $prefix ) { return $prefix; }
	public function get_results( $pattern ) {
		return WorkQueue::REQUEST . '%' === $pattern ? [ (object) [ 'option_id' => 1, 'option_value' => $this->request ] ] : [];
	}
	public function update( $table, $data, $where ) {
		if ( $this->fail || $this->request !== $where['option_value'] ) return 0;
		$this->request = $data['option_value'];
		return 1;
	}
};
$uuid = 'b72d04b1-d12c-4283-9edb-885d991a43d3';
$apps[7][ $uuid ] = [ 'uuid' => $uuid, 'app_id' => ClientRegistry::application_id( ClientRegistry::site_client_id( 'mcp-remote' ) ) ];
$meta[7][ AccountAccess::state_key() . '_' . $uuid ] = AccountAccess::authorization_state( 7 );
$wpdb->request = [
	'id' => '91be8f9a-3bd7-4064-92cc-020d3590584e', 'uuid' => $uuid, 'site' => home_url(), 'user' => 7, 'post' => 108,
	'mode' => 'inspect', 'reason' => 'Private request text', 'state' => 'pending', 'at' => time(), 'revision' => WorkQueue::revision( 7, $uuid ),
];
$decline = [ 'operation' => 'decline', 'key' => $wpdb->request['id'], 'request_nonce' => 'valid', 'user' => '99', 'post' => '88' ];
$wpdb->fail = true;
submit( [ WorkAdmin::class, 'submit' ], $decline, 409 );
$wpdb->fail = false;
$declined = submit( [ WorkAdmin::class, 'submit' ], $decline, 302, 'work_decline' );
check( 'declined' === $wpdb->request['state'] && 7 === $declined['user'] && 108 === ( $declined['post'] ?? 0 ), 'The decline identifies the stored requester and item.' );
check( ! array_diff( array_keys( $declined ), [ 'time', 'event', 'outcome', 'user', 'actor', 'post' ] ), 'A decline omits request text and connection data.' );
submit( [ WorkAdmin::class, 'submit' ], $decline, 409 );

$network = [ NetworkSettings::class, 'save_network_field' ];
$resume = [ 'itcabmc_network_nonce' => 'valid' ];
$pause = [ 'itcabmc_pause' => '1' ] + $resume;
$admin = false;
submit( $network, $pause, 200 );
$admin = true;
$fail = NetworkSettings::PAUSED;
submit( $network, $pause, 500 );
$fail = '';
submit( $network, $pause, 200 );
submit( $network, $pause, 200 );
submit( $network, $resume, 200 );
check( 26 === get_current_blog_id() && [ 'network_paused', 'network_resumed' ] === array_column( $options[19]['itcabmc_activity'], 'event' ), 'Network events stay on the main site, then return to the original site.' );
$options[19][Activity::SETTINGS] = [ 'log' => false ];
submit( $network, $pause, 200 );
check( 2 === count( $options[19]['itcabmc_activity'] ), 'Disabled main-site logging is respected.' );
$options[26][Activity::SETTINGS] = [ 'log' => false ];
submit( $provider, $block, 302 );
check( [ 'demo' ] === AdapterLimits::providers(), 'Provider still changes while logging is disabled.' );
$checks_finished = true;
echo "Access activity checks passed.\n";
