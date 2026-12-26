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

	/**
	 * The Floor calculator (SPEC §12) with Trim's formula replaced when given.
	 *
	 * @param string $trim Trim's formula.
	 * @return array<string, mixed>
	 */
	private function floor( string $trim = '(length + width) * 2 / 3' ): array {
		$floor = \Performant\QuantityCalculator\Tests\Fixtures\CalculatorsV02Fixture::floor();
		$def   = \Performant\QuantityCalculator\Definition::load( $floor['calculator'] );
		$this->assertIsArray( $def );
		$def['lines'][2]['formula'] = $trim;
		return $def;
	}

	/**
	 * Run the Floor with a layout.
	 *
	 * @param array<string, mixed> $def    Definition.
	 * @param string               $layout Option key.
	 * @return array<string, mixed>
	 */
	private function floor_run( array $def, string $layout ): array {
		$typed  = array(
			'length' => '10.5',
			'width'  => '13.12336',
			'layout' => $layout,
		);
		$parsed = \Performant\QuantityCalculator\Inputs::parse( $def['inputs'], $typed );
		$this->assertTrue( $parsed['ok'] );
		return Calculation::run( $def, $parsed['values'], $parsed['choices'] );
	}

	public function test_floor_straight_hides_trim() {
		$run = $this->floor_run( $this->floor(), 'straight' );
		$this->assertSame( array( 38, 2 ), wp_list_pluck( $run['rows'], 'quantity' ) );
		$this->assertSame( 'Layout: Straight = 1; 10.5 × 13.1234 × 1 ÷ 4 = 34.4488; + 10% waste = 37.8937; rounded up to 38', $run['rows'][0]['working'] );
	}

	public function test_floor_diagonal_shows_trim() {
		$run = $this->floor_run( $this->floor(), 'diagonal' );
		$this->assertSame( array( 44, 2, 16 ), wp_list_pluck( $run['rows'], 'quantity' ) );
		$this->assertSame( '(10.5 + 13.1234) × 2 ÷ 3 = 15.7489; rounded up to 16', $run['rows'][2]['working'] );
		$this->assertSame( 3, $run['rows'][2]['line'] );
	}

	public function test_a_hidden_line_cannot_fail() {
		$def = $this->floor( 'length / (width - width)' );
		$this->assertTrue( $this->floor_run( $def, 'straight' )['ok'] );
		$run = $this->floor_run( $def, 'diagonal' );
		$this->assertFalse( $run['ok'] );
		$this->assertSame( 'division_by_zero', $run['code'] );
		$this->assertSame( 3, $run['line'] );
	}

	public function test_every_line_hidden_gives_no_rows() {
		$def = $this->floor();
		unset( $def['lines'][0], $def['lines'][1] );
		$run = $this->floor_run( $def, 'straight' );
		$this->assertTrue( $run['ok'] );
		$this->assertSame( array(), $run['rows'] );
	}

	/**
	 * Run the Floor with typed text and units.
	 *
	 * @param array<string, string> $typed Typed values.
	 * @param array<string, int>    $units Units.
	 * @return array<string, mixed>
	 */
	private function floor_typed( array $typed, array $units = array() ): array {
		$def    = $this->floor();
		$parsed = \Performant\QuantityCalculator\Inputs::parse( $def['inputs'], $typed, $units );
		$this->assertTrue( $parsed['ok'], (string) wp_json_encode( $parsed ) );
		return Calculation::run( $def, $parsed['values'], $parsed['choices'], $parsed['notes'] );
	}

	public function test_floor_in_metres_has_the_leading_parts() {
		$run = $this->floor_typed(
			array(
				'length' => '10 ft 6 in',
				'width'  => '4',
				'layout' => 'straight',
			),
			array( 'width' => 1 )
		);
		$this->assertSame( array( 38, 2 ), wp_list_pluck( $run['rows'], 'quantity' ) );
		$this->assertSame( '10 ft 6 in = 10.5 ft; 4 m = 13.1234 ft; Layout: Straight = 1; 10.5 × 13.1234 × 1 ÷ 4 = 34.4488; + 10% waste = 37.8937; rounded up to 38', $run['rows'][0]['working'] );
		$this->assertSame( '10 ft 6 in = 10.5 ft; 4 m = 13.1234 ft; 10.5 × 13.1234 ÷ 100 = 1.378; rounded up to 2', $run['rows'][1]['working'] );
	}

	public function test_metres_and_feet_give_the_same_list_apart_from_the_working() {
		$base = array(
			'length' => '10.5',
			'layout' => 'straight',
		);
		$m    = $this->floor_typed( $base + array( 'width' => '4' ), array( 'width' => 1 ) )['rows'];
		$ft   = $this->floor_typed( $base + array( 'width' => '13.12336' ) )['rows'];
		$this->assertSame( wp_list_pluck( $ft, 'quantity' ), wp_list_pluck( $m, 'quantity' ) );
		$this->assertSame( 'Layout: Straight = 1; 10.5 × 13.1234 × 1 ÷ 4 = 34.4488; + 10% waste = 37.8937; rounded up to 38', $ft[0]['working'] );
	}

	public function test_three_forms_of_the_length_are_the_same() {
		$answers = array();
		foreach ( array( '10\'6"', '10 ft 6.0 in', '10.5' ) as $text ) {
			$rows      = $this->floor_typed(
				array(
					'length' => $text,
					'width'  => '13',
					'layout' => 'straight',
				)
			)['rows'];
			$answers[] = wp_list_pluck( $rows, 'quantity' );
		}
		$this->assertSame( $answers[0], $answers[1] );
		$this->assertSame( $answers[0], $answers[2] );
	}

	public function test_random_inputs_never_round_down() {
		$def = $this->floor();
		// A seeded sequence is the point, which wp_rand() cannot give.
		// phpcs:disable WordPress.WP.AlternativeFunctions.rand_seeding_mt_srand, WordPress.WP.AlternativeFunctions.rand_mt_rand
		mt_srand( 124 );
		for ( $i = 0; $i < 1000; $i++ ) {
			$metres = 0 === $i % 2;
			$width  = mt_rand( 1000, 100000 ) / 1000;
			if ( $metres ) {
				$width = max( round( $width / 3.28084, 4 ), 0.3048 );
			}
			$run = $this->floor_typed(
				array(
					'length' => (string) ( mt_rand( 1000, 100000 ) / 1000 ),
					'width'  => (string) $width,
					'layout' => 0 === $i % 3 ? 'diagonal' : 'straight',
				),
				$metres ? array( 'width' => 1 ) : array()
			);
			foreach ( $run['rows'] as $row ) {
				$multiple = $def['lines'][ $row['line'] - 1 ]['multiple'];
				$this->assertSame( 0, $row['quantity'] % $multiple );
				$this->assertGreaterThanOrEqual( $row['amount'] - 0.000001 * $multiple, (float) $row['quantity'] );
			}
		}
		// phpcs:enable
	}
}
