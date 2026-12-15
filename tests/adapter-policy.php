<?php
declare(strict_types=1);

use ItouchCode\AbilitiesMcp\AdapterPolicy;

function wp_normalize_path( string $path ): string {
	return str_replace( '\\', '/', $path );
}

require dirname( __DIR__ ) . '/includes/class-adapter-policy.php';

function check_policy( bool $ok, string $test ): void {
	if ( ! $ok ) {
		throw new RuntimeException( $test );
	}
}

foreach ( [ '0.7.2', '0.7.3', '0.7.4', '0.7.12', '0.7.130' ] as $version ) {
	check_policy( '' === AdapterPolicy::version_problem( $version ), $version );
}
foreach ( [ '0.7.0', '0.7.1', '0.7.03', '0.7.3-alpha', '0.7.4+dev', '0.7', '0.8.0', '1.0.0', '', "0.7.3\n" ] as $version ) {
	check_policy( 'version' === AdapterPolicy::version_problem( $version ), $version );
}
foreach ( [ '0.0.0', '0.3.8', '0.4.1' ] as $version ) {
	check_policy( 'security' === AdapterPolicy::version_problem( $version ), $version );
}
check_policy( 'version' === AdapterPolicy::version_problem( '0.4.2' ), 'security boundary' );
check_policy( ! AdapterPolicy::reviewed( __DIR__ ), 'missing files' );
define( 'ITCABMC_BLOCKED_ADAPTER_VERSIONS', [ '0.7.4' ] );
check_policy( 'security' === AdapterPolicy::version_problem( '0.7.4' ), 'blocked patch' );
check_policy( '' === AdapterPolicy::version_problem( '0.7.5' ), 'fixed patch' );
echo "Adapter version and security checks passed.\n";
