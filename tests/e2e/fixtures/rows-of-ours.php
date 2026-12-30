<?php
/**
 * Test-only: the rows of ours that SPEC §12 "Must never 8" counts, for tests/e2e/calculator.spec.ts.
 * Run with `wp eval-file <this file>`. It uses no plugin code, like leftovers.php.
 *
 * Prints one JSON object, keys sorted: `options` (option names with our prefix), `postmeta` (rows per
 * meta key with our prefix, on any post), `usermeta` (all user meta rows), `orders` and `order_meta`
 * (the HPOS tables when HPOS is on, `shop_order` posts when off), and `sessions_hold_ours` (whether any
 * WooCommerce session holds our prefix).
 *
 * @package Performant\QuantityCalculator
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfqty_like = '%' . $wpdb->esc_like( 'perfqty' ) . '%';
$perfqty_hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

$perfqty_postmeta = array();
foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, COUNT(*) AS n FROM {$wpdb->postmeta} WHERE meta_key LIKE %s GROUP BY meta_key", $perfqty_like ), ARRAY_A ) as $perfqty_row ) {
	$perfqty_postmeta[ $perfqty_row['meta_key'] ] = (int) $perfqty_row['n'];
}
$perfqty_options = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfqty_like ) );

if ( $perfqty_hpos ) {
	$perfqty_orders     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders" );
	$perfqty_order_meta = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders_meta" );
} else {
	$perfqty_orders     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'shop_order'" );
	$perfqty_order_meta = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = 'shop_order'" );
}

$perfqty_sessions = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}woocommerce_sessions WHERE session_value LIKE %s", $perfqty_like ) );

$perfqty_out = array(
	'options'            => array_values( array_unique( $perfqty_options ) ),
	'postmeta'           => $perfqty_postmeta,
	'usermeta'           => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->usermeta}" ),
	'orders'             => $perfqty_orders,
	'order_meta'         => $perfqty_order_meta,
	'sessions_hold_ours' => $perfqty_sessions > 0,
);
sort( $perfqty_out['options'] );
ksort( $perfqty_out['postmeta'] );
ksort( $perfqty_out );
echo wp_json_encode( $perfqty_out );
