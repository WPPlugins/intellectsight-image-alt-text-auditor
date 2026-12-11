<?php
/**
 * Plugin Name: IntellectSight Image Alt Text Auditor
 * Description: Audits every image in your posts, pages and featured images for missing, empty, filename-style, generic or over-long alt text, then fixes them in one click with context-aware suggestions. Runs entirely on your own server — no account, no AI credits, no cloud service, no image limits.
 * Version: 1.0.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: IntellectSight
 * Author URI: https://intellectsight.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: intellectsight-image-alt-text-auditor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ISIAA_VERSION', '1.0.0' );
define( 'ISIAA_DB_VERSION', '1' );
define( 'ISIAA_FILE', __FILE__ );
define( 'ISIAA_PATH', plugin_dir_path( __FILE__ ) );
define( 'ISIAA_URL', plugin_dir_url( __FILE__ ) );

require_once ISIAA_PATH . 'includes/class-isiaa-scanner.php';
require_once ISIAA_PATH . 'includes/class-isiaa-admin.php';

/**
 * Create the results table.
 */
function isiaa_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$table   = $wpdb->prefix . 'isiaa_issues';
	$charset = $wpdb->get_charset_collate();

	dbDelta(
		"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			img_index int(11) NOT NULL DEFAULT 0,
			attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
			context varchar(10) NOT NULL DEFAULT 'content',
			src text NOT NULL,
			alt text NOT NULL,
			issue varchar(20) NOT NULL DEFAULT '',
			suggestion text NOT NULL,
			PRIMARY KEY  (id),
			KEY post_id (post_id),
			KEY issue (issue)
		) {$charset};"
	);

	update_option( 'isiaa_db_version', ISIAA_DB_VERSION );
}
register_activation_hook( __FILE__, 'isiaa_install' );

/**
 * Make sure the table exists after an update that skipped activation.
 */
function isiaa_maybe_upgrade() {
	if ( get_option( 'isiaa_db_version' ) !== ISIAA_DB_VERSION ) {
		isiaa_install();
	}
}
add_action( 'admin_init', 'isiaa_maybe_upgrade' );

if ( is_admin() ) {
	new ISIAA_Admin();
}
