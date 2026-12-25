<?php
/**
 * The v0.2 fixture's products (SPEC §12): the Floor calculator is added by F10's issue.
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests\Fixtures;

use RuntimeException;
use WC_Product_Simple;

/**
 * Creates the three v0.2 products on the current site. The v0.1 fixture is not changed.
 */
final class CalculatorsV02Fixture {

	/**
	 * Create the products and return their ids by key: tile, tile_sample, sale_brick.
	 *
	 * @return array<string, int>
	 * @throws RuntimeException When a product is not saved.
	 */
	public static function products(): array {
		if ( ! term_exists( 'small-parcel', 'product_shipping_class' ) ) {
			wp_insert_term( 'small-parcel', 'product_shipping_class', array( 'slug' => 'small-parcel' ) );
		}
		$class = get_term_by( 'slug', 'small-parcel', 'product_shipping_class' );

		return array(
			'tile'        => self::simple( 'Tile', '3.20' ),
			'tile_sample' => self::simple( 'Tile sample', '1.00', $class ? (int) $class->term_id : 0 ),
			'sale_brick'  => self::simple( 'Sale brick', '10.00', 0, '7.50' ),
		);
	}

	/**
	 * One simple product.
	 *
	 * @param string $name     Name.
	 * @param string $regular  Regular price.
	 * @param int    $class_id Shipping class term id, 0 for none.
	 * @param string $sale     Sale price, empty for none.
	 * @throws RuntimeException When the product is not saved.
	 */
	private static function simple( string $name, string $regular, int $class_id = 0, string $sale = '' ): int {
		$product = new WC_Product_Simple();
		$product->set_name( $name );
		$product->set_regular_price( $regular );
		$product->set_status( 'publish' );
		if ( '' !== $sale ) {
			$product->set_sale_price( $sale );
		}
		if ( $class_id > 0 ) {
			$product->set_shipping_class_id( $class_id );
		}
		$id = $product->save();
		if ( $id < 1 ) {
			throw new RuntimeException( "Fixture: product {$name} was not created." );
		}
		return $id;
	}
}
