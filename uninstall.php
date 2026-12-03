<?php
/**
 * Remove RankCiter data: the AI visit counts, settings and cached scores.
 * Site Fixes backups stay in post meta, so applied changes can still be reviewed.
 *
 * @package RankCiter
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;
foreach ( array( 'rankciter_ai_visits', 'rankciter_ai_hits' ) as $rankciter_name ) {
	$rankciter_table = $wpdb->prefix . $rankciter_name;
	$wpdb->query( "DROP TABLE IF EXISTS {$rankciter_table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
}
delete_option( 'rankciter_db_version' );
delete_option( 'rankciter_db_error' );
delete_transient( 'rankciter_db_retry' );
delete_option( 'rankciter_key_backup' );
delete_transient( 'rankciter_selftest_result' );
delete_metadata( 'post', 0, '_rankciter_ready', '', true );
delete_transient( 'rankciter_summary' );
delete_transient( 'rankciter_ref_rate' );
wp_clear_scheduled_hook( 'rankciter_cleanup' );
// Shared with the older RankCiter Connect plugin; only remove when that plugin isn't installed.
if ( ! file_exists( WP_PLUGIN_DIR . '/rankciter-connect/rankciter-connect.php' ) ) {
	delete_option( 'rankciter_connect_key' );
	delete_option( 'rankciter_connect_status' );
	wp_clear_scheduled_hook( 'rankciter_connect_sync' );
}
