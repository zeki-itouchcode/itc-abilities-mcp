<?php
/** Offline registration checks, site comparison and acknowledgement with synthetic metadata. */
declare(strict_types=1);

namespace WP\MCP\Abilities {
	final class McpAbilityExposure {
		public static function is_public( \WP_Ability $ability ): bool {
			$meta = $ability->get_meta();
			return (bool) ( $meta['mcp']['public'] ?? $meta['public'] ?? false );
		}
	}
}

namespace {
	use ItouchCode\AbilitiesMcp\{AbilityContract, AbilityWatch, DraftAbilities};

	require __DIR__ . '/completion-guard.php';

	foreach ( [ 'content-change', 'draft-abilities', 'permission-hint', 'editorial-scope', 'connection-policy', 'adapter-limits', 'adapter-screen', 'request', 'admin', 'ability-contract', 'ability-watch' ] as $part ) {
		require dirname( __DIR__ ) . '/includes/class-' . $part . '.php';
	}

	// Simulate core before and after the declaration API became available.
	final class WP_Role {
		public function has_cap( string $name ): bool { return 'edit_posts' === $name; }
	}
	class WP_Ability {
		private $execute_callback;
		private $permission_callback;
		public function __construct( private string $name, public array $args = [] ) {
			$this->execute_callback = $args['execute_callback'] ?? null;
			$this->permission_callback = $args['permission_callback'] ?? null;
		}
		public function get_name(): string { return $this->name; }
		public function get_meta(): array { return $this->args['meta'] ?? []; }
		public function get_output_schema(): array { return $this->args['output_schema'] ?? []; }
		public function get_input_schema(): array { return $this->args['input_schema'] ?? []; }
		public function execute(): never { throw new RuntimeException( 'Unexpected execution' ); }
		public function check_permissions(): never { throw new RuntimeException( 'Unexpected provider check' ); }
	}
	final class DeclaredAbility extends WP_Ability {
		public function get_required_capabilities(): array { return $this->args['required_capabilities'] ?? []; }
	}
	final class WP_Abilities_Registry {
		public function register( string $name, array $args ): void { $GLOBALS['tools'][ $name ] = new WP_Ability( $name, $args ); }
	}
	function wp_get_abilities() { return $GLOBALS['tools']; }
	function get_post_type_object( $type ) { return (object) [ 'cap' => (object) [ 'create_posts' => 'post' === $type ? 'edit_posts' : 'edit_pages' ], 'labels' => (object) [ 'singular_name' => $type ] ]; }
	function add_action( $hook, $callback ) { $GLOBALS['hooks'][ $hook ] = $callback; }
	function current_user_can( $cap ) { return 'manage_options' === $cap && $GLOBALS['admin']; }
	function wp_is_recovery_mode() { return $GLOBALS['recovery'] ?? false; }
	function is_multisite() { return true; }
	function ms_is_switched() { return $GLOBALS['switched'] ?? false; }
	function get_current_blog_id() { return $GLOBALS['site']; }
	function get_current_screen() { return (object) [ 'id' => $GLOBALS['screen'] ]; }
	function get_option( $key ) { return $GLOBALS['options'][ get_current_blog_id() ][ $key ] ?? false; }
	function add_option( $key, $value, $unused, $autoload ) {
		return false === get_option( $key ) && update_option( $key, $value, $autoload );
	}
	function update_option( $key, $value, $autoload ) {
		verify( 'itcabmc_ability_watch_v1' === $key && false === $autoload, 'Only non-autoloaded monitor storage can change.' );
		if ( ! empty( $GLOBALS['fail'] ) ) { return false; }
		$GLOBALS['options'][ get_current_blog_id() ][ $key ] = $value;
		return true;
	}
	function admin_url( $path ) { return 'https://test.invalid/wp-admin/' . $path; }
	function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
	function wp_nonce_field( $action, $field, $referer ) { $GLOBALS['nonce'] = hash( 'sha256', $action ); }
	function wp_verify_nonce( $nonce, $action ) { return $nonce === hash( 'sha256', $action ); }
	function wp_safe_redirect( $url ) { throw new RuntimeException( $url, 302 ); }
	function wp_die( $message, $title, $args ) { throw new RuntimeException( $message, $args['response'] ); }
	function wp_json_encode( $data ) { return json_encode( $data ); }
	function wp_unslash( $s ) { return $s; }
	function sanitize_text_field( $s ) { return trim( $s ); }
	function __( $s, $domain ) { return $s; }
	function _n( $one, $many, $number, $domain ) { return 1 === $number ? $one : $many; }
	function number_format_i18n( $number ) { return (string) $number; }
	function esc_url( $s ) { return esc_html( $s ); }
	function esc_html( $s ) { return htmlspecialchars( $s ); }
	function esc_html__( $s, $domain ) { return esc_html( $s ); }
	function esc_html_e( $s, $domain ) { echo esc_html( $s ); }
	function submit_button( $text ) { echo esc_html( $text ); }

	function verify( $ok, $why ) { if ( ! $ok ) { throw new RuntimeException( $why ); } }
	function view( $method = 'render' ) {
		ob_start();
		AbilityWatch::$method();
		return ob_get_clean();
	}
	function submit( $nonce, $expected, $method = 'POST' ) {
		$_SERVER['REQUEST_METHOD'] = $method;
		$_POST = [ 'itcabmc_watch_nonce' => $nonce, 'abilities' => [ 'untrusted' ] ];
		try {
			AbilityWatch::review();
			throw new RuntimeException( 'Missing response' );
		} catch ( RuntimeException $e ) {
			verify( $expected === $e->getCode(), 'Unexpected response ' . $e->getMessage() );
		} finally {
			$_SERVER['REQUEST_METHOD'] = 'GET';
		}
	}

	$_SERVER['REQUEST_METHOD'] = 'GET';
	$site = 1;
	$screen = 'plugins';
	$admin = false;
	$options = [];
	AbilityWatch::register();
	verify( [ 'admin_notices', 'admin_post_itcabmc_review_abilities' ] === array_keys( $hooks ), 'No background jobs or public endpoints.' );
	DraftAbilities::abilities( new WP_Abilities_Registry() );
	$draft = 'itcabmc-content/create-draft-post';
	$builtIn = AbilityContract::inspect( $tools[ $draft ] );
	verify( 1 === AbilityContract::VERSION && $builtIn['itc_eligible'] && $builtIn['adapter_public'], 'Reviewed tool can have both routes.' );
	verify( null === $builtIn['required_capabilities'], 'Older WordPress lacks the native declaration API.' );
	$contributor = new WP_Role();
	$postHint = \ItouchCode\AbilitiesMcp\PermissionHint::describe( $tools[ $draft ], $contributor );
	$pageHint = \ItouchCode\AbilitiesMcp\PermissionHint::describe( $tools['itcabmc-content/create-draft-page'], $contributor );
	verify( ! $postHint['missing'] && str_contains( $postHint['message'], 'edit_posts' ), 'Older WordPress reads the declared post requirement from metadata.' );
	verify( $pageHint['missing'] && str_contains( $pageHint['message'], 'edit_pages' ), 'Older WordPress still warns a Contributor about page drafts.' );
	verify( '' === \ItouchCode\AbilitiesMcp\PermissionHint::describe( $tools['itcabmc-content/edit-draft-post'], $contributor )['message'], 'No inference for an undeclared ability.' );

	$plugin = 'sample/search';
	$item = new DeclaredAbility( $plugin, [
		'meta' => [ 'public' => true, 'annotations' => [ 'readonly' => true ], 'private' => 'PRIVATE-VALUE' ],
		'required_capabilities' => [ 'read', 'edit_posts', 'read' ],
		'label' => 'PRIVATE-LABEL',
		'input_schema' => [ 'type' => 'object', 'default' => 'PRIVATE-DEFAULT' ],
	] );
	$tools[ $plugin ] = $item;
	$facts = AbilityContract::inspect( $item );
	verify( $facts['adapter_public'] && ! $facts['itc_eligible'] && null === $facts['mcp_public'], 'Inherited exposure cannot grant ITC access.' );
	verify( [ 'edit_posts', 'read' ] === $facts['required_capabilities'] && null === $facts['destructive'], 'Canonical caps and unknown effects.' );
	verify( [ 'declare_mcp_public', 'declare_destructive', 'declare_idempotent', 'close_input_object', 'declare_output_type' ] === AbilityContract::issues( $item ), 'Checklist flags incomplete declarations.' );
	$invalid = new DeclaredAbility( 'sample/broken', [
		'meta' => [ 'mcp' => [ 'type' => 'unknown', 'public' => 'false' ], 'annotations' => [ 'readonly' => true, 'destructive' => true ] ],
		'required_capabilities' => [ 'read', '<PRIVATE-VALUE>' ],
	] );
	verify( null === AbilityContract::inspect( $invalid )['required_capabilities'] && null === AbilityContract::inspect( $invalid )['mcp_public'], 'Discard malformed declarations.' );
	verify( in_array( 'conflicting_effects', AbilityContract::issues( $invalid ), true ) && in_array( 'expected_tool', AbilityContract::issues( $invalid ), true ), 'Contradictory claims and unknown types.' );

	verify( '' === view() && '' === view( 'notice' ) && ! $options, 'No disclosures or writes for non-admins.' );
	$admin = true;
	$fail = true;
	verify( str_contains( view(), 'unavailable' ) && ! $options, 'A failed first save is visible.' );
	$fail = false;
	verify( '' === view( 'notice' ) && ! empty( $options[1] ), 'First Plugins visit establishes a quiet baseline.' );
	$before = $options;
	verify( ! str_contains( json_encode( $before ), 'PRIVATE' ), 'Labels, metadata and defaults excluded from storage.' );
	$tools = array_reverse( $tools );
	$item->args['required_capabilities'] = [ 'edit_posts', 'read' ];
	$item->args['label'] = 'Vertaling';
	verify( '' === view( 'notice' ) && str_contains( view(), 'No changes' ), 'No noise from translation, capability order or registration order.' );
	$tools[ 'sample/new' ] = new WP_Ability( 'sample/new' );
	unset( $tools[ $draft ] );
	$item->args['required_capabilities'] = [ 'edit_pages' ];
	$item->args['meta']['mcp'] = [ 'public' => false ];
	$item->args['meta']['annotations']['readonly'] = false;
	$screen = 'profile';
	verify( '' === view( 'notice' ), 'Stay quiet on unrelated admin screens.' );
	$screen = 'dashboard';
	verify( str_contains( view( 'notice' ), '3 WordPress abilities' ), 'Changed, added and removed each count once.' );
	$html = strip_tags( view() );
	foreach ( [ 'Added sample/new', 'Removed ' . $draft, 'Changed ' . $plugin, 'edit_posts, read → edit_pages', 'Default Adapter public flag Yes → No', 'Read only Yes → No', 'Eligible for ITC sign-in No' ] as $expected ) {
		verify( str_contains( $html, $expected ), $expected );
	}
	verify( ! str_contains( $html, 'PRIVATE' ) && $before === $options, 'Reading changes never clears or stores them.' );
	$original = $nonce;
	$admin = false;
	submit( $original, 403 );
	$admin = true;
	submit( $original, 403, 'GET' );
	submit( '', 409 );
	$switched = true;
	submit( $original, 409 );
	$switched = false;
	$recovery = true;
	verify( str_contains( view(), 'unavailable' ) && '' === view( 'notice' ), 'Recovery mode preserves the baseline.' );
	$recovery = false;
	$saved = $tools;
	$tools = [];
	verify( str_contains( view(), 'unavailable' ) && '' === view( 'notice' ), 'No removals on an empty registry.' );
	$tools = $saved;
	$tools[] = new WP_Ability( 'sample/<malformed>' );
	verify( str_contains( view(), 'unavailable' ), 'Ignore a failed scan.' );
	$tools = $saved;
	$item->args['meta']['annotations']['destructive'] = true;
	submit( $original, 409 );
	view();
	$fail = true;
	submit( $nonce, 500 );
	$fail = false;
	verify( $options === $before, 'Denied, stale and failed acknowledgements leave the baseline intact.' );
	$site = 2;
	$options[2] = $options[1];
	submit( $nonce, 409 );
	$site = 1;
	submit( $nonce, 302 );
	verify( '' === view( 'notice' ) && $options[2] === $before[1] && ! str_contains( json_encode( $options ), 'untrusted' ), 'Only live declarations saved on this site.' );
	submit( $nonce, 409 );
	$checks_finished = true;
	echo "PASS Ability comparison, role isolation, site-bound review and read-only developer contract.\n";
}
