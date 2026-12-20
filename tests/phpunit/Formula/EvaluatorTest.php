<?php
/**
 * The formula evaluator (SPEC §8 F2, §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests\Formula;

use InvalidArgumentException;
use Performant\QuantityCalculator\Formula\Evaluator;
use Performant\QuantityCalculator\Formula\Parser;
use WP_UnitTestCase;

/**
 * Covers Formula\Evaluator.
 */
class EvaluatorTest extends WP_UnitTestCase {

	private const EVAL_SLUGS = array( 'division_by_zero', 'sqrt_negative', 'too_large' );

	/**
	 * Vectors that reach the evaluator: a value, or one of the evaluation slugs.
	 *
	 * @return array<string, array>
	 */
	public function vectors(): array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$rows = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/fixtures/formulas.json' ), true );
		$out  = array();
		foreach ( $rows as $i => $row ) {
			if ( null === $row['error'] || in_array( $row['error'], self::EVAL_SLUGS, true ) ) {
				$out[ $i . ': ' . $row['formula'] ] = array( $row );
			}
		}
		return $out;
	}

	/**
	 * Each vector gives its value, or its evaluation slug.
	 *
	 * @dataProvider vectors
	 * @param array $row Vector.
	 */
	public function test_vectors( array $row ): void {
		$r = $this->evaluate( $row['formula'], $row['inputs'] );
		if ( null === $row['error'] ) {
			$this->assertTrue( $r['ok'], $row['formula'] . ' ' . ( $r['message'] ?? '' ) );
			$this->assertEqualsWithDelta( $row['value'], $r['value'], 1e-9, $row['formula'] );
		} else {
			$this->assertFalse( $r['ok'], $row['formula'] );
			$this->assertSame( $row['error'], $r['code'], $row['formula'] );
		}
	}

	/**
	 * Parse, then evaluate with the inputs as floats.
	 *
	 * @param string $formula Text.
	 * @param array  $inputs  Key to value.
	 * @return array<string, mixed>
	 */
	private function evaluate( string $formula, array $inputs ): array {
		$parsed = Parser::parse( $formula, array_keys( $inputs ) );
		$this->assertTrue( $parsed['ok'], $formula );
		return Evaluator::evaluate( $parsed['tree'], array_map( 'floatval', $inputs ) );
	}

	public function test_division_by_zero_message(): void {
		$r = $this->evaluate(
			'length / (height - 8)',
			array(
				'length' => 40,
				'height' => 8,
			)
		);
		$this->assertSame( 'division_by_zero', $r['code'] );
		$this->assertSame( 'A division by zero.', $r['message'] );
	}

	public function test_square_root_of_negative(): void {
		$r = $this->evaluate( 'sqrt(0 - length)', array( 'length' => 4 ) );
		$this->assertSame( 'sqrt_negative', $r['code'] );
		$this->assertSame( 'A square root of a negative number.', $r['message'] );
	}

	public function test_too_large_stops_at_the_first_infinite_node(): void {
		$tree = Parser::parse( 'length * length * length * length', array( 'length' ) )['tree'];
		$r    = Evaluator::evaluate( $tree, array( 'length' => 1e100 ) );
		$this->assertSame( 'too_large', $r['code'] );
		$this->assertSame( 'A result that is too large.', $r['message'] );
	}

	public function test_rounding_halves_away_from_zero(): void {
		$this->assertSame( 3.0, $this->value( 'round(2.5)' ) );
		$this->assertSame( -3.0, $this->value( 'round(-2.5)' ) );
		$this->assertSame( 2.0, $this->value( 'round(2.4)' ) );
	}

	public function test_min_max_and_pi(): void {
		$this->assertSame( 1.0, $this->value( 'min(3, 1, 2)' ) );
		$this->assertSame( -1.0, $this->value( 'max(-1, -2)' ) );
		$this->assertSame( 6.283185307179586, $this->value( 'pi * 2' ) );
	}

	public function test_minus_a_negative_and_float_arithmetic_is_unchanged(): void {
		$this->assertSame( 5.0, $this->value( '2 - -3' ) );
		$this->assertSame( 3.0000000000000004, $this->value( '(0.1 + 0.2) * 10' ) );
	}

	public function test_zero_divisor_of_either_sign(): void {
		$this->assertSame( 'division_by_zero', $this->evaluate( '1 / 0', array() )['code'] );
		$tree = Parser::parse( '1 / length', array( 'length' ) )['tree'];
		$this->assertSame( 'division_by_zero', Evaluator::evaluate( $tree, array( 'length' => -0.0 ) )['code'] );
	}

	public function test_missing_key_is_a_caller_bug(): void {
		$tree = Parser::parse( 'width * 2', array( 'length', 'width' ) )['tree'];
		$this->expectException( InvalidArgumentException::class );
		Evaluator::evaluate( $tree, array( 'length' => 1.0 ) );
	}

	/**
	 * The value of a formula with no inputs.
	 *
	 * @param string $formula Text.
	 * @return float
	 */
	private function value( string $formula ): float {
		$r = $this->evaluate( $formula, array() );
		$this->assertTrue( $r['ok'], $formula );
		return $r['value'];
	}
}
