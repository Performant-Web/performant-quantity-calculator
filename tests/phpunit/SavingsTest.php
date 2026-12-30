<?php
/**
 * Savings and the three F9 fields (SPEC §8 F9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests;

use Performant\QuantityCalculator\CalculatorType;
use Performant\QuantityCalculator\Definition;
use Performant\QuantityCalculator\ProductCheck;
use Performant\QuantityCalculator\Samples;
use Performant\QuantityCalculator\Tests\Fixtures\CalculatorsV02Fixture;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers Savings through ProductCheck and POST /calculate.
 */
class SavingsTest extends WP_UnitTestCase {

	/**
	 * Product ids by key.
	 *
	 * @var array<string, int>
	 */
	private array $ids = array();

	public function set_up(): void {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		update_option( 'woocommerce_calc_taxes', 'no' );
		$this->ids = CalculatorsV02Fixture::products();
		rest_get_server();
	}

	/**
	 * Rows for products and quantities, through ProductCheck.
	 *
	 * @param ProductCheck       $check Check.
	 * @param array<string, int> $lines Product key => quantity.
	 * @return array<int, array<string, mixed>>
	 */
	private function rows( ProductCheck $check, array $lines ): array {
		$calc = array();
		$n    = 0;
		foreach ( $lines as $key => $quantity ) {
			$calc[] = array(
				'line'       => ++$n,
				'product_id' => $this->ids[ $key ],
				'quantity'   => $quantity,
				'working'    => 'w',
			);
		}
		return $check->rows( $calc );
	}

	public function test_sale_row_and_list() {
		$check = new ProductCheck();
		$rows  = $this->rows( $check, array( 'sale_brick' => 16 ) );
		$this->assertSame( wc_price( 160 ), $rows[0]['regular_total_html'] );
		$this->assertSame( wc_price( 120 ), $rows[0]['total_html'] );
		$this->assertSame( wc_price( 40 ), $rows[0]['saving_html'] );
		$this->assertSame( wc_price( 40 ), $check->saving_html( $rows ) );
	}

	public function test_no_sale_gives_three_empty_strings() {
		$check = new ProductCheck();
		$rows  = $this->rows( $check, array( 'tile' => 5 ) );
		$this->assertSame( '', $rows[0]['regular_total_html'] );
		$this->assertSame( '', $rows[0]['saving_html'] );
		$this->assertSame( '', $check->saving_html( $rows ) );
	}

	public function test_sales_that_are_not_running_give_no_saving() {
		$brick = wc_get_product( $this->ids['sale_brick'] );
		$brick->set_date_on_sale_from( gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) );
		$brick->set_date_on_sale_to( gmdate( 'Y-m-d H:i:s', time() + 2 * DAY_IN_SECONDS ) );
		$brick->save();
		$check = new ProductCheck();
		$rows  = $this->rows( $check, array( 'sale_brick' => 16 ) );
		$this->assertSame( '', $rows[0]['saving_html'] );
		$this->assertSame( '', $check->saving_html( $rows ) );

		$brick->set_date_on_sale_from( gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ) );
		$brick->set_date_on_sale_to( gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) );
		$brick->save();
		$rows = $this->rows( new ProductCheck(), array( 'sale_brick' => 16 ) );
		$this->assertSame( '', $rows[0]['saving_html'] );
	}

	public function test_a_row_that_is_not_ok_shows_no_saving() {
		$brick = wc_get_product( $this->ids['sale_brick'] );
		$brick->set_stock_status( 'outofstock' );
		$brick->save();
		$check = new ProductCheck();
		$rows  = $this->rows(
			$check,
			array(
				'sale_brick' => 16,
				'tile'       => 1,
			)
		);
		$this->assertSame( 'out_of_stock', $rows[0]['state'] );
		$this->assertSame( '', $rows[0]['regular_total_html'] );
		$this->assertSame( '', $rows[0]['saving_html'] );
		$this->assertSame( '', $check->saving_html( $rows ) );
	}

	/**
	 * Tax settings: display off, prices excluding tax, prices including tax.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	public static function tax_settings(): array {
		return array(
			'tax off'    => array( 'no', 'excl', 160.0, 120.0 ),
			'shown excl' => array( 'yes', 'excl', 160.0, 120.0 ),
			'shown incl' => array( 'yes', 'incl', 176.0, 132.0 ),
		);
	}

	/**
	 * The three tax settings (SPEC §8 F9).
	 *
	 * @dataProvider tax_settings
	 *
	 * @param string $calc    woocommerce_calc_taxes.
	 * @param string $display woocommerce_tax_display_shop.
	 * @param float  $regular Expected regular total.
	 * @param float  $total   Expected total.
	 */
	public function test_tax_settings( string $calc, string $display, float $regular, float $total ) {
		update_option( 'woocommerce_calc_taxes', $calc );
		update_option( 'woocommerce_prices_include_tax', 'no' );
		update_option( 'woocommerce_tax_display_shop', $display );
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
		$rows  = $this->rows( $check, array( 'sale_brick' => 16 ) );
		$this->assertSame( wc_price( $regular ), $rows[0]['regular_total_html'] );
		$this->assertSame( wc_price( $total ), $rows[0]['total_html'] );
		$this->assertSame( wc_price( $regular - $total ), $rows[0]['saving_html'] );
		$this->assertSame( wc_price( $regular - $total ), $check->saving_html( $rows ) );
	}

	public function test_calculate_answer_has_the_fields_and_changes_nothing_else() {
		$raw     = array(
			'waste'  => 0,
			'note'   => '',
			'inputs' => array(
				array(
					'key'     => 'count',
					'label'   => 'Count',
					'unit'    => '',
					'min'     => 1,
					'max'     => 100,
					'whole'   => true,
					'default' => 1,
				),
			),
			'lines'  => array(
				array(
					'product_id' => $this->ids['sale_brick'],
					'formula'    => 'count',
					'waste'      => false,
					'multiple'   => 1,
				),
				array(
					'product_id' => $this->ids['tile'],
					'formula'    => 'count',
					'waste'      => false,
					'multiple'   => 1,
				),
			),
		);
		$checked = Definition::check( $raw );
		$this->assertTrue( ! empty( $checked['ok'] ) );
		$id = self::factory()->post->create(
			array(
				'post_type'   => CalculatorType::POST_TYPE,
				'post_status' => 'draft',
				'post_title'  => 'Sale',
			)
		);
		Definition::store( $id, $checked['definition'] );
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'publish',
			)
		);

		$request = new WP_REST_Request( 'POST', '/performant-quantity/v1/calculate' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			(string) wp_json_encode(
				array(
					'calculator' => $id,
					'version'    => get_post_meta( $id, '_perfqty_version', true ),
					'inputs'     => array( 'count' => '16' ),
				)
			)
		);
		$data = rest_do_request( $request )->get_data();
		$this->assertArrayHasKey( 'rows', $data, wp_json_encode( $data ) );
		$this->assertSame( array( 16, 16 ), wp_list_pluck( $data['rows'], 'quantity' ) );
		$this->assertSame( wc_price( 40 ), $data['saving_html'] );
		$this->assertSame( wc_price( 160 ), $data['rows'][0]['regular_total_html'] );
		$this->assertSame( '', $data['rows'][1]['saving_html'] );
		$this->assertSame( wc_price( 120 + 51.2 ), $data['total_html'] );
		$this->assertSame( 2, $data['addable'] );
	}

	public function test_a_ticked_sample_on_sale_adds_its_saving() {
		$sample = wc_get_product( $this->ids['tile_sample'] );
		$sample->set_regular_price( '1.00' );
		$sample->set_sale_price( '0.50' );
		$sample->save();
		$check   = new ProductCheck();
		$rows    = $this->rows( $check, array( 'sale_brick' => 16 ) );
		$entries = function ( array $ticked ) use ( $check ) {
			$definition = array( 'lines' => array( array( 'sample' => array( 'product_id' => $this->ids['tile_sample'] ) ) ) );
			return Samples::addable( Samples::entries( $definition, array( array( 'line' => 1 ) ), $ticked, $check ) );
		};
		$this->assertSame( wc_price( 40 ), $check->saving_html( $rows, $entries( array() ) ), 'Unticked: the rows only.' );
		$this->assertSame( wc_price( 40.5 ), $check->saving_html( $rows, $entries( array( 1 ) ) ), 'Ticked: the rows and the sample.' );
	}
}
