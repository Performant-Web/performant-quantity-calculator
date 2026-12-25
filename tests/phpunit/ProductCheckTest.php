<?php
/**
 * ProductCheck (SPEC §8 F4, F6).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests;

use Performant\QuantityCalculator\Calculation;
use Performant\QuantityCalculator\Definition;
use Performant\QuantityCalculator\ProductCheck;
use Performant\QuantityCalculator\Tests\Fixtures\CalculatorsFixture;
use WP_UnitTestCase;

/**
 * Covers ProductCheck.
 */
class ProductCheckTest extends WP_UnitTestCase {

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
	 * Wall's values.
	 *
	 * @param float $length Length.
	 * @return array<string, float>
	 */
	private function wall( float $length ): array {
		return array(
			'length'   => $length,
			'height'   => 8.0,
			'openings' => 21.0,
			'corners'  => 4.0,
		);
	}

	public function test_wall_worked_example() {
		$check = new ProductCheck();
		$rows  = $check->rows( $this->calc( 'wall', $this->wall( 40.0 ) ) );
		$this->assertSame( array( 'ok', 'ok', 'ok', 'ok' ), array_column( $rows, 'state' ) );
		$this->assertSame( 4, $check->addable( $rows ) );
		$this->assertSame( wc_price( 592.99 ), $check->total_html( $rows ) );
		$this->assertSame(
			array( 'line', 'label', 'url', 'quantity', 'explain', 'working', 'state', 'state_text', 'price_html', 'total_html', 'regular_total_html', 'saving_html' ),
			array_keys( $rows[0] )
		);
		$this->assertSame( wc_price( 4.5 ), $rows[0]['price_html'] );
		$this->assertSame( wc_price( 279 ), $rows[0]['total_html'] );
		$this->assertSame( 'Standard block', $rows[0]['label'] );
		$this->assertNotSame( '', $rows[0]['url'] );
	}

	public function test_short_row_has_no_price() {
		$check = new ProductCheck();
		$rows  = $check->rows( $this->calc( 'wall', $this->wall( 400.0 ) ) );
		$this->assertSame( array( 657, 28, 70, 5 ), array_column( $rows, 'quantity' ) );
		$this->assertSame( 'short', $rows[2]['state'] );
		$this->assertSame( 'Only 40 in stock', $rows[2]['state_text'] );
		$this->assertSame( '', $rows[2]['price_html'] );
		$this->assertSame( '', $rows[2]['total_html'] );
		$this->assertSame( 3, $check->addable( $rows ) );
		$this->assertSame( wc_price( 3226.45 ), $check->total_html( $rows ) );
	}

	public function test_states() {
		$check = new ProductCheck();
		$rows  = $check->rows( $this->calc( 'states', array( 'count' => 1.0 ) ) );
		$this->assertSame( array( 'ok', 'out_of_stock', 'short', 'limited' ), array_column( $rows, 'state' ) );
		$this->assertSame(
			array( '', 'Out of stock', 'Only 40 in stock', 'Limited to 1 per order' ),
			array_column( $rows, 'state_text' )
		);
		$gauge = $check->rows(
			array(
				array(
					'line'       => 1,
					'product_id' => $this->ids['products']['gauge'],
					'label'      => '',
					'explain'    => '',
					'quantity'   => 1,
					'working'    => '',
				),
			)
		);
		$this->assertSame( 'ok', $gauge[0]['state'] );
	}

	public function test_unavailable_and_missing() {
		$p = $this->ids['products'];
		wp_trash_post( $p['standard'] );
		wp_trash_post( $p['corner'] );
		$empty = new \WC_Product_Simple();
		$empty->set_name( 'No price' );
		$empty->set_status( 'publish' );
		$empty_id = $empty->save();
		$gone     = new \WC_Product_Simple();
		$gone->set_name( 'Gone' );
		$gone_id = $gone->save();
		wp_delete_post( $gone_id, true );

		$make  = static fn( int $line, int $id ) => array(
			'line'       => $line,
			'product_id' => $id,
			'label'      => '',
			'explain'    => '',
			'quantity'   => 1,
			'working'    => '',
		);
		$check = new ProductCheck();
		$rows  = $check->rows( array( $make( 1, $p['standard'] ), $make( 2, $p['corner_90'] ), $make( 3, $empty_id ), $make( 4, $gone_id ) ) );
		foreach ( $rows as $row ) {
			$this->assertSame( 'unavailable', $row['state'] );
			$this->assertSame( 'Not available online', $row['state_text'] );
			$this->assertSame( '', $row['url'] );
		}
		$this->assertSame( 'Item 4', $rows[3]['label'] );
		$this->assertTrue( $check->unavailable( $p['standard'] ) );
		$this->assertTrue( $check->unavailable( $p['corner_90'] ) );
		$this->assertTrue( $check->unavailable( $gone_id ) );
		$this->assertFalse( $check->unavailable( $p['adhesive'] ) );
	}

	public function test_backorders_allowed_is_ok() {
		$rebar = wc_get_product( $this->ids['products']['rebar'] );
		$rebar->set_backorders( 'yes' );
		$rebar->save();
		$rows = ( new ProductCheck() )->rows( $this->calc( 'wall', $this->wall( 400.0 ) ) );
		$this->assertSame( 'ok', $rows[2]['state'] );
	}

	public function test_prices_including_tax() {
		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_prices_include_tax', 'no' );
		update_option( 'woocommerce_tax_display_shop', 'incl' );
		\WC_Tax::_insert_tax_rate(
			array(
				'tax_rate_country'  => '',
				'tax_rate_state'    => '',
				'tax_rate'          => '10.0000',
				'tax_rate_name'     => 'Tax',
				'tax_rate_priority' => 1,
				'tax_rate_compound' => 0,
				'tax_rate_shipping' => 1,
				'tax_rate_order'    => 1,
				'tax_rate_class'    => '',
			)
		);
		$check = new ProductCheck();
		$rows  = $check->rows( $this->calc( 'wall', $this->wall( 40.0 ) ) );
		$this->assertSame( wc_price( 4.95 ), $rows[0]['price_html'] );
		$total = $check->total_html( $rows );
		$this->assertStringEndsWith( WC()->countries->inc_tax_or_vat(), $total );
	}

	public function test_each_product_is_loaded_once() {
		$calls = array();
		$check = new ProductCheck(
			static function ( $id ) use ( &$calls ) {
				$calls[] = $id;
				return wc_get_product( $id );
			}
		);
		$check->rows( $this->calc( 'wall', $this->wall( 40.0 ) ) );
		$this->assertCount( 5, $calls );
		$this->assertSame( $calls, array_values( array_unique( $calls ) ) );
		$this->assertContains( $this->ids['products']['corner'], $calls );

		$calls = array();
		$line  = array(
			'line'       => 1,
			'product_id' => $this->ids['products']['standard'],
			'label'      => '',
			'explain'    => '',
			'quantity'   => 1,
			'working'    => '',
		);
		$check = new ProductCheck(
			static function ( $id ) use ( &$calls ) {
				$calls[] = $id;
				return wc_get_product( $id );
			}
		);
		$check->rows( array( $line, array_merge( $line, array( 'line' => 2 ) ) ) );
		$this->assertCount( 1, $calls );
	}
}
