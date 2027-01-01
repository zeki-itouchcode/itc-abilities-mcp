<?php
/** Disposable WP CLI only. Refuses real hosts and non-isolated installs. */
use ItouchCode\AbilitiesMcp\{WorkQueue as Q, WorkTools, WorkAdmin, AbilityAccess as A, ConnectionPolicy as C, ClientRegistry, AccountAccess, ProviderChecks};
use ItouchCode\AbilitiesMcp\Activity;
use WPMedia\MCP\OAuth\Auth\{JWT, SecretManager};
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! defined( 'WP_HTTP_BLOCK_EXTERNAL' ) || ! WP_HTTP_BLOCK_EXTERNAL || ! defined( 'DISABLE_WP_CRON' ) || ! DISABLE_WP_CRON || 'https://pilot.invalid' !== home_url() || 'local' !== wp_get_environment_type() || ! is_file( ABSPATH . '.itc-lab' ) ) {
	throw new RuntimeException( 'Use a disposable local lab' );
}
function expect_work( $condition, $name ) {
	if ( ! $condition || is_wp_error( $condition ) ) {
		throw new RuntimeException( $name . ' failed' . ( is_wp_error( $condition ) ? ' ' . $condition->get_error_message() : '' ) );
	}
	echo "PASS $name\n";
}
wp_set_current_user( 1 );
$author = wp_insert_user(
	array(
		'user_login' => 'test-' . wp_generate_password( 9, false ),
		'user_pass'  => wp_generate_password( 40 ),
		'role'       => 'editor',
	)
);
expect_work( is_int( $author ), 'WordPress editor' );
$client = ClientRegistry::site_client_id( 'mcp-remote' );
$app    = WP_Application_Passwords::create_new_application_password(
	$author,
	array(
		'name'   => 'QA',
		'app_id' => ClientRegistry::application_id( $client ),
	)
);
expect_work( ! is_wp_error( $app ), 'Connection created' );
$uuid = $app[1]['uuid'];
unset( $app );
AccountAccess::record_session( $author, $uuid, AccountAccess::authorization_state( $author ) );
$grant = array_merge( WorkTools::names(), array( 'itcabmc-content/create-draft-post', 'itcabmc-content/publish-post' ) );
A::save_user_override( $author, $grant );
update_user_meta( $author, C::grant_key( $uuid ), A::selection( $grant ) );
expect_work( A::connection_abilities( $author, $uuid ) === array_slice( $grant, -2 ), 'No assignment grants by default' );
$initial     = '<!-- wp:paragraph --><p>Visit our studio for the summer workshop. Research &amp; Development. €49</p><!-- /wp:paragraph -->';
$post        = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Workshop',
		'post_content' => $initial,
		'post_author'  => $author,
	)
);
$outside     = wp_insert_post(
	array(
		'post_title'   => 'Private scope test',
		'post_content' => 'never visible',
		'post_status'  => 'draft',
		'post_author'  => $author,
	)
);
$bind        = static function ( $mode = 'propose' ) use ( $post, $author, $uuid ) {
	wp_set_current_user( 1 );
	$scope = Q::assign( $author, $uuid, array( $post ), $mode, 60, "summer workshop\nResearch & Development", 'Clarify the introduction', true );
	expect_work( $scope, 'Assignment created' );
	wp_set_current_user( $author );
	return $scope;
};
$adminSubmit = static function ( array $form ) {
	$before                    = array( $_POST, $_REQUEST, $_SERVER['REQUEST_METHOD'] ?? 'GET' );
	$_POST                     = $_REQUEST = $form + array( '_wpnonce' => wp_create_nonce( 'itcabmc_work' ) );
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$stop                      = static function ( $url ) {
		throw new RuntimeException( 'redirected' );
	};
	add_filter( 'wp_redirect', $stop, -100 );
	try {
		WorkAdmin::submit();
	} catch ( RuntimeException $e ) {
		if ( 'redirected' !== $e->getMessage() ) {
			throw $e;
		}
	} finally {
		remove_filter( 'wp_redirect', $stop, -100 );
		[$_POST, $_REQUEST, $_SERVER['REQUEST_METHOD']] = $before;}
};
$adminSubmit(
	array(
		'operation'  => 'assign',
		'mode'       => 'inspect',
		'connection' => $author . ':' . $uuid,
		'items'      => '',
		'pick'       => array( (string) $post ),
		'brief'      => 'Check this page',
		'duration'   => '30',
		'confirm'    => '1',
	)
);
expect_work( Q::scope( $author, $uuid )['ids'] === array( $post ), 'Admin form and selected content' );
$scope = $bind();
$token = JWT::encode(
	array(
		'iss'         => home_url(),
		'aud'         => C::endpoint(),
		'sub'         => (string) $author,
		'app_pass_id' => $uuid,
		'client_id'   => $client,
		'scope'       => 'mcp',
		'iat'         => time(),
		'exp'         => time() + 1800,
	),
	SecretManager::get_secret()
);
$req   = new WP_REST_Request( 'POST', '/mcp/' . C::SERVER );
$req->set_header( 'Authorization', 'Bearer ' . $token );
$req->set_body( '{}' );
$run = static fn( $name, $input )=>wp_get_ability( 'itc-work/' . $name )->execute( $input );
expect_work( is_wp_error( $run( 'find', array( 'query' => '' ) ) ), 'A direct call outside the authenticated connection is denied' );
C::capture_request( null, array(), $req );
expect_work( A::connection_abilities( $author, $uuid ) === WorkTools::names(), 'Scope blocks direct writes and publication' );
expect_work( is_wp_error( $run( 'inspect', array( 'id' => $outside ) ) ), 'Unassigned post denied' );
$found = $run( 'find', array( 'query' => 'studio' ) );
expect_work( ! is_wp_error( $found ) && array( $post ) === array_column( $found['items'], 'id' ), 'Only assigned matches are discoverable' );
$inspect = $run( 'inspect', array( 'id' => $post ) );
expect_work( isset( $inspect['blocks'][0]['path'] ), 'Assigned block and version read' );
expect_work( isset( $run( 'analyze', array( 'id' => $post ) )['issues'] ), 'Content diagnostics' );
$input    = array(
	'id'          => $post,
	'path'        => '0',
	'version'     => $inspect['version'],
	'find'        => 'Visit our studio',
	'replacement' => 'Come to our studio',
);
$proposal = static fn()=> $run( 'propose', $input );
foreach ( array( 'summer workshop', 'Research', '€49' ) as $term ) {
	expect_work( is_wp_error( $run( 'propose', array_replace( $input, array( 'find' => $term ) ) ) ), 'Protected value ' . $term );
}
$inspectProviders = $run( 'integrations', array( 'id' => $post ) );
expect_work( isset( $inspectProviders['checks']['media'] ) && ! isset( $inspectProviders['checks']['forms'] ), 'No ungranted template or order data' );
if ( defined( 'WC_VERSION' ) ) {
	expect_work( isset( $inspectProviders['checks']['woocommerce'] ), 'WooCommerce integration' );
}
if ( class_exists( ItouchCode\Forms\FormTemplates::class ) ) {
	wp_set_current_user( 1 );
	$catalog = ProviderChecks::inspect( get_post( $post ) );
	expect_work( ! empty( $catalog['checks']['forms']['starters'][0]['key'] ), 'ITC Forms 0.16.3 approved templates' );
	wp_set_current_user( $author );
}
update_post_meta( $post, '_elementor_edit_mode', 'builder' );
expect_work( ! $run( 'inspect', array( 'id' => $post ) )['blocks'][0]['editable'] && is_wp_error( $proposal() ), 'Builder content read-only' );
delete_post_meta( $post, '_elementor_edit_mode' );
$cart = get_option( 'woocommerce_cart_page_id' );
update_option( 'woocommerce_cart_page_id', $post );
expect_work( is_wp_error( $proposal() ), 'Protected WooCommerce page' );
update_option( 'woocommerce_cart_page_id', $cart );
$row = $proposal();
expect_work( $row, 'Create pending proposal' );
expect_work( $row === $proposal() && get_post( $post )->post_content === $initial, 'Idempotent replay, no page writes' );
$key = $row['proposal'];
expect_work( is_wp_error( $run( 'propose', array_replace( $input, array( 'replacement' => 'Try our studio' ) ) ) ) && $row === $proposal(), 'Second proposal never replaces original' );
$summary = WorkAdmin::summary();
expect_work( $summary['active'] > 0 && $summary['pending'] > 0 && $summary['nextExpiry'] > time() && ! str_contains( json_encode( $summary ), $uuid ) && ! str_contains( json_encode( $summary ), 'studio' ), 'Aggregate site summary' );
expect_work( is_wp_error( Q::decide( $key, 'approve' ) ), 'Connected Editor cannot approve' );
wp_set_current_user( 1 );
ob_start();
WorkAdmin::render();
$screen = ob_get_clean();
expect_work( str_contains( $screen, 'Approve and update live page' ) && str_contains( $screen, 'Come to our studio' ), 'Human diff and explicit live action' );
if ( isset( $args[0] ) && $args[0] === 'preview' ) {
	file_put_contents( ABSPATH . '../review.html', $screen );
}
Activity::record( $author, 'Local test', 'itc-work/propose', 'done' );
$events = Activity::entries();
expect_work( end( $events )['outcome'] === 'proposed', 'Proposal is not logged as an applied edit' );
$adminSubmit(
	array(
		'operation'      => 'approve',
		'key'            => $key,
		'proposal_nonce' => wp_create_nonce( 'itcabmc_decide_' . $key ),
	)
);
expect_work( get_post( $post )->post_content !== $initial, 'Admin approval form' );
expect_work( get_post( $post )->post_content === str_replace( $input['find'], $input['replacement'], $initial ) && 'publish' === get_post_status( $post ), 'Saved bytes and status' );
expect_work( is_wp_error( Q::decide( $key, 'approve' ) ), 'No approval replay' );
expect_work( Q::decide( $key, 'undo' ), 'Restore matching result' );
expect_work( $initial === get_post( $post )->post_content, 'Exact rollback' );
$make    = static function () use ( $post, $run, $input, $bind ) {
	$scope = $bind();
	$p     = $run( 'propose', array_replace( $input, array( 'version' => Q::version( get_post( $post ) ) ) ) );
	expect_work( $p, 'New proposal' );
	wp_set_current_user( 1 );
	return array( $scope, $p['proposal'] );
};
[$s, $k] = $make();
expect_work( Q::decide( $k, 'reject' ) && is_wp_error( Q::decide( $k, 'approve' ) ), 'Rejection is terminal' );
[$s, $k] = $make();
expect_work( Q::revoke( $s ) && is_wp_error( Q::decide( $k, 'approve' ) ) && ! A::connection_abilities( $author, $uuid ), 'Revocation blocks access and saved approval' );
[$s, $k]      = $make();
$s['expires'] = time() - 1;
$keyMethod    = new ReflectionMethod( Q::class, 'key' );
update_option( $keyMethod->invoke( null, $author, $uuid ), $s, false );
expect_work( ! A::connection_abilities( $author, $uuid ) && is_wp_error( Q::decide( $k, 'approve' ) ), 'No expiry fallback to broader permission' );
$bind( 'inspect' );
expect_work( is_wp_error( $proposal() ) && ! $run( 'inspect', array( 'id' => $post ) )['blocks'][0]['editable'], 'Read-only assignment blocks proposal' );
[$s, $k] = $make();
A::save_user_override( $author, array() );
expect_work( is_wp_error( Q::decide( $k, 'approve' ) ), 'Revoked personal policy blocks outstanding approval' );
A::save_user_override( $author, $grant );
[$s, $k] = $make();
wp_update_post(
	array(
		'ID'         => $post,
		'post_title' => 'Concurrent edit',
	)
);
expect_work( is_wp_error( Q::decide( $k, 'approve' ) ), 'Stale approval refused' );
[$s, $k] = $make();
expect_work( Q::decide( $k, 'approve' ), 'Apply fresh proposal' );
wp_update_post(
	array(
		'ID'           => $post,
		'post_content' => 'Human change',
	)
);
expect_work( is_wp_error( Q::decide( $k, 'undo' ) ) && get_post( $post )->post_content === 'Human change', 'Undo cannot overwrite later edits' );
expect_work( user_can( $author, 'publish_pages' ), 'Human Editor capabilities unchanged' );
WP_Application_Passwords::delete_application_password( $author, $uuid );
expect_work( ! C::connection( $author, $uuid ), 'Session deleted' );

$old = array();
for ( $i = 0;$i < 55;$i++ ) {
	$id = hash( 'sha256', 'old-' . $i );
	add_option(
		'itcabmc_change_' . $id,
		array(
			'id' => $id,
			'at' => time() - 31 * DAY_IN_SECONDS,
		),
		'',
		false
	);
	$old[] = $id;
}
Q::purge();
expect_work( ! array_intersect( $old, array_column( iterator_to_array( Q::records() ), 'id' ) ), 'Remove old snapshots across batches' );
