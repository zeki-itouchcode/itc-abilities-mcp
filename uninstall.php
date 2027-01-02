<?php
/**
 * Remove the connector's site and network settings, user policy and activity.
 * WordPress owns Application Password records and their separate removal flow.
 *
 * @package ITC_Abilities_MCP
 */

declare(strict_types=1);

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

( static function (): void {
	global $wpdb;

	$prefix = $wpdb->esc_like( 'itcabmc_' ) . '%';

	if ( is_multisite() ) {
		$network_keys = $wpdb->get_results( $wpdb->prepare( "SELECT site_id, meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $prefix ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A one-time prefix scan enumerates owned rows before deleting them through core APIs.
		foreach ( $network_keys as $key ) {
			delete_network_option( (int) $key->site_id, $key->meta_key );
		}
	}

	$offset = 0;
	do {
		$sites = is_multisite() ? get_sites(
			array(
				'fields'  => 'ids',
				'number'  => 100,
				'offset'  => $offset,
				'orderby' => 'id',
				'order'   => 'ASC',
			)
		) : array( get_current_blog_id() );
		foreach ( $sites as $site ) {
			if ( is_multisite() ) {
				switch_to_blog( (int) $site );
			}
			$options = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $prefix ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A one-time prefix scan enumerates owned rows before deleting them through core APIs.
			$checks  = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_itcabmc_check_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Uninstall only, discard temporary discovery evidence.
			foreach ( $checks as $check ) {
				delete_transient( substr( $check, strlen( '_transient_' ) ) );
			}
			foreach ( $options as $option ) {
				delete_option( $option );
			}
			if ( is_multisite() ) {
				restore_current_blog();
			}
		}
		$batch_size = count( $sites );
		$offset    += $batch_size;
	} while ( 100 === $batch_size );

	$cursor = 0;
	do {
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT umeta_id FROM {$wpdb->usermeta} WHERE meta_key LIKE %s AND umeta_id > %d ORDER BY umeta_id LIMIT 250", $prefix, $cursor ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A one-time prefix scan enumerates owned rows before deleting them through core APIs.
		foreach ( $ids as $id ) {
			$cursor = (int) $id;
			delete_metadata_by_mid( 'user', $cursor );
		}
		$batch_size = count( $ids );
	} while ( 250 === $batch_size );
} )();
