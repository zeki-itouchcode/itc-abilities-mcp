<?php
/** Disposable, offline WordPress only. Compare the administrator's preview with the selected user's actual actions. */
use ItouchCode\AbilitiesMcp\{AbilityAccess, Activity, DraftAbilities, GuidedSetup, PermissionHint};

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! defined( 'WP_HTTP_BLOCK_EXTERNAL' ) || ! WP_HTTP_BLOCK_EXTERNAL ||
	! defined( 'DISABLE_WP_CRON' ) || ! DISABLE_WP_CRON || 'https://pilot.invalid' !== home_url() ||
	'local' !== wp_get_environment_type() || ! is_file( ABSPATH . '.itc-lab' ) ) {
	throw new RuntimeException( 'Use a disposable local lab.' );
}

$check_unwritten_grant = static function ( int $id, string $name, string $review ) {
	if ( ! preg_match( '/name="itcabmc_review" value="([^"]+)"/', $review, $match ) ) {
		throw new RuntimeException( 'Missing review nonce.' );
	}
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_POST = array(
		'itcabmc_user' => (string) $id,
		'itcabmc_confirm' => '1',
		'itcabmc_selection' => $name,
		'itcabmc_review' => $match[1],
	);
	$events = Activity::entries();
	$intercepted = false;
	$skip = static function ( $result, $user, $key ) use ( $id, &$intercepted ) {
		if ( $id === $user && AbilityAccess::override_key() === $key ) {
			$intercepted = true;
			return true;
		}
		return $result;
	};
	$die = static fn() => static function ( $message, $title, $args ) {
		throw new RuntimeException( $message, $args['response'] );
	};
	$redirect = static function () {
		throw new RuntimeException( 'Unexpected redirect after an unwritten grant.' );
	};
	add_filter( 'update_user_metadata', $skip, 10, 3 );
	add_filter( 'wp_die_handler', $die, PHP_INT_MAX );
	add_filter( 'wp_redirect', $redirect, -9999 );
	try {
		GuidedSetup::save();
		throw new RuntimeException( 'No response.' );
	} catch ( RuntimeException $e ) {
		if ( 409 !== $e->getCode() || ! $intercepted || null !== AbilityAccess::user_override( $id ) || $events !== Activity::entries() ) {
			throw new RuntimeException( 'Unverified guided save or activity record. ' . $e->getMessage() );
		}
	} finally {
		remove_filter( 'update_user_metadata', $skip );
		remove_filter( 'wp_die_handler', $die, PHP_INT_MAX );
		remove_filter( 'wp_redirect', $redirect, -9999 );
	}
	echo "PASS Guided setup rejects an unwritten override without logging a grant.\n";
};

foreach ( array( 'subscriber', 'contributor', 'editor' ) as $role ) {
	wp_set_current_user( 1 );
	$id = wp_insert_user( array( 'user_login' => 'draft-' . $role, 'user_pass' => wp_generate_password( 40 ), 'role' => $role ) );
	if ( ! is_int( $id ) ) {
		throw new RuntimeException( 'Could not create the disposable ' . $role );
	}
	foreach ( array( 'post', 'page' ) as $type ) {
		wp_set_current_user( 1 );
		$allowed = 'editor' === $role || ( 'contributor' === $role && 'post' === $type );
		$name    = 'itcabmc-content/create-draft-' . $type;
		$ability = wp_get_ability( $name );
		$cap     = get_post_type_object( $type )->cap->create_posts;
		$hint    = PermissionHint::describe( $ability, get_userdata( $id ) );
		if ( $hint['missing'] === $allowed || ! str_contains( $hint['message'], $cap ) ||
			( method_exists( $ability, 'get_required_capabilities' ) && array( $cap ) !== $ability->get_required_capabilities() ) ) {
			throw new RuntimeException( "Incorrect capability declaration for $role $type" );
		}
		$_GET = array( 'itcabmc_person' => '#' . $id, 'itcabmc_preset' => 'post' === $type ? 'draft' : 'custom', 'itcabmc_pick_6' => $name );
		ob_start();
		GuidedSetup::render();
		$review = ob_get_clean();
		if ( str_contains( $review, 'name="itcabmc_review"' ) !== $allowed || str_contains( $review, 'Choose another account or remove this tool' ) === $allowed ) {
			throw new RuntimeException( "Incorrect setup preview for $role $type" );
		}
		if ( 'contributor' === $role && 'post' === $type ) {
			$check_unwritten_grant( $id, $name, $review );
		}
		wp_set_current_user( $id );
		$input = array( 'title' => 'Draft check ' . $role . ' ' . $type, 'content' => 'Synthetic draft.' );
		if ( $ability->check_permissions( $input ) !== $allowed ) {
			throw new RuntimeException( "Unexpected WordPress permission for $role $type" );
		}
		$result = $ability->execute( $input );
		wp_set_current_user( 1 );
		$stored = get_posts( array( 'author' => $id, 'post_type' => $type, 'post_status' => 'any' ) );
		if ( $allowed ) {
			if ( ! is_array( $result ) || 1 !== count( $stored ) || $stored[0]->ID !== ( $result['id'] ?? null ) || 'draft' !== $stored[0]->post_status ) {
				throw new RuntimeException( "Missing or unexpected draft for $role $type" );
			}
		} elseif ( ! is_wp_error( $result ) || 'ability_invalid_permissions' !== $result->get_error_code() || $stored ) {
			throw new RuntimeException( "Expected a specific permission denial without a write for $role $type" );
		}
		echo "PASS $role $type draft preview and execution " . ( $allowed ? 'allowed' : 'denied' ) . "\n";
	}
}

// Register into an isolated native registry so the site's original tools stay intact.
$page = get_post_type_object( 'page' );
$create = $page->cap->create_posts;
$registry = new WP_Abilities_Registry();
try {
	$page->cap->create_posts = '';
	DraftAbilities::abilities( $registry );
} finally {
	$page->cap->create_posts = $create;
}
foreach ( array( 'post', 'page' ) as $type ) {
	foreach ( array( 'create-draft', 'edit-draft', 'edit-published', 'publish' ) as $action ) {
		$name = 'itcabmc-content/' . $action . '-' . $type;
		$expected = 'page' !== $type || 'create-draft' !== $action;
		if ( $registry->is_registered( $name ) !== $expected ) {
			throw new RuntimeException( "Unexpected registration for $name with page creation disabled." );
		}
	}
}
echo "PASS Empty page creation capability skips only draft page creation.\n";
