<?php
/**
 * What a line offers as a sample, and each sample's state (SPEC §8 F12, §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator;

/**
 * Reads the definition and the cart; writes nothing. A sample is an ordinary product with its own
 * price (SPEC §6.3), and the product is always the definition's, never the request's (§6.5).
 * A cart quantity is counted under the exact product the sample names (§15 question 7).
 */
final class Samples {

	public const MAX_TICKED = 20;

	/**
	 * The entries for the lines that gave a row and offer an available sample, in line order.
	 *
	 * @param array<string, mixed>             $definition A normalised definition.
	 * @param array<int, array<string, mixed>> $calc_rows  Calculation's rows.
	 * @param int[]                            $ticked     Line numbers the shopper ticked.
	 * @param ProductCheck                     $check      The request's product check.
	 * @return array<int, array<string, mixed>> Each with an internal product_id and max_per_order; see answer().
	 */
	public static function entries( array $definition, array $calc_rows, array $ticked, ProductCheck $check ): array {
		$lines   = array_values( (array) ( $definition['lines'] ?? array() ) );
		$entries = array();
		foreach ( $calc_rows as $row ) {
			$line   = (int) $row['line'];
			$sample = $lines[ $line - 1 ]['sample'] ?? null;
			if ( ! is_array( $sample ) ) {
				continue;
			}
			$id    = (int) $sample['product_id'];
			$max   = max( 1, (int) ( $sample['max_per_order'] ?? 1 ) );
			$state = self::state( $check, $id, $max );
			if ( 'unavailable' === $state['state'] ) {
				continue;
			}
			$product   = $check->product( $id );
			$label     = (string) ( $sample['label'] ?? '' );
			$entries[] = array(
				'line'          => $line,
				'label'         => '' !== $label ? $label : ( $product ? $product->get_name() : '' ),
				'url'           => $product ? (string) $product->get_permalink() : '',
				'price_html'    => $product ? wc_price( wc_get_price_to_display( $product ) ) : '',
				'state'         => $state['state'],
				'state_text'    => $state['text'],
				'selected'      => in_array( $line, $ticked, true ),
				'product_id'    => $id,
				'max_per_order' => $max,
			);
		}
		return $entries;
	}

	/**
	 * A sample's state for a quantity of 1: F4's table, then the limit per order.
	 *
	 * @param ProductCheck $check      The product check.
	 * @param int          $product_id The sample's product.
	 * @param int          $max        The limit per order.
	 * @return array{state: string, text: string}
	 */
	public static function state( ProductCheck $check, int $product_id, int $max ): array {
		$product = $check->product( $product_id );
		$state   = $check->state( $product, 1 );
		if ( $product && 'ok' === $state ) {
			$held = self::in_cart( $product_id );
			if ( $product->is_sold_individually() && $held > 0 ) {
				$state = 'limited';
			} elseif ( $held >= $max ) {
				return array(
					'state' => 'order_limit',
					/* translators: %s: the limit per order. */
					'text'  => sprintf( __( 'Limit of %s per order reached', 'performant-quantity-calculator-for-woocommerce' ), number_format_i18n( $max ) ),
				);
			}
		}
		return array(
			'state' => $state,
			'text'  => $check->state_text( $state, $product ),
		);
	}

	/**
	 * The entries as the answer shows them: no product id.
	 *
	 * @param array<int, array<string, mixed>> $entries From entries().
	 * @return array<int, array<string, mixed>>
	 */
	public static function answer( array $entries ): array {
		return array_map(
			static fn( array $e ): array => array_diff_key( $e, array_flip( array( 'product_id', 'max_per_order' ) ) ),
			$entries
		);
	}

	/**
	 * The ticked samples that are `ok`.
	 *
	 * @param array<int, array<string, mixed>> $entries From entries().
	 * @return array<int, array<string, mixed>>
	 */
	public static function addable( array $entries ): array {
		return array_values(
			array_filter(
				$entries,
				static fn( array $e ): bool => ! empty( $e['selected'] ) && 'ok' === $e['state']
			)
		);
	}

	/**
	 * How many of a product (or variation) the cart holds, over every cart line.
	 *
	 * @param int $product_id The product or variation id the sample names.
	 */
	public static function in_cart( int $product_id ): int {
		$cart = function_exists( 'WC' ) ? WC()->cart : null;
		if ( ! $cart instanceof \WC_Cart ) {
			return 0;
		}
		$held = 0;
		foreach ( (array) $cart->cart_contents as $item ) {
			$variation = (int) ( $item['variation_id'] ?? 0 );
			$own       = $variation > 0 ? $variation : (int) ( $item['product_id'] ?? 0 );
			if ( $own === $product_id ) {
				$held += (int) $item['quantity'];
			}
		}
		return $held;
	}
}
