<?php
/**
 * Remove the connector's site and network settings, user policy and activity.
 * WordPress owns Application Password records and their separate removal flow.
 */

declare(strict_types=1);

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$itc_mcp_prefix = $wpdb->esc_like( 'itc_abilities_mcp_' ) . '%';

if ( is_multisite() ) {
	$itc_mcp_network_keys = $wpdb->get_results( $wpdb->prepare( "SELECT site_id, meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $itc_mcp_prefix ) );
	foreach ( $itc_mcp_network_keys as $itc_mcp_key ) {
		delete_network_option( (int) $itc_mcp_key->site_id, $itc_mcp_key->meta_key );
	}
}

$itc_mcp_offset = 0;
do {
	$itc_mcp_sites = is_multisite() ? get_sites( [ 'fields' => 'ids', 'number' => 100, 'offset' => $itc_mcp_offset, 'orderby' => 'id', 'order' => 'ASC' ] ) : [ get_current_blog_id() ];
	foreach ( $itc_mcp_sites as $itc_mcp_site ) {
		if ( is_multisite() ) {
			switch_to_blog( (int) $itc_mcp_site );
		}
		$itc_mcp_options = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $itc_mcp_prefix ) );
		foreach ( $itc_mcp_options as $itc_mcp_option ) {
			delete_option( $itc_mcp_option );
		}
		if ( is_multisite() ) {
			restore_current_blog();
		}
	}
	$itc_mcp_offset += count( $itc_mcp_sites );
} while ( 100 === count( $itc_mcp_sites ) );

$itc_mcp_cursor = 0;
do {
	$itc_mcp_ids = $wpdb->get_col( $wpdb->prepare( "SELECT umeta_id FROM {$wpdb->usermeta} WHERE meta_key LIKE %s AND umeta_id > %d ORDER BY umeta_id LIMIT 250", $itc_mcp_prefix, $itc_mcp_cursor ) );
	foreach ( $itc_mcp_ids as $itc_mcp_id ) {
		$itc_mcp_cursor = (int) $itc_mcp_id;
		delete_metadata_by_mid( 'user', $itc_mcp_cursor );
	}
} while ( 250 === count( $itc_mcp_ids ) );
