<?php
/** Run with wp eval-file on the existing test site, offering the provider for this request only. */

use ItouchCode\AbilitiesMcp\AbilityPicker;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'https://test.apps.itouchcode.be' !== home_url() ) {
	throw new RuntimeException( 'Run only on the authorized test site.' );
}
$check = static function ( bool $ok, string $message ): void {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
};
$ability = static fn ( string $name ) => wp_get_ability( 'itc-content/' . $name );
$check( null !== $ability( 'publish-page' ), 'Enable the module for the test request.' );
$ids = [];
$people = [];
try {
	foreach ( [ 'editor', 'contributor' ] as $role ) {
		$id = wp_insert_user( [ 'user_login' => 'itc-editorial-' . wp_generate_password( 12, false ), 'user_pass' => wp_generate_password( 40, false ), 'role' => $role ] );
		$check( ! is_wp_error( $id ), 'Fixture account creation failed.' );
		$people[ $role ] = $id;
	}
	foreach ( [ 'post', 'page' ] as $type ) {
		wp_set_current_user( $people['editor'] );
		$html = '<!-- wp:paragraph --><p>First passage</p><!-- /wp:paragraph -->';
		$created = $ability( 'create-draft-' . $type )->execute( [ 'title' => 'Temporary editorial QA', 'content' => $html ] );
		$check( ! is_wp_error( $created ), 'Create draft failed.' );
		$id = $created['id'];
		$ids[] = $id;
		$edit = $ability( 'edit-draft-' . $type );
		$publish = $ability( 'publish-' . $type );
		$live = $ability( 'edit-published-' . $type );
		$input = [ 'id' => $id, 'find' => 'First', 'replacement' => 'Second' ];
		$new_html = str_replace( 'First', 'Second', $html );
		$preview = $edit->execute( $input );
		$check( ! is_wp_error( $preview ) && $preview['content'] === $new_html && get_post( $id )->post_content === $html, 'Preview must preserve blocks and the stored draft.' );
		wp_update_post( [ 'ID' => $id, 'post_title' => 'Revised QA title', 'post_status' => 'pending' ] );
		$check( is_wp_error( $edit->execute( $input + [ 'apply_version' => $preview['version'] ] ) ), 'Stale preview accepted.' );
		$preview = $edit->execute( $input );
		$saved = $edit->execute( $input + [ 'apply_version' => $preview['version'] ] );
		$check( ! is_wp_error( $saved ) && 'pending' === $saved['status'] && get_post( $id )->post_content === $new_html, 'Failed to edit a pending item in place.' );
		$check( true !== $live->check_permissions( [ 'id' => $id ] ), 'A live grant applied to a draft.' );
		$other = 'post' === $type ? 'page' : 'post';
		$check( true !== $ability( 'publish-' . $other )->check_permissions( [ 'id' => $id ] ), 'Cross-type access.' );
		$preview = $publish->execute( [ 'id' => $id ] );
		$check( ! is_wp_error( $preview ) && 'pending' === get_post_status( $id ), 'Publication preview changed status.' );
		wp_set_current_user( $people['contributor'] );
		$check( true !== $publish->check_permissions( [ 'id' => $id ] ), 'A contributor could publish.' );
		wp_set_current_user( $people['editor'] );
		$published = $publish->execute( [ 'id' => $id, 'apply_version' => $preview['version'] ] );
		$check( ! is_wp_error( $published ) && 'publish' === get_post_status( $id ) && get_permalink( $id ) === $published['url'], 'Publication failed.' );
		$check( true !== $edit->check_permissions( [ 'id' => $id ] ), 'Draft editing allowed on a published item.' );
		$title = [ 'id' => $id, 'title' => 'Updated editorial QA title' ];
		$preview = $live->execute( $title );
		$saved = $live->execute( $title + [ 'apply_version' => $preview['version'] ] );
		$check( ! is_wp_error( $saved ) && get_post( $id )->post_title === $title['title'] && get_post( $id )->post_content === $new_html, 'Live title edit changed unrelated content.' );
		echo "Passed draft, pending, preview, stale edit, publish, live edit and permission checks for $type.\n";
	}
	ob_start();
	AbilityPicker::render( 'qa-content', [] );
	$table = ob_get_clean();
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
