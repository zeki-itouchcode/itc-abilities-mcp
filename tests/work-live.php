<?php
/** Disposable WP CLI only. Refuses real hosts and non-isolated installs. */
use ItouchCode\AbilitiesMcp\{WorkQueue as Q, WorkTools, WorkAdmin, AbilityAccess as A, ConnectionPolicy as C, ClientRegistry, AccountAccess, ProviderChecks};
use ItouchCode\AbilitiesMcp\{Activity, AccessCheck, AccessRequests, ProtectionPolicy};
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
		'display_name' => 'Workshop Editor',
		'role'       => 'editor',
	)
);
expect_work( is_int( $author ), 'WordPress editor' );
$client = ClientRegistry::site_client_id( 'mcp-remote' );
$app    = WP_Application_Passwords::create_new_application_password(
	$author,
	array(
		'name'   => 'Demo assistant',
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
$initial .= '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="/book">Book</a></div><!-- /wp:button --></div><!-- /wp:buttons -->';
$initial .= '<!-- wp:shortcode -->[contact-form-7 id="5"]<!-- /wp:shortcode -->';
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
	$scope = Q::assign( $author, $uuid, array( $post ), $mode, 60, "summer workshop\nResearch & Development", 'Clarify the introduction', true, Q::revision( $author, $uuid ) );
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
wp_set_current_user( $author );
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
expect_work( is_wp_error( $run( 'request-access', array( 'id' => $post, 'mode' => 'propose', 'reason' => 'test' ) ) ), 'Permission to request is opt-in' );
$ask = array( 'id' => $post, 'mode' => 'propose', 'reason' => 'Clarify the introduction' );
$withRequests = array_merge( $grant, WorkTools::requests() );
A::save_user_override( $author, $withRequests );
update_user_meta( $author, C::grant_key( $uuid ), A::selection( $withRequests ) );
$requested = $run( 'request-access', $ask );
expect_work( $requested, 'Submit request' );
$receipt = array( 'request' => $requested['request'] );
expect_work( $requested === $receipt + array( 'state' => 'pending' ) && $requested === $run( 'request-access', $ask ), 'Request deduplicates without returning content' );
expect_work( is_wp_error( $run( 'request-access', array_replace( $ask, array( 'id' => $outside ) ) ) ) && is_wp_error( $run( 'request-status', array( 'request' => wp_generate_uuid4() ) ) ), 'Cannot displace an open request or guess another receipt' );
expect_work( is_wp_error( AccessRequests::decide( $requested['request'], 'allow' ) ) && ! AccessCheck::begin( $author, $uuid ), 'Editor cannot grant access or initiate a verification' );
wp_set_current_user( 1 );
ob_start();
AccessCheck::button( $author, $uuid );
$form = ob_get_clean();
expect_work( str_contains( $form, 'itcabmc_person=%23' . $author ) && str_contains( $form, 'itcabmc_session=' . wp_hash( $uuid ) ), 'Simulator selects the exact account and connection' );
$pendingRequest = Q::records( false, true )->current();
expect_work( $pendingRequest['id'] === $requested['request'] && 'expired' === AccessRequests::state( array_replace( $pendingRequest, array( 'at' => time() - DAY_IN_SECONDS ) ) ), 'Untouched requests expire after a day' );
$oldRevision = Q::revision( $author, $uuid );
if ( ( $args[0] ?? '' ) === 'preview' ) {
	ob_start();
	WorkAdmin::render();
	$accessScreen = ob_get_clean();
	expect_work( str_contains( $accessScreen, 'Approve once' ) && str_contains( $accessScreen, 'Approve for 30 minutes' ) && str_contains( $accessScreen, 'Decline' ), 'Admin request controls' );
	file_put_contents( ABSPATH . '../request.html', $accessScreen );
}
$timed = ( $args[0] ?? '' ) === 'timed';
$beforeDecision = time();
$adminSubmit( array( 'operation' => $timed ? 'allow' : 'once', 'key' => $requested['request'], 'request_nonce' => wp_create_nonce( 'itcabmc_request_' . $requested['request'] ) ) );
expect_work( is_wp_error( AccessRequests::decide( $requested['request'], 'allow' ) ) && is_wp_error( Q::assign( $author, $uuid, array( $outside ), 'inspect', 60, '', 'Obsolete form', false, $oldRevision ) ), 'Repeated approval and stale form refused' );
expect_work( is_wp_error( Q::save_grant( $author, $uuid, A::selection( array() ), $oldRevision ) ), 'Permission form must match current assignment under lock' );
expect_work( is_wp_error( Q::save_grant( $author, $uuid, A::selection( $grant ) ) ) && is_wp_error( Q::save_grant( $author, $uuid, A::FOLLOW_POLICY ) ), 'Old permission forms cannot restore direct actions' );
wp_set_current_user( $author );
if ( $timed ) {
	$status = $run( 'request-status', $receipt );
	$expiry = strtotime( $status['expires'] );
	expect_work( ! $status['once'] && 'approved' === $status['state'] && $expiry >= $beforeDecision + 1800 && $expiry <= time() + 1800, 'Timed approval starts at the human decision and lasts 30 minutes' );
	expect_work( $run( 'inspect', array( 'id' => $post ) ), 'Timed approval permits the selected page' );
	expect_work( is_wp_error( $run( 'inspect', array( 'id' => $outside ) ) ) && get_post( $post )->post_content === $initial, 'Timed approval excludes the other page and makes no edit' );
	wp_set_current_user( 1 );
	expect_work( Q::revoke( Q::scope( $author, $uuid ) ), 'Revoke the timed assignment' );
	wp_set_current_user( $author );
	expect_work( is_wp_error( $run( 'inspect', array( 'id' => $post ) ) ), 'Revocation ends the 30-minute grant early' );
	return;
}
expect_work( $run( 'request-status', $receipt )['once'] && ! $run( 'request-status', $receipt )['consumed'] && is_wp_error( $run( 'inspect', array( 'id' => $outside ) ) ) && is_wp_error( $run( 'analyze', array( 'id' => $post ) ) ), 'Only approved tools on one item' );
$once = array( 'id' => $post, 'path' => '0', 'version' => $run( 'inspect', array( 'id' => $post ) )['version'], 'find' => 'Visit our studio for the summer workshop.', 'replacement' => 'Join our summer workshop at the studio.' );
$bad = $run( 'propose', array_replace( $once, array( 'replacement' => 'Book for €50.' ) ) );
expect_work( is_wp_error( $bad ) && 'revise' === $bad->get_error_data()['action'] && false === $bad->get_error_data()['saved_to_page'] && ! $run( 'request-status', $receipt )['consumed'] && get_post( $post )->post_content === $initial, 'Invalid price requests correction without using the grant or changing the page' );
$first = $run( 'propose', $once );
expect_work( $first, 'Submit one suggestion' );
expect_work( strtotime( $first['review_until'] ) === Q::scope( $author, $uuid )['expires'] + DAY_IN_SECONDS, 'The receipt shows an independent review deadline' );
expect_work( 1 === $first['checks']['links'] && 1 === $first['checks']['buttons'] && 1 === $first['checks']['shortcodes'], 'Proposal reports protected sources' );
expect_work( $run( 'request-status', $receipt )['consumed'] && is_wp_error( $run( 'inspect', array( 'id' => $post ) ) ) && is_wp_error( $run( 'propose', $once ) ), 'One proposal closes content access' );
wp_set_current_user( 1 );
if ( ( $args[0] ?? '' ) === 'preview' ) {
	ob_start();
	WorkAdmin::render();
	file_put_contents( ABSPATH . '../proposal.html', ob_get_clean() );
}
$originalPolicy = ProtectionPolicy::current();
update_option( ProtectionPolicy::OPTION, 'damaged' );
expect_work( is_wp_error( Q::decide( $first['proposal'], 'approve' ) ) && $initial === get_post( $post )->post_content, 'Unreadable policy pauses edits' );
update_option( ProtectionPolicy::OPTION, $originalPolicy );
update_post_meta( $post, '_edit_lock', time() . ':' . $author );
expect_work( is_wp_error( Q::decide( $first['proposal'], 'approve' ) ) && $initial === get_post( $post )->post_content, 'Do not overwrite a colleague editing this post' );
delete_post_meta( $post, '_edit_lock' );
update_option( ProtectionPolicy::OPTION, array_replace( $originalPolicy, array( 'blocks' => array( 'core/paragraph' ) ) ) );
expect_work( is_wp_error( Q::decide( $first['proposal'], 'approve' ) ) && $initial === get_post( $post )->post_content && ! WorkAdmin::summary()['pending'], 'Changed site policy stops a pending approval' );
update_option( ProtectionPolicy::OPTION, $originalPolicy );
expect_work( Q::decide( $first['proposal'], 'approve' ), 'Human can still review the single suggestion' );
if ( ( $args[0] ?? '' ) === 'preview' ) {
	ob_start();
	WorkAdmin::render();
	file_put_contents( ABSPATH . '../approved.html', ob_get_clean() );
}
$approvedContent = str_replace( $once['find'], $once['replacement'], $initial );
update_option( ProtectionPolicy::OPTION, array_replace( $originalPolicy, array( 'terms' => array( 'Join our summer workshop' ) ) ) );
expect_work( is_wp_error( Q::decide( $first['proposal'], 'undo' ) ) && $approvedContent === get_post( $post )->post_content, 'Approval preserved CTA and form, new wording rule blocks undo' );
update_option( ProtectionPolicy::OPTION, $originalPolicy );
expect_work( Q::decide( $first['proposal'], 'undo' ), 'One-time suggestion is reversible' );
$adminSubmit(
	array(
		'operation'  => 'assign',
		'mode'       => 'inspect',
		'connection' => $author . ':' . $uuid . ':' . Q::revision( $author, $uuid ),
		'items'      => '',
		'pick'       => array( (string) $post ),
		'brief'      => 'Check this page',
		'duration'   => '30',
		'confirm'    => '1',
	)
);
expect_work( Q::scope( $author, $uuid )['ids'] === array( $post ), 'Admin form and selected content' );
$prior = Q::revision( $author, $uuid );
$typo = Q::assign( $author, $uuid, array( $post ), 'propose', 60, 'sumemr workshop', 'Check this page', false, $prior );
expect_work( is_wp_error( $typo ) && 'missing_phrase' === $typo->get_error_code() && $prior === Q::revision( $author, $uuid ), 'Flag an unmatched phrase without replacing the assignment' );
$search = static function ( $title, $valid_nonce = true ) {
	$before = array( $_POST, $_REQUEST, $_SERVER['REQUEST_METHOD'] ?? 'GET' );
	$_POST = $_REQUEST = array( '_ajax_nonce' => $valid_nonce ? wp_create_nonce( 'itcabmc_find_items' ) : 'invalid', 'title' => $title );
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$handler = static fn () => static function ( $message ) {
		throw new RuntimeException( 'ajax_stop_' . $message );
	};
	add_filter( 'wp_doing_ajax', '__return_true' );
	add_filter( 'wp_die_ajax_handler', $handler, PHP_INT_MAX );
	ob_start();
	try {
		do_action( 'wp_ajax_itcabmc_find_items' );
		throw new RuntimeException( 'Missing search response' );
	} catch ( RuntimeException $e ) {
		if ( ! str_starts_with( $e->getMessage(), 'ajax_stop_' ) ) {
			throw $e;
		}
		$result = json_decode( ob_get_contents(), true );
	} finally {
		ob_end_clean();
		remove_filter( 'wp_die_ajax_handler', $handler, PHP_INT_MAX );
		remove_filter( 'wp_doing_ajax', '__return_true' );
		[$_POST, $_REQUEST, $_SERVER['REQUEST_METHOD']] = $before;
	}
	return $result;
};
$matches = $search( 'Workshop' )['data'];
expect_work( in_array( $post, array_column( $matches, 'id' ), true ) && ! in_array( $outside, array_column( $matches, 'id' ), true ) && array( 'id', 'label' ) === array_keys( $matches[0] ), 'Find a page by title without returning its content' );
expect_work( null === $search( 'Workshop', false ), 'Search refuses a stale nonce' );
wp_set_current_user( $author );
expect_work( array( 'success' => false ) === $search( 'Workshop' ), 'An editor cannot search the admin picker' );
wp_set_current_user( 1 );
$scope = $bind();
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
expect_work( $row === $run( 'propose', array_reverse( $input, true ) ), 'Property order does not change a retry' );
$key = $row['proposal'];
if ( ( $args[0] ?? '' ) === 'seed' ) {
	wp_set_current_user( 1 );
	$second = WP_Application_Passwords::create_new_application_password( $author, array( 'name' => 'Inherited', 'app_id' => ClientRegistry::application_id( $client ) ) );
	$other = $second[1]['uuid'];
	unset( $second );
	AccountAccess::record_session( $author, $other, AccountAccess::authorization_state( $author ) );
	update_user_meta( $author, C::grant_key( $other ), A::FOLLOW_POLICY );
	expect_work( in_array( 'itcabmc-content/publish-post', A::connection_abilities( $author, $other ), true ), 'Second connection inherits publishing before assignment' );
	expect_work( Q::assign( $author, $other, array( $post ), 'inspect', 5, '', 'Inherited case' ), 'Restrict inherited connection' );
	update_option( 'itc_lab_race', compact( 'key', 'author', 'uuid', 'post', 'initial', 'other' ), false );
	return;
}
expect_work( is_wp_error( $run( 'propose', array_replace( $input, array( 'replacement' => 'Try our studio' ) ) ) ) && $row === $proposal(), 'Second proposal never replaces original' );
$summary = WorkAdmin::summary();
expect_work( $summary['active'] > 0 && $summary['pending'] > 0 && $summary['nextExpiry'] > time() && ! str_contains( json_encode( $summary ), $uuid ) && ! str_contains( json_encode( $summary ), 'studio' ), 'Aggregate site summary' );
expect_work( is_wp_error( Q::decide( $key, 'approve' ) ), 'Connected Editor cannot approve' );
wp_set_current_user( 1 );
ob_start();
WorkAdmin::render();
$screen = ob_get_clean();
expect_work( str_contains( $screen, 'Approve and update live page' ) && str_contains( $screen, 'Come to our studio' ), 'Human diff and explicit live action' );
expect_work( str_contains( $screen, 'Review before' ) && str_contains( $screen, wp_date( 'j M Y, H:i T', $scope['review_until'] ) ) && str_contains( $screen, 'Search by title' ), 'Show the local deadline and title search' );
ob_start();
WorkAdmin::notice();
expect_work( str_contains( ob_get_clean(), '#itc-review' ), 'Overview links to actionable suggestions' );
if ( isset( $args[0] ) && $args[0] === 'preview' ) {
	file_put_contents( ABSPATH . '../review.html', $screen );
}
$block = static fn( $new, $old ) => $old;
$priorActivity = Activity::entries();
add_filter( 'pre_update_option_itcabmc_change_' . $key, $block, 10, 2 );
expect_work( is_wp_error( Q::decide( $key, 'approve' ) ) && get_post( $post )->post_content === $initial && 'pending' === get_option( 'itcabmc_change_' . $key )['state'], 'Failed receipt rolls back the edit' );
remove_filter( 'pre_update_option_itcabmc_change_' . $key, $block );
expect_work( $priorActivity === Activity::entries(), 'Rolled-back approval does not log success' );
$lost = static function ( $sql ) use ( &$lost ) {
	if ( 'COMMIT' === $sql ) {
		global $wpdb;
		remove_filter( 'query', $lost );
		$wpdb->query( 'COMMIT' );
		return '';
	}
	return $sql;
};
add_filter( 'query', $lost );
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
expect_work( false === has_filter( 'query', $lost ) && get_post( $post )->post_content !== $initial, 'Admin reconciles a missed commit response' );
expect_work( get_post( $post )->post_content === str_replace( $input['find'], $input['replacement'], $initial ) && 'publish' === get_post_status( $post ), 'Saved bytes and status' );
expect_work( is_wp_error( Q::decide( $key, 'approve' ) ), 'No approval replay' );
expect_work( true === Q::decide( $key, 'undo' ), 'Restore matching result' );
$changes = array_slice( Activity::entries(), count( $events ) );
expect_work( 2 === count( $changes ) && [ 'work_approve', 'work_undo' ] === array_column( $changes, 'event' ), 'Exactly one activity entry per confirmed decision, including after a lost response' );
foreach ( $changes as $change ) {
	expect_work( $change['user'] === $author && $change['post'] === $post && 1 === $change['actor'] && ! array_diff( array_keys( $change ), [ 'time', 'user', 'actor', 'post', 'event', 'outcome' ] ), 'Only reviewer, account, item and event metadata enter Activity' );
}
expect_work( $initial === get_post( $post )->post_content, 'Exact rollback' );
$make    = static function () use ( $post, $run, $input, $bind ) {
	$scope = $bind();
	$p     = $run( 'propose', array_replace( $input, array( 'version' => Q::version( get_post( $post ) ) ) ) );
	expect_work( $p, 'New proposal' );
	wp_set_current_user( 1 );
	return array( $scope, $p['proposal'] );
};
$baseline = WorkAdmin::summary()['pending'];
if ( is_multisite() ) {
	$reviewer = wp_insert_user(
		array( 'user_login' => wp_generate_uuid4(), 'role' => 'administrator', 'user_pass' => wp_generate_password( 40 ) )
	);
	expect_work( is_int( $reviewer ) && ! is_super_admin( $reviewer ), 'Create a site-only administrator' );
	wp_update_post( array( 'ID' => $post, 'post_title' => 'Workshop & details' ) );
	expect_work( 'Workshop & details' === get_post( $post )->post_title, 'Original raw ampersand from the network administrator' );
	[$s, $k] = $make();
	wp_set_current_user( $reviewer );
	expect_work( ! current_user_can( 'unfiltered_html' ) && true === Q::decide( $k, 'approve' ), 'Site-only administrator approves a suggestion with an ampersand title' );
	expect_work( 'Workshop &amp; details' === get_post( $post )->post_title && true === Q::decide( $k, 'undo' ) && $initial === get_post( $post )->post_content, 'Site-only administrator can undo while preserving native title encoding' );
	wp_set_current_user( 1 );
	$embedded = $initial . '<!-- wp:html --><iframe src="/test"></iframe><!-- /wp:html -->';
	wp_update_post( array( 'ID' => $post, 'post_content' => $embedded ) );
	[$s, $k] = $make();
	wp_set_current_user( $reviewer );
	$blocked = Q::decide( $k, 'approve' );
	expect_work( is_wp_error( $blocked ) && 'filtered_content' === $blocked->get_error_code() && get_post( $post )->post_content === $embedded, 'Site-only approval refuses a lossy iframe save' );
	wp_set_current_user( 1 );
	expect_work( Q::decide( $k, 'approve' ), 'Network administrator can approve without removing the iframe' );
	wp_set_current_user( $reviewer );
	$blocked = Q::decide( $k, 'undo' );
	expect_work( is_wp_error( $blocked ) && 'filtered_content' === $blocked->get_error_code() && str_contains( get_post( $post )->post_content, '<iframe' ), 'Site-only undo refuses a lossy iframe save' );
	wp_set_current_user( 1 );
	wp_update_post( array( 'ID' => $post, 'post_content' => $initial ) );
}
[$unused, $oldKey] = $make();
[$s, $k] = $make();
expect_work( $baseline + 1 === WorkAdmin::summary()['pending'] && is_wp_error( Q::decide( $oldKey, 'approve' ) ), 'Superseded proposals leave the active inbox' );
expect_work( true === Q::decide( $k, 'reject' ) && is_wp_error( Q::decide( $k, 'approve' ) ), 'Rejection is terminal' );
$events = Activity::entries();
$last = end( $events );
expect_work( 'work_reject' === $last['event'] && $author === $last['user'] && $post === $last['post'], 'Rejected item and affected account are identifiable without proposal content' );
[$s, $k] = $make();
expect_work( Q::revoke( $s ) && is_wp_error( Q::decide( $k, 'approve' ) ) && ! A::connection_abilities( $author, $uuid ), 'Revocation blocks access and saved approval' );
[$s, $k]      = $make();
$s['expires'] = time() - 1;
$keyMethod    = new ReflectionMethod( Q::class, 'key' );
update_option( $keyMethod->invoke( null, $author, $uuid ), $s, false );
expect_work( ! A::connection_abilities( $author, $uuid ) && is_wp_error( Q::decide( $k, 'approve' ) ), 'No expiry fallback to broader permission' );
// Represent an on-time submission, then move both stored times back without waiting.
$elapsed = static function ( $legacy = false, $late = false ) use ( $make, $keyMethod, $author, $uuid ) {
	[$job, $id] = $make();
	$job['expires'] = time() - ( $late ? DAY_IN_SECONDS + 1 : 60 );
	$job['review_until'] = $job['expires'] + DAY_IN_SECONDS;
	if ( $legacy ) {
		unset( $job['review_until'] );
	}
	$record = get_option( 'itcabmc_change_' . $id );
	$record['at'] = $job['expires'] - 60;
	update_option( 'itcabmc_change_' . $id, $record, false );
	update_option( $keyMethod->invoke( null, $author, $uuid ), $job, false );
	Q::purge();
	return array( $job, $id );
};
[$s, $k] = $elapsed();
wp_set_current_user( $author );
expect_work( ! A::connection_abilities( $author, $uuid ) && is_wp_error( $run( 'inspect', array( 'id' => $post ) ) ) && is_wp_error( $run( 'propose', $input ) ), 'Extra review time never extends assistant access' );
wp_set_current_user( 1 );
expect_work( WorkAdmin::summary()['pending'] > 0 && true === Q::decide( $k, 'approve' ) && true === Q::decide( $k, 'undo' ), 'Administrator can approve and undo an on-time submission after assistant expiry and cleanup' );
[$s, $k] = $elapsed();
expect_work( Q::revoke( $s ) && is_wp_error( Q::decide( $k, 'approve' ) ), 'Ending the assignment cancels the human review window' );
[$s, $k] = $elapsed( true );
expect_work( is_wp_error( Q::decide( $k, 'approve' ) ), 'Previously granted assignments keep the old deadline' );
[$s, $k] = $elapsed( false, true );
expect_work( is_wp_error( Q::decide( $k, 'approve' ) ) && ! empty( get_option( 'itcabmc_change_' . $k )['after'] ), 'Final expiry prevents approval and keeps history' );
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
wp_update_post( array( 'ID' => $post, 'post_content' => $initial ) );
[$s, $k] = $elapsed();
WP_Application_Passwords::delete_application_password( $author, $uuid );
expect_work( ! C::connection( $author, $uuid ), 'Session deleted' );
expect_work( is_wp_error( Q::decide( $k, 'approve' ) ) && $initial === get_post( $post )->post_content, 'Disconnect cancels pending approval during the extra day' );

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
