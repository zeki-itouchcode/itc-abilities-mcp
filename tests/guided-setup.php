<?php
/** Offline guided setup with synthetic users, a local route registry and no network. */
declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp {
	final class Readiness {
		public static function problems(): array { return $GLOBALS['problems'] ?? []; }
	}
}

namespace {
	use ItouchCode\AbilitiesMcp\AbilityAccess;
	use ItouchCode\AbilitiesMcp\ConnectionPolicy;
	use ItouchCode\AbilitiesMcp\DraftAbilities;
	use ItouchCode\AbilitiesMcp\GuidedSetup;
	use ItouchCode\AbilitiesMcp\WorkTools;

	foreach ( [ 'content-change', 'draft-abilities', 'editorial-scope', 'ability-access', 'account-access', 'connection-policy', 'client-registry', 'levels', 'permission-hint', 'network-settings', 'admin', 'settings', 'request', 'work-queue', 'work-tools', 'work-admin', 'guided-setup' ] as $part ) {
		require dirname( __DIR__ ) . '/includes/class-' . $part . '.php';
	}

	final class WP_User {
		public string $user_login = 'editor';
		public string $display_name = 'Editor <Example>';
		public array $roles = [ 'editor' ];
		public int $ID = 7;
		public function has_cap( string $name ): bool { return 'example_cap' === $name; }
	}
	final class WP_Ability {
		private $execute_callback;
		private $permission_callback;
		public function __construct( private string $name, private array $args ) {
			$this->execute_callback = $args['execute_callback'];
			$this->permission_callback = $args['permission_callback'];
		}
		public function get_name(): string { return $this->name; }
		public function get_label(): string { return $this->args['label']; }
		public function get_meta(): array { return $this->args['meta']; }
		public function get_required_capabilities(): array { return $GLOBALS['caps'][ $this->name ] ?? []; }
	}
	final class WP_Abilities_Registry {
		public function register( string $name, array $args ): void { $GLOBALS['tools'][ $name ] = new WP_Ability( $name, $args ); }
	}
	final class WP_Application_Passwords {
		public static function get_user_application_passwords( int $id ): array { return $GLOBALS['apps'][ $id ] ?? []; }
		public static function get_user_application_password( int $id, string $uuid ): ?array { return $GLOBALS['apps'][ $id ][ $uuid ] ?? null; }
	}
	$wpdb = new class() {
		public string $options = 'test_options';
		public string $last_error = '';
		public function prepare( string $sql, string $key ): string { return $key; }
		public function get_var( string $key ): ?array { return $GLOBALS['scope'] ?? null; }
	};
	function maybe_unserialize( $data ) { return $data; }
	function wp_get_abilities() { return $GLOBALS['tools']; }
	function wp_get_ability( $name ) { return $GLOBALS['tools'][ $name ] ?? null; }
	function wp_roles() { return new class() { public function get_names() { return [ 'editor' => 'Editor' ]; } }; }
	function get_post_type_object( $type ) { return (object) [ 'labels' => (object) [ 'singular_name' => $type ] ]; }
	function get_userdata( $id ) { return 7 === $id ? new WP_User() : false; }
	function get_user_by( $type, $login ) { return 'editor' === $login ? new WP_User() : false; }
	function get_user_meta( $id, $key, $single ) { return $GLOBALS['meta'][ $id ][ $key ] ?? ''; }
	function update_user_meta( $id, $key, $value ) { $GLOBALS['meta'][ $id ][ $key ] = $value; return true; }
	function get_current_blog_id() { return 1; }
	function get_current_user_id() { return 7; }
	function get_option( $key, $default = false ) { return $GLOBALS['options'][ $key ] ?? $default; }
	function current_user_can( $cap ) { return 'manage_options' === $cap && ! empty( $GLOBALS['admin'] ); }
	function is_multisite() { return false; }
	function home_url() { return 'https://test.example'; }
	function wp_parse_url( $url, $component ) { return parse_url( $url, $component ); }
	function rest_url( $path ) { return home_url() . '/wp-json/' . $path; }
	function admin_url( $path ) { return home_url() . '/wp-admin/' . $path; }
	function rest_get_server() { return new class() { public function get_routes() { return $GLOBALS['routes'] ?? []; } }; }
	function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
	function esc_url( $url ) { return esc_html( $url ); }
	function esc_html( $s ) { return htmlspecialchars( $s ); }
	function esc_attr( $s ) { return esc_html( $s ); }
	function __( $s, $domain ) { return $s; }
	function esc_html__( $s, $domain ) { return esc_html( $s ); }
	function esc_html_e( $s, $domain ) { echo esc_html( $s ); }
	function _n( $one, $many, $number, $domain ) { return 1 === $number ? $one : $many; }
	function translate_user_role( $s ) { return $s; }
	function number_format_i18n( $number ) { return (string) $number; }
	function wp_json_encode( $data ) { return json_encode( $data ); }
	function wp_unslash( $s ) { return $s; }
	function sanitize_text_field( $s ) { return trim( $s ); }
	function wp_is_uuid( $id ) { return 36 === strlen( $id ); }
	function wp_hash( $data ) { return md5( $data ); }
	function checked( $a, $b = true ) { if ( $a === $b ) echo ' checked'; }
	function selected( $a, $b ) { if ( $a === $b ) echo ' selected'; }
	function wp_nonce_field( $key, $field, $referer ) { echo '<input name="' . $field . '" value="' . wp_hash( $key ) . '">'; }
	function wp_verify_nonce( $nonce, $key ) { return wp_hash( $key ) === $nonce; }
	function wp_die( $message, $title, $args ) { throw new RuntimeException( $message, $args['response'] ); }
	function wp_safe_redirect( $url ) { throw new RuntimeException( $url, 302 ); }

	function verify( $ok, $why ) { if ( ! $ok ) throw new RuntimeException( $why ); }
	function render( array $args = [] ): string {
		$_GET = $args;
		ob_start();
		GuidedSetup::render();
		return ob_get_clean();
	}
	function submit( array $fields, int $status ): void {
		$_POST = $fields;
		try {
			GuidedSetup::save();
			throw new RuntimeException( 'No response.' );
		} catch ( RuntimeException $e ) {
			verify( $e->getCode() === $status, $e->getMessage() );
		}
	}

	DraftAbilities::abilities( new WP_Abilities_Registry() );
	WorkTools::abilities( new WP_Abilities_Registry() );
	$admin = true;
	$draft = 'itcabmc-content/create-draft-post';
	$publish = 'itcabmc-content/publish-post';
	$find = 'itc-work/find';
	$inspect = 'itc-work/inspect';
	$role = AbilityAccess::role_key( 'editor' );
	$form = [ 'itcabmc_person' => 'editor', 'itcabmc_preset' => 'draft' ];
	verify( str_contains( render(), 'Allow assistants to connect' ), 'Disabled site needs a specific fix.' );
	$options[ ConnectionPolicy::ENABLED ] = true;
	verify( str_contains( render(), 'did not register' ), 'No registered route.' );
	$routes['/mcp/mcp-oauth-server'][] = [ 'methods' => [ 'POST' => true ] ];
	verify( str_contains( render(), 'Local checks passed' ), 'Registered local POST route.' );
	verify( str_contains( render( [ 'itcabmc_person' => '#404' ] ), 'No matching user' ), 'No fallback to admin.' );
	$html = render( $form );
	verify( str_contains( $html, 'Editor &lt;Example&gt;' ), 'Escaped display name.' );
	verify( str_contains( $html, 'name="itcabmc_selection" value="' . $draft . '"' ), 'Only direct draft post creation.' );
	verify( preg_match( '/name="itcabmc_review" value="([^"]+)"/', $html, $match ), 'Needs an explicit review.' );
	foreach ( [ 'researcher', 'writer', 'seo', 'accessibility', 'marketing', 'agency' ] as $preset ) {
		$html = render( [ 'itcabmc_preset' => $preset ] );
		verify( preg_match( '/name="itcabmc_selection" value="([^"]+)"/', $html, $choice ), $preset );
		$selection = explode( ',', $choice[1] );
		verify( ! array_diff( $selection, WorkTools::names() ), 'Only assignment tools.' );
		if ( 'researcher' === $preset ) verify( ! in_array( 'itc-work/propose', $selection, true ), 'Research stays read-only.' );
	}
	verify( ! str_contains( render( [ 'itcabmc_preset' => 'custom', 'itcabmc_pick_0' => $publish ] ), 'name="itcabmc_review"' ), 'Reject a hidden publish tool.' );
	verify( empty( $meta ), 'Previews never save.' );
	$save = [ 'itcabmc_user' => '7', 'itcabmc_confirm' => '1', 'itcabmc_selection' => $draft, 'itcabmc_review' => $match[1] ];
	$_SERVER['REQUEST_METHOD'] = 'GET';
	submit( $save, 403 );
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$admin = false;
	submit( $save, 403 );
	$admin = true;
	submit( [ 'itcabmc_confirm' => '' ] + $save, 409 );
	submit( [ 'itcabmc_selection' => $publish ] + $save, 409 );
	submit( [ 'itcabmc_review' => 'invalid' ] + $save, 409 );
	$options[ $role ] = AbilityAccess::selection( [ $publish ] );
	verify( ! str_contains( render( $form ), 'name="itcabmc_review"' ), 'Existing live grants stay intact.' );
	submit( $save, 409 );
	unset( $options[ $role ] );
	$uuid = 'b72d04b1-d12c-4283-9edb-885d991a43d3';
	$apps[7][ $uuid ] = [ 'uuid' => $uuid, 'app_id' => 'https://chatgpt.com/oauth/codex/client.json', 'name' => 'Test app' ];
	$meta[7][ 'itcabmc_access_1_' . $uuid ] = 'initial';
	submit( $save, 409 );
	verify( null === AbilityAccess::user_override( 7 ), 'A newly connected session blocks a preset save.' );
	$app = $apps[7][ $uuid ];
	unset( $apps[7][ $uuid ] );
	submit( $save, 302 );
	verify( [ $draft ] === AbilityAccess::user_policy( 7 ), 'Only the reviewed draft tool saved.' );
	$apps[7][ $uuid ] = $app;
	$session = [ 'itcabmc_session' => wp_hash( $uuid ) ];
	verify( str_contains( render( $session ), 'Individual selection replaces' ), 'Personal grant source.' );
	verify( str_contains( render( [ 'itcabmc_session' => 'stale' ] ), 'connection is unavailable' ), 'A stale connection never falls back to user policy.' );
	$caps[ $draft ] = [ 'unavailable_cap' ];
	verify( str_contains( render( $session ), 'This user lacks unavailable_cap' ), 'Missing declared minimum.' );
	$caps[ $draft ] = [ 'example_cap' ];
	verify( str_contains( render( $session ), 'Requires example_cap' ), 'Satisfied declared minimum.' );
	unset( $meta[7][ AbilityAccess::override_key() ] );
	$options[ $role ] = AbilityAccess::selection( [ $find, $inspect ] );
	$meta[7][ ConnectionPolicy::grant_key( $uuid ) ] = AbilityAccess::selection( [ $find ] );
	$html = render( $session );
	verify( str_contains( $html, 'Requires an assignment' ) && str_contains( $html, 'connection restriction' ), 'Separate connection and assignment limits.' );
	$scope = [ 'site' => home_url(), 'user' => 7, 'uuid' => $uuid, 'revoked' => false, 'expires' => time() + 600, 'ids' => [ 1 ], 'mode' => 'inspect', 'names' => [ $find ] ];
	verify( str_contains( render( $session ), 'Passes access checks' ), 'Active assignment passes the grant checks.' );
	$scope['revoked'] = true;
	verify( str_contains( render( $session ), 'assignment was revoked' ), 'Revoked assignment withholds tools.' );
	$scope['revoked'] = false;
	$scope['expires'] = time() - 10;
	verify( str_contains( render( $session ), 'assignment expired' ), 'Expired assignment withholds tools.' );
	echo "Guided setup and permission simulator checks passed.\n";
}
