<?php
/**
 * Prepare the locked OAuth dependency for site-specific session limits.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp\Build;

/** Apply the reviewed credential-bucket change during Composer installation. */
final class OAuthPreparation {
	/**
	 * Verify the upstream bytes and apply the patch once.
	 *
	 * @throws \RuntimeException When the dependency cannot be safely prepared.
	 */
	public static function prepare(): void {
		if ( 'cli' !== PHP_SAPI ) {
			throw new \RuntimeException( 'OAuth preparation requires the command line.' );
		}

		$path         = dirname( __DIR__ ) . '/vendor/wp-media/mcp-oauth/inc/Auth/TokenEndpoint.php';
		$source       = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local Composer dependency, before WordPress is available.
		$original     = '99cbdbca6b38acfedd36928a2dd8c9a84c483500e21af7ce89bc8373e64ae1bb';
		$expected     = 'f0ad732d0913c3187c8e8929b8e3dbb90c084a46b0a897b5973b081a7f1de2ac';
		$replacements = array(
			'const MAX_SESSIONS_PER_CLIENT = 5;' => "const MAX_SESSIONS_PER_CLIENT = 5;\n\tpublic const APPLICATION_ID_FILTER = 'wpmedia_mcp_oauth_application_id';",
			'$this->prune_sessions( $user_id, $client_id );' => "\$app_id = (string) apply_filters( self::APPLICATION_ID_FILTER, \$client_id );\n\t\t\$this->prune_sessions( \$user_id, \$app_id );",
			"'app_id' => \$client_id,"           => "'app_id' => \$app_id,",
		);

		if ( false === $source ) {
			throw new \RuntimeException( 'Install the locked OAuth dependency before preparing it.' );
		}
		$hash = hash( 'sha256', $source );
		if ( $hash === $expected ) {
			return;
		}
		$patched = strtr( $source, $replacements );
		if ( $hash !== $original || hash( 'sha256', $patched ) !== $expected ) {
			throw new \RuntimeException( 'The OAuth dependency changed. Review the site-specific credential patch before packaging.' );
		}
		if ( strlen( $patched ) !== file_put_contents( $path, $patched ) ) { // phpcs:ignore PluginCheck.CodeAnalysis.WriteFile.PluginDirectoryWrite, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- CLI-only Composer build step writes only the checksum-verified dependency.
			throw new \RuntimeException( 'Could not prepare the OAuth dependency.' );
		}
	}
}
