<?php
/** WP-CLI only. Exercise a legacy Editor on the existing test sites inside a rolled-back transaction. */

use ItouchCode\AbilitiesMcp\AbilityAccess;
use ItouchCode\AbilitiesMcp\AccountAccess;
use ItouchCode\AbilitiesMcp\ClientRegistry;
use ItouchCode\AbilitiesMcp\ConnectionPolicy;
use ItouchCode\AbilitiesMcp\NetworkSettings;
use ItouchCode\AbilitiesMcp\PrefixUpgrade;

global $wpdb;
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! WP_DEBUG || wp_using_ext_object_cache()
	|| ! in_array( home_url(), [ 'https://test.apps.itouchcode.be', 'https://multisite.apps.itouchcode.be/client-a', 'https://multisite.apps.itouchcode.be/client-b' ], true )
	|| '1' !== (string) $wpdb->get_var( 'SELECT @@in_transaction' ) ) {
	throw new RuntimeException( 'Requires a rollback-only test session.' );
}
foreach ( array_filter( [ $wpdb->options, $wpdb->users, $wpdb->usermeta, $wpdb->sitemeta ] ) as $table ) {
	if ( ! str_contains( $wpdb->get_row( "SHOW CREATE TABLE $table", ARRAY_N )[1], 'CREATE TEMPORARY TABLE' ) ) {
		throw new RuntimeException( 'Only run against connection-local temporary tables.' );
	}
}
$check = static function ( $pass, $what ) {
	if ( ! $pass ) {
		throw new RuntimeException( $what );
	}
	echo "PASS $what\n";
};
add_filter( 'pre_wp_mail', '__return_true' );
$id = wp_insert_user( [ 'user_login' => 'itcabmc-' . wp_generate_password( 12, false ), 'user_pass' => wp_generate_password( 40 ), 'role' => 'editor' ] );
$check( is_int( $id ), 'Temporary editor' );
wp_set_current_user( $id );
$site = get_current_blog_id();
$client = 'https://chatgpt.com/oauth/codex/client.json';
$record = WP_Application_Passwords::create_new_application_password( $id, [ 'name' => 'QA', 'app_id' => ClientRegistry::application_id( $client ) ] );
$check( ! is_wp_error( $record ), 'Test connection' );
$uuid = $record[1]['uuid'];
unset( $record );
$old = 'itc_abilities_mcp_';
$draft = 'itc-content/create-draft-post';
$new = 'itcabmc-content/create-draft-post';
$grant = [ 'editorial_v1' => [ $draft ] ];
$policy = [ 'editorial_v1' => [ $draft, 'itc-content/publish-post' ] ];
$binding = 'generation:person';
if ( is_multisite() ) {
	$member = AccountAccess::membership_id( $id );
	$binding .= ':member-' . $member;
	$policy = [ 'membership' => $member, 'abilities' => $policy ];
	delete_network_option( null, 'itcabmc_prefix_version' );
	delete_network_option( null, 'itcabmc_paused' );
	update_network_option( null, $old . 'paused', '1' );
	update_network_option( null, $old . 'role_template_qa', [ 'abilities' => [ $draft ] ] );
}
delete_option( 'itcabmc_prefix_version' );
foreach ( [ 'role_qa' => [ $draft, 'itc-forms/set-retention', 'itcabmc-content/publish-page' ], 'activity' => [ [ 'ability' => $draft ] ], 'site_generation' => 'generation', 'activity_settings' => [ 'log' => false ], 'known_abilities' => [ $draft ] ] as $suffix => $value ) {
	delete_option( 'itcabmc_' . $suffix );
	update_option( $old . $suffix, $value, false );
}
foreach ( [ "user_policy_$site" => $policy, "access_$site" => 'person', "access_{$site}_$uuid" => $binding, "{$site}_$uuid" => $grant ] as $suffix => $value ) {
	update_user_meta( $id, $old . $suffix, $value );
}
$check( PrefixUpgrade::ready() && PrefixUpgrade::ready(), 'Upgrade can run twice' );
if ( is_multisite() ) {
	$check( NetworkSettings::paused() && [ $new ] === get_network_option( null, 'itcabmc_role_template_qa' )['abilities'], 'Network pause and template' );
	update_network_option( null, 'itcabmc_paused', false );
}
$check( [ $new ] === AbilityAccess::defaults( 'qa' ), 'Legacy role retains only reviewed built-ins' );
$check( [ $new ] === get_option( 'itcabmc_known_abilities' ) && $draft === get_option( 'itcabmc_activity' )[0]['ability'] && ! get_option( 'itcabmc_activity_settings' )['log'], 'Known abilities, original activity and logging preference' );
$check( null !== ConnectionPolicy::connection( $id, $uuid ), 'Existing session remains bound to its site' );
$check( [ $new, 'itcabmc-content/publish-post' ] === AbilityAccess::user_policy( $id ) && [ $new ] === AbilityAccess::connection_abilities( $id, $uuid ), 'Custom connection remains narrower than user policy' );
$check( ! metadata_exists( 'user', $id, $old . "user_policy_$site" ) && ! get_option( $old . 'role_qa' ), 'Old keys retired' );
$check( WP_Application_Passwords::delete_application_password( $id, $uuid ) && ! ConnectionPolicy::connection( $id, $uuid ) && ! metadata_exists( 'user', $id, ConnectionPolicy::grant_key( $uuid ) ), 'Revocation removes migrated grant' );
delete_option( 'itcabmc_prefix_version' );
update_option( $old . 'role_qa', [] );
$check( ! PrefixUpgrade::ready() && ! get_option( 'itcabmc_prefix_version' ), 'Conflicting settings pause startup' );
$check( '1' === (string) $wpdb->get_var( 'SELECT @@in_transaction' ), 'Transaction remains isolated' );
$wpdb->query( 'ROLLBACK' );
