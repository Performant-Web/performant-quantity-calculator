<?php
/**
 * The product rules of a line and of its sample (SPEC §8 F1, F12, §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Definition;

use Performant\QuantityCalculator\Definition;
use WC_Product_Variation;

/**
 * Checks the products a line names. Split from Definition by job (SPEC §9).
 */
final class LineRules {

	public const MAX_PER_ORDER = 10;

	/**
	 * Why a product cannot be a line, or null when it can. One wc_get_product() per product and parent.
	 *
	 * @param int              $id      Product id.
	 * @param array<int, bool> $parents Parent ids already checked, by id (filled here).
	 * @param callable         $load    Loads a product by id.
	 */
	public static function product_error( int $id, array &$parents, callable $load ): ?string {
		$refused = __( 'Choose a simple product or one variation.', 'performant-quantity-calculator-for-woocommerce' );
		$product = $id > 0 ? $load( $id ) : false;
		if ( ! $product || 'publish' !== $product->get_status() ) {
			return $refused;
		}
		if ( $product instanceof WC_Product_Variation ) {
			$parent_id = $product->get_parent_id();
			if ( ! isset( $parents[ $parent_id ] ) ) {
				$parent                = $load( $parent_id );
				$parents[ $parent_id ] = $parent && $parent->is_type( 'variable' ) && 'publish' === $parent->get_status();
			}
			if ( ! $parents[ $parent_id ] ) {
				return $refused;
			}
			return in_array( '', array_map( 'strval', $product->get_attributes() ), true )
				? __( 'This variation leaves an attribute open. Choose a variation with every attribute set.', 'performant-quantity-calculator-for-woocommerce' )
				: null;
		}
		return $product->is_type( 'simple' ) ? null : $refused;
	}

	/**
	 * A line's sample: null when it has none, else { product_id, label, max_per_order } (F12).
	 *
	 * @param mixed                $raw     Typed sample.
	 * @param int                  $own_id  The line's own product.
	 * @param string               $path    Error path, ending in a dot.
	 * @param array<string,string> $errors  Errors, by path.
	 * @param array<int, bool>     $parents Parent ids already checked (shared with the lines).
	 * @param callable             $load    Loads a product by id.
	 * @return array{product_id: int, label: string, max_per_order: int}|null
	 */
	public static function sample( mixed $raw, int $own_id, string $path, array &$errors, array &$parents, callable $load ): ?array {
		if ( null === $raw || '' === $raw || array() === $raw ) {
			return null;
		}
		$raw = is_array( $raw ) ? $raw : array();
		$id  = absint( $raw['product_id'] ?? 0 );
		$err = $id > 0 && $id === $own_id
			? __( 'Choose a different product for the sample.', 'performant-quantity-calculator-for-woocommerce' )
			: self::product_error( $id, $parents, $load );
		if ( null !== $err ) {
			$errors[ $path . 'product_id' ] = $err;
		}
		$max = Definition::number( $raw['max_per_order'] ?? 1 );
		if ( null === $max || 0.0 !== fmod( $max, 1.0 ) || $max < 1 || $max > self::MAX_PER_ORDER ) {
			$errors[ $path . 'max_per_order' ] = __( 'Enter a whole number from 1 to 10.', 'performant-quantity-calculator-for-woocommerce' );
			$max                               = 1.0;
		}
		return array(
			'product_id'    => $id,
			'label'         => Definition::text( $raw['label'] ?? '', 80, $path . 'label', $errors ),
			'max_per_order' => (int) $max,
		);
	}
}
