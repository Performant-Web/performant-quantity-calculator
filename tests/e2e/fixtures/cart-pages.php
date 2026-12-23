<?php
/**
 * Creates the pages cart.spec.ts needs: a Mini-Cart block page, a classic-widget page (needs cart-widget.php)
 * and a cart page with the [woocommerce_cart] shortcode. Run with: wp eval-file tests/e2e/fixtures/cart-pages.php
 *
 * @package Performant\QuantityCalculator
 */

$perfqty_wall = get_posts(
	array(
		'post_type'   => 'perfqty_calc',
		'title'       => 'Wall',
		'post_status' => 'any',
		'numberposts' => 1,
		'fields'      => 'ids',
	)
);
$perfqty_calc = '[performant_quantity_calculator id="' . (int) reset( $perfqty_wall ) . '"]';
$perfqty_pages = array(
	'Mini-cart test'      => '<!-- wp:woocommerce/mini-cart /-->' . "\n\n" . $perfqty_calc,
	'Cart widget test'    => '[perfqty_test_cart_widget]' . "\n\n" . $perfqty_calc,
	'Cart shortcode test' => '[woocommerce_cart]',
);
foreach ( $perfqty_pages as $perfqty_title => $perfqty_content ) {
	$perfqty_old = get_posts(
		array(
			'post_type'   => 'page',
			'title'       => $perfqty_title,
			'post_status' => 'any',
			'numberposts' => 20,
			'fields'      => 'ids',
		)
	);
	foreach ( $perfqty_old as $perfqty_id ) {
		wp_delete_post( $perfqty_id, true );
	}
	wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $perfqty_title,
			'post_content' => $perfqty_content,
		)
	);
}
