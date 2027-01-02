<?php
/** Treat a silent WordPress bootstrap exit as an incomplete test, even when PHP exits zero. */
declare(strict_types=1);

$checks_finished = false;
register_shutdown_function( static function () use ( &$checks_finished ): void {
	if ( ! $checks_finished ) {
		fwrite( STDERR, basename( $_SERVER['SCRIPT_FILENAME'] ) . " exited before completing its checks.\n" );
		exit( 1 );
	}
} );
