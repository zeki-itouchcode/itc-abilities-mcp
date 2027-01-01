<?php
/** WP-CLI only, run under a rollback guard on the test site or staging shop. */
use ItouchCode\AbilitiesMcp\{Admin, Settings, AbilityAccess, AdapterLimits, AdapterScreen, ConnectionPolicy, PermissionHint, Readiness};
use WP\MCP\Core\McpAdapter;

$disposable = defined( 'WP_CLI' ) && WP_CLI && defined( 'WP_HTTP_BLOCK_EXTERNAL' ) && WP_HTTP_BLOCK_EXTERNAL &&
	defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON && 'local' === wp_get_environment_type() &&
	'https://pilot.invalid' === home_url() && is_file( ABSPATH . '.itc-lab' ) && is_file( ABSPATH . '.itc-limits-test' );
if ( ! defined( 'WP_CLI' ) || ! current_user_can( 'manage_options' ) || ( ! $disposable && ( ! defined( 'ITCABMC_TRANSACTION_TEST' ) || ! in_array( home_url(), array( 'https://test.apps.itouchcode.be', 'https://shop-staging.apps.itouchcode.be' ), true ) ) ) ) {
	throw new RuntimeException( 'Isolated test administrator required.' );
}
$assert = static function ( $ok, $label ) {
	if ( ! $ok ) {
		throw new RuntimeException( 'Failed: ' . $label );
	}
	echo "PASS $label\n";
};
rest_get_server();
$server = McpAdapter::instance()->get_server( AdapterLimits::SERVER );
$assert( $server && ! Readiness::adapter_problem(), 'Verified Adapter and default server' );
$uid = get_current_user_id();
$wc = defined( 'WC_VERSION' );
$first = 'itcabmc-content/create-draft-page';
$second = 'itcabmc-content/edit-draft-page';
$inventory = AdapterLimits::tools();
$assert( isset( $inventory[ $first ], $inventory[ $second ] ), 'Tools discovered' );
ob_start();
AdapterScreen::render();
$_GET['role']='editor'; Settings::render_role_access();
$html = ob_get_clean();
$assert( str_contains( $html, $first ) && str_contains( $html, 'name="_wpnonce"' ), 'Settings inventory and nonce' );
$assert( str_contains( $html, rest_url( 'mcp/' . AdapterLimits::SERVER ) ), 'Role panel uses the registered site endpoint' );
$assert( ! str_contains( $html, '<code>' . rest_url( 'mcp' ) . '</code>' ), 'REST namespace is not a connection' );
if ( $wc && isset( rest_get_server()->get_routes()['/woocommerce/mcp'] ) ) {
	$assert( str_contains( $html, rest_url( 'woocommerce/mcp' ) ) && str_contains( $html, 'ITC does not control them' ), 'Other routes clearly separated' );
}
$subscriber = get_role( 'subscriber' );
$admin = wp_get_current_user();
$tool = wp_get_ability( $first );
foreach ( array_unique( array( $first, $second, 'itcabmc-content/create-draft-post', 'itcabmc-content/create-draft-page' ) ) as $name ) {
	$registered = wp_get_ability( $name );
	if ( is_callable( array( $registered, 'get_required_capabilities' ) ) && $registered->get_required_capabilities() ) {
		continue;
	}
	$hint = PermissionHint::describe( $registered, $subscriber );
	$assert( ! $hint['missing'] && '' === $hint['message'], 'No inferred permission for ' . $name );
	$assert( ! str_contains( $html, 'itcabmc-hint-' . hash( 'sha256', $name ) ), 'No empty description for ' . $name );
}
if ( method_exists( $tool, 'get_required_capabilities' ) ) {
	$fixture = new WP_Ability( 'itcabmc-test/declared', array(
		'label' => 'Declared',
		'description' => 'No execution during settings display.',
		'category' => 'itcabmc-content',
		'required_capabilities' => array( 'read', 'edit_pages' ),
		'permission_callback' => static function () { throw new RuntimeException( 'Unexpected permission callback' ); },
		'execute_callback' => static function () { throw new RuntimeException( 'Unexpected execution' ); },
	) );
	$hint = PermissionHint::describe( $fixture, $subscriber );
	$assert( $hint['missing'] && str_contains( $hint['message'], 'edit_pages' ) && ! str_contains( $hint['message'], 'read' ), 'Only missing declared requirements flagged' );
	$assert( ! PermissionHint::describe( $fixture, $admin )['missing'], 'Minimum capabilities satisfied without executing callbacks' );
}
$exec = 'mcp-adapter-execute-ability';
$info = 'mcp-adapter-get-ability-info';
$discover = 'mcp-adapter-discover-abilities';
$schema = \WP\McpSchema\Schemas::create()->forVersion( '2025-11-25' );
$context = new \WP\MCP\Core\McpRequestContext( $schema, new stdClass(), null, 'http' );
$handler = new \WP\MCP\Handlers\Tools\ToolsHandler( $server );
$call = static function ( $tool, $args ) use ( $handler, $schema, $context ) {
	$request = $schema->fromArray( \WP\McpSchema\Record\CallToolRequest::class, array(
		'id' => 1, 'jsonrpc' => '2.0',
		'method' => 'tools/call',
		'params' => array( 'name' => $tool, 'arguments' => (object) $args ),
	) );
	$result = $handler->call_tool( $request, $context );
	if ( ! empty( $result['isError'] ) || isset( $result['error'] ) ) {
		return new WP_Error( 'tool_denied' );
	}
	return json_decode( wp_json_encode( $result['structuredContent'] ?? null ), true ) ?? json_decode( $result['content'][0]['text'] ?? '{}', true );
};

$save = static function ( $id, $tools, $options = array() ) use ( $assert ) {
	$_GET = array( 'adapter_role' => 'administrator', 'adapter_user' => (string) $id );
	ob_start();
	AdapterScreen::render();
	$html = ob_get_clean();
	preg_match( '/name="_wpnonce" value="([^"]+)"/', $html, $matches );
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_POST = $_GET + $options + array( 'complete' => 'yes', '_wpnonce' => $matches[1] );
	foreach ( $tools as $name ) {
		$_POST[ 'tool_' . hash( 'sha256', $name ) ] = '1';
	}
	$_REQUEST = $_POST;
	$redirect = static function ( $url ) {
		throw new RuntimeException( str_contains( $url, 'saved=1' ) ? 'saved' : 'failed' );
	};
	add_filter( 'wp_redirect', $redirect, -9999 );
	try {
		AdapterScreen::save();
	} catch ( RuntimeException $e ) {
		$assert( 'saved' === $e->getMessage(), 'Admin form verified and redirected' );
	} finally {
		remove_filter( 'wp_redirect', $redirect, -9999 );
	}
};
$assert( ! AdapterLimits::active(), 'Existing default server unchanged before opt-in' );
$submit = static function ( $data, $callback ) use ( $assert ) {
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_REQUEST = $_POST = $data;
	$redirect = static function ( $url ) {
		throw new RuntimeException( str_contains( $url, 'saved=1' ) ? 'saved' : 'failed' );
	};
	add_filter( 'wp_redirect', $redirect, -9999 );
	try {
		$callback();
	} catch ( RuntimeException $e ) {
		$assert( 'saved' === $e->getMessage(), 'Saved policy' );
	} finally {
		remove_filter( 'wp_redirect', $redirect, -9999 );
	}
};
$set_blocks = static function ( $blocks, $role = 'administrator' ) use ( $submit, $uid ) {
	$_GET = array( 'role' => $role );
	ob_start();
	if ( $role ) {
		Settings::render_role_access();
	} else {
		( new ReflectionMethod( Settings::class, 'render_user_policy' ) )->invoke( null, wp_get_current_user() );
	}
	$markup = ob_get_clean();
	preg_match( '/name="baseline" value="([^"]+)"/', $markup, $matches );
	$data = array( 'adapter_complete' => 'yes', 'baseline' => $matches[1], 'adapter_pass' => array_diff( array_keys( AdapterLimits::inventory( false, true ) ), $blocks ?? array() ) );
	if ( $role ) {
		$submit( $data + array( 'role' => $role, 'abilities' => AbilityAccess::defaults( $role ), '_wpnonce' => wp_create_nonce( 'itcabmc_role_policy_' . $role ) ), array( Settings::class, 'save_role_policy' ) );
	} else {
		$submit( $data + array( 'user_id' => (string) $uid, 'policy' => null === $blocks ? 'inherit' : 'override', '_wpnonce' => wp_create_nonce( 'itcabmc_user_policy_' . $uid ) ), array( Settings::class, 'save_user_policy' ) );
	}
};
$target = $wc ? 'woocommerce/orders-query' : $first;
$assert( ! AdapterLimits::blocked(), 'No inherited role blocks on clean install' );
$before = array_column( $call( $discover, array() )['abilities'], 'name' );
$sorted = $before;
sort( $sorted );
$assert( $sorted === array_keys( AdapterLimits::inventory( false ) ), 'Role inventory matches Adapter discovery' );
foreach ( array( 'core/get-site-info', 'itc-forms/list-templates' ) as $candidate ) {
	if ( ! in_array( $candidate, $before, true ) && ! isset( AdapterLimits::inventory( false, true )[ $candidate ] ) ) {
		continue;
	}
	$assert( ! ConnectionPolicy::eligible( wp_get_ability( $candidate ) ), 'Not an ITC OAuth grant: ' . $candidate );
	$set_blocks( array( $candidate ) );
	$assert( in_array( $candidate, AdapterLimits::blocked(), true ), 'Saved restriction for ' . $candidate );
	$assert( ! in_array( $candidate, array_column( $call( $discover, array() )['abilities'], 'name' ), true ), 'Blocked tool absent from discovery' );
	$assert( is_wp_error( AdapterLimits::check( array( 'ability_name' => $candidate ), $exec, null, $server ) ), 'Blocked before provider execution' );
	$set_blocks( array() );
}
$assert( in_array( $target, $before, true ), 'Target initially discoverable' );
$set_blocks( array( $target ), 'editor' );
$assert( ! AdapterLimits::blocked() && $before === array_column( $call( $discover, array() )['abilities'], 'name' ), 'Blocking editor leaves administrator unaffected' );
$subject = clone wp_get_current_user();
$subject->roles = array( 'editor', 'administrator' );
$assert( in_array( $target, AdapterLimits::blocked( $subject ), true ), 'Block wins across roles' );
$set_blocks( array(), 'editor' );
$set_blocks( array( $target ) );
ob_start();
Settings::render_role_access();
$reloaded = ob_get_clean();
$assert( 1 === preg_match( '/name="adapter_pass\[\]" value="' . preg_quote( $target, '/' ) . '"(?![^>]*checked)/', $reloaded ), 'Saved block shown on reload' );
$set_blocks( array(), '' );
$assert( in_array( $target, AdapterLimits::blocked(), true ), 'Personal selection cannot override role' );
$set_blocks( null, '' );
$request = new WP_REST_Request( 'POST', '/mcp/' . AdapterLimits::SERVER );
$request->set_body( wp_json_encode( array( 'method' => 'tools/call', 'params' => array( 'name' => $exec, 'arguments' => array( 'ability_name' => $target ) ) ) ) );
$assert( is_wp_error( AdapterLimits::screen( null, array(), $request ) ), 'Role block stops default REST tool call' );
$earlier = new WP_Error( 'provider_denied' );
$assert( $earlier === AdapterLimits::check( $earlier, $exec, null, $server ), 'Existing denials preserved' );
$after = array_column( $call( $discover, array() )['abilities'], 'name' );
$assert( array_values( array_diff( $before, array( $target ) ) ) === $after, 'Only the chosen action disappears' );
$assert( is_wp_error( $call( $info, array( 'ability_name' => $target ) ) ), 'Role block prevents inspection' );
$assert( is_wp_error( AdapterLimits::check( array( 'ability_name' => $target ), $exec, null, $server ) ), 'Role block stops execution before provider' );
$set_blocks( array() );
$assert( $before === array_column( $call( $discover, array() )['abilities'], 'name' ), 'Removing block restores original catalog only' );
$set_blocks( array( $target ), '' );
$assert( is_wp_error( $call( $info, array( 'ability_name' => $target ) ) ), 'Personal block prevents inspection' );
ob_start();
( new ReflectionMethod( Settings::class, 'render_user_policy' ) )->invoke( null, wp_get_current_user() );
$assert( str_contains( ob_get_clean(), 'clears this person’s tool blocks' ), 'Restoring role defaults explains the removal of personal Adapter blocks' );
$set_blocks( null, '' );
$assert( ! AdapterLimits::blocked(), 'Restored role inheritance' );
if ( $wc ) {
	ob_start();
	Admin::render_settings();
	$settings = ob_get_clean();
	$assert( str_contains( $settings, 'value="woocommerce"' ), 'WooCommerce provider control in Settings' );
	$assert( str_contains( $settings, 'What can these tools do?' ) && str_contains( $settings, esc_html( wp_get_ability( $target )->get_description() ) ), 'Provider descriptions available in Settings' );
	$assert( ! str_contains( $settings, 'subject to Adapter permissions' ), 'No ambiguous provider status' );
	$hint = PermissionHint::describe( wp_get_ability( $target ), get_role( 'administrator' ) );
	$assert( str_contains( $reloaded, $hint['message'] ? esc_html( $hint['message'] ) : 'WordPress does not list the required permissions' ), 'Role explains declared minimums or unavailable metadata' );
	foreach ( array( 'block', 'restore' ) as $intent ) {
		$submit( array( 'provider' => 'woocommerce', 'intent' => $intent, 'itcabmc_nonce_woocommerce' => wp_create_nonce( 'itcabmc_provider_' . $intent . '_woocommerce' ) ), array( Admin::class, 'save_provider' ) );
		$assert( ( 'block' === $intent ) === is_wp_error( $call( $info, array( 'ability_name' => $target ) ) ), 'Provider change enforced: ' . $intent );
		$assert( ! ConnectionPolicy::eligible( wp_get_ability( $target ) ), 'No OAuth expansion' );
	}
}
$save( 0, array( $first, $second ), array( 'enable' => '1' ) );
$assert( AdapterLimits::active(), 'Limits activated by explicit save' );
$set_blocks( array( $first ) );
$assert( is_wp_error( $call( $info, array( 'ability_name' => $first ) ) ), 'Role block wins over role selection' );
$set_blocks( array() );
$assert( count( $call( $discover, array() )['abilities'] ) === 2, 'Filtered real Adapter catalog' );
$assert( is_wp_error( $call( $info, array( 'ability_name' => $wc ? 'woocommerce/orders-query' : 'itcabmc-content/publish-page' ) ) ), 'Adapter refuses unlisted inspection' );
$assert( ! is_wp_error( $call( $info, array( 'ability_name' => $first ) ) ), 'Permitted inspection' );
$blocked = $wc ? array( 'orders-query', 'order-add-note', 'order-notes-query', 'order-update-status', 'product-create', 'product-update', 'product-delete', 'products-query' ) : array( 'publish-page' );
if ( $wc ) {
	$unreviewed = array_map( static fn( $slug ) => 'woocommerce/' . $slug, $blocked );
	$save( 0, array_merge( array( $first, $second ), $unreviewed ) );
	$assert( ! array_intersect( $unreviewed, AdapterLimits::role( 'administrator' ) ), 'Settings discard unreviewed selections' );
	update_option( AdapterLimits::role_key( 'administrator' ), array_merge( array( $first, $second ), $unreviewed ) );
	$assert( count( $call( $discover, array() )['abilities'] ) === 2, 'Stale selections cannot expand discovery' );
}
foreach ( $blocked as $slug ) {
	$name = ( $wc ? 'woocommerce/' : 'itcabmc-content/' ) . $slug;
	$assert( wp_has_ability( $name ), 'Provider registered ' . $name );
	if ( $wc ) {
		$assert( ! isset( $inventory[ $name ] ) && str_contains( $html, $name ) && ! ConnectionPolicy::eligible( wp_get_ability( $name ) ), 'Visible for blocking only, excluded from OAuth ' . $name );
	}
	foreach ( array( $info, $exec ) as $tool ) {
		$args = array( 'ability_name' => $name );
		$request = new WP_REST_Request( 'POST', '/mcp/' . AdapterLimits::SERVER );
		$request->set_body( wp_json_encode( array( 'method' => 'tools/call', 'params' => array( 'name' => $tool, 'arguments' => $args ) ) ) );
		$assert( is_wp_error( AdapterLimits::screen( null, array(), $request ) ) && is_wp_error( AdapterLimits::check( $args, $tool, null, $server ) ), 'Denied before provider ' . $tool . ' ' . $name );
	}
}
$create_page = $first;
$edit_page = $second;
$page = $call( $exec, array( 'ability_name' => $create_page, 'parameters' => array( 'title' => 'ITC isolated policy page', 'content' => 'Test content' ) ) );
$assert( ! is_wp_error( $page ) && ! empty( $page['data']['id'] ), 'Create draft page under reviewed policy' );
$page_id = $page['data']['id'];
$change = array( 'ability_name' => $edit_page, 'parameters' => array( 'id' => $page_id, 'title' => 'ITC isolated policy page edited' ) );
$preview = $call( $exec, $change );
$assert( ! is_wp_error( $preview ) && ! empty( $preview['data']['version'] ), 'Preview page edit' );
$change['parameters']['apply_version'] = $preview['data']['version'];
$applied = $call( $exec, $change );
$assert( ! is_wp_error( $applied ) && get_the_title( $page_id ) === $change['parameters']['title'] && 'draft' === get_post_status( $page_id ), 'Save page edit without publishing' );
$save( 0, array( $first, $second ) );
$save( $uid, array( $first, 'itcabmc-content/publish-page' ) );
$assert( array( $first ) === AdapterLimits::allowed( wp_get_current_user() ), 'Personal limits cannot add role permissions' );
$save( $uid, array() );
$assert( array() === AdapterLimits::allowed( wp_get_current_user() ), 'Empty personal selection blocks all' );
$save( $uid, array(), array( 'mode' => 'inherit' ) );
$assert( 2 === count( AdapterLimits::allowed( wp_get_current_user() ) ), 'Remove personal limit' );
$save( 0, array() );
$assert( array() === $call( $discover, array() )['abilities'], 'Role revocation applied immediately' );
$save( 0, array(), array( 'disable' => '1' ) );
$assert( ! AdapterLimits::active(), 'Explicit rollback to Adapter defaults' );
update_option( AdapterLimits::OPTION, '1' );
wp_set_current_user( 0 );
$assert( is_wp_error( AdapterLimits::check( array(), $discover, null, $server ) ), 'Anonymous discovery denied' );
