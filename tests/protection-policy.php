<?php
/** Run with php, or load after WordPress on an isolated pilot.invalid lab copy. */
declare(strict_types=1);

use ItouchCode\AbilitiesMcp\ProtectionPolicy as Policy;

require_once __DIR__ . '/completion-guard.php';

function check_protection( bool $ok, string $test ): void {
	if ( ! $ok ) {
		throw new RuntimeException( $test );
	}
}

$offline = ! defined( 'ABSPATH' );
if ( $offline ) {
	final class TestProtectionEvents {
		public static array $events = [];
		public static function access_change( $event ) { self::$events[] = $event; }
	}
	class_alias( TestProtectionEvents::class, 'ItouchCode\AbilitiesMcp\Activity' );
	foreach ( [ 'request', 'admin', 'store-protection', 'protection-policy' ] as $part ) {
		require dirname( __DIR__ ) . '/includes/class-' . $part . '.php';
	}
	$site = 1;
	$options = [];
	function get_current_blog_id() { return $GLOBALS['site']; }
	function get_option( $key ) { return $GLOBALS['options'][ get_current_blog_id() ][ $key ] ?? false; }
	function update_option( $key, $value, $autoload ) {
		check_protection( Policy::OPTION === $key && false === $autoload, 'Only non-autoloaded site settings may change' );
		if ( ! empty( $GLOBALS['fail'] ) ) { return false; }
		$GLOBALS['options'][ get_current_blog_id() ][ $key ] = $value;
		return true;
	}
	function wp_set_current_user( $id ) { $GLOBALS['admin'] = 1 === $id; }
	function current_user_can( $cap ) { return 'manage_options' === $cap && $GLOBALS['admin']; }
	function add_action( $hook, $callback ) { $GLOBALS['hooks'][ $hook ] = $callback; }
	function do_action( $hook ) { $GLOBALS['hooks'][ $hook ](); }
	function wp_json_encode( $data, $flags = 0 ) { return json_encode( $data, $flags ); }
	function wp_unslash( $s ) { return stripslashes( $s ); }
	function sanitize_text_field( $s ) { return trim( $s ); }
	function __( $s, $domain ) { return $s; }
	function selected( $value, $selected ) { if ( (string) $value === (string) $selected ) { echo 'selected'; } }
	function esc_attr( $s ) { return htmlspecialchars( $s ); }
	function esc_url( $s ) { return esc_attr( $s ); }
	function esc_html( $s ) { return htmlspecialchars( $s, ENT_QUOTES, 'UTF-8', false ); }
	function esc_textarea( $s ) { return esc_attr( $s ); }
	function esc_html__( $s, $domain ) { return esc_html( $s ); }
	function esc_html_e( $s, $domain ) { echo esc_html( $s ); }
	function esc_attr_e( $s, $domain ) { echo esc_attr( $s ); }
	function admin_url( $path ) { return 'https://pilot.invalid/wp-admin/' . $path; }
	function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
	function wp_nonce_field( $action, $field, $referer ) {
		echo '<input type="hidden" name="' . $field . '" value="' . hash( 'sha256', $action ) . '">';
	}
	function wp_verify_nonce( $nonce, $action ) { return $nonce === hash( 'sha256', $action ); }
	function wp_die( $message, $title, $args ) { throw new RuntimeException( $message, $args['response'] ); }
	function wp_safe_redirect( $url ) { throw new RuntimeException( $url, 302 ); }
	Policy::register();
	check_protection( array_keys( $hooks ) === [ 'admin_enqueue_scripts', 'admin_post_itcabmc_protections' ], 'No public hooks' );
} else {
	check_protection(
		'cli' === PHP_SAPI && defined( 'WP_HTTP_BLOCK_EXTERNAL' ) && WP_HTTP_BLOCK_EXTERNAL && defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON
		&& 'local' === wp_get_environment_type() && 'https://pilot.invalid' === home_url() && is_file( ABSPATH . '.itc-protection-test' ),
		'Use a fresh temporary copy of the isolated pilot lab'
	);
	add_filter( 'wp_die_handler', static fn () => static function ( $message, $title, $args ) { throw new RuntimeException( $message, $args['response'] ); } );
	add_filter( 'wp_redirect', static function ( $url ) { throw new RuntimeException( $url, 302 ); } );
}

function protection_request( array $post, string $method ): void {
	$_SERVER['REQUEST_METHOD'] = $method;
	$_POST = array_map( static fn ( $item ) => is_string( $item ) ? addslashes( $item ) : $item, $post );
}
function protection_screen( array $post = [] ): string {
	protection_request( $post, $post ? 'POST' : 'GET' );
	ob_start();
	Policy::render();
	return ob_get_clean();
}
function protection_value( string $html, string $name ): string {
	check_protection( 1 === preg_match( '/<input [^>]*(?:name|id)="' . $name . '"[^>]*value="([^"]*)"/', $html, $matches ), 'Missing ' . $name );
	return html_entity_decode( $matches[1], ENT_QUOTES, 'UTF-8' );
}
function protection_apply( array $post, int $status, string $method = 'POST' ): void {
	protection_request( $post, $method );
	try {
		do_action( 'admin_post_itcabmc_protections' );
		throw new RuntimeException( 'No response' );
	} catch ( RuntimeException $e ) {
		check_protection( $status === $e->getCode(), 'Unexpected response ' . $e->getMessage() );
		if ( 302 === $status ) {
			check_protection( str_ends_with( $e->getMessage(), 'page=itcabmc-settings&saved=1#itcabmc-protections' ), 'Local redirect' );
		}
	}
}

$defaults = [ 'review' => false, 'store' => 'unchanged', 'blocks' => [], 'terms' => [] ];
$expected = [ 'review' => true, 'store' => 'read', 'blocks' => [ 'agency/lead', 'core/paragraph' ], 'terms' => [ 'R&D', 'L’été "2026": 50%', 'C:\Tours', '0', 'A &amp; B' ] ];
wp_set_current_user( 0 );
check_protection( '' === protection_screen(), 'No disclosure to visitors' );
wp_set_current_user( 1 );
$screen = protection_screen();
check_protection( Policy::current() === $defaults && false === get_option( Policy::OPTION ), 'Defaults require no writes' );
$export = protection_value( $screen, 'itcabmc-protection-export' );
check_protection( [ 'version' => 1 ] + $defaults === json_decode( $export, true ), 'Portable fields only' );
$edit = [
	'itcabmc_preview' => 'edit', 'itcabmc_edit_nonce' => protection_value( $screen, 'itcabmc_edit_nonce' ),
	'review' => '1', 'store' => 'read', 'blocks' => implode( "\r\n", $expected['blocks'] ), 'terms' => implode( "\n", $expected['terms'] ) . "\n",
];
$import = [ 'itcabmc_preview' => 'import', 'itcabmc_import_nonce' => protection_value( $screen, 'itcabmc_import_nonce' ) ];
$json = wp_json_encode( [ 'version' => 1 ] + $expected, JSON_PRETTY_PRINT );
$preview = protection_screen( $edit );
check_protection( str_contains( $preview, 'agency/lead' ) && str_contains( $preview, 'After saving' ) && str_contains( $preview, 'R&amp;D' ), 'Readable local comparison' );
check_protection( str_contains( $preview, 'A &amp;amp; B' ), 'Literal entities are distinct from their rendered characters' );
check_protection( ! $offline || str_contains( $preview, 'lookup is unavailable' ), 'Review flags unverified product lookup' );
check_protection( $preview === protection_screen( $import + [ 'itcabmc_document' => $json ] ), 'Edit and pasted policy preview identically' );
check_protection( false === get_option( Policy::OPTION ), 'Preview cannot persist' );
$confirm = [
	'itcabmc_confirm_nonce' => protection_value( $preview, 'itcabmc_confirm_nonce' ),
	'itcabmc_document' => protection_value( $preview, 'itcabmc_document' ),
	'confirm' => '1',
];
$invalid = [ $export, null, [], '{', str_repeat( ' ', 32768 ) . $json, '{"store":"block",' . substr( $json, 1 ), '{"vers\u0069on":1,' . substr( $json, 1 ) ];
foreach ( [
	[ 'version' => 2 ], [ 'version' => '1' ], [ 'review' => 1 ], [ 'store' => 'allow' ], [ 'blocks' => (object) [] ],
	[ 'blocks' => [ 'agency/*' ] ], [ 'blocks' => [ 'Agency/lead' ] ], [ 'terms' => [ 'x', 'x' ] ], [ 'terms' => [ true ] ],
	[ 'terms' => [ "a\nb" ] ], [ 'terms' => [ "hello\u{202e}" ] ], [ 'terms' => [ ' ' ] ], [ 'terms' => [ str_repeat( 'x', 121 ) ] ],
	[ 'terms' => array_map( 'strval', range( 0, 32 ) ) ], [ 'terms' => [ '</textarea>' ] ], [ 'abilities' => [] ], [ 'secret' => 'SENSITIVE' ],
] as $change ) {
	$invalid[] = wp_json_encode( $change + [ 'version' => 1 ] + $expected );
}
foreach ( $invalid as $i => $document ) {
	$html = protection_screen( $import + [ 'itcabmc_document' => $document ] );
	check_protection( ! str_contains( $html, 'itcabmc_confirm_nonce' ) && ! str_contains( $html, 'SENSITIVE' ), 'Reject invalid or unchanged document ' . $i );
}
foreach ( [ [ 'store' => 'other' ], [ 'review' => 'on' ], [ 'blocks' => [] ], [ 'terms' => null ], [ 'itcabmc_edit_nonce' => 'bad' ] ] as $change ) {
	check_protection( ! str_contains( protection_screen( $change + $edit ), 'itcabmc_confirm_nonce' ), 'Reject incomplete or forged edit' );
}
$invalid_edit = protection_screen( [ 'terms' => '</textarea><script>' ] + $edit );
check_protection( str_contains( $invalid_edit, 'agency/lead' ) && str_contains( $invalid_edit, '&lt;/textarea&gt;' ) && ! str_contains( $invalid_edit, '<script>' ), 'Redisplay an invalid edit for correction with escaped fields' );
wp_set_current_user( 0 );
protection_apply( $confirm, 403 );
wp_set_current_user( 1 );
protection_apply( $confirm, 403, 'GET' );
protection_apply( [ 'confirm' => '0' ] + $confirm, 400 );
protection_apply( [ 'itcabmc_document' => '{' ] + $confirm, 400 );
protection_apply( [ 'itcabmc_document' => $export ] + $confirm, 409 );
protection_apply( [ 'itcabmc_confirm_nonce' => $edit['itcabmc_edit_nonce'] ] + $confirm, 409 );
if ( $offline ) {
	$site = 2;
	protection_apply( $confirm, 409 );
	$site = 1;
	$fail = true;
	protection_apply( $confirm, 500 );
	$fail = false;
}
check_protection( false === get_option( Policy::OPTION ), 'Denied submissions have no effect' );
protection_apply( $confirm, 302 );
if ( $offline ) {
	check_protection( TestProtectionEvents::$events === [ 'protection_review', 'protection_store', 'protection_blocks', 'protection_terms' ], 'Only confirmed changes record the setting names, never the protected text' );
}
check_protection( $expected === Policy::current(), 'Exact selections saved' );
check_protection( ! str_contains( protection_screen( [ 'store' => 'block' ] + $edit ), 'itcabmc_confirm_nonce' ), 'Stale editor refused' );
protection_apply( $confirm, 409 );
$now = protection_screen();
check_protection( [ 'version' => 1 ] + $expected === json_decode( protection_value( $now, 'itcabmc-protection-export' ), true ), 'Exact phrases round trip' );
$reset = protection_screen( [ 'itcabmc_preview' => 'import', 'itcabmc_import_nonce' => protection_value( $now, 'itcabmc_import_nonce' ), 'itcabmc_document' => $export ] );
check_protection( str_contains( $reset, 'restore access' ) && $expected === Policy::current(), 'Removing restrictions requires a separate decision' );
if ( $offline ) {
	$site = 2;
	check_protection( $defaults === Policy::current(), 'Per-site settings' );
	$options[2][ Policy::OPTION ] = 'damaged';
	check_protection( ! Policy::readable(), 'Do not interpret unreadable protections as empty lists' );
	check_protection( Policy::current()['review'] && 'block' === Policy::current()['store'], 'Malformed option restricts publishing and store tools' );
	$site = 1;
}
protection_apply( [ 'itcabmc_confirm_nonce' => protection_value( $reset, 'itcabmc_confirm_nonce' ), 'itcabmc_document' => $export, 'confirm' => '1' ], 302 );
check_protection( $defaults === Policy::current(), 'Confirmed reset' );
echo ( $offline ? 'Offline' : 'WordPress' ) . " site protection checks passed.\n";
if ( $offline ) {
	$checks_finished = true;
}
