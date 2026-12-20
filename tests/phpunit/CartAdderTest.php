<?php
/**
 * CartAdder (SPEC §8 F5; §12 P3).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests;

use Performant\QuantityCalculator\CartAdder;
use Performant\QuantityCalculator\Calculation;
use Performant\QuantityCalculator\Definition;
use Performant\QuantityCalculator\ProductCheck;
use Performant\QuantityCalculator\Tests\Doubles\CountingCart;
use Performant\QuantityCalculator\Tests\Fixtures\CalculatorsFixture;
use WP_UnitTestCase;

/**
 * Covers CartAdder.
 */
class CartAdderTest extends WP_UnitTestCase {

	/**
	 * Fixture ids.
	 *
	 * @var array<string, array<string, int>>
	 */
	private array $ids = array();

	public function set_up(): void {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		update_option( 'woocommerce_calc_taxes', 'no' );
		$this->ids = CalculatorsFixture::create();
		if ( null === WC()->cart ) {
			wc_load_cart();
		}
		WC()->cart->empty_cart();
		wc_clear_notices();
	}

	public function tear_down(): void {
		if ( function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->empty_cart();
			wc_clear_notices();
		}
		parent::tear_down();
	}

	/**
	 * Calculation rows of a fixture calculator.
	 *
	 * @param string               $name   wall or states.
	 * @param array<string, float> $values Values.
	 * @return array<int, array<string, mixed>>
	 */
	private function calc( string $name, array $values ): array {
		$result = Calculation::run( (array) Definition::load( $this->ids['calculators'][ $name ] ), $values );
		$this->assertTrue( $result['ok'] );
		return $result['rows'];
	}

	/**
	 * The Wall worked example's calculation rows (62, 28, 10, 1).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function wall(): array {
		return $this->calc(
			'wall',
			array(
				'length'   => 40.0,
				'height'   => 8.0,
				'openings' => 21.0,
				'corners'  => 4.0,
			)
		);
	}

	/**
	 * Run CartAdder on calculation rows.
	 *
	 * @param array<int, array<string, mixed>> $calc_rows Calculation rows.
	 * @param ProductCheck|null                $check     ProductCheck.
	 * @param \WC_Cart|null                    $cart      Cart.
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private function add( array $calc_rows, ?ProductCheck $check = null, ?\WC_Cart $cart = null ): array {
		$check = $check ?? new ProductCheck();
		return ( new CartAdder( $check, $cart ) )->add( $calc_rows, $check->rows( $calc_rows ) );
	}

	/**
	 * Cart quantity by product or variation id.
	 *
	 * @return array<int, int>
	 */
	private function cart_quantities(): array {
		$out = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			$id         = (int) ( $item['variation_id'] ? $item['variation_id'] : $item['product_id'] );
			$out[ $id ] = ( $out[ $id ] ?? 0 ) + (int) $item['quantity'];
		}
		return $out;
	}

	public function test_wall_worked_example() {
		$p      = $this->ids['products'];
		$result = $this->add( $this->wall() );
		$this->assertSame(
			array(
				array(
					'label'    => 'Standard block',
					'quantity' => 62,
				),
				array(
					'label'    => 'Corner block - 90°',
					'quantity' => 28,
				),
				array(
					'label'    => 'Rebar',
					'quantity' => 10,
				),
				array(
					'label'    => 'Adhesive',
					'quantity' => 1,
				),
			),
			$result['added']
		);
		$this->assertSame( array(), $result['not_added'] );

		$cart = WC()->cart->get_cart();
		$this->assertCount( 4, $cart );
		$this->assertSame(
			array(
				$p['standard']  => 62,
				$p['corner_90'] => 28,
				$p['rebar']     => 10,
				$p['adhesive']  => 1,
			),
			$this->cart_quantities()
		);
		$standard_keys = array( 'key', 'product_id', 'variation_id', 'variation', 'quantity', 'data', 'data_hash', 'line_tax_data', 'line_subtotal', 'line_subtotal_tax', 'line_total', 'line_tax' );
		foreach ( $cart as $item ) {
			$this->assertSame( array(), array_diff( array_keys( $item ), $standard_keys ) );
			$id = $item['variation_id'] ? $item['variation_id'] : $item['product_id'];
			$this->assertSame( wc_get_product( $id )->get_price(), $item['data']->get_price() );
			if ( $item['variation_id'] ) {
				$this->assertSame( $p['corner'], $item['product_id'] );
				$this->assertSame( $p['corner_90'], $item['variation_id'] );
				$this->assertSame( array( 'attribute_angle' => '90°' ), $item['variation'] );
			}
		}
	}

	public function test_not_enough_stock_with_cart_already_holding_rebar() {
		$rebar = $this->ids['products']['rebar'];
		WC()->cart->add_to_cart( $rebar, 35 );
		wc_add_notice( 'Earlier error', 'error' );
		wc_add_notice( 'Earlier success', 'success' );

		$result = $this->add( $this->wall() );

		$this->assertSame( array( 'Standard block', 'Corner block - 90°', 'Adhesive' ), array_column( $result['added'], 'label' ) );
		$this->assertCount( 1, $result['not_added'] );
		$this->assertSame( 'Rebar', $result['not_added'][0]['label'] );
		$this->assertSame( 10, $result['not_added'][0]['quantity'] );
		$reason = $result['not_added'][0]['reason'];
		$this->assertStringContainsString( 'You cannot add that amount to the cart', $reason );
		$this->assertSame( wp_strip_all_tags( $reason ), $reason );
		$this->assertSame( 35, $this->cart_quantities()[ $rebar ] );
		$this->assertSame( array( 'Earlier error' ), array_column( wc_get_notices( 'error' ), 'notice' ) );
		$this->assertSame( array( 'Earlier success' ), array_column( wc_get_notices( 'success' ), 'notice' ) );
	}

	public function test_validation_filter_refuses_with_a_notice() {
		$standard = $this->ids['products']['standard'];
		$refuse   = static function ( $passed, $product_id ) use ( $standard ) {
			if ( $standard === (int) $product_id ) {
				wc_add_notice( 'Stub: <b>not allowed</b>', 'error' );
				return false;
			}
			return $passed;
		};
		add_filter( 'woocommerce_add_to_cart_validation', $refuse, 10, 2 );
		$result = $this->add( $this->wall() );
		remove_filter( 'woocommerce_add_to_cart_validation', $refuse, 10 );

		$this->assertSame(
			array(
				array(
					'label'    => 'Standard block',
					'quantity' => 62,
					'reason'   => 'Stub: not allowed',
				),
			),
			$result['not_added']
		);
		$this->assertCount( 3, $result['added'] );
		$this->assertArrayNotHasKey( $standard, $this->cart_quantities() );
		$this->assertSame( array(), wc_get_notices( 'error' ) );
	}

	public function test_validation_filter_refuses_without_a_notice() {
		$standard = $this->ids['products']['standard'];
		$refuse   = static fn( $passed, $product_id ) => $standard === (int) $product_id ? false : $passed;

		add_filter( 'woocommerce_add_to_cart_validation', $refuse, 10, 2 );
		$result = $this->add( $this->wall() );
		remove_filter( 'woocommerce_add_to_cart_validation', $refuse, 10 );

		$this->assertSame( 'This item could not be added.', $result['not_added'][0]['reason'] );
		$this->assertCount( 3, $result['added'] );
	}

	public function test_variation_filter_arguments() {
		$seen   = array();
		$record = static function ( $passed, ...$args ) use ( &$seen ) {
			$seen[] = $args;
			return $passed;
		};
		add_filter( 'woocommerce_add_to_cart_validation', $record, 10, 5 );
		$this->add( $this->wall() );
		remove_filter( 'woocommerce_add_to_cart_validation', $record, 10 );

		$p = $this->ids['products'];
		$this->assertSame( array( $p['standard'], 62 ), $seen[0] );
		$this->assertSame( array( $p['corner'], 28, $p['corner_90'], array( 'attribute_angle' => '90°' ) ), $seen[1] );
	}

	public function test_adds_to_an_existing_line_and_sums_duplicates() {
		$standard = $this->ids['products']['standard'];
		WC()->cart->add_to_cart( $standard, 5 );
		$this->add( $this->wall() );
		$this->assertSame( 67, $this->cart_quantities()[ $standard ] );
		$this->assertCount( 4, WC()->cart->get_cart() );

		WC()->cart->empty_cart();
		$line   = array(
			'line'       => 1,
			'product_id' => $standard,
			'label'      => '',
			'explain'    => '',
			'quantity'   => 3,
			'working'    => '',
		);
		$result = $this->add( array( $line, array_merge( $line, array( 'line' => 2 ) ) ) );
		$this->assertCount( 2, $result['added'] );
		$this->assertCount( 1, WC()->cart->get_cart() );
		$this->assertSame( 6, $this->cart_quantities()[ $standard ] );
	}

	public function test_states_calculator() {
		$result = $this->add( $this->calc( 'states', array( 'count' => 1.0 ) ) );
		$this->assertSame( array( 'Standard block' ), array_column( $result['added'], 'label' ) );
		$this->assertSame( array( 'Lintel', 'Rebar', 'Gauge' ), array_column( $result['not_added'], 'label' ) );
		$this->assertSame( array( 'Out of stock', 'Only 40 in stock', 'Limited to 1 per order' ), array_column( $result['not_added'], 'reason' ) );
		$this->assertSame( array( $this->ids['products']['standard'] => 1 ), $this->cart_quantities() );
	}

	public function test_one_add_to_cart_per_ok_row_and_no_second_load() {
		$loads = array();
		$check = new ProductCheck(
			static function ( $id ) use ( &$loads ) {
				$loads[] = $id;
				return wc_get_product( $id );
			}
		);
		$cart  = new CountingCart();
		$calc  = $this->calc( 'states', array( 'count' => 1.0 ) );
		$rows  = $check->rows( $calc );
		$count = count( $loads );
		( new CartAdder( $check, $cart ) )->add( $calc, $rows );
		$this->assertSame( 1, $cart->calls );
		$this->assertCount( $count, $loads );

		$loads = array();
		$check = new ProductCheck(
			static function ( $id ) use ( &$loads ) {
				$loads[] = $id;
				return wc_get_product( $id );
			}
		);
		$cart  = new CountingCart();
		$calc  = $this->wall();
		$rows  = $check->rows( $calc );
		$count = count( $loads );
		( new CartAdder( $check, $cart ) )->add( $calc, $rows );
		$this->assertSame( 4, $cart->calls );
		$this->assertCount( $count, $loads );
	}
}
