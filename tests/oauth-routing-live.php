<?php
/** WordPress request parsing and canonical redirects. No HTTP or OAuth grants. */
use ItouchCode\AbilitiesMcp\ClientRegistry;
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! WP_HTTP_BLOCK_EXTERNAL || ! DISABLE_WP_CRON ||
	'https://pilot.invalid' !== home_url() || 'local' !== wp_get_environment_type() || ! is_file( ABSPATH . '.itc-lab' ) ) {
	throw new RuntimeException( 'Only the disposable OAuth lab may run this check.' );
}
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_URI'] = $args[0];
$_SERVER['QUERY_STRING'] = wp_parse_url( $args[0], PHP_URL_QUERY ) ?? '';
parse_str( $_SERVER['QUERY_STRING'], $_GET );
$_SERVER['HTTP_HOST'] = 'pilot.invalid';
wp();
$url = home_url( $args[0] );
$path = explode( '?', $url, 2 )[0];
$slash = $path . '/' . substr( $url, strlen( $path ) );
$callback = [ ClientRegistry::class, 'preserve_oauth_url' ];
if ( false === has_filter( 'redirect_canonical', $callback ) || false !== apply_filters( 'redirect_canonical', $slash, $url ) ||
	redirect_canonical( $url, false ) || $callback( false, $url ) !== false ||
	false !== $callback( $path . '/?client=%2F&state=AbC', $path . '?client=%2f&state=AbC' ) ||
	false === $callback( $path . '/?client=%2F&state=abc', $path . '?client=%2f&state=AbC' ) ||
	$callback( $slash . '&extra=1', $url ) !== $slash . '&extra=1' ||
	$callback( home_url( '/blog/' ), home_url( '/blog' ) ) !== home_url( '/blog/' ) ) {
	throw new RuntimeException( 'Incorrect canonical handling of ' . $path );
}
echo "PASS No canonical detour for $path\n";
