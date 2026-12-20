<?php
/**
 * A cart that counts add_to_cart() calls (SPEC §10).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests\Doubles;

/**
 * A cart that counts add_to_cart() calls (SPEC §10).
 */
class CountingCart extends \WC_Cart {

	/**
	 * Calls so far.
	 *
	 * @var int
	 */
	public int $calls = 0;

	/**
	 * Count, then add as WooCommerce does.
	 *
	 * @param int   $product_id     Product id.
	 * @param int   $quantity       Quantity.
	 * @param int   $variation_id   Variation id.
	 * @param array $variation      Attributes.
	 * @param array $cart_item_data Item data.
	 * @return string|bool
	 */
	public function add_to_cart( $product_id = 0, $quantity = 1, $variation_id = 0, $variation = array(), $cart_item_data = array() ) {
		++$this->calls;
		return parent::add_to_cart( $product_id, $quantity, $variation_id, $variation, $cart_item_data );
	}
}
