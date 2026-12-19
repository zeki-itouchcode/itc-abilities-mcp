<?php
// Inspect files only. Do not autoload or run any of the downloaded plugin.
declare(strict_types=1);

use ItouchCode\AbilitiesMcp\AdapterPolicy;

function wp_normalize_path( string $path ): string {
	return str_replace( '\\', '/', $path );
}

require dirname( __DIR__ ) . '/includes/class-adapter-policy.php';
$root = realpath( $argv[1] );
$header = file_get_contents( $root . '/mcp-adapter.php', false, null, 0, 8192 );
if ( ! preg_match( '/^\s*\*\s*Version:\s*(\S+)/mi', $header, $match ) || $match[1] !== $argv[2] ) {
	throw new RuntimeException( 'Adapter version mismatch.' );
}
$result = AdapterPolicy::version_problem( $match[1] );
if ( $result || ! AdapterPolicy::reviewed( $root ) ) {
	throw new RuntimeException( $result ?: "MCP Adapter {$match[1]} has unreviewed files. Follow docs/adapter-policy.md before approving this package." );
}
echo "Adapter $match[1] static contract matches.\n";
