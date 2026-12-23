<?php
/**
 * Test-only probe for tests/e2e/rest-session.spec.ts (SPEC §15, question 1). tests/ never ships
 * (.distignore).
 *
 * The spec copies this file into the tests site's wp-content/mu-plugins and removes it afterwards.
 * It registers perfqty-test/v1/session, which makes exactly the calls POST /cart will make
 * (milestone 4): wc_load_cart(), then add one Standard block to the cart.
 *
 * @package Performant\QuantityCalculator
 */

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'perfqty-test/v1',
			'/session',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => static function () {
					wc_load_cart();
					$product = get_posts(
						array(
							'post_type'   => 'product',
							'title'       => 'Standard block',
							'numberposts' => 1,
							'fields'      => 'ids',
						)
					);
					$key     = WC()->cart->add_to_cart( (int) ( $product[0] ?? 0 ), 1 );
					return array( 'added' => (bool) $key );
				},
			)
		);
	}
);
