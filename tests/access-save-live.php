<?php
/** Paired permission writes on a disposable WordPress install with real metadata and option hooks. */
use ItouchCode\AbilitiesMcp\{AbilityAccess, Activity, AdapterLimits, Settings};

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! defined( 'WP_HTTP_BLOCK_EXTERNAL' ) || ! WP_HTTP_BLOCK_EXTERNAL ||
	! defined( 'DISABLE_WP_CRON' ) || ! DISABLE_WP_CRON || 'https://pilot.invalid' !== home_url() ||
	'local' !== wp_get_environment_type() || ! is_file( ABSPATH . '.itc-lab' ) ) {
	throw new RuntimeException( 'Use a disposable local lab.' );
}

$check = static function ( $ok, $name ) {
	if ( ! $ok ) {
		throw new RuntimeException( $name );
	}
	echo "PASS $name\n";
};
wp_set_current_user( 1 );
$role = 'itc-lab-' . strtolower( wp_generate_password( 10, false ) );
add_role( $role, 'Access save lab', array( 'read' => true, 'edit_posts' => true ) );
$id = wp_insert_user( array( 'user_login' => $role, 'user_pass' => wp_generate_password( 40 ), 'role' => $role ) );
$draft = 'itcabmc-content/create-draft-post';
$both = array( 'itc-work/find', 'itc-work/inspect' );
$one = array( $both[0] );
$other = array( $both[1] );
$check( is_int( $id ) && current_user_can( 'manage_options' ) && isset( AdapterLimits::inventory( false, true )[ $draft ] ) && $both === AbilityAccess::eligible_names( $both ), 'Fresh account and eligible controls' );

$submit = static function ( $grants, $blocked, $status, $for_role = false, $stale = false, $confirm = false ) use ( $id, $role ) {
	$data = array(
		'adapter_complete' => 'yes',
		'adapter_pass' => array_diff( array_keys( AdapterLimits::inventory( false, true ) ), $blocked ),
		'abilities' => $grants ?? array(),
	);
	if ( $for_role ) {
		if ( $confirm ) $data['confirm_large'] = '1';
		$data['role'] = $role;
		$data['_wpnonce'] = wp_create_nonce( 'itcabmc_role_policy_' . $role );
		$data['baseline'] = ( new ReflectionMethod( Settings::class, 'role_baseline' ) )->invoke( null, $role );
	} else {
		$data['user_id'] = (string) $id;
		$data['policy'] = null === $grants ? 'inherit' : 'override';
		$data['_wpnonce'] = wp_create_nonce( 'itcabmc_user_policy_' . $id );
		$data['baseline'] = ( new ReflectionMethod( Settings::class, 'user_baseline' ) )->invoke( null, get_userdata( $id ) );
	}
	if ( $stale ) $data['baseline'] = 'stale';
	$redirect = static function ( $url ) {
		throw new RuntimeException( $url, str_contains( $url, 'saved=1' ) ? 302 : 500 );
	};
	$die = static fn() => static function ( $message, $title, $args ) {
		throw new RuntimeException( $message, $args['response'] );
	};
	$events = Activity::entries();
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_REQUEST = $_POST = $data;
	add_filter( 'wp_redirect', $redirect, -9999 );
	add_filter( 'wp_die_handler', $die, PHP_INT_MAX );
	try {
		$for_role ? Settings::save_role_policy() : Settings::save_user_policy();
		throw new RuntimeException( 'No response.' );
	} catch ( RuntimeException $e ) {
		$expected = array( 400 => 'Confirm new access for this large role.', 409 => 'changed', 422 => 'InnoDB', 500 => 'Could not confirm' );
		if ( $e->getCode() !== $status || ( isset( $expected[ $status ] ) && ! str_contains( $e->getMessage(), $expected[ $status ] ) ) || ( 302 !== $status && $events !== Activity::entries() ) || wp_suspend_cache_addition() ) {
			throw new RuntimeException( 'Unexpected response, activity entry or cache state: ' . $e->getMessage() );
		}
	} finally {
		remove_filter( 'wp_redirect', $redirect, -9999 );
		remove_filter( 'wp_die_handler', $die, PHP_INT_MAX );
	}
};

$submit( $both, array( $draft ), 302, true );
$role_block = 'pre_update_option_' . AdapterLimits::BLOCKS . $role;
$keep = static fn( $new, $old ) => $old;
add_filter( $role_block, $keep, 10, 2 );
$submit( $one, array(), 500, true );
remove_filter( $role_block, $keep );
$check( $both === AbilityAccess::defaults( $role ) && array( $draft ) === AdapterLimits::role_blocks( $role ), 'A failed role block write rolls back the grant' );
$submit( $both, array(), 302, true );
$submit( $one, array( $draft ), 302 );
$unchanged = static fn() => $one === AbilityAccess::user_policy( $id )
	&& array( $draft ) === AdapterLimits::personal( $id ) && in_array( $draft, AdapterLimits::blocked( get_userdata( $id ) ), true );
$check( $unchanged(), 'Personal override and block saved together' );

foreach ( array( false, true ) as $reported ) {
	// A filter can refuse a write, or report success without touching the database.
	$override = static fn( $result, $user, $key ) => $id === $user && AbilityAccess::override_key() === $key ? $reported : $result;
	$blocks = static fn( $result, $user, $key ) => $id === $user && AdapterLimits::personal_key() === $key ? $reported : $result;
	add_filter( 'delete_user_metadata', $override, 10, 3 );
	$submit( null, array(), 500 );
	remove_filter( 'delete_user_metadata', $override );
	$check( $unchanged(), 'Failed override deletion retains the personal block' );
	add_filter( 'update_user_metadata', $override, 10, 3 );
	$submit( $other, array(), 500 );
	remove_filter( 'update_user_metadata', $override );
	$check( $unchanged(), 'Failed replacement retains the personal block' );
	add_filter( 'update_user_metadata', $blocks, 10, 3 );
	$submit( null, array(), 500 );
	$check( $unchanged(), 'Failed block deletion restores the user override' );
	$submit( $other, array(), 500 );
	remove_filter( 'update_user_metadata', $blocks );
	$check( $unchanged(), 'Failed block replacement restores the user override' );
}

if ( defined( 'ITC_TEST_SOCKET' ) ) {
	global $wpdb;
	if ( 'localhost:' . ITC_TEST_SOCKET !== DB_HOST || 'itclab' !== DB_NAME || ! str_starts_with( ITC_TEST_SOCKET, '/private/tmp/itc-mysql.' ) ) {
		throw new RuntimeException( 'Only the disposable socket database can change table engines.' );
	}
	$preview = static function ( $for_role ) use ( $id, $role ) {
		ob_start();
		if ( $for_role ) {
			$_GET = array( 'role' => $role );
			Settings::render_role_access();
		} else {
			( new ReflectionMethod( Settings::class, 'render_user_policy' ) )->invoke( null, get_userdata( $id ) );
		}
		return ob_get_clean();
	};
	$large = static fn() => array( 'total_users' => 51, 'avail_roles' => array( $role => 51 ) );
	add_filter( 'pre_count_users', $large );
	try {
		$submit( $one, array(), 302, true );
		$check( $one === AbilityAccess::defaults( $role ), 'Removing role access needs no large-role confirmation' );
		$markup = $preview( true );
		$check( str_contains( $markup, 'name="confirm_large"' ), 'Large role shows the confirmation checkbox' );
		file_put_contents( dirname( ITC_TEST_SOCKET ) . '/large.html', $markup );
		$submit( $both, array(), 400, true );
		$check( $one === AbilityAccess::defaults( $role ), 'Unconfirmed grant leaves large-role access unchanged' );
		$submit( $both, array(), 302, true, false, true );
		$check( $both === AbilityAccess::defaults( $role ), 'Confirmed large-role grant is saved' );
	} finally {
		remove_filter( 'pre_count_users', $large );
	}
	foreach ( array( $wpdb->options, $wpdb->usermeta, $wpdb->users ) as $table ) {
		$for_role = $wpdb->options === $table;
		$change = static function ( $engine ) use ( $wpdb, $table ) {
			if ( false === $wpdb->query( "ALTER TABLE `$table` ENGINE=$engine" ) ||
				$engine !== $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) ) ) {
				throw new RuntimeException( 'Engine change not confirmed.' );
			}
		};
		$change( 'MyISAM' );
		try {
			$markup = $preview( $for_role );
			$warning = 'notice-warning inline">' . ( $for_role ? 'Role' : 'User' ) . ' changes are unavailable';
			$check( str_contains( $markup, $warning ) && ! str_contains( $preview( ! $for_role ), 'notice-warning inline">' . ( $for_role ? 'User' : 'Role' ) . ' changes are unavailable' ), "MyISAM $table warns only the affected editor" );
			$submit( $other, array(), 422, $for_role );
			$submit( $other, array(), 409, $for_role, true );
			$check( $unchanged() && $both === AbilityAccess::defaults( $role ) && ! AdapterLimits::role_blocks( $role ) &&
				\ItouchCode\AbilitiesMcp\Readiness::ready(), "MyISAM $table preserves access and sign-in, stale forms still conflict" );
			file_put_contents( dirname( ITC_TEST_SOCKET ) . ( $for_role ? '/role.html' : '/user.html' ), $markup );
		} finally {
			$change( 'InnoDB' );
		}
		$check( ! str_contains( $preview( $for_role ), $warning ), "InnoDB $table clears the warning" );
	}

	// This must never implicitly commit a transaction owned by an outer caller.
	$probe = 'itc_outer_' . $id;
	$wpdb->query( 'START TRANSACTION' );
	try {
		$wpdb->insert( $wpdb->options, array( 'option_name' => $probe, 'option_value' => 'tentative' ) );
		$check( 1 === $wpdb->rows_affected, 'Outer transaction control inserted' );
		$submit( null, array(), 500 );
	} finally {
		$wpdb->query( 'ROLLBACK' );
	}
	$check( $unchanged() && null === $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", $probe ) ), 'Permission changes respect the caller transaction' );
}

$rollback = static fn( $query ) => 'COMMIT' === $query ? 'ROLLBACK' : $query;
add_filter( 'query', $rollback );
$submit( null, array(), 500 );
remove_filter( 'query', $rollback );
$check( $unchanged(), 'A discarded commit is not reported as saved' );
$submit( null, array(), 302 );
$check( $both === AbilityAccess::user_policy( $id ) && null === AbilityAccess::user_override( $id ) && array() === AdapterLimits::personal( $id ), 'A successful reset restores both role defaults' );
echo "Access save checks passed.\n";
