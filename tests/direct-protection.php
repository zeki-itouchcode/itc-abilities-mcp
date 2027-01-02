<?php
/** Disposable WordPress only. Run with tests/direct-protection.sh. */

use ItouchCode\AbilitiesMcp\{AbilityAccess, AccountAccess, AdapterLimits, ClientRegistry, ConnectionPolicy, ContentChange, DraftAbilities, EditorialActivity, ProtectionPolicy};
use WPMedia\MCP\OAuth\Auth\{JWT, SecretManager};
use WP\MCP\Core\{McpAdapter, McpRequestContext};
use WP\MCP\Handlers\Tools\ToolsHandler;
use WP\McpSchema\{Schemas, Record\CallToolRequest};

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! WP_HTTP_BLOCK_EXTERNAL || ! DISABLE_WP_CRON || 'https://pilot.invalid' !== home_url() ||
	'local' !== wp_get_environment_type() || ! is_file( ABSPATH . '.itc-lab' ) || ! is_file( ABSPATH . '.itc-direct-test' ) ) {
	throw new RuntimeException( 'Disposable local WordPress required.' );
}

$check = static function ( $ok, string $test ): void {
	if ( ! $ok || is_wp_error( $ok ) ) {
		throw new RuntimeException( $test . ( is_wp_error( $ok ) ? ' ' . $ok->get_error_code() : '' ) );
	}
	echo "PASS $test\n";
};
$original_policy = get_option( ProtectionPolicy::OPTION, null );
$policy = static function ( bool $review, array $terms = array(), array $blocks = array() ): void {
	update_option( ProtectionPolicy::OPTION, array( 'review' => $review, 'store' => 'unchanged', 'terms' => $terms, 'blocks' => $blocks ), false );
};
$editor = wp_insert_user( array( 'user_login' => wp_generate_uuid4(), 'role' => 'editor', 'user_pass' => wp_generate_password( 40 ) ) );
$check( is_int( $editor ), 'Synthetic Editor' );
wp_set_current_user( $editor );
// Seed a synthetic session on the disposable site. No browser authorization or HTTP traffic.
$client = ClientRegistry::site_client_id( 'mcp-remote' );
$app = WP_Application_Passwords::create_new_application_password(
	$editor,
	array( 'name' => 'Lab', 'app_id' => ClientRegistry::application_id( $client ) )
);
$check( $app, 'Synthetic ITC connection' );
$uuid = $app[1]['uuid'];
unset( $app );
AccountAccess::record_session( $editor, $uuid, AccountAccess::authorization_state( $editor ) );
$grants = array();
foreach ( array( 'post', 'page' ) as $type ) {
	foreach ( array( 'create-draft', 'edit-draft', 'edit-published', 'publish' ) as $action ) {
		$grants[] = DraftAbilities::name( $action, $type );
	}
}
AbilityAccess::save_user_override( $editor, $grants );
update_user_meta( $editor, ConnectionPolicy::grant_key( $uuid ), AbilityAccess::selection( $grants ) );
$request = new WP_REST_Request( 'POST', '/mcp/' . ConnectionPolicy::SERVER );
$request->set_header( 'Authorization', 'Bearer ' . JWT::encode( array(
	'iss' => home_url(), 'aud' => ConnectionPolicy::endpoint(), 'sub' => (string) $editor, 'app_pass_id' => $uuid,
	'client_id' => $client, 'scope' => 'mcp', 'iat' => time(), 'exp' => time() + 1800,
), SecretManager::get_secret() ) );
$request->set_body( '{}' );
ConnectionPolicy::capture_request( null, array(), $request );
$check( $uuid === ConnectionPolicy::authenticated_connection_id(), 'ITC account and connection bound to the local request' );

rest_get_server();
$schema  = Schemas::create()->forVersion( '2025-11-25' );
$context = new McpRequestContext( $schema, new stdClass(), null, 'http' );
$call = static function ( string $server, string $tool, array $args = array() ) use ( $schema, $context ): ?array {
	$handler = new ToolsHandler( McpAdapter::instance()->get_server( $server ) );
	$request = $schema->fromArray( CallToolRequest::class, array(
		'id' => 1, 'jsonrpc' => '2.0', 'method' => 'tools/call',
		'params' => array( 'name' => $tool, 'arguments' => (object) $args ),
	) );
	$result = $handler->call_tool( $request, $context );
	if ( ! empty( $result['isError'] ) || isset( $result['error'] ) ) {
		return $result;
	}
	return json_decode( wp_json_encode( $result['structuredContent'] ?? null ), true ) ?? json_decode( $result['content'][0]['text'] ?? '{}', true );
};
$execute = static function ( string $server, WP_Ability $ability, array $input ) use ( $call ): ?array {
	$args = array( 'ability_name' => $ability->get_name(), 'parameters' => $input );
	return $call( $server, 'mcp-adapter-execute-ability', $args );
};
$both = static function ( WP_Ability $ability, array $input, bool $allowed ) use ( $execute ): bool {
	foreach ( array( ConnectionPolicy::SERVER, AdapterLimits::SERVER ) as $server ) {
		$result = $execute( $server, $ability, $input );
		if ( $allowed ? empty( $result['success'] ) : empty( $result['isError'] ) && ! isset( $result['error'] ) ) {
			return false;
		}
	}
	return true;
};
foreach ( array( ConnectionPolicy::SERVER, AdapterLimits::SERVER ) as $server ) {
	$discover = static fn () => array_column( $call( $server, 'mcp-adapter-discover-abilities' )['abilities'], 'name' );
	$info = static fn () => $call( $server, 'mcp-adapter-get-ability-info', array( 'ability_name' => 'itcabmc-content/publish-page' ) );
	$policy( false );
	$check( ! array_diff( $grants, $discover() ) && ! empty( $info()['input_schema'] ), "$server shows all granted direct actions before review" );
	$policy( true );
	$visible = array_intersect( $grants, $discover() );
	$drafts = array_filter( $grants, static fn ( $name ) => str_contains( $name, '-draft-' ) );
	$refused = $info();
	$check( $visible === $drafts && ( ! empty( $refused['isError'] ) || isset( $refused['error'] ) ), "$server hides publish and live actions from both discovery and inspection" );
	$check( $grants === AbilityAccess::unscoped_abilities( $editor, $uuid ) && array_values( $drafts ) === AbilityAccess::connection_abilities( $editor, $uuid ), 'Review leaves original grants intact' );
	$policy( false );
	$check( ! array_diff( $grants, $discover() ), "$server restores original visibility when review is disabled" );
}
$invoke = static function ( WP_Ability $ability, array $input, string $hook, callable $filter ) {
	add_filter( $hook, $filter, 99, 2 );
	try {
		return $ability->execute( $input );
	} finally {
		remove_filter( $hook, $filter, 99 );
	}
};
$source = '<!-- wp:paragraph --><p>Visit our studio for €49. <a href="https://pilot.invalid/help">Details</a></p><!-- /wp:paragraph -->';

foreach ( array( 'post', 'page' ) as $type ) {
	$create = wp_get_ability( DraftAbilities::name( 'create-draft', $type ) );
	$edit   = wp_get_ability( DraftAbilities::name( 'edit-draft', $type ) );
	$live   = wp_get_ability( DraftAbilities::name( 'edit-published', $type ) );
	$publish = wp_get_ability( DraftAbilities::name( 'publish', $type ) );
	$policy( true );
	$input = array( 'title' => "L'atelier & craft €49", 'content' => $source );
	wp_set_current_user( 0 );
	$check( true !== $create->check_permissions() && is_wp_error( $create->execute( $input ) ), "$type creation requires native capabilities" );
	wp_set_current_user( $editor );
	$check( true === $create->check_permissions(), "$type creation capability check without a post ID" );
	foreach ( array( '<p>First entry</p>', "<p>Other text €49</p>\n<p>First entry</p>" ) as $html ) {
		$classic = $create->execute( array( 'title' => 'An ordinary draft', 'content' => $html ) );
		$check( $classic, "Create a $type with simple paragraph HTML" );
		$words = array( 'id' => $classic['id'], 'find' => 'First', 'replacement' => 'Second' );
		$preview = $edit->execute( $words );
		$check( $preview, "Preview a word change in a classic $type draft" );
		$check( $edit->execute( $words + array( 'apply_version' => $preview['version'] ) ), "Save a word change in a classic $type draft" );
		$check( str_replace( 'First', 'Second', $html ) === get_post( $classic['id'] )->post_content, "Preserve $type paragraph markup exactly" );
		if ( str_contains( $html, '€49' ) ) {
			$check( is_wp_error( $edit->execute( array( 'id' => $classic['id'], 'find' => '€49', 'replacement' => '€99' ) ) ), 'Price remains protected in simple HTML' );
		}
	}
	$created = $create->execute( $input );
	$check( $created, "Create a $type draft during mandatory review" );
	$id = $created['id'];
	$target = array( 'id' => $id );
	$draft = get_post( $id );
	$check( 'draft' === $draft->post_status && $editor === (int) $draft->post_author && $source === $draft->post_content, "$type draft ownership, status and source" );
	$change = $target + array( 'find' => 'Visit', 'replacement' => 'Explore' );
	$preview = $edit->execute( $change );
	$check( $preview, "Preview $type draft" );
	$check( 1 === $preview['protection']['links'] && $source === get_post( $id )->post_content, "$type preview reports links without saving" );
	$apply = $change + array( 'apply_version' => $preview['version'] );
	$policy( false, array( 'Visit our studio' ) );
	$check( is_wp_error( $edit->execute( $apply ) ), "New phrase policy prevents applying old $type preview" );
	$correction = $execute( ConnectionPolicy::SERVER, $edit, $apply );
	$check( ! empty( $correction['isError'] ) && str_starts_with( $correction['content'][0]['text'] ?? '', '[itc-correction:protected_terms]' ) &&
		! str_contains( wp_json_encode( $correction ), 'Visit our studio' ), "ITC returns a $type correction without the protected phrase" );
	$policy( false, array(), array( 'core/paragraph' ) );
	$check( is_wp_error( $edit->execute( $apply ) ), "New block policy prevents applying old $type preview" );
	$policy( false );
	$check( is_wp_error( $edit->execute( $target + array( 'title' => 'New offer €19' ) ) ), "$type title preserves price" );
	foreach ( array( '€49' => '€19', '/help' => '/sale', 'Details' => 'New label', 'Visit' => '<em>Visit</em>', 'Missing passage' => 'Change' ) as $find => $replacement ) {
		$failure = $edit->execute( $target + compact( 'find', 'replacement' ) );
		$check( is_wp_error( $failure ) && str_contains( $failure->get_error_message(), '[itc-correction:' ), "$type rejects change to $find without review" );
	}
	$title = $target + array( 'title' => 'Open studio €49' );
	$version = $edit->execute( $title )['version'];
	update_post_meta( $id, '_elementor_edit_mode', 'builder' );
	$check( is_wp_error( $edit->execute( $title + array( 'apply_version' => $version ) ) ) && is_wp_error( $publish->execute( $target ) ), "New builder restriction prevents title-only $type save and publication" );
	delete_post_meta( $id, '_elementor_edit_mode' );
	$policy( true );
	$check( $both( $edit, $change, true ), "Both MCP routes allow $type draft previews during mandatory review" );
	update_post_meta( $id, '_edit_lock', time() . ':1' );
	$locked = $edit->execute( $apply );
	$check( is_wp_error( $locked ) && 'content_locked' === $locked->get_error_code(), "Respect an active WordPress $type lock" );
	delete_post_meta( $id, '_edit_lock' );
	$check( $edit->execute( $apply ), "Permitted $type edit under review" );
	$check( is_wp_error( $edit->execute( $apply ) ), "Stale $type version refused" );
	$same = $target + array( 'title' => get_post( $id )->post_title );
	$same['apply_version'] = $edit->execute( $same )['version'];
	$check( is_wp_error( $edit->execute( $same ) ), "Unchanged $type title cannot trigger a save" );
	wp_update_post( array( 'ID' => $id, 'post_status' => 'pending' ) );
	$pending = $target + array( 'find' => 'Explore', 'replacement' => 'Join' );
	$pending['apply_version'] = $edit->execute( $pending )['version'];
	$check( 'pending' === $edit->execute( $pending )['status'] && 'pending' === get_post_status( $id ), "Permitted $type edit stays pending" );
	$policy( false );
	$publication = $publish->execute( $target );
	$check( $publication, "$type publication preview" );
	$check( $both( $publish, $target, true ), "Both MCP routes allow $type publication preview with review off" );
	$policy( true );
	$publish_input = $target + array( 'apply_version' => $publication['version'] );
	$check( current_user_can( get_post_type_object( $type )->cap->publish_posts ) && $both( $publish, $target, false ) &&
		is_wp_error( $publish->execute( $publish_input ) ) && is_wp_error( ( new ContentChange( $type, 'publish' ) )->execute( $publish_input ) ) &&
		'pending' === get_post_status( $id ), "Mandatory review stops $type publication while retaining WordPress rights" );
	$policy( false );
	$check( $publish->execute( $publish_input ), "Allow $type publication with normal WordPress slug generation" );
	$check( $both( $live, $title, true ), "Both MCP routes allow live $type preview with review off" );
	$preview = $live->execute( $title );
	$apply = $title + array( 'apply_version' => $preview['version'] );
	$policy( true );
	$check( $both( $live, $title, false ) && is_wp_error( $live->execute( $apply ) ) &&
		is_wp_error( ( new ContentChange( $type, 'edit-published' ) )->execute( $apply ) ), "Mandatory review stops live $type edits across direct routes" );
	$policy( false );
	$before = get_post( $id );
	foreach ( array( 'post_content', 'post_title', 'post_excerpt', 'post_name', 'post_status', 'post_author' ) as $field ) {
		$mutate = static function ( $data, $post ) use ( $id, $field ) {
			if ( (int) ( $post['ID'] ?? 0 ) === $id ) {
				$data[ $field ] = match ( $field ) {
					'post_status' => 'draft', 'post_author' => '1', default => 'unexpected',
				};
			}
			return $data;
		};
		EditorialActivity::begin( $live->get_name() );
		$error = $invoke( $live, $apply, 'wp_insert_post_data', $mutate );
		$reference = EditorialActivity::finish( $live->get_name(), 'done' );
		$check( is_wp_error( $error ) && 'verification' === $error->get_error_code() && ! $reference && get_post( $id ) == $before, "$type save hook changing $field rolled back without recording success" );
	}
	$error = $invoke( $live, $apply, 'pre_post_update', static function () { throw new RuntimeException( 'PRIVATE-HOOK-DATA' ); } );
	$check( is_wp_error( $error ) && ! str_contains( wp_json_encode( $error ), 'PRIVATE-HOOK-DATA' ) && get_post( $id ) == $before, "Mask $type hook failure" );
	$transactions = 0;
	$error = $invoke( $live, $apply, 'query', static function ( $sql ) use ( &$transactions ) {
		if ( 'COMMIT' === $sql ) {
			++$transactions;
			return 'ROLLBACK';
		}
		return $sql;
	} );
	$check( is_wp_error( $error ) && 'save_failed' === $error->get_error_code() && 1 === $transactions && get_post( $id ) == $before, "Detect $type mismatch after commit without replay" );
	EditorialActivity::begin( $live->get_name() );
	$check( $live->execute( $apply ), "Live $type title-only save" );
	$reference = EditorialActivity::finish( $live->get_name(), 'done' );
	$check( $id === $reference['post'] && wp_get_post_revision( $reference['revision'] )->post_title === $title['title'], "Verified $type edit links to its revision" );
	$check( $title['title'] === get_post( $id )->post_title && $before->post_content === get_post( $id )->post_content, "Live $type body unchanged" );
}

$policy( false );
$contributor = wp_insert_user( array( 'user_login' => wp_generate_uuid4(), 'role' => 'contributor', 'user_pass' => wp_generate_password( 40 ) ) );
wp_set_current_user( $contributor );
$create = wp_get_ability( DraftAbilities::name( 'create-draft', 'post' ) );
$contributed = $create->execute( array( 'title' => 'Team news', 'content' => '<p>Draft</p><script>unexpected</script>' ) );
$check( $contributed, 'Contributor draft creation' );
$check( ! str_contains( get_post( $contributed['id'] )->post_content, '<script>' ), 'Contributor draft respects WordPress HTML sanitization' );
$publish = wp_get_ability( DraftAbilities::name( 'publish', 'post' ) );
$check( current_user_can( 'edit_post', $contributed['id'] ) && is_wp_error( $publish->execute( array( 'id' => $contributed['id'] ) ) ), 'Contributor cannot publish an editable draft with review disabled' );
$author = wp_insert_user( array( 'user_login' => wp_generate_uuid4(), 'role' => 'author', 'user_pass' => wp_generate_password( 40 ) ) );
$edit = wp_get_ability( DraftAbilities::name( 'edit-draft', 'post' ) );
foreach ( array( 'Author' => $author, 'Contributor' => $contributor ) as $role => $member ) {
	wp_set_current_user( $member );
	$check( ! current_user_can( 'unfiltered_html' ) && false !== has_filter( 'title_save_pre', 'wp_filter_kses' ), "$role uses core title filtering" );
	$created = $create->execute( array( 'title' => 'Tips & tricks', 'content' => $source ) );
	$check( $created, "$role can create a draft with an ampersand" );
	$id = $created['id'];
	$before = get_post( $id );
	$check( 'Tips &amp; tricks' === $before->post_title && $source === $before->post_content, "$role draft matches core encoding exactly" );
	$retitle = array( 'id' => $id, 'title' => "What's new & next &amp; more" );
	$preview = $edit->execute( $retitle );
	$check( ! is_wp_error( $preview ) && "What's new &amp; next &amp; more" === $preview['title'], "$role preview encodes once and preserves apostrophes" );
	$retitle['apply_version'] = $preview['version'];
	$changed_input = $edit->execute( array( 'title' => $preview['title'] ) + $retitle );
	$check( is_wp_error( $changed_input ) && 'preview_changed' === $changed_input->get_error_code(), "$role preview binds the original title input" );
	$rewrite = static fn ( $title ) => str_replace( '&amp;', '&#38;', $title );
	$error = $invoke( $edit, $retitle, 'title_save_pre', $rewrite );
	$check( is_wp_error( $error ) && 'verification' === $error->get_error_code() && get_post( $id ) == $before, "$role rejects a different equivalent encoding from a save hook" );
	$check( $edit->execute( $retitle ), "$role can retitle a draft with an ampersand" );
	$check( $preview['title'] === get_post( $id )->post_title && $source === get_post( $id )->post_content, "$role saved title matches preview exactly" );
	unset( $retitle['apply_version'] );
	$retitle['apply_version'] = $edit->execute( $retitle )['version'];
	$error = $edit->execute( $retitle );
	$check( is_wp_error( $error ) && 'no_changes' === $error->get_error_code(), "$role cannot resave an unchanged encoded title" );
}

// Seed untouched source as an unfiltered editor, then edit as its actual author.
wp_set_current_user( $editor );
$seed = array( 'post_author' => $author, 'post_title' => 'Tips & tricks', 'post_content' => $source, 'post_status' => 'draft' );
$id = wp_insert_post( wp_slash( $seed ) );
$body = array( 'id' => $id, 'find' => 'Visit', 'replacement' => 'Explore' );
$unfiltered = $edit->execute( $body );
$check( ! is_wp_error( $unfiltered ) && 'Tips & tricks' === $unfiltered['title'], 'Unfiltered editor retains the raw title' );
wp_set_current_user( $author );
$preview = $edit->execute( $body );
$check( ! is_wp_error( $preview ) && 'Tips &amp; tricks' === $preview['title'] && $preview['version'] !== $unfiltered['version'], 'Body-only preview accounts for title filtering' );
$check( $edit->execute( $body + array( 'apply_version' => $preview['version'] ) ), 'Author can change only the body of a draft with a raw ampersand in its title' );
$check( $preview['title'] === get_post( $id )->post_title && $preview['content'] === get_post( $id )->post_content, 'Body-only save exactly matches both preview fields' );

wp_set_current_user( $editor );
$id = wp_insert_post( wp_slash( $seed ) );
wp_set_current_user( $author );
$preview = $publish->execute( array( 'id' => $id ) );
$check( ! is_wp_error( $preview ) && 'Tips &amp; tricks' === $preview['title'], 'Author publication preview accounts for title filtering' );
$check( $publish->execute( array( 'id' => $id, 'apply_version' => $preview['version'] ) ), 'Author can publish a draft with a raw ampersand in its title' );
$check( $preview['title'] === get_post( $id )->post_title && 'publish' === get_post_status( $id ) && $source === get_post( $id )->post_content, 'Publication preserves the approved title and body' );

foreach ( array( 'post_content', 'post_excerpt', 'post_content_filtered', 'post_title' ) as $field ) {
	wp_set_current_user( $editor );
	$unsafe = ( $seed[ $field ] ?? '' ) . '<script>PRIVATE-SOURCE</script>';
	$id = wp_insert_post( wp_slash( array( $field => $unsafe ) + $seed ) );
	$before = get_post( $id );
	$check( $unsafe === $before->$field, "Seed unfiltered $field" );
	$request = 'post_title' === $field ? array( 'id' => $id, 'find' => 'Visit', 'replacement' => 'Explore' ) : array( 'id' => $id, 'title' => 'New title' );
	$unfiltered = $edit->execute( $request );
	$check( $unfiltered, "Editor can preview an edit preserving $field" );
	wp_set_current_user( $author );
	$error = $edit->execute( $request );
	$check( is_wp_error( $error ) && 'filtered_content' === $error->get_error_code() && ! str_contains( wp_json_encode( $error ), 'PRIVATE-SOURCE' ), "Warn about a lossy $field filter at preview without revealing source" );
	$attempts = 0;
	$error = $invoke( $edit, $request + array( 'apply_version' => $unfiltered['version'] ), 'pre_post_update', static function () use ( &$attempts ) { ++$attempts; } );
	$check( is_wp_error( $error ) && 'filtered_content' === $error->get_error_code() && ! $attempts && get_post( $id ) == $before, "Recheck $field before any save hook runs" );
}
wp_set_current_user( $editor );

$policy( true );
$changed = 0;
$create = wp_get_ability( DraftAbilities::name( 'create-draft', 'page' ) );
$input = array( 'title' => 'Unexpected publication', 'content' => $source );
$hook = static function ( $data ) {
	if ( 'page' === $data['post_type'] ) {
		$data['post_status'] = 'publish';
	}
	return $data;
};
$capture = static function ( $id ) use ( &$changed ) { $changed = $id; };
add_action( 'save_post_page', $capture );
$result = $invoke( $create, $input, 'wp_insert_post_data', $hook );
remove_action( 'save_post_page', $capture );
$check( is_wp_error( $result ) && $changed && ! get_post( $changed ), 'Roll back a hook promoting creation to publication' );
// A following assignment suite must see the original site rules.
if ( null === $original_policy ) {
	delete_option( ProtectionPolicy::OPTION );
} else {
	update_option( ProtectionPolicy::OPTION, $original_policy, false );
}
$check( $original_policy === get_option( ProtectionPolicy::OPTION, null ), 'Restore the disposable site protection policy' );
