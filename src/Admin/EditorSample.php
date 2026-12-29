<?php
/**
 * A line's "Offer a sample" part of the Calculator meta box: drawn and read (SPEC §8 F12, §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Admin;

/**
 * The fields are the same kind as the rest of the form; what is saved is what Definition::check() makes of them.
 */
final class EditorSample {

	/**
	 * Print the part for one line row.
	 *
	 * @param int                  $i    Line row number.
	 * @param array<string, mixed> $row  The row.
	 * @param array<string,string> $errs Errors, by path.
	 */
	public static function render( int $i, array $row, array $errs ): void {
		$sample = is_array( $row['sample'] ?? null ) ? $row['sample'] : array();
		$path   = "lines.$i.sample";
		$id     = (int) ( $sample['product_id'] ?? 0 );
		echo '<div data-perfqty-sample><strong>' . esc_html__( 'Offer a sample', 'performant-quantity-calculator-for-woocommerce' ) . '</strong> ';
		EditorForm::field( "$path.product_id", __( 'Sample product', 'performant-quantity-calculator-for-woocommerce' ), $id > 0 ? $id : '', $errs, 'product' );
		$product = $id > 0 ? wc_get_product( $id ) : false;
		$name    = $product ? $product->get_name() : '';
		EditorForm::field( "$path.label", __( 'Sample label', 'performant-quantity-calculator-for-woocommerce' ), $sample['label'] ?? '', $errs, 'text', array( 'placeholder' => $name ) );
		EditorForm::field( "$path.max_per_order", __( 'Limit per order', 'performant-quantity-calculator-for-woocommerce' ), $sample['max_per_order'] ?? '1', $errs, 'text' );
		if ( $product && ! isset( $errs[ "$path.product_id" ] ) ) {
			self::facts( $product );
		}
		echo '</div>';
	}

	/**
	 * The sample's price and shipping class as WooCommerce has them, read-only, and the link to edit it.
	 *
	 * @param \WC_Product $product The sample's product.
	 */
	private static function facts( \WC_Product $product ): void {
		$terms = get_the_terms( $product->get_id(), 'product_shipping_class' );
		$terms = is_array( $terms ) && array() !== $terms ? $terms : get_the_terms( $product->get_parent_id(), 'product_shipping_class' );
		$class = is_array( $terms ) && array() !== $terms ? reset( $terms )->name : '';
		$link  = admin_url( 'post.php?post=' . $product->get_id() . '&action=edit' );
		echo '<p class="description" data-perfqty-sample-facts>';
		echo wp_kses_post( wc_price( (float) wc_get_price_to_display( $product ) ) ) . ' &middot; ';
		echo esc_html( '' === $class ? __( 'No shipping class', 'performant-quantity-calculator-for-woocommerce' ) : $class );
		echo ' &middot; <a href="' . esc_url( $link ) . '">' . esc_html__( 'Edit product', 'performant-quantity-calculator-for-woocommerce' ) . '</a>';
		echo '</p>';
	}

	/**
	 * The sample a line row posted: empty when nothing was chosen or typed.
	 *
	 * @param array<string, mixed> $row A posted line row.
	 * @return array<string, string>
	 */
	public static function posted( array $row ): array {
		$raw = is_array( $row['sample'] ?? null ) ? $row['sample'] : array();
		$out = array();
		foreach ( array( 'product_id', 'label', 'max_per_order' ) as $field ) {
			$out[ $field ] = is_scalar( $raw[ $field ] ?? null ) ? (string) $raw[ $field ] : '';
		}
		$untouched = '' === $out['product_id'] && '' === $out['label'] && in_array( $out['max_per_order'], array( '', '1' ), true );
		return $untouched ? array() : $out;
	}
}
