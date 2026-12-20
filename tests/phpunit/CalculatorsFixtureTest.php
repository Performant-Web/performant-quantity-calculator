<?php
/**
 * The calculators fixture (SPEC §12).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests;

use Performant\QuantityCalculator\Calculation;
use Performant\QuantityCalculator\CalculatorType;
use Performant\QuantityCalculator\Definition;
use Performant\QuantityCalculator\Tests\Fixtures\CalculatorsFixture;
use WP_UnitTestCase;

/**
 * Covers CalculatorsFixture.
 */
class CalculatorsFixtureTest extends WP_UnitTestCase {

	/**
	 * Created ids.
	 *
	 * @var array<string, array<string, int>>
	 */
	private array $ids = array();

	public function set_up(): void {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		$this->ids = CalculatorsFixture::create();
	}

	public function test_live_and_draft_calculators() {
		$c = $this->ids['calculators'];
		$this->assertTrue( CalculatorType::is_live( $c['wall'] ) );
		$this->assertTrue( CalculatorType::is_live( $c['states'] ) );
		$this->assertFalse( CalculatorType::is_live( $c['draft'] ) );
		$this->assertSame( 'draft', get_post_status( $c['draft'] ) );
	}

	public function test_wall_definition() {
		$id         = $this->ids['calculators']['wall'];
		$definition = Definition::load( $id );
		$this->assertCount( 4, $definition['inputs'] );
		$this->assertCount( 4, $definition['lines'] );
		$this->assertSame( 12, strlen( (string) get_post_meta( $id, CalculatorType::META_VERSION, true ) ) );
		$this->assertSame( $this->ids['products']['corner_90'], $definition['lines'][1]['product_id'] );
	}

	public function test_products() {
		$p      = $this->ids['products'];
		$prices = array(
			'standard'  => '4.5',
			'corner_90' => '6.25',
			'corner_45' => '6.75',
			'rebar'     => '12',
			'adhesive'  => '18.99',
			'lintel'    => '9',
			'gauge'     => '25',
			'draft'     => '3',
		);
		foreach ( $prices as $name => $price ) {
			$this->assertEqualsWithDelta( (float) $price, (float) wc_get_product( $p[ $name ] )->get_price(), 0.0001, $name );
		}
		$rebar = wc_get_product( $p['rebar'] );
		$this->assertSame( 40, $rebar->get_stock_quantity() );
		$this->assertSame( 'no', $rebar->get_backorders() );
		$this->assertSame( 'outofstock', wc_get_product( $p['lintel'] )->get_stock_status() );
		$this->assertTrue( wc_get_product( $p['gauge'] )->is_sold_individually() );
		$this->assertSame( 'draft', get_post_status( $p['draft'] ) );
	}

	public function test_wall_worked_example() {
		$result = Calculation::run(
			(array) Definition::load( $this->ids['calculators']['wall'] ),
			array(
				'length'   => 40.0,
				'height'   => 8.0,
				'openings' => 21.0,
				'corners'  => 4.0,
			)
		);
		$this->assertTrue( $result['ok'] );
		$this->assertSame( array( 62, 28, 10, 1 ), array_column( $result['rows'], 'quantity' ) );
		$total = 0.0;
		foreach ( $result['rows'] as $row ) {
			$total += $row['quantity'] * (float) wc_get_product( $row['product_id'] )->get_price();
		}
		$this->assertEqualsWithDelta( 592.99, $total, 0.001 );
	}

	public function test_pages() {
		$pages = $this->ids['pages'];
		foreach ( $pages as $id ) {
			$this->assertSame( 'publish', get_post_status( $id ) );
		}
		$wall = $this->ids['calculators']['wall'];
		$this->assertStringContainsString( '<!-- wp:performant/quantity-calculator {"id":' . $wall . '} /-->', get_post( $pages['block'] )->post_content );
		$this->assertStringContainsString( '[performant_quantity_calculator id="' . $wall . '"]', get_post( $pages['shortcode'] )->post_content );
	}
}
