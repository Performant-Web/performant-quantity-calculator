<?php
/**
 * A product and a quantity to a state and prices (SPEC §8 F4, F6; §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator;

use WC_Product;

/**
 * Reads WooCommerce, never writes it: prices come from WooCommerce's own functions (SPEC §6.3),
 * and no session or cart is loaded here (the routes decide that).
 */
final class ProductCheck {

	/**
	 * The product loader.
	 *
	 * @var callable
	 */
	private $load;

	/**
	 * Products loaded in this request, by id (false for a missing one).
	 *
	 * @var array<int, WC_Product|false>
	 */
	private array $products = array();

	/**
	 * Product id of each line seen by rows(), for total_html().
	 *
	 * @var array<int, int>
	 */
	private array $line_products = array();

	/**
	 * Saving of each ok row by line, for saving_html() (SPEC §8 F9).
	 *
	 * @var array<int, float>
	 */
	private array $line_savings = array();

	/**
	 * Constructor.
	 *
	 * @param callable|null $load Loads a product by id; defaults to wc_get_product().
	 */
	public function __construct( ?callable $load = null ) {
		$this->load = $load ?? 'wc_get_product';
	}

	/**
	 * F4's rows for Calculation's rows, in the same order.
	 *
	 * @param array<int, array<string, mixed>> $calc_rows Rows from Calculation::run().
	 * @return array<int, array<string, mixed>>
	 */
	public function rows( array $calc_rows ): array {
		$out = array();
		foreach ( $calc_rows as $row ) {
			$out[] = $this->row( $row );
		}
		return $out;
	}

	/**
	 * Is this product unavailable to a shopper (F6 reuses F4's rule)?
	 *
	 * @param int $product_id Product or variation id.
	 */
	public function unavailable( int $product_id ): bool {
		$product = $this->product( $product_id );
		return ! $product || $this->is_unavailable( $product );
	}

	/**
	 * Number of rows that can be added.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows from rows().
	 */
	public function addable( array $rows ): int {
		return count( $this->ok_rows( $rows ) );
	}

	/**
	 * The list's total, shown the way the shop shows prices.
	 *
	 * @param array<int, array<string, mixed>> $rows    Rows from rows().
	 * @param array<int, array<string, mixed>> $samples Ticked `ok` samples (Samples::addable()).
	 */
	public function total_html( array $rows, array $samples = array() ): string {
		$total    = 0.0;
		$decimals = wc_get_price_decimals();
		foreach ( $samples as $sample ) {
			$product = $this->product( (int) $sample['product_id'] );
			if ( $product ) {
				$total += round( (float) wc_get_price_to_display( $product ), $decimals );
			}
		}
		foreach ( $this->ok_rows( $rows ) as $row ) {
			$product = $this->product( $this->line_products[ (int) $row['line'] ] ?? 0 );
			if ( $product ) {
				$total += round( (float) wc_get_price_to_display( $product, array( 'qty' => (int) $row['quantity'] ) ), $decimals );
			}
		}
		$html = wc_price( round( $total, $decimals ) );
		if ( wc_tax_enabled() ) {
			$incl  = 'incl' === get_option( 'woocommerce_tax_display_shop' );
			$html .= ' ' . ( $incl ? WC()->countries->inc_tax_or_vat() : WC()->countries->ex_tax_or_vat() );
		}
		return $html;
	}

	/**
	 * The list's saving on sale items, empty when there is none (F9).
	 *
	 * @param array<int, array<string, mixed>> $rows    Rows from rows().
	 * @param array<int, array<string, mixed>> $samples Ticked `ok` samples (Samples::addable()).
	 */
	public function saving_html( array $rows, array $samples = array() ): string {
		$savings = array();
		foreach ( $samples as $sample ) {
			$product   = $this->product( (int) $sample['product_id'] );
			$amounts   = $product ? Savings::row( $product, 1 ) : null;
			$savings[] = $amounts['saving'] ?? 0.0;
		}
		foreach ( $this->ok_rows( $rows ) as $row ) {
			$savings[] = $this->line_savings[ (int) $row['line'] ] ?? 0.0;
		}
		return Savings::list_html( $savings );
	}

	/**
	 * The rows in the ok state.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows.
	 * @return array<int, array<string, mixed>>
	 */
	private function ok_rows( array $rows ): array {
		return array_filter(
			$rows,
			static fn( $row ) => 'ok' === ( $row['state'] ?? '' )
		);
	}

	/**
	 * One row.
	 *
	 * @param array<string, mixed> $calc A Calculation row.
	 * @return array<string, mixed>
	 */
	private function row( array $calc ): array {
		$line     = (int) $calc['line'];
		$quantity = (int) $calc['quantity'];
		$id       = (int) ( $calc['product_id'] ?? 0 );
		$product  = $this->product( $id );
		$state    = $this->state( $product, $quantity );
		$label    = (string) ( $calc['label'] ?? '' );
		if ( '' === $label ) {
			/* translators: %d: the line's number. */
			$label = $product ? $product->get_name() : sprintf( __( 'Item %d', 'performant-quantity-calculator-for-woocommerce' ), $line );
		}
		$ok                           = $product && 'ok' === $state;
		$this->line_products[ $line ] = $id;
		$amounts                      = $ok ? Savings::row( $product, $quantity ) : null;
		$this->line_savings[ $line ]  = $amounts['saving'] ?? 0.0;

		return array_merge(
			array(
				'line'       => $line,
				'label'      => $label,
				'url'        => $product && 'unavailable' !== $state ? (string) $product->get_permalink() : '',
				'quantity'   => $quantity,
				'explain'    => (string) ( $calc['explain'] ?? '' ),
				'working'    => (string) ( $calc['working'] ?? '' ),
				'state'      => $state,
				'state_text' => $this->state_text( $state, $product ),
				'price_html' => $ok ? wc_price( wc_get_price_to_display( $product ) ) : '',
				'total_html' => $ok ? wc_price( wc_get_price_to_display( $product, array( 'qty' => $quantity ) ) ) : '',
			),
			Savings::fields( $amounts )
		);
	}

	/**
	 * The first matching state of F4's table.
	 *
	 * @param WC_Product|false $product  Product.
	 * @param int              $quantity Quantity.
	 */
	public function state( $product, int $quantity ): string {
		if ( ! $product || $this->is_unavailable( $product ) ) {
			return 'unavailable';
		}
		if ( ! $product->is_in_stock() ) {
			return 'out_of_stock';
		}
		if ( ! $product->has_enough_stock( $quantity ) ) {
			return 'short';
		}
		if ( $product->is_sold_individually() && $quantity > 1 ) {
			return 'limited';
		}
		return 'ok';
	}

	/**
	 * Missing, not published, not purchasable, or a variation with a bad parent.
	 *
	 * @param WC_Product $product Product.
	 */
	private function is_unavailable( WC_Product $product ): bool {
		if ( 'publish' !== $product->get_status() || ! $product->is_purchasable() ) {
			return true;
		}
		if ( $product->get_parent_id() > 0 ) {
			$parent = $this->product( $product->get_parent_id() );
			return ! $parent || 'publish' !== $parent->get_status();
		}
		return false;
	}

	/**
	 * The state's text.
	 *
	 * @param string           $state   State.
	 * @param WC_Product|false $product Product.
	 */
	public function state_text( string $state, $product ): string {
		switch ( $state ) {
			case 'unavailable':
				return __( 'Not available online', 'performant-quantity-calculator-for-woocommerce' );
			case 'out_of_stock':
				return __( 'Out of stock', 'performant-quantity-calculator-for-woocommerce' );
			case 'short':
				/* translators: %s: the stock quantity. */
				return sprintf( __( 'Only %s in stock', 'performant-quantity-calculator-for-woocommerce' ), number_format_i18n( wc_stock_amount( $product ? $product->get_stock_quantity() : 0 ) ) );
			case 'limited':
				return __( 'Limited to 1 per order', 'performant-quantity-calculator-for-woocommerce' );
		}
		return '';
	}

	/**
	 * A product by id, loaded once per request.
	 *
	 * @param int $id Product id.
	 * @return WC_Product|false
	 */
	public function product( int $id ) {
		if ( $id < 1 ) {
			return false;
		}
		if ( ! array_key_exists( $id, $this->products ) ) {
			$loaded                = ( $this->load )( $id );
			$this->products[ $id ] = $loaded instanceof WC_Product ? $loaded : false;
		}
		return $this->products[ $id ];
	}
}
