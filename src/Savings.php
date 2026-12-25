<?php
/**
 * The saving on sale items (SPEC §8 F9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator;

use WC_Product;

/**
 * Only shows a difference: no quantity, price, total or cart item changes (SPEC §6.3).
 * Makes no query and loads no product; it works on the product ProductCheck already has.
 */
final class Savings {

	/**
	 * A row's regular total and saving, as numbers in the shop's display tax setting.
	 *
	 * @param WC_Product $product  The row's product (an ok row).
	 * @param int        $quantity The row's quantity.
	 * @return array{regular: float, saving: float}|null Null when the row has no saving to show.
	 */
	public static function row( WC_Product $product, int $quantity ): ?array {
		$regular_price = $product->get_regular_price();
		if ( ! $product->is_on_sale() || '' === $regular_price ) {
			return null;
		}
		$decimals   = wc_get_price_decimals();
		$at_regular = array(
			'price' => (float) $regular_price,
			'qty'   => $quantity,
		);
		$regular    = round( (float) wc_get_price_to_display( $product, $at_regular ), $decimals );
		$total      = round( (float) wc_get_price_to_display( $product, array( 'qty' => $quantity ) ), $decimals );
		$saving     = round( $regular - $total, $decimals );
		if ( $saving <= 0 ) {
			return null;
		}
		return array(
			'regular' => $regular,
			'saving'  => $saving,
		);
	}

	/**
	 * The two row fields.
	 *
	 * @param array{regular: float, saving: float}|null $amounts From row().
	 * @return array{regular_total_html: string, saving_html: string}
	 */
	public static function fields( ?array $amounts ): array {
		return array(
			'regular_total_html' => $amounts ? wc_price( $amounts['regular'] ) : '',
			'saving_html'        => $amounts ? wc_price( $amounts['saving'] ) : '',
		);
	}

	/**
	 * The list's saving: the sum of the rows' savings, empty when zero.
	 *
	 * @param array<int, float> $savings Each row's saving.
	 */
	public static function list_html( array $savings ): string {
		$sum = round( array_sum( $savings ), wc_get_price_decimals() );
		return $sum > 0 ? wc_price( $sum ) : '';
	}
}
