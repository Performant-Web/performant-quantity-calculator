<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\QuantityCalculator
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfqty_like  = '%' . $wpdb->esc_like( 'perfqty' ) . '%';
$perfqty_found = array();
$perfqty_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfqty_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfqty_found[] = $where . ':' . $name;
	}
};

$perfqty_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfqty_sites as $perfqty_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfqty_site );
	}
	$perfqty_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfqty_like ) );
	$perfqty_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfqty_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfqty_hooks ) {
		foreach ( array_keys( (array) $perfqty_hooks ) as $perfqty_hook ) {
			if ( false !== strpos( (string) $perfqty_hook, 'perfqty' ) ) {
				$perfqty_found[] = 'cron:' . $perfqty_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfqty_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfqty' ) . '%' ) );
	$perfqty_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfqty_groups ) ) ) ) {
		$perfqty_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfqty_groups} WHERE slug LIKE %s", $perfqty_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfqty_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfqty_like ) );
}
$perfqty_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfqty_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfqty*' ) as $perfqty_path ) {
	$perfqty_found[] = 'uploads:' . basename( (string) $perfqty_path );
}

$perfqty_found = array_values( array_unique( $perfqty_found ) );
sort( $perfqty_found );
echo wp_json_encode( $perfqty_found );
