<?php
/**
 * The links under a calculator's name on our screen (SPEC §8 F6, F8).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Admin;

use Performant\QuantityCalculator\CalculatorType;
use WP_Post;

/**
 * Edit, Copy and Trash, or Restore and Delete permanently in the trash view. Reads only.
 */
final class RowActions {

	/**
	 * The row's links, already escaped.
	 *
	 * @param WP_Post $post  The calculator.
	 * @param bool    $trash Whether this is the trash view.
	 */
	public static function html( WP_Post $post, bool $trash ): string {
		$extra = $trash ? array( 'view' => 'trash' ) : array();
		$link  = static function ( string $action, string $label ) use ( $post, $extra ): string {
			$url = wp_nonce_url( Screen::url( array_merge( array( 'perfqty_action' => $action, 'id' => $post->ID ), $extra ) ), 'perfqty_' . $action . '_' . $post->ID ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			return sprintf( '<span class="%s"><a href="%s">%s</a></span>', esc_attr( $action ), esc_url( $url ), esc_html( $label ) );
		};
		if ( $trash ) {
			return implode( ' | ', array( $link( 'restore', __( 'Restore', 'performant-quantity-calculator-for-woocommerce' ) ), $link( 'delete', __( 'Delete permanently', 'performant-quantity-calculator-for-woocommerce' ) ) ) );
		}
		$parts = array( sprintf( '<span class="edit"><a href="%s">%s</a></span>', esc_url( (string) get_edit_post_link( $post->ID, 'raw' ) ), esc_html__( 'Edit', 'performant-quantity-calculator-for-woocommerce' ) ) );
		if ( metadata_exists( 'post', $post->ID, CalculatorType::META_DEFINITION ) ) {
			$parts[] = $link( 'copy', __( 'Copy', 'performant-quantity-calculator-for-woocommerce' ) );
		}
		$parts[] = $link( 'trash', __( 'Trash', 'performant-quantity-calculator-for-woocommerce' ) );
		return implode( ' | ', $parts );
	}
}
