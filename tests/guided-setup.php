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
	use ItouchCode\AbilitiesMcp\AccountAccess;
	use ItouchCode\AbilitiesMcp\Activity;
	use ItouchCode\AbilitiesMcp\AdapterLimits;
	use ItouchCode\AbilitiesMcp\Admin;
	use ItouchCode\AbilitiesMcp\ConnectionPolicy;
	use ItouchCode\AbilitiesMcp\DraftAbilities;
	use ItouchCode\AbilitiesMcp\GuidedSetup;
	use ItouchCode\AbilitiesMcp\ProtectionPolicy;
	use ItouchCode\AbilitiesMcp\Settings;
	use ItouchCode\AbilitiesMcp\WorkAdmin;
	use ItouchCode\AbilitiesMcp\WorkQueue;
	use ItouchCode\AbilitiesMcp\WorkTools;

	const DAY_IN_SECONDS = 86400;
	foreach ( [ 'activity', 'adapter-limits', 'role-template', 'protection-policy', 'content-change', 'draft-abilities', 'editorial-scope', 'ability-access', 'account-access', 'connection-policy', 'client-registry', 'levels', 'permission-hint', 'network-settings', 'admin', 'settings', 'site-context', 'assistant-guide', 'access-check', 'request', 'work-queue', 'work-tools', 'work-admin', 'guided-setup' ] as $part ) {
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
		public string $users = 'test_users';
		public string $last_error = '';
		public function query( string $sql ): bool { return true; }
		public function prepare( string $sql, string|int $key ): string|int { return $key; }
		public function get_var( string|int $key ): array|int|null {
			if ( is_int( $key ) ) return $key;
			return str_starts_with( $key, 'itcabmc_change_' ) ? ( $GLOBALS['proposal'] ?? null ) : ( $GLOBALS['scope'] ?? null );
		}
	};
	function maybe_unserialize( $data ) { return $data; }
	function wp_get_abilities() { return $GLOBALS['tools']; }
	function wp_get_ability( $name ) { return $GLOBALS['tools'][ $name ] ?? null; }
	function wp_roles() { return new class() {
		public function get_names() { return [ 'editor' => 'Editor' ]; }
		public function is_role( $role ) { return isset( $this->get_names()[ $role ] ); }
	}; }
	function wp_cache_delete( $key, $group ) {}
	function is_wp_error( $result ) { return $result instanceof WP_Error; }
	function delete_user_meta( $id, $key ) { unset( $GLOBALS['meta'][ $id ][ $key ] ); }
	function metadata_exists( $type, $id, $key ) { return isset( $GLOBALS['meta'][ $id ][ $key ] ); }
	function get_post_type_object( $type ) { return (object) [ 'labels' => (object) [ 'singular_name' => $type ] ]; }
	function get_userdata( $id ) { return 7 === $id ? new WP_User() : false; }
	function get_user_by( $type, $login ) { return 'editor' === $login ? new WP_User() : false; }
	function get_user_meta( $id, $key, $single ) { return $GLOBALS['meta'][ $id ][ $key ] ?? ''; }
	function update_user_meta( $id, $key, $value ) { $GLOBALS['meta'][ $id ][ $key ] = $value; return true; }
	function get_current_blog_id() { return 1; }
	function get_users( $args ) { return [ new WP_User() ]; }
	function absint( $value ) { return abs( (int) $value ); }
	function get_bloginfo( $name ) { return 'Synthetic site'; }
	function wp_specialchars_decode( $name, $flags ) { return htmlspecialchars_decode( $name, $flags ); }
	function untrailingslashit( $url ) { return rtrim( $url, '/' ); }
	function update_option( $key, $value, $autoload ) { $GLOBALS['options'][ $key ] = $value; return true; }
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
	function esc_attr_e( $s, $domain ) { echo esc_attr( $s ); }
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
	function wp_date( $format, $time ) { return gmdate( $format, $time ); }
	function checked( $a, $b = true ) { if ( $a === $b ) echo ' checked'; }
	function selected( $a, $b ) { if ( $a === $b ) echo ' selected'; }
	function wp_nonce_field( $key, $field = '_wpnonce', $referer = true ) { echo '<input type="hidden" name="' . $field . '" value="' . wp_hash( $key ) . '">'; }
	function wp_verify_nonce( $nonce, $key ) { return wp_hash( $key ) === $nonce; }
	function wp_create_nonce( $key ) { return wp_hash( $key ); }
	function check_admin_referer( $key ) { if ( ! wp_verify_nonce( $_POST['_wpnonce'] ?? '', $key ) ) throw new RuntimeException( 'Invalid nonce', 403 ); }
	function wp_die( $message, $title, $args ) { throw new RuntimeException( $message, $args['response'] ); }
	function wp_safe_redirect( $url ) { throw new RuntimeException( $url, 302 ); }

	function verify( $ok, $why ) { if ( ! $ok ) throw new RuntimeException( $why ); }
	function render( array $args = [] ): string {
		$_GET = $args;
		ob_start();
		GuidedSetup::render();
		return ob_get_clean();
	}
	function tool_row( string $html, string $tool ): string {
		preg_match_all( '#<li>.*?</li>#s', $html, $matches );
		foreach ( $matches[0] as $row ) {
			if ( str_contains( $row, '<code dir="ltr">' . $tool . '</code>' ) ) return strip_tags( $row );
		}
		throw new RuntimeException( 'No simulator row for ' . $tool );
	}
	function submit( array $fields, int $status, ?callable $save = null ): string {
		$_POST = $fields;
		try {
			( $save ?? [ GuidedSetup::class, 'save' ] )();
			throw new RuntimeException( 'No response.' );
		} catch ( RuntimeException $e ) {
			verify( $e->getCode() === $status, $e->getMessage() );
			return $e->getMessage();
		}
	}

	DraftAbilities::abilities( new WP_Abilities_Registry() );
	WorkTools::abilities( new WP_Abilities_Registry() );
	$admin = true;
	$draft = 'itcabmc-content/create-draft-post';
	$publish = 'itcabmc-content/publish-post';
	$find = 'itc-work/find';
	$inspect = 'itc-work/inspect';
	$propose = 'itc-work/propose';
	$request = 'itc-work/request-access';
	$status = 'itc-work/request-status';
	$role = AbilityAccess::role_key( 'editor' );
	$form = [ 'itcabmc_person' => 'editor', 'itcabmc_preset' => 'draft' ];
	ob_start();
	Admin::render_connections();
	$empty = ob_get_clean();
	verify( str_contains( $empty, 'Open guided setup' ) && ! str_contains( $empty, 'End all connections' ), 'Start from an empty Connections page.' );
	function end_notice( string $url, array $items ): string {
		parse_str( parse_url( $url, PHP_URL_QUERY ), $_GET );
		ob_start();
		Settings::ended_notice( $items );
		$_GET = [];
		return strip_tags( ob_get_clean() );
	}
	$ended = Settings::ended_url( 'https://test.example/', 'retired' );
	$bulk = Settings::ended_url( 'https://test.example/', '' );
	$active = [ [ 'uuid' => 'current' ] ];
	verify( ! str_contains( $ended, 'retired' ) && str_contains( end_notice( $ended, $active ), 'Refresh the tool list' ), 'Confirm just the ended connection and explain the client check.' );
	verify( '' === end_notice( $ended, [ [ 'uuid' => 'retired' ] ] ) && '' === end_notice( $bulk, $active ), 'Do not confirm while the connection remains.' );
	verify( str_contains( end_notice( $bulk, [] ), 'All connections' ), 'Confirm all only on an empty list.' );
	verify( '' === end_notice( '?ended=1', [] ) && '' === end_notice( str_replace( wp_hash( 'retired' ), 'all', $ended ), [] ), 'A flag or changed receipt cannot claim success.' );
	$off = render();
	verify( str_contains( $off, 'standard Contributor' ) && str_contains( $off, 'Your signed-in account' ) && ! str_contains( $off, 'user-new.php' ), 'Explain the separate account without offering privileged controls.' );
	verify( str_contains( $off, 'Allow assistants to connect' ) && ! str_contains( $off, 'id="itcabmc-app-guide"' ), 'Disabled site offers site sign-in first.' );
	$toggle = [ Settings::class, 'save' ];
	$fields = [ 'edit_site_preference' => '1', '_wpnonce' => wp_hash( 'itcabmc_toggle' ), 'user_id' => '7' ];
	$enable = [ 'enabled' => '1' ] + $fields;
	$_SERVER['REQUEST_METHOD'] = 'GET';
	submit( $enable, 403, $toggle );
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$admin = false;
	submit( $enable, 403, $toggle );
	$admin = true;
	submit( [ '_wpnonce' => '' ] + $enable, 403, $toggle );
	submit( [ 'edit_site_preference' => '0' ] + $enable, 302, $toggle );
	submit( [ 'enabled' => '0' ] + $enable, 302, $toggle );
	verify( ! get_option( ConnectionPolicy::ENABLED ), 'Only a valid admin form enables sign-in.' );
	$redirect = submit( $enable, 302, $toggle );
	verify( get_option( ConnectionPolicy::ENABLED ) && str_contains( $redirect, 'saved=1' ) && str_contains( $redirect, 'itcabmc_person=' ), 'Sign-in enabled, keeping the selected account.' );
	$missing = render();
	verify( str_contains( $missing, 'did not register' ) && ! str_contains( $missing, 'id="itcabmc-app-guide"' ), 'No sign-in URL without a registered route.' );
	$problems = [ 'Adapter needs attention.' ];
	$unready = render();
	verify( 1 === substr_count( $unready, 'Adapter needs attention.' ) && str_contains( $unready, 'Turn off connections' ) && ! str_contains( $unready, 'name="enabled"' ), 'Only an off action for an enabled site with a failed requirement.' );
	submit( $fields, 302, $toggle );
	verify( ! get_option( ConnectionPolicy::ENABLED ) && ! str_contains( render(), 'name="edit_site_preference"' ), 'Can turn off an unready site.' );
	$redirect = submit( $enable, 302, $toggle );
	verify( ! get_option( ConnectionPolicy::ENABLED ) && ! str_contains( $redirect, 'saved=1' ), 'Stale enable request refused when a requirement fails.' );
	unset( $problems );
	submit( $enable, 302, $toggle );
	$routes['/mcp/mcp-oauth-server'][] = [ 'methods' => [ 'POST' => true ] ];
	$start = render();
	verify( str_contains( $start, 'Local checks passed' ) && str_contains( $start, ConnectionPolicy::endpoint() ), 'Registered local POST route offers app instructions.' );
	verify( str_contains( $start, 'Choose a task in step 2.' ) && ! str_contains( $start, 'Have editor sign in to WordPress' ), 'Choose access before suggesting a first sign-in.' );
	$first = explode( 'Advanced options', $start, 2 )[0];
	verify( 3 === substr_count( $first, 'type="radio"' ) && str_contains( $first, 'Read selected pages' ) && str_contains( $first, 'Suggest edits to selected pages' ) && str_contains( $first, 'Create new drafts' ), 'Three primary actions.' );
	verify( ! str_contains( $start, 'type="checkbox" name="itcabmc_pick_7"' ), 'Only reviewed custom tools.' );
	verify( ! str_contains( $start, 'Narrower access' ), 'No unrelated advice for an empty selection.' );
	$admin = false;
	verify( '' === render( $form ), 'No setup data for non-admins.' );
	$admin = true;
	verify( str_contains( render( [ 'itcabmc_person' => '#404' ] ), 'No matching user' ), 'No fallback to admin.' );
	$html = render( $form );
	if ( '--review-markup' === ( $argv[1] ?? '' ) ) {
		echo $html;
		exit;
	}
	verify( str_contains( $html, 'Editor &lt;Example&gt;' ), 'Escaped display name.' );
	verify( str_contains( $html, 'Draft creation has no assignment expiry' ) && ! str_contains( $html, 'Narrower access' ), 'Explain the direct draft scope without unrelated advice.' );
	verify( str_contains( $html, 'name="itcabmc_selection" value="' . $draft . '"' ), 'Only direct draft post creation.' );
	verify( preg_match( '/name="itcabmc_review" value="([^"]+)"/', $html, $match ), 'Needs an explicit review.' );
	foreach ( [ 'researcher', 'writer', 'seo', 'accessibility', 'marketing', 'agency' ] as $preset ) {
		$html = render( [ 'itcabmc_preset' => $preset ] );
		verify( preg_match( '/name="itcabmc_selection" value="([^"]+)"/', $html, $choice ), $preset );
		$selection = explode( ',', $choice[1] );
		verify( ! array_diff( $selection, WorkTools::names() ), 'Only assignment tools.' );
		if ( 'researcher' === $preset ) verify( [ $find, $inspect ] === $selection && ! str_contains( $html, 'Narrower access' ), 'Research stays read-only.' );
		if ( 'writer' === $preset ) verify( [ $find, $inspect, $propose ] === $selection && str_contains( $html, 'leave out the proposal tool' ), 'Suggest only on assigned items, and show how to narrow it.' );
		if ( 'agency' === $preset ) verify( str_contains( $html, 'Leave integration checks off' ), 'Integration advice matches this selection.' );
		verify( str_contains( $html, '5 minutes to 7 days' ), 'Preview the assignment expiry boundary.' );
	}
	$custom = render( [ 'itcabmc_preset' => 'custom', 'itcabmc_pick_0' => $find, 'itcabmc_pick_5' => $draft ] );
	verify( str_contains( $custom, 'For review work, remove draft creation' ), 'Warn about mixed access on unassigned apps.' );
	verify( ! str_contains( render( [ 'itcabmc_preset' => 'custom', 'itcabmc_pick_0' => $publish ] ), 'name="itcabmc_review"' ), 'Reject a hidden publish tool.' );
	verify( ! str_contains( render( [ 'itcabmc_preset' => 'custom', 'itcabmc_pick_7' => $request ] ), 'name="itcabmc_review"' ), 'Reject a hidden request tool.' );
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
	verify( str_contains( render(), 'remove tools marked' ), 'Narrowing advice for actual live access.' );
	$options[ ProtectionPolicy::OPTION ] = [ 'review' => true ] + ProtectionPolicy::current();
	$review = render();
	verify( str_contains( tool_row( $review, $publish ), 'Blocked by “Require review in WordPress”' ) && str_contains( $review, 'Media Workspace tools can still change image alt text' ), 'Site review applies to publishing and published edits only.' );
	unset( $options[ ProtectionPolicy::OPTION ] );
	submit( $save, 409 );
	unset( $options[ $role ] );
	$uuid = 'b72d04b1-d12c-4283-9edb-885d991a43d3';
	$apps[7][ $uuid ] = [ 'uuid' => $uuid, 'app_id' => 'https://chatgpt.com/oauth/codex/client.json', 'name' => 'Test app' ];
	$meta[7][ 'itcabmc_access_1_' . $uuid ] = 'initial';
	submit( $save, 409 );
	verify( null === AbilityAccess::user_override( 7 ), 'A newly connected session blocks a preset save.' );
	$app = $apps[7][ $uuid ];
	unset( $apps[7][ $uuid ] );
	verify( ! Activity::entries(), 'Previews and rejected saves never record a permission change.' );
	submit( $save, 302 );
	verify( [ $draft ] === AbilityAccess::user_policy( 7 ), 'Only the reviewed draft tool saved.' );
	$events = Activity::entries();
	verify( 1 === count( $events ) && 'guided_access' === $events[0]['event'] && 7 === $events[0]['user'] && ! str_contains( wp_json_encode( $events ), $draft ), 'Record the successful grant without the selected tools.' );
	$draft_guide = render();
	if ( '--draft-markup' === ( $argv[1] ?? '' ) ) {
		echo $draft_guide;
		exit;
	}
	verify( str_contains( $draft_guide, 'My first MCP draft' ) && str_contains( $draft_guide, 'Copy prompt' ) && str_contains( $draft_guide, 'Posts → All Posts' ) && str_contains( $draft_guide, 'End connection' ), 'Test prompt, readback and disconnect follow a saved draft selection.' );
	verify( ! str_contains( $start, 'My first MCP draft' ), 'No draft test for an empty selection.' );
	verify( str_contains( $draft_guide, 'Have editor sign in to WordPress' ) && str_contains( $draft_guide, 'select Test AI access' ) && ! str_contains( $draft_guide, 'assign posts or pages to this app' ), 'Draft setup skips the assignment.' );
	$apps[7][ $uuid ] = $app;
	$session = [ 'itcabmc_session' => wp_hash( $uuid ) ];
	$rows = [ [ 'user' => new WP_User(), 'item' => $app ] ];
	verify( [] === WorkAdmin::assignment_options( $rows ), 'Draft-only apps do not show an assignment shortcut.' );
	verify( str_contains( render( $session ), 'Individual selection replaces' ), 'Personal grant source.' );
	verify( str_contains( render( $session ), '#itcabmc-end-' . $uuid ), 'Target the exact chosen connection for disconnect.' );
	verify( str_contains( render( [ 'itcabmc_session' => 'stale' ] ), 'connection is unavailable' ), 'A stale connection never falls back to user policy.' );
	$another = '91be8f9a-3bd7-4064-92cc-020d3590584e';
	$apps[7][ $another ] = [ 'uuid' => $another ] + $app;
	$meta[7][ 'itcabmc_access_1_' . $another ] = 'initial';
	verify( ! str_contains( render(), 'data-setup-results' ), 'Multiple apps require choosing the exact connection.' );
	verify( str_contains( render( $session ), 'Test app · 1a43d3' ), 'Connection suffix matches assignment picker.' );
	unset( $apps[7][ $another ] );
	$meta[7][ AccountAccess::state_key() ] = 'blocked';
	verify( ! str_contains( render(), 'My first MCP draft' ), 'No draft test for a blocked account.' );
	verify( str_contains( tool_row( render(), $draft ), 'MCP access is blocked' ), 'Account-wide block overrides a grant.' );
	unset( $meta[7][ AccountAccess::state_key() ] );
	$problems = [ 'Local route unavailable.' ];
	verify( ! str_contains( render( $session ), 'My first MCP draft' ), 'No draft test while offline.' );
	verify( str_contains( tool_row( render( $session ), $draft ), 'ITC sign-in is unavailable' ), 'Site readiness takes precedence over grants.' );
	unset( $problems );
	verify( str_contains( tool_row( render( $session ), $draft ), 'outcome unknown' ), 'No capability inference from a tool ID.' );
	$caps[ $draft ] = [ 'unavailable_cap' ];
	verify( ! str_contains( render( $session ), 'My first MCP draft' ), 'Do not ask someone to use a tool whose declared minimum they lack.' );
	verify( str_contains( tool_row( render( $session ), $draft ), 'This user lacks unavailable_cap' ), 'Missing declared minimum.' );
	$caps[ $draft ] = [ 'example_cap' ];
	verify( str_contains( tool_row( render( $session ), $draft ), 'Requires example_cap' ) && str_contains( tool_row( render( $session ), $draft ), 'Meets declared minimum' ), 'Satisfied declared minimum.' );
	unset( $meta[7][ AbilityAccess::override_key() ] );
	$options[ $role ] = AbilityAccess::selection( [ $find, $inspect ] );
	unset( $apps[7][ $uuid ] );
	verify( ! str_contains( render(), 'My first MCP draft' ), 'Never offer a write for a reading task.' );
	verify( str_contains( render(), 'assign posts or pages to this app' ), 'Reading requires an assignment after sign-in.' );
	$apps[7][ $uuid ] = $app;
	$meta[7][ ConnectionPolicy::grant_key( $uuid ) ] = AbilityAccess::selection( [ $find ] );
	verify( false === WorkAdmin::assignment_options( $rows )[0]['propose'], 'Reading apps retain the assignment shortcut without suggestion access.' );
	$html = render( $session );
	verify( str_contains( tool_row( $html, $find ), 'Requires an assignment' ) && str_contains( tool_row( $html, $inspect ), 'connection restriction' ), 'Separate connection and assignment limits.' );
	$scope = [ 'id' => 'assignment', 'site' => home_url(), 'user' => 7, 'uuid' => $uuid, 'revoked' => false, 'expires' => time() + 600, 'ids' => [ 1802, 2056 ], 'mode' => 'inspect', 'names' => [ $find ] ];
	$html = render( $session );
	verify( str_contains( tool_row( $html, $find ), 'Granted · outcome unknown' ), 'Saved grants alone cannot establish runtime access.' );
	verify( str_contains( $html, '#itcabmc-check-' . $uuid ) && str_contains( $html, '#itc-assign' ), 'Exact connection and assignment links.' );
	verify( str_contains( $html, '#1802, #2056' ) && str_contains( $html, 'Expires ' . wp_date( 'Y-m-d H:i T', $scope['expires'] ) ) && str_contains( $html, 'At expiry all tools' ), 'Actual assigned IDs, site time and expiry effect.' );
	$scope['site'] = 'https://other.invalid';
	$html = render( $session );
	verify( str_contains( $html, 'cannot be verified' ) && ! str_contains( $html, '#1802' ), 'Never show a different site’s scope.' );
	$scope['site'] = home_url();
	$scope['revoked'] = true;
	verify( str_contains( render( $session ), 'assignment was revoked' ), 'Revoked assignment withholds tools.' );
	$scope['revoked'] = false;
	$scope['expires'] = time() - 10;
	verify( str_contains( render( $session ), 'assignment expired' ), 'Expired assignment withholds tools.' );
	unset( $scope, $meta[7][ ConnectionPolicy::grant_key( $uuid ) ] );
	$options[ $role ] = AbilityAccess::selection( [ $request, $status, $find ] );
	verify( str_contains( tool_row( render( $session ), $request ), 'Requests need both' ), 'Missing inspect blocks requests.' );
	$options[ $role ] = AbilityAccess::selection( [ $request, $status, $find, $inspect, $propose, $publish ] );
	$html = render( $session );
	verify( str_contains( $html, 'Temporary access requests' ) && str_contains( tool_row( $html, $request ), 'Granted' ) && str_contains( tool_row( $html, $find ), 'Requires an assignment' ), 'Requests do not grant any content.' );
	$scope = [ 'id' => 'assignment', 'site' => home_url(), 'user' => 7, 'uuid' => $uuid, 'request' => 'request', 'once' => true, 'revoked' => false, 'expires' => time() + 600, 'ids' => [ 1802 ], 'mode' => 'propose', 'names' => [ $find, $inspect, $propose ] ];
	$html = render( $session );
	verify( str_contains( $html, 'after one proposal' ) && str_contains( tool_row( $html, $request ), 'already has an assignment' ), 'One proposal and no further requests.' );
	verify( ! str_contains( $html, 'remove tools marked' ) && str_contains( tool_row( $html, $publish ), 'Blocked' ), 'Advice respects the actual scope.' );
	$proposal = [ 'state' => 'pending' ];
	$html = render( $session );
	verify( str_contains( tool_row( $html, $propose ), 'Content access has ended' ) && str_contains( tool_row( $html, $status ), 'Granted' ), 'A consumed proposal leaves status only.' );
	$scope['expires'] = time() - 10;
	verify( str_contains( tool_row( render( $session ), $status ), 'assignment expired' ), 'Expiry also blocks status.' );
	// Exercise all three access editors without contacting WordPress or running a tool.
	unset( $scope, $proposal );
	$baseline = new ReflectionMethod( Settings::class, 'access_baseline' );
	$adapter = new ReflectionMethod( Settings::class, 'adapter_state' );
	$common = [ 'adapter_complete' => 'yes', 'adapter_pass' => array_keys( AdapterLimits::inventory( false, true ) ) ];
	$role_save = $common + [
		'role' => 'editor', 'abilities' => [ $find, $inspect ], '_wpnonce' => wp_hash( 'itcabmc_role_policy_editor' ),
		'baseline' => ( new ReflectionMethod( Settings::class, 'role_baseline' ) )->invoke( null, 'editor' ),
	];
	submit( [ 'baseline' => 'stale' ] + $role_save, 409, [ Settings::class, 'save_role_policy' ] );
	submit( $role_save, 302, [ Settings::class, 'save_role_policy' ] );
	$user_save = $common + [
		'user_id' => '7', 'policy' => 'override', 'abilities' => [ $find ], '_wpnonce' => wp_hash( 'itcabmc_user_policy_7' ),
		'baseline' => $baseline->invoke( null, 7, AbilityAccess::defaults( 'editor' ), null, null, $adapter->invoke( null, new WP_User() ) ),
	];
	submit( [ 'baseline' => 'stale' ] + $user_save, 409, [ Settings::class, 'save_user_policy' ] );
	submit( $user_save, 302, [ Settings::class, 'save_user_policy' ] );
	$connection_save = [
		'user_id' => '7', 'connection' => $uuid, 'connection_policy' => 'custom', '_wpnonce' => wp_hash( 'itcabmc_' . $uuid ),
		'scope_revision' => WorkQueue::revision( 7, $uuid ),
		'baseline' => $baseline->invoke( null, 7, AbilityAccess::user_policy( 7 ), AbilityAccess::connection_mode( 7, $uuid ), AbilityAccess::unscoped_abilities( 7, $uuid ) ),
	];
	submit( [ 'baseline' => 'stale' ] + $connection_save, 409, [ Settings::class, 'save' ] );
	submit( $connection_save, 302, [ Settings::class, 'save' ] );
	$events = Activity::entries();
	verify( [ 'guided_access', 'role_access', 'user_access', 'connection_access' ] === array_column( $events, 'event' ), 'Log confirmed saves only.' );
	verify( [ 7, 0, 7, 7 ] === array_column( $events, 'user' ) && ! str_contains( wp_json_encode( $events ), $find ), 'Log the affected person without tool selections.' );
	$options[ Activity::SETTINGS ] = [ 'log' => false ];
	$user_save['policy'] = 'inherit';
	$user_save['baseline'] = $baseline->invoke( null, 7, AbilityAccess::defaults( 'editor' ), [ $find ], null, $adapter->invoke( null, new WP_User() ) );
	submit( $user_save, 302, [ Settings::class, 'save_user_policy' ] );
	verify( null === AbilityAccess::user_override( 7 ) && Activity::entries() === $events, 'Restoring defaults respects disabled activity logging.' );
	echo "Guided setup and permission simulator checks passed.\n";
}
