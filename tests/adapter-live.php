<?php
/** WP-CLI fixture. Use a disposable plugin directory and an enabled test connection. */
use ItouchCode\AbilitiesMcp\{Readiness,ConnectionPolicy,Admin};

$expected = $args[0] ?? 'ready';
$ok = 'ready' === $expected;
$start = hrtime( true );
for ( $i = 0; $i < 10; ++$i ) {
	$ready = Readiness::ready();
}
$elapsed = ( hrtime( true ) - $start ) / 1e7;
$active = false !== has_filter( 'mcp_adapter_pre_tool_call', [ ConnectionPolicy::class, 'check_tool' ] );
if ( $ok !== $ready || $active !== $ok || ( ! $ok && apply_filters( 'wpmedia_mcp_oauth_server_enabled', true ) ) ) {
	throw new RuntimeException( 'Unexpected connector state. ' . implode( ' ', Readiness::problems() ) );
}
ob_start();
Admin::render_overview();
$html = ob_get_clean();
if ( $ok !== str_contains( $html, 'name="edit_site_preference"' ) ||
	$ok !== str_contains( $html, 'name="submit"' ) ||
	( ! $ok && ! str_contains( $html, $expected ) ) ) {
	throw new RuntimeException( 'Incorrect availability or controls.' );
}
printf( "PASS %s, mean readiness %.3f ms\n", $expected, $elapsed );
