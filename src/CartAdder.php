<?php
/**
 * Rows into the cart through WooCommerce, and the notices (SPEC §8 F5; §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator;

use WC_Cart;
use WC_Product;

/**
 * Adds each `ok` row the way WooCommerce's own add-to-cart does: its validation filter, then
 * add_to_cart() with no cart item data of ours (SPEC §6.3). It only ever adds to the cart
 * (SPEC §6.6); loading the session and the cart is the route's job.
 */
final class CartAdder {

	/**
	 * Products, loaded once per request through ProductCheck (SPEC §10).
	 *
	 * @var ProductCheck
	 */
	private ProductCheck $check;

	/**
	 * The cart.
	 *
	 * @var WC_Cart|null
	 */
	private ?WC_Cart $cart;

	/**
	 * Constructor.
	 *
	 * @param ProductCheck $check The ProductCheck that made the rows.
	 * @param WC_Cart|null $cart  The cart; defaults to WC()->cart.
	 */
	public function __construct( ProductCheck $check, ?WC_Cart $cart = null ) {
		$this->check = $check;
		$this->cart  = $cart ?? WC()->cart;
	}

	/**
	 * Add the list's `ok` rows to the cart.
	 *
	 * @param array<int, array<string, mixed>> $calc_rows Rows from Calculation::run(); the product ids come from here.
	 * @param array<int, array<string, mixed>> $rows      ProductCheck::rows() for them.
	 * @param array<int, array<string, mixed>> $samples   The ticked samples (Samples::entries(), selected only), added after the rows.
	 * @return array{added: array<int, array<string, mixed>>, not_added: array<int, array<string, mixed>>}
	 */
	public function add( array $calc_rows, array $rows, array $samples = array() ): array {
		$product_ids = array();
		foreach ( $calc_rows as $calc ) {
			$product_ids[ (int) $calc['line'] ] = (int) ( $calc['product_id'] ?? 0 );
		}

		$kept      = $this->errors();
		$added     = array();
		$not_added = array();
		foreach ( $rows as $row ) {
			$label    = (string) $row['label'];
			$quantity = (int) $row['quantity'];
			$reason   = 'ok' === ( $row['state'] ?? '' )
				? $this->add_row( $product_ids[ (int) $row['line'] ] ?? 0, $quantity )
				: (string) ( $row['state_text'] ?? '' );
			if ( null === $reason ) {
				$added[] = compact( 'label', 'quantity' );
			} else {
				$not_added[] = compact( 'label', 'quantity', 'reason' );
			}
		}
		foreach ( $samples as $sample ) {
			// Asked again now: an earlier sample may have used up the limit per order (F12).
			$id     = (int) $sample['product_id'];
			$now    = Samples::state( $this->check, $id, (int) $sample['max_per_order'] );
			$reason = 'ok' === $now['state'] ? $this->add_row( $id, 1 ) : $now['text'];
			$entry  = array(
				'label'    => (string) $sample['label'],
				'quantity' => 1,
				'sample'   => true,
			);
			if ( null === $reason ) {
				$added[] = $entry;
			} else {
				$not_added[] = $entry + array( 'reason' => $reason );
			}
		}
		$this->restore_errors( $kept );

		return compact( 'added', 'not_added' );
	}

	/**
	 * Validate and add one row.
	 *
	 * @param int $product_id Product or variation id.
	 * @param int $quantity   Quantity.
	 * @return string|null Null when added, else the reason.
	 */
	private function add_row( int $product_id, int $quantity ): ?string {
		$before  = count( $this->errors() );
		$product = $this->check->product( $product_id );
		$ok      = $product instanceof WC_Product && $this->cart instanceof WC_Cart;
		if ( $ok ) {
			$args = $this->cart_args( $product, $quantity );
			// WooCommerce's own filter; its add-to-cart handlers pass it add_to_cart()'s arguments (SPEC §16).
			$ok = (bool) apply_filters( 'woocommerce_add_to_cart_validation', true, ...$args ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
			$ok = $ok && false !== $this->cart->add_to_cart( ...$args );
		}
		if ( $ok ) {
			return null;
		}
		return $this->reason( array_slice( $this->errors(), $before ) );
	}

	/**
	 * The arguments of add_to_cart(): product id and quantity, and for a variation its id and attributes.
	 *
	 * @param WC_Product $product  Product or variation.
	 * @param int        $quantity Quantity.
	 * @return array<int, mixed>
	 */
	private function cart_args( WC_Product $product, int $quantity ): array {
		if ( $product->is_type( 'variation' ) && $product instanceof \WC_Product_Variation ) {
			return array( $product->get_parent_id(), $quantity, $product->get_id(), $product->get_variation_attributes() );
		}
		return array( $product->get_id(), $quantity );
	}

	/**
	 * The reason from the error notices raised for a row.
	 *
	 * @param array<int, mixed> $notices Error notices.
	 */
	private function reason( array $notices ): string {
		$texts = array();
		foreach ( $notices as $notice ) {
			$text = trim( wp_strip_all_tags( (string) ( is_array( $notice ) ? ( $notice['notice'] ?? '' ) : $notice ) ) );
			if ( '' !== $text ) {
				$texts[] = $text;
			}
		}
		return $texts ? implode( ' ', $texts ) : __( 'This item could not be added.', 'performant-quantity-calculator-for-woocommerce' );
	}

	/**
	 * The error notices in the session.
	 *
	 * @return array<int, mixed>
	 */
	private function errors(): array {
		return array_values( (array) wc_get_notices( 'error' ) );
	}

	/**
	 * Put back the error notices that were there before; the ones raised here are in the answer.
	 *
	 * @param array<int, mixed> $kept Error notices from before the loop.
	 */
	private function restore_errors( array $kept ): void {
		$notices = (array) wc_get_notices();
		unset( $notices['error'] );
		if ( $kept ) {
			$notices['error'] = $kept;
		}
		wc_set_notices( $notices );
	}
}
