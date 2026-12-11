<?php
/**
 * Remove plugin data on uninstall.
 *
 * @package IntellectSight_Image_Alt_Auditor
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}isiaa_issues" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL

delete_option( 'isiaa_db_version' );
delete_option( 'isiaa_last_scan' );
