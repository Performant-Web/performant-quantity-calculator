<?php
/**
 * Calculation: values to rows (SPEC §8 F2, §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests;

use Performant\QuantityCalculator\Calculation;
use WP_UnitTestCase;

/**
 * Covers Calculation.
 */
class CalculationTest extends WP_UnitTestCase {

	/**
	 * One line.
	 *
	 * @param string $formula  Formula.
	 * @param bool   $waste    Waste ticked.
	 * @param int    $multiple Multiple.
	 * @param int    $product  Product id.
	 * @return array<string, mixed>
	 */
	private function line( string $formula, bool $waste = false, int $multiple = 1, int $product = 1 ): array {
		return array(
			'product_id' => $product,
			'label'      => '',
			'formula'    => $formula,
			'waste'      => $waste,
			'multiple'   => $multiple,
			'explain'    => '',
		);
	}

	/**
	 * The Wall calculator's definition (SPEC §12).
	 *
	 * @return array<string, mixed>
	 */
	private function wall(): array {
		return array(
			'waste' => 10.0,
			'lines' => array(
				$this->line( '(length * height - openings) / 5.33', true, 1, 1 ),
				$this->line( 'corners * ceil(height / 1.33)', false, 1, 2 ),
				$this->line( 'length * 3 / 20', true, 10, 3 ),
				$this->line( '(length * height - openings) / 750', false, 1, 4 ),
			),
		);
	}

	/**
	 * Run one formula alone.
	 *
	 * @param string $formula Formula.
	 * @param float  $waste   Calculator waste.
	 * @param bool   $ticked  Line waste.
	 * @param int    $multiple Multiple.
	 * @param array  $values  Values.
	 * @return array<string, mixed>
	 */
	private function one( string $formula, float $waste = 0.0, bool $ticked = false, int $multiple = 1, array $values = array( 'x' => 1.0 ) ): array {
		return Calculation::run(
			array(
				'waste' => $waste,
				'lines' => array( $this->line( $formula, $ticked, $multiple ) ),
			),
			$values
		);
	}

	public function test_worked_example(): void {
		$r = Calculation::run(
			$this->wall(),
			array(
				'length'   => 40.0,
				'height'   => 8.0,
				'openings' => 21.0,
				'corners'  => 4.0,
			)
		);
		$this->assertTrue( $r['ok'] );
		$this->assertSame( array( 62, 28, 10, 1 ), array_column( $r['rows'], 'quantity' ) );
		$this->assertSame( array( 1, 2, 3, 4 ), array_column( $r['rows'], 'line' ) );
		$this->assertSame(
			array(
				'(40 × 8 − 21) ÷ 5.33 = 56.0976; + 10% waste = 61.7073; rounded up to 62',
				'4 × ceil(8 ÷ 1.33) = 28',
				'40 × 3 ÷ 20 = 6; + 10% waste = 6.6; rounded up to a multiple of 10 = 10',
				'(40 × 8 − 21) ÷ 750 = 0.3987; rounded up to 1',
			),
			array_column( $r['rows'], 'working' )
		);
	}

	public function test_float_noise_and_just_over(): void {
		$this->assertSame( 3, $this->one( '(0.1 + 0.2) * 10' )['rows'][0]['quantity'] );
		$this->assertSame( 4, $this->one( '3.000001' )['rows'][0]['quantity'] );
	}

	public function test_no_row_at_zero_or_less(): void {
		$this->assertSame( array(), $this->one( '0' )['rows'] );
		$this->assertSame( array(), $this->one( '-5' )['rows'] );
	}

	public function test_division_by_zero_stops(): void {
		$r = Calculation::run(
			array(
				'waste' => 0.0,
				'lines' => array( $this->line( 'x' ), $this->line( 'x / (x - 1)' ), $this->line( 'x' ) ),
			),
			array( 'x' => 1.0 )
		);
		$this->assertSame(
			array(
				'ok'   => false,
				'code' => 'division_by_zero',
				'line' => 2,
			),
			$r
		);
	}

	public function test_multiple_waste_and_whole_amounts(): void {
		$r = $this->one( '61.7073', 0.0, true, 12 );
		$this->assertSame( 72, $r['rows'][0]['quantity'] );

		$r = $this->one( '10', 0.0, true );
		$this->assertSame( $r['rows'][0]['value'], $r['rows'][0]['amount'] );
		$this->assertSame( '10 = 10', $r['rows'][0]['working'] );
		$this->assertStringNotContainsString( 'rounded up', $r['rows'][0]['working'] );
	}

	public function test_too_large(): void {
		$this->assertSame( 'too_large', $this->one( '1000001' )['code'] );
		$this->assertSame( 1000000, $this->one( '1000000' )['rows'][0]['quantity'] );
	}

	public function test_same_product_twice(): void {
		$r = Calculation::run(
			array(
				'waste' => 0.0,
				'lines' => array( $this->line( 'x', false, 1, 7 ), $this->line( 'x * 2', false, 1, 7 ) ),
			),
			array( 'x' => 1.0 )
		);
		$this->assertSame( array( 1, 2 ), array_column( $r['rows'], 'quantity' ) );
	}

	public function test_never_rounds_down(): void {
		// A seeded sequence is the point, which wp_rand() cannot give.
		// phpcs:disable WordPress.WP.AlternativeFunctions.rand_seeding_mt_srand, WordPress.WP.AlternativeFunctions.rand_mt_rand
		mt_srand( 20261220 );
		$definition = $this->wall();
		for ( $i = 0; $i < 1000; $i++ ) {
			$values = array(
				'length'   => mt_rand( 1000, 1000000 ) / 1000,
				'height'   => mt_rand( 1000, 40000 ) / 1000,
				'openings' => mt_rand( 0, 10000000 ) / 1000,
				'corners'  => (float) mt_rand( 0, 100 ),
			);
			// phpcs:enable
			$r = Calculation::run( $definition, $values );
			if ( ! $r['ok'] ) {
				continue; // Not under test here: only too_large can fail, and these ranges stay far below it.
			}
			foreach ( $r['rows'] as $row ) {
				$multiple = $definition['lines'][ $row['line'] - 1 ]['multiple'];
				$this->assertSame( 0, $row['quantity'] % $multiple );
				$this->assertGreaterThanOrEqual( $row['amount'] - 0.000001 * $multiple, (float) $row['quantity'] );
			}
		}
	}
}
