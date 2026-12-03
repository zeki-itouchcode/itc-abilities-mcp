<?php
/** Run with wp eval-file on the existing test site. */

use ItouchCode\AbilitiesMcp\AbilityPicker;
use ItouchCode\AbilitiesMcp\Activity;
use ItouchCode\AbilitiesMcp\DraftAbilities;
use ItouchCode\AbilitiesMcp\AbilityAccess;
use ItouchCode\AbilitiesMcp\EditorialActivity;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'https://test.apps.itouchcode.be' !== home_url() ) {
	throw new RuntimeException( 'Run only on the authorized test site.' );
}
$check = static function ( bool $ok, string $message ): void {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
};
$ability = static fn ( string $name ) => wp_get_ability( 'itc-content/' . $name );
$check( null !== $ability( 'publish-page' ), 'Built-in editorial abilities must be registered automatically.' );
// These types exist for this request only; exercise registration after discovery.
$story = register_post_type( 'itc_qa_story', [
	'public' => true, 'label' => 'QA Stories', 'rewrite' => false,
	'supports' => [ 'title', 'editor', 'revisions' ],
	'capability_type' => [ 'qa_story', 'qa_stories' ], 'map_meta_cap' => true,
] );
register_post_type( 'itc-qa-story', [ 'public' => true, 'rewrite' => false ] );
$check( wp_has_ability( DraftAbilities::name( 'publish', 'itc-qa-story' ) ) && DraftAbilities::name( 'publish', 'itc-qa-story' ) !== DraftAbilities::name( 'publish', 'itc_qa_story' ), 'Distinct type slugs must have distinct grants.' );
unregister_post_type( 'itc-qa-story' );
register_post_type( 'itc-qa-story', [ 'public' => false, 'rewrite' => false ] );
$check( ! wp_has_ability( DraftAbilities::name( 'publish', 'itc-qa-story' ) ) && ! wp_has_ability( DraftAbilities::name( 'publish', 'attachment' ) ), 'Private types and attachments should be absent.' );
// Keep diagnostic activity in memory so the shared site's history and email settings are preserved.
$log = [];
add_filter( 'pre_option_itc_abilities_mcp_activity_settings', static fn () => [ 'log' => true, 'email' => false, 'notice' => false ] );
add_filter( 'pre_option_itc_abilities_mcp_activity', static function () use ( &$log ) { return $log; } );
add_filter( 'pre_update_option_itc_abilities_mcp_activity', static function ( $new, $old ) use ( &$log ) { $log = $new; return $old; }, 10, 2 );
$invoke = static function ( $ability, array $input ) {
	$name = $ability->get_name();
	EditorialActivity::begin( $name );
	$result = $ability->execute( $input );
	$outcome = is_wp_error( $result ) ? 'failed' : ( ! empty( $result['preview'] ) ? 'preview' : 'done' );
	Activity::record( get_current_user_id(), 'Editorial QA', $name, $outcome );
	return $result;
};
$links = static function ( array $entry ): string {
	ob_start();
	EditorialActivity::render( $entry );
	return ob_get_clean();
};
$ids = [];
$people = [];
try {
	foreach ( [ 'editor', 'contributor' ] as $role ) {
		$id = wp_insert_user( [ 'user_login' => 'itc-editorial-' . wp_generate_password( 12, false ), 'user_pass' => wp_generate_password( 40, false ), 'role' => $role ] );
		$check( ! is_wp_error( $id ), 'Fixture account creation failed.' );
		$people[ $role ] = $id;
	}
	$editor = wp_set_current_user( $people['editor'] );
	$create = wp_get_ability( DraftAbilities::name( 'create-draft', 'itc_qa_story' ) );
	$check( true !== $create->check_permissions( [] ) && ! in_array( $create->get_name(), AbilityAccess::user_policy( $editor->ID ), true ), 'New post types must respect custom capabilities and explicit grants.' );
	foreach ( [ 'edit_posts', 'edit_published_posts', 'publish_posts' ] as $cap ) {
		$editor->add_cap( $story->cap->$cap );
	}
	foreach ( [ 'post', 'page', 'itc_qa_story' ] as $type ) {
		wp_set_current_user( $people['editor'] );
		$html = '<!-- wp:paragraph --><p>First passage</p><!-- /wp:paragraph -->';
		$created = $invoke( wp_get_ability( DraftAbilities::name( 'create-draft', $type ) ), [ 'title' => 'Temporary editorial QA', 'content' => $html ] );
		$check( ! is_wp_error( $created ), 'Create draft failed.' );
		$id = $created['id'];
		$ids[] = $id;
		$check( end( $log )['post'] === $id, 'Draft creation lacks an activity link.' );
		$edit = wp_get_ability( DraftAbilities::name( 'edit-draft', $type ) );
		$publish = wp_get_ability( DraftAbilities::name( 'publish', $type ) );
		$live = wp_get_ability( DraftAbilities::name( 'edit-published', $type ) );
		$input = [ 'id' => $id, 'find' => 'First', 'replacement' => 'Second' ];
		$new_html = str_replace( 'First', 'Second', $html );
		$preview = $invoke( $edit, $input );
		$check( ! is_wp_error( $preview ) && $preview['content'] === $new_html && get_post( $id )->post_content === $html, 'Preview must preserve blocks and the stored draft.' );
		wp_update_post( [ 'ID' => $id, 'post_title' => 'Revised QA title', 'post_status' => 'pending' ] );
		$check( is_wp_error( $invoke( $edit, $input + [ 'apply_version' => $preview['version'] ] ) ), 'Stale preview accepted.' );
		$check( ! isset( end( $log )['post'] ), 'Failed save had a post reference.' );
		$preview = $invoke( $edit, $input );
		$check( ! isset( end( $log )['post'] ), 'Preview had a post reference.' );
		$saved = $invoke( $edit, $input + [ 'apply_version' => $preview['version'] ] );
		$check( ! is_wp_error( $saved ) && 'pending' === $saved['status'] && get_post( $id )->post_content === $new_html, 'Failed to edit a pending item in place.' );
		$check( true !== $live->check_permissions( [ 'id' => $id ] ), 'A live grant applied to a draft.' );
		$other = 'post' === $type ? 'page' : 'post';
		$check( true !== $ability( 'publish-' . $other )->check_permissions( [ 'id' => $id ] ), 'Cross-type access.' );
		$preview = $invoke( $publish, [ 'id' => $id ] );
		$check( ! is_wp_error( $preview ) && 'pending' === get_post_status( $id ), 'Publication preview changed status.' );
		wp_set_current_user( $people['contributor'] );
		$check( true !== $publish->check_permissions( [ 'id' => $id ] ), 'A contributor could publish.' );
		wp_set_current_user( $people['editor'] );
		$published = $invoke( $publish, [ 'id' => $id, 'apply_version' => $preview['version'] ] );
		$check( ! is_wp_error( $published ) && 'publish' === get_post_status( $id ) && get_permalink( $id ) === $published['url'], 'Publication failed.' );
		$check( end( $log )['post'] === $id && 0 === end( $log )['revision'], 'Status-only publication acquired a comparison.' );
		$check( true !== $edit->check_permissions( [ 'id' => $id ] ), 'Draft editing allowed on a published item.' );
		$title = [ 'id' => $id, 'title' => 'Updated editorial QA title' ];
		$preview = $invoke( $live, $title );
		$saved = $invoke( $live, $title + [ 'apply_version' => $preview['version'] ] );
		$check( ! is_wp_error( $saved ) && get_post( $id )->post_title === $title['title'] && get_post( $id )->post_content === $new_html, 'Live title edit changed unrelated content.' );
		$assistant_row = end( $log );
		$revision = $assistant_row['revision'];
		$check( $revision > 0 && $assistant_row['post'] === $id && wp_get_post_revision( $revision )->post_title === $title['title'], 'Wrong revision recorded.' );
		wp_update_post( [ 'ID' => $id, 'post_title' => 'Later human edit for editorial QA' ] );
		$check( str_contains( $links( $assistant_row ), 'revision.php?revision=' . $revision . '"' ), 'Later human edit changed the comparison link.' );
		wp_set_current_user( $people['contributor'] );
		$check( '' === $links( $assistant_row ), 'A viewer without object access saw a link.' );
		wp_set_current_user( $people['editor'] );
		$wrong = $assistant_row;
		$wrong['revision'] = $id;
		$check( ! str_contains( $links( $wrong ), 'revision.php' ), 'Non-revision ID produced a compare link.' );
		$disable = static fn () => 0;
		add_filter( 'wp_revisions_to_keep', $disable );
		try {
			$check( ! str_contains( $links( $assistant_row ), 'revision.php' ), 'Disabled revisions produced a compare link.' );
			$change = [ 'id' => $id, 'title' => 'Editorial QA without revisions' ];
			$preview = $invoke( $live, $change );
			$invoke( $live, $change + [ 'apply_version' => $preview['version'] ] );
			$check( 0 === end( $log )['revision'] && str_contains( $links( end( $log ) ), 'No revision comparison available' ), 'Save without revisions borrowed a comparison.' );
		} finally {
			remove_filter( 'wp_revisions_to_keep', $disable );
		}
		wp_delete_post_revision( $revision );
		$check( ! str_contains( $links( $assistant_row ), 'revision.php' ), 'Pruned revision produced a dead link.' );
		wp_trash_post( $id );
		$check( '' === $links( $assistant_row ), 'Trashed item still linked.' );
		echo "Passed draft, pending, preview, stale edit, publish, live edit and permission checks for $type.\n";
	}
	ob_start();
	AbilityPicker::render( 'qa-content', [] );
	$table = ob_get_clean();
	$check( str_contains( $table, 'ITC Abilities MCP — Content' ) && str_contains( $table, '<h4>QA Stories</h4>' ) && 4 * ( 2 + count( get_post_types( [ 'public' => true, '_builtin' => false ] ) ) ) === count( \ItouchCode\AbilitiesMcp\Levels::groups()['itc-content']['abilities'] ), 'Roles must show four actions per public content type in the plugin group.' );
	$check( str_contains( $table, 'Saving access does not edit or publish content.' ) && str_contains( $table, 'aria-describedby="qa-content/itc-content/edit-published-page-effect"' ), 'The ability choices must describe their effect inline.' );
	echo "Passed abilities table check.\n";
} finally {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $ids as $id ) {
		wp_delete_post( $id, true );
	}
	wp_set_current_user( 0 );
	foreach ( $people as $person ) {
		wp_delete_user( $person );
	}
}
