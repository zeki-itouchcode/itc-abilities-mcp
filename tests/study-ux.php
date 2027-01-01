<?php
/** Offline study UI and consent checks. The HTTP stub records requests in memory only. */
declare(strict_types=1);

namespace ItouchCode\AbilitiesMcp {
	function time(): int { return $GLOBALS['now']; }
	function random_bytes( int $length ): string {
		++$GLOBALS['codes'];
		return str_repeat( 'x', $length );
	}
}

namespace {
	use ItouchCode\AbilitiesMcp\Admin;
	use ItouchCode\AbilitiesMcp\ConnectionPolicy;
	use ItouchCode\AbilitiesMcp\RepeatStudy;

	const ABSPATH = __DIR__;
	const MINUTE_IN_SECONDS = 60;
	const DAY_IN_SECONDS = 86400;
	const WEEK_IN_SECONDS = 7 * DAY_IN_SECONDS;
	const STUDY = 'itcabmc_repeat_v1';

	foreach ( [ 'request', 'network-settings', 'adapter-screen', 'work-admin', 'admin', 'connection-policy', 'repeat-study' ] as $file ) {
		require dirname( __DIR__ ) . '/includes/class-' . $file . '.php';
	}

	$options = [ 'date_format' => 'Y-m-d', 'time_format' => 'H:i' ];
	$actions = $events = $requests = [];
	$now = 1735689600;
	$codes = 0;
	$administrator = $multisite = true;
	$environment = 'production';
	$_GET = [ 'page' => Admin::OVERVIEW ];
	$_SERVER['REQUEST_METHOD'] = 'POST';

	function check( bool $passed, string $reason ): void {
		if ( ! $passed ) { throw new RuntimeException( $reason ); }
	}
	function get_option( string $name, mixed $default = false ): mixed { return $GLOBALS['options'][ $name ] ?? $default; }
	function add_option( string $name, mixed $value, string $deprecated, bool $autoload ): bool {
		check( ! $autoload, 'Study options must stay out of autoload.' );
		if ( isset( $GLOBALS['options'][ $name ] ) ) { return false; }
		$GLOBALS['options'][ $name ] = $value;
		return true;
	}
	function delete_option( string $name ): void { unset( $GLOBALS['options'][ $name ] ); }
	function update_option( string $name, mixed $value ): void { $GLOBALS['options'][ $name ] = $value; }
	function is_multisite(): bool { return $GLOBALS['multisite']; }
	function current_user_can( string $cap ): bool { return $GLOBALS['administrator'] && 'manage_options' === $cap; }
	function is_admin(): bool { return true; }
	function add_action( string $name, callable $handler ): void { $GLOBALS['actions'][ $name ] = $handler; }
	function wp_add_privacy_policy_content( string $product, string $text ): void { $GLOBALS['policy'][ $product ] = $text; }
	function wp_unslash( string $value ): string { return $value; }
	function sanitize_text_field( string $value ): string { return $value; }
	function sanitize_key( string $value ): string { return $value; }
	function esc_html( string $value ): string { return htmlspecialchars( $value ); }
	function esc_html__( string $value ): string { return esc_html( $value ); }
	function esc_html_e( string $value ): void { echo esc_html( $value ); }
	function esc_url( string $value ): string { return esc_html( $value ); }
	function _n( string $one, string $many, int $count ): string { return 1 === $count ? $one : $many; }
	function number_format_i18n( int $count ): string { return (string) $count; }
	function wp_date( string $format, int $time ): string { return gmdate( $format, $time ); }
	function wp_json_encode( array $value ): string { return json_encode( $value, JSON_THROW_ON_ERROR ); }
	function home_url(): string { return 'https://fixture.example'; }
	function wp_hash( string $text ): string { return 'local-' . $text; }
	function admin_url( string $path ): string { return home_url() . '/wp-admin/' . $path; }
	function add_query_arg( array $args, string $url ): string { return $url . '?' . http_build_query( $args ); }
	function wp_get_environment_type(): string { return $GLOBALS['environment']; }
	function wp_next_scheduled( string $name ): int|false { return $GLOBALS['events'][ $name ] ?? false; }
	function wp_schedule_event( int $time, string $interval, string $name ): void {
		check( 'hourly' === $interval, 'Cadence changed.' );
		$GLOBALS['events'][ $name ] = $time;
	}
	function wp_clear_scheduled_hook( string $name ): void { unset( $GLOBALS['events'][ $name ] ); }
	function wp_safe_remote_post( string $url, array $args ): int {
		check( 'https://itouchcode.com/wp-json/itc-observe/v1/draft' === $url && 0 === $args['redirection'], 'Unexpected destination.' );
		$GLOBALS['requests'][] = $args['body'];
		return 204;
	}
	function wp_remote_retrieve_response_code( int $response ): int { return $response; }
	function wp_nonce_field( string $action ): void { check( 'itcabmc_repeat' === $action, 'Wrong nonce action.' ); }
	function check_admin_referer( string $action ): void {
		if ( $action !== ( $_POST['_wpnonce'] ?? '' ) ) { wp_die( 'Bad nonce.' ); }
	}
	final class Denied extends Exception {}
	final class Redirect extends Exception {}
	function wp_die( string $message ): never { throw new Denied( $message ); }
	function wp_safe_redirect( string $url ): never {
		check( Admin::url( RepeatStudy::PAGE ) === $url, 'Preferences should return to Product research.' );
		throw new Redirect();
	}
	function submit_preference( array $post, bool $permitted ): void {
		$_POST = $post;
		try {
			RepeatStudy::consent();
			throw new RuntimeException( 'No response.' );
		} catch ( Denied ) {
			check( ! $permitted, 'Valid choice was refused.' );
		} catch ( Redirect ) {
			check( $permitted, 'Unauthorized choice was accepted.' );
		}
	}
	function render( string $method ): string {
		ob_start();
		RepeatStudy::$method();
		return ob_get_clean();
	}
	function report_body( string $page ): string {
		check( 1 === preg_match( '~<pre[^>]*><code>([^<]+)</code></pre>~', $page, $match ), 'Missing escaped preview.' );
		return html_entity_decode( $match[1] );
	}

	$join = [ '_wpnonce' => 'itcabmc_repeat', 'share' => '1' ];
	RepeatStudy::register();
	check( ! $actions && '' === render( 'invitation' ) && '' === render( 'page' ), 'Study unavailable on Multisite.' );
	submit_preference( $join, false );
	$multisite = false;
	RepeatStudy::register();
	$actions['admin_init']();
	check( str_contains( $policy['ITC Abilities MCP'], '35 days' ), 'Privacy guide must describe retention.' );
	check( '' === render( 'invitation' ), 'No setup invitation before enabling the connector.' );
	$options[ ConnectionPolicy::ENABLED ] = true;
	$administrator = false;
	check( '' === render( 'invitation' ) && '' === render( 'page' ), 'Only administrators can see the study.' );
	submit_preference( $join, false );
	$administrator = true;
	submit_preference( [ 'share' => '1' ], false );
	$_SERVER['REQUEST_METHOD'] = 'GET';
	submit_preference( $join, false );
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_GET['page'] = Admin::ACTIVITY;
	check( '' === render( 'invitation' ), 'No invitation on other screens.' );
	$_GET['page'] = RepeatStudy::PAGE;
	check( RepeatStudy::PAGE === Admin::current_page(), 'Research must be an ITC admin page for responsive styles.' );
	$_GET['page'] = Admin::OVERVIEW;
	$before = $options;
	$invitation = render( 'invitation' );
	check( str_contains( $invitation, 'Dismiss permanently' ) && ! str_contains( $invitation, 'name="share"' ), 'Invitation must be dismissible and separate from consent.' );
	check( [ 'itcabmc_study_invited' => 1 ] === array_diff_key( $options, $before ) && '' === render( 'invitation' ), 'Show once per site using only a local marker.' );
	$after = $options;
	$off = render( 'page' );
	check( str_contains( $off, 'synthetic sample' ) && ! str_contains( $off, 'checked' ), 'Sample must be labelled and opt-in unchecked.' );
	$sample = json_decode( report_body( $off ), true, flags: JSON_THROW_ON_ERROR );
	check( str_repeat( '0', 32 ) === $sample['id'], 'Sample must not identify a site.' );
	check( [ 'id', 'start', 'connected', 'discoveryerror', 'failed', 'first', 'quick', 'repeat', 'complete' ] === array_keys( $sample ), 'Only the nine disclosed fields are permitted.' );
	RepeatStudy::note( 'draft' );
	check( 0 === $codes && ! $requests && ! $events && $after === $options, 'No participation before consent.' );

	submit_preference( $join, true );
	check( 1 === $codes && ! $requests && isset( $events['itcabmc_repeat_send'] ), 'Consent schedules one local study.' );
	check( null === json_decode( report_body( render( 'page' ) ), true )['first'], 'No backfill.' );
	RepeatStudy::note( 'draft' );
	$on = render( 'page' );
	$body = report_body( $on );
	$current = json_decode( $body, true, flags: JSON_THROW_ON_ERROR );
	check( array_keys( $sample ) === array_keys( $current ) && $current['quick'] && ! $current['repeat'], 'Incorrect preview.' );
	check( ! str_contains( $body, home_url() ) && ! $requests, 'Preview stays local and excludes site data.' );
	check( str_contains( $on, '15 days left' ) && str_contains( $on, '2025-01-16' ) && str_contains( $on, 'Stop sharing' ) && ! str_contains( $on, 'type="checkbox"' ), 'Countdown and direct withdrawal are required.' );
	$environment = 'staging';
	RepeatStudy::send();
	check( ! $requests && str_contains( render( 'page' ), 'paused' ), 'Only production sends reports.' );
	$environment = 'production';
	RepeatStudy::send();
	RepeatStudy::send();
	check( [ $body ] === $requests, 'Preview must match the request byte-for-byte, with no duplicate delivery.' );
	$now += DAY_IN_SECONDS;
	RepeatStudy::note( 'draft' );
	check( str_contains( render( 'page' ), '14 days left' ) && json_decode( report_body( render( 'page' ) ), true )['repeat'], 'Countdown and follow-up must reflect local state.' );
	submit_preference( [ '_wpnonce' => 'itcabmc_repeat', 'share' => '0' ], true );
	RepeatStudy::send();
	check( $after === $options && ! $events && [ $body ] === $requests && '' === render( 'invitation' ), 'Withdrawal must clear data, cancel reports and retain dismissal.' );

	// A site that joined before the invitation existed should never be prompted after cleanup.
	submit_preference( $join, true );
	unset( $options['itcabmc_study_invited'] );
	$now += 16 * DAY_IN_SECONDS;
	check( ! str_contains( render( 'page' ), $options[ STUDY ]['key'] ), 'Hide expired codes pending cron cleanup.' );
	RepeatStudy::send();
	check( [ $body ] === $requests && ! $events && $after === $options && '' === render( 'invitation' ), 'No late report or repeat invitation.' );

	submit_preference( $join, true );
	RepeatStudy::note( 'draft' );
	$now += WEEK_IN_SECONDS + 1;
	$final = report_body( render( 'page' ) );
	check( json_decode( $final, true )['complete'], 'Follow-up should be complete after the first draft plus seven days.' );
	RepeatStudy::send();
	check( [ $body, $final ] === $requests && ! $events && $after === $options, 'An acknowledged final report must end the study early.' );

	submit_preference( $join, true );
	$options[ STUDY ]['host'] = 'another-site';
	check( ! str_contains( render( 'page' ), $options[ STUDY ]['key'] ), 'Do not reveal a different site’s code.' );
	RepeatStudy::send();
	check( [ $body, $final ] === $requests && ! $events && $after === $options, 'A site copy must not report under another site’s consent.' );
	echo "Optional draft study UX and consent checks passed.\n";
}
