<?php
/**
 * Samples: the definition rules, the product check, the cart count and the shell (SPEC §8 F12).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests;

use Performant\QuantityCalculator\Cli;
use Performant\QuantityCalculator\Definition;
use Performant\QuantityCalculator\Problems;
use Performant\QuantityCalculator\Samples;
use Performant\QuantityCalculator\Status;
use Performant\QuantityCalculator\Tests\Fixtures\CalculatorsV02Fixture;
use WC_Product_Attribute;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * Covers Samples, the `sample` line rules, Problems' sample part, `calc --samples` and the diagnostics line.
 */
class SamplesTest extends WP_UnitTestCase {

	/**
	 * The Floor fixture.
	 *
	 * @var array<string, mixed>
	 */
	private array $floor = array();

	public function set_up(): void {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		update_option( 'woocommerce_calc_taxes', 'no' );
		$this->floor = CalculatorsV02Fixture::floor();
		if ( null === WC()->cart ) {
			wc_load_cart();
		}
		WC()->cart->empty_cart();
	}

	public function tear_down(): void {
		if ( function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->empty_cart();
		}
		parent::tear_down();
	}

	/**
	 * The Floor definition with a sample on line 1.
	 *
	 * @param array<string, mixed> $sample The sample as typed.
	 * @return array<string, string> The errors, by path.
	 */
	private function errors( array $sample ): array {
		$d                       = (array) Definition::load( $this->floor['calculator'] );
		$d['lines'][0]['sample'] = $sample;
		$result                  = Definition::check( $d );
		return (array) ( $result['errors'] ?? array() );
	}

	/**
	 * A variable product with two variations; returns the parent and variation ids.
	 *
	 * @return array{0: int, 1: int, 2: int}
	 */
	private function variable(): array {
		$attribute = new WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'a', 'b' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );
		$parent = new WC_Product_Variable();
		$parent->set_name( 'Swatch' );
		$parent->set_attributes( array( $attribute ) );
		$parent->set_status( 'publish' );
		$parent_id = $parent->save();
		$ids       = array();
		foreach ( array( 'a', 'b' ) as $size ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $parent_id );
			$variation->set_attributes( array( 'size' => $size ) );
			$variation->set_regular_price( '2.00' );
			$variation->set_status( 'publish' );
			$ids[] = $variation->save();
		}
		return array( $parent_id, $ids[0], $ids[1] );
	}

	public function test_the_error_table() {
		$tile    = $this->floor['products']['tile'];
		$refused = 'Choose a simple product or one variation.';
		$this->assertSame( array(), $this->errors( array( 'product_id' => $this->floor['products']['tile_sample'] ) ) );
		$this->assertSame( $refused, $this->errors( array( 'product_id' => 0 ) )['lines.0.sample.product_id'] );
		$this->assertSame( 'Choose a different product for the sample.', $this->errors( array( 'product_id' => $tile ) )['lines.0.sample.product_id'] );

		$sample = array( 'product_id' => $this->floor['products']['tile_sample'] );
		foreach ( array( 0, 11, '1.5', 'x' ) as $bad ) {
			$this->assertSame( 'Enter a whole number from 1 to 10.', $this->errors( $sample + array( 'max_per_order' => $bad ) )['lines.0.sample.max_per_order'] );
		}
		$this->assertSame( '80 characters at most.', $this->errors( $sample + array( 'label' => str_repeat( 'a', 81 ) ) )['lines.0.sample.label'] );

		$draft = self::factory()->post->create(
			array(
				'post_type'   => 'product',
				'post_status' => 'draft',
			)
		);
		$this->assertSame( $refused, $this->errors( array( 'product_id' => $draft ) )['lines.0.sample.product_id'] );

		list( $parent, $a ) = $this->variable();
		$this->assertSame( $refused, $this->errors( array( 'product_id' => $parent ) )['lines.0.sample.product_id'] );
		$this->assertSame( array(), $this->errors( array( 'product_id' => $a ) ) );
		$var = wc_get_product( $a );
		$var->set_attributes( array( 'size' => '' ) );
		$var->save();
		$this->assertStringContainsString( 'leaves an attribute open', $this->errors( array( 'product_id' => $a ) )['lines.0.sample.product_id'] );
	}

	public function test_the_check_records_a_trashed_sample() {
		$this->assertSame( array(), Problems::check( $this->floor['calculator'] ) );
		wp_trash_post( $this->floor['products']['tile_sample'] );
		$this->assertSame(
			array(
				array(
					'line' => 1,
					'code' => 'unavailable',
					'part' => 'sample',
				),
			),
			Problems::check( $this->floor['calculator'] )
		);
		$this->assertStringContainsString( 'can\'t be bought', (string) wp_json_encode( Status::header() ) );
	}

	public function test_a_variation_sample_is_counted_under_its_own_id() {
		list( $parent, $a, $b ) = $this->variable();
		WC()->cart->add_to_cart( $parent, 2, $a, array( 'attribute_size' => 'a' ) );
		WC()->cart->add_to_cart( $parent, 1, $a, array( 'attribute_size' => 'a' ) );
		$this->assertSame( 3, Samples::in_cart( $a ) );
		$this->assertSame( 0, Samples::in_cart( $b ) );
		$this->assertSame( 0, Samples::in_cart( $parent ) );
		$check = new \Performant\QuantityCalculator\ProductCheck();
		$this->assertSame( 'order_limit', Samples::state( $check, $a, 3 )['state'] );
		$this->assertSame( 'ok', Samples::state( $check, $b, 1 )['state'] );
	}

	public function test_a_sold_individually_sample_in_the_cart_is_limited() {
		$sample = wc_get_product( $this->floor['products']['tile_sample'] );
		$sample->set_sold_individually( true );
		$sample->save();
		WC()->cart->add_to_cart( $sample->get_id(), 1 );
		$state = Samples::state( new \Performant\QuantityCalculator\ProductCheck(), $sample->get_id(), 2 );
		$this->assertSame( 'limited', $state['state'] );
		$this->assertSame( 'Limited to 1 per order', $state['text'] );
	}

	public function test_calc_prints_the_sample_as_a_further_row() {
		$args   = array( (string) $this->floor['calculator'], 'length=10.5', 'width=13.12336', 'layout=straight' );
		$plain  = ( new Cli() )->calc_result( $args, array() );
		$sample = ( new Cli() )->calc_result( $args, array( 'samples' => '1,99' ) );
		$this->assertCount( count( $plain['items'] ) + 1, $sample['items'] );
		$last = end( $sample['items'] );
		$this->assertSame( 'Tile sample', $last['label'] );
		$this->assertSame( 1, $last['quantity'] );
		$this->assertSame( array( 'line', 'label', 'quantity', 'state', 'working' ), array_keys( $last ) );
	}

	public function test_diagnostics_count_the_lines_that_offer_a_sample() {
		$this->assertStringContainsString( 'Lines offering a sample: 1', Status::diagnostics() );
	}
}
