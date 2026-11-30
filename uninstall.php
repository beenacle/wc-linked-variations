<?php
/**
 * Fired when the plugin is uninstalled via the WordPress admin.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove the plugin's table, groups and options from the current site.
 */
function wclv_uninstall_site() {
	global $wpdb;

	$table = $wpdb->prefix . 'wclv_groups';
	$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	// 'any' skips trashed and auto-draft posts, so list them explicitly.
	$posts = get_posts( array(
		'post_type'      => 'wc_linked_vars',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'post_status'    => array( 'any', 'trash', 'auto-draft' ),
	) );

	foreach ( $posts as $post_id ) {
		wp_delete_post( $post_id, true );
	}

	delete_option( 'wclv_iconic_import_dismissed' );
	delete_option( 'wclv_product_group_index' );
	delete_option( 'wclv_db_version' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
		switch_to_blog( $site_id );
		wclv_uninstall_site();
		restore_current_blog();
	}
} else {
	wclv_uninstall_site();
}
