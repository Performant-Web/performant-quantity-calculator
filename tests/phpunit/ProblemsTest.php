<?php
/**
 * Problems (SPEC §8 F6).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests;

use Performant\QuantityCalculator\CalculatorType;
use Performant\QuantityCalculator\Problems;
use Performant\QuantityCalculator\Tests\Fixtures\CalculatorsFixture;
use WP_UnitTestCase;

/**
 * Covers Problems.
 */
class ProblemsTest extends WP_UnitTestCase {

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
		$this->ids = CalculatorsFixture::create();
	}

	public function test_check_finds_a_trashed_product_and_clears_when_restored() {
		$wall = $this->ids['calculators']['wall'];
		$this->assertSame( array(), Problems::check( $wall ) );
		$this->assertSame( array(), Problems::get( $wall ) );
		$checked = strtotime( (string) Problems::checked( $wall ) . ' UTC' );
		$this->assertEqualsWithDelta( time(), $checked, 10 );

		$adhesive = $this->ids['products']['adhesive'];
		wp_trash_post( $adhesive );
		$expected = array(
			array(
				'line' => 4,
				'code' => 'unavailable',
			),
		);
		$this->assertSame( $expected, Problems::check( $wall ) );
		$this->assertSame( $expected, Problems::get( $wall ) );

		wp_untrash_post( $adhesive );
		wp_update_post(
			array(
				'ID'          => $adhesive,
				'post_status' => 'publish',
			)
		);
		$this->assertSame( array(), Problems::check( $wall ) );
	}

	public function test_variation_with_trashed_parent_is_unavailable() {
		wp_trash_post( $this->ids['products']['corner'] );
		$problems = Problems::check( $this->ids['calculators']['wall'] );
		$this->assertSame( array( 2 ), array_column( $problems, 'line' ) );
	}

	public function test_stock_states_are_not_problems() {
		$this->assertSame( array(), Problems::check( $this->ids['calculators']['states'] ) );
	}

	public function test_missing_calculator_stores_nothing() {
		$post = self::factory()->post->create();
		$this->assertSame( array(), Problems::check( $post ) );
		$this->assertNull( Problems::checked( $post ) );
		$this->assertFalse( Problems::record_failure( $post, 'x', 1, array() ) );
		$this->assertSame( array(), Problems::get( 999999 ) );
	}

	public function test_failure_one_hour_rule() {
		$id     = $this->ids['calculators']['wall'];
		$writes = 0;
		$count  = function () use ( &$writes ) {
			++$writes;
		};
		add_action( 'added_post_meta', $count );
		add_action( 'updated_post_meta', $count );

		$t = 1800000000;
		$this->assertTrue( Problems::record_failure( $id, 'too_big', 2, array( 'length' => 40.0 ), $t ) );
		$this->assertFalse( Problems::record_failure( $id, 'other', 3, array( 'length' => 1 ), $t + 600 ) );
		$this->assertSame( 1, $writes );
		$this->assertSame( 'too_big', Problems::failure( $id )['code'] );
		$this->assertTrue( Problems::record_failure( $id, 'other', 3, array( 'length' => 1 ), $t + 3660 ) );
		$this->assertSame( 'other', Problems::failure( $id )['code'] );
		$this->assertSame( 2, $writes );
	}

	public function test_failure_shape_and_numbers_only() {
		$id     = $this->ids['calculators']['wall'];
		$values = array(
			'length' => 40.5,
			'rows'   => 3,
			'name'   => 'ignored',
		);
		Problems::record_failure( $id, 'too_big', 2, $values, 1800000000 );
		$failure = Problems::failure( $id );
		$this->assertSame( array( 'code', 'line', 'inputs', 'time' ), array_keys( $failure ) );
		$this->assertSame(
			array(
				'length' => 40.5,
				'rows'   => 3,
			),
			$failure['inputs']
		);
		$this->assertSame( gmdate( 'Y-m-d H:i:s', 1800000000 ), $failure['time'] );
	}

	public function test_recent_failure_window() {
		$id = $this->ids['calculators']['wall'];
		$t  = 1800000000;
		Problems::record_failure( $id, 'too_big', 1, array(), $t );
		$this->assertNotNull( Problems::recent_failure( $id, $t + 6 * 86400 + 23 * 3600 ) );
		$this->assertNull( Problems::recent_failure( $id, $t + 7 * 86400 + 3600 ) );
		delete_post_meta( $id, CalculatorType::META_FAILURE );
		$this->assertNull( Problems::recent_failure( $id, $t ) );
	}
}
