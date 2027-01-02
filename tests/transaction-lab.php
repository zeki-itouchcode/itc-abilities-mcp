<?php
/** Disposable WordPress only. Each invocation is a new process and DB connection. */
use ItouchCode\AbilitiesMcp\{AbilityAccess as A, ConnectionPolicy as C, WorkQueue as Q};
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! WP_HTTP_BLOCK_EXTERNAL || ! DISABLE_WP_CRON || 'https://pilot.invalid' !== home_url() || 'local' !== wp_get_environment_type() || ! is_file( ABSPATH . '.itc-lab' ) || ! defined( 'ITC_TEST_SOCKET' ) || 'localhost:' . ITC_TEST_SOCKET !== DB_HOST ) {
	throw new RuntimeException( 'Disposable socket database required.' );
}
wp_set_current_user( 1 );
$seed = get_option( 'itc_lab_race' );
if ( ! $seed || ! C::connection( $seed['author'], $seed['uuid'] ) ) {
	throw new RuntimeException( 'Missing lab session' );
}
$action = $args[0];
if ( 'legacy' === $action ) {
	if ( ! C::connection( $seed['author'], $seed['other'] ) || A::connection_abilities( $seed['author'], $seed['other'] ) || class_exists( Q::class ) || A::connection_abilities( $seed['author'], $seed['uuid'] ) || ! A::user_policy( $seed['author'] ) ) {
		throw new RuntimeException( 'Downgrade widened access or missing positive control' );
	}
	echo "PASS 1.4.0 downgrade with active session and otherwise permitted tools\n";
	return;
}
if ( 'close' === $action ) {
	$scope = Q::scope( $seed['author'], $seed['uuid'] );
	if ( ! Q::revoke( $scope ) || ! Q::revoke( Q::scope( $seed['author'], $seed['other'] ) ) ) {
		throw new RuntimeException( 'Revoke failed' );
	}
	return;
}
if ( 'verify' === $action ) {
	$row = get_option( 'itcabmc_change_' . $seed['key'] );
	if ( 'approved' !== $row['state'] || 1 !== count( $row['decisions'] ) || get_post( $seed['post'] )->post_content !== str_replace( 'Visit our studio', 'Come to our studio', $seed['initial'] ) ) {
		throw new RuntimeException( 'Fresh process did not confirm both effects' );
	}
	echo "PASS one decision and exact stored text\n";
	return;
}
if ( ! in_array( $action, array( 'a', 'b' ), true ) ) {
	throw new RuntimeException( 'Invalid contender' );
}
$folder = dirname( ITC_TEST_SOCKET );
touch( $folder . '/' . $action );
$deadline = microtime( true ) + 12;
while ( ! is_file( $folder . '/a' ) || ! is_file( $folder . '/b' ) ) {
	if ( microtime( true ) > $deadline ) {
		throw new RuntimeException( 'Race barrier timeout' );
	}
	usleep( 10000 );
}
// Widen the race window after the proposal lock and before the post update.
add_action( 'pre_post_update', static function () { usleep( 350000 ); } );
echo true === Q::decide( $seed['key'], 'approve' ) ? "APPLIED\n" : "REFUSED\n";
