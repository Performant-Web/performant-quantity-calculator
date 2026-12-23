<?php
/**
 * A shortcode that draws WooCommerce's classic cart widget, dev only (tests/ never ships).
 * No classic theme is in the dev image, so cart.spec.ts copies this into mu-plugins and puts the shortcode on a page.
 *
 * @package Performant\QuantityCalculator
 */

add_shortcode(
	'perfqty_test_cart_widget',
	static function () {
		wp_enqueue_script( 'wc-cart-fragments' ); // A widget that is not in a sidebar does not make WooCommerce load it.
		ob_start();
		the_widget( 'WC_Widget_Cart', array( 'title' => 'Test cart' ) );
		return (string) ob_get_clean();
	}
);
