<?php
/**
 * Build-time compatibility patch for wp-media/mcp-oauth v2.0. The dependency
 * uses one identifier for both the OAuth client and its WP credential bucket.
 * Give hosts a filter for the latter. The protocol client_id stays unchanged.
 */
declare(strict_types=1);

$path = dirname( __DIR__ ) . '/vendor/wp-media/mcp-oauth/inc/Auth/TokenEndpoint.php';
$source = file_get_contents( $path );
$original = '99cbdbca6b38acfedd36928a2dd8c9a84c483500e21af7ce89bc8373e64ae1bb';
$expected = 'f0ad732d0913c3187c8e8929b8e3dbb90c084a46b0a897b5973b081a7f1de2ac';
$replacements = [
	'const MAX_SESSIONS_PER_CLIENT = 5;' => "const MAX_SESSIONS_PER_CLIENT = 5;\n\tpublic const APPLICATION_ID_FILTER = 'wpmedia_mcp_oauth_application_id';",
	'$this->prune_sessions( $user_id, $client_id );' => "\$app_id = (string) apply_filters( self::APPLICATION_ID_FILTER, \$client_id );\n\t\t\$this->prune_sessions( \$user_id, \$app_id );",
	"'app_id' => \$client_id," => "'app_id' => \$app_id,",
];

if ( false === $source ) {
	throw new RuntimeException( 'Install the locked OAuth dependency before preparing it.' );
}
$hash = hash( 'sha256', $source );
if ( $hash === $expected ) {
	return;
}
$patched = strtr( $source, $replacements );
if ( $hash !== $original || hash( 'sha256', $patched ) !== $expected ) {
	throw new RuntimeException( 'The OAuth dependency changed. Review the site-specific credential patch before packaging.' );
}
if ( strlen( $patched ) !== file_put_contents( $path, $patched ) ) {
	throw new RuntimeException( 'Could not prepare the OAuth dependency.' );
}
