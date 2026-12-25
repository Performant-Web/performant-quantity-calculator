<?php
/**
 * Copying a calculator (SPEC §8 F8).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Admin;

use Performant\QuantityCalculator\CalculatorType;
use Performant\QuantityCalculator\Problems;
use WP_Post;

/**
 * A stored definition to a new draft. Does not check the nonce or the capability: Screen does.
 */
final class Duplicator {

	/**
	 * Make the copy and check its products.
	 *
	 * @param WP_Post|null $source The calculator to copy.
	 * @return array{result: string, id: int} `result` is 'copied', 'gone', 'no_definition' or 'cap'; `id` is the copy's.
	 */
	public static function copy( ?WP_Post $source ): array {
		if ( null === $source || CalculatorType::POST_TYPE !== $source->post_type || 'trash' === $source->post_status ) {
			return array(
				'result' => 'gone',
				'id'     => 0,
			);
		}
		$definition = (string) get_post_meta( $source->ID, CalculatorType::META_DEFINITION, true );
		if ( '' === $definition ) {
			return array(
				'result' => 'no_definition',
				'id'     => 0,
			);
		}
		if ( CalculatorType::at_cap() ) {
			return array(
				'result' => 'cap',
				'id'     => 0,
			);
		}
		$name = '' === $source->post_title
			/* translators: %d: the calculator's id. */
			? sprintf( __( 'Calculator %d', 'performant-quantity-calculator-for-woocommerce' ), $source->ID )
			: $source->post_title;
		/* translators: %s: the name of the calculator that was copied. */
		$title = sprintf( __( 'Copy of %s', 'performant-quantity-calculator-for-woocommerce' ), $name );
		$id    = wp_insert_post(
			wp_slash(
				array(
					'post_type'   => CalculatorType::POST_TYPE,
					'post_status' => 'draft',
					'post_title'  => $title,
				)
			)
		);
		if ( $id < 1 ) {
			return array(
				'result' => 'gone',
				'id'     => 0,
			);
		}
		update_post_meta( $id, CalculatorType::META_DEFINITION, wp_slash( $definition ) );
		update_post_meta( $id, CalculatorType::META_VERSION, wp_slash( (string) get_post_meta( $source->ID, CalculatorType::META_VERSION, true ) ) );
		Problems::check( $id );
		return array(
			'result' => 'copied',
			'id'     => $id,
		);
	}
}
