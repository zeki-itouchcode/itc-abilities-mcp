<?php
/**
 * Removes this plugin's settings, role choices, connection grants and activity log.
 * Application Passwords belong to WordPress and stay until their owner removes them.
 */

declare(strict_types=1);

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$itc_mcp_sites = is_multisite() ? get_sites( [ 'fields' => 'ids', 'number' => 0 ] ) : [ get_current_blog_id() ];
foreach ( $itc_mcp_sites as $itc_mcp_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $itc_mcp_site );
	}
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'itc_abilities_mcp_' ) . '%' ) );
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( 'itc_abilities_mcp_' ) . '%' ) );
wp_cache_flush();
