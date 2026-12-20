<?php
/**
 * A parsed formula and input values to a number or an error (SPEC §8 F2, §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Formula;

use Exception;
use InvalidArgumentException;

/**
 * Walks the tree from Formula\Parser. It never runs text as code (SPEC §6.4) and never prints.
 *
 * Maths is PHP's float arithmetic, unchanged; rounding of quantities is Calculation's job.
 */
final class Evaluator {

	/**
	 * Input values, key to float.
	 *
	 * @var array<string, float>
	 */
	private array $values;

	/**
	 * The failure being thrown.
	 *
	 * @var array{code: string, message: string}
	 */
	private array $error = array(
		'code'    => '',
		'message' => '',
	);

	/**
	 * Evaluate a tree. Never prints.
	 *
	 * @param array<string, mixed> $tree   A tree from Formula\Parser.
	 * @param array<string, float> $values Input values; every key the tree names must be present.
	 * @return array<string, mixed> ok and value, or ok, code and message.
	 * @throws InvalidArgumentException When the tree names a key missing from $values (a caller bug).
	 */
	public static function evaluate( array $tree, array $values ): array {
		return ( new self( $values ) )->run( $tree );
	}

	/**
	 * Constructor.
	 *
	 * @param array<string, float> $values Input values.
	 */
	private function __construct( array $values ) {
		$this->values = $values;
	}

	/**
	 * Run the tree. Only our own failures are turned into a result; anything else is rethrown.
	 *
	 * @param array<string, mixed> $tree Tree.
	 * @return array<string, mixed>
	 * @throws Exception Anything that is not one of our failures.
	 */
	private function run( array $tree ): array {
		try {
			return array(
				'ok'    => true,
				'value' => $this->node( $tree ),
			);
		} catch ( Exception $e ) {
			if ( '' === $this->error['code'] ) {
				throw $e;
			}
			return array( 'ok' => false ) + $this->error;
		}
	}

	/**
	 * Fail with a code.
	 *
	 * @param string $code    Slug.
	 * @param string $message Translated text.
	 * @return void
	 * @throws Exception Always; caught in run().
	 */
	private function fail( string $code, string $message ): void {
		$this->error = array(
			'code'    => $code,
			'message' => $message,
		);
		throw new Exception( 'evaluate' );
	}

	/**
	 * One node to a float. Every result must be finite, checked after each node.
	 *
	 * @param array<string, mixed> $node Node.
	 * @return float
	 * @throws InvalidArgumentException When the tree is not a node.
	 */
	private function node( array $node ): float {
		$value = match ( $node['type'] ) {
			'num'   => $node['value'],
			'pi'    => M_PI,
			'key'   => $this->input( $node['name'] ),
			'neg'   => -$this->node( $node['arg'] ),
			'group' => $this->node( $node['inner'] ),
			'op'    => $this->operation( $node ),
			'call'  => $this->call( $node ),
			default => throw new InvalidArgumentException( 'Not a tree node.' ),
		};
		if ( ! is_finite( $value ) ) {
			$this->fail( 'too_large', __( 'A result that is too large.', 'performant-quantity-calculator-for-woocommerce' ) );
		}
		return $value;
	}

	/**
	 * An input's value. A missing key is a caller bug, not a shopper's error.
	 *
	 * @param string $name Key.
	 * @return float
	 * @throws InvalidArgumentException When $values has no such key.
	 */
	private function input( string $name ): float {
		if ( ! array_key_exists( $name, $this->values ) ) {
			throw new InvalidArgumentException( 'The tree names an input with no value.' );
		}
		return (float) $this->values[ $name ];
	}

	/**
	 * A binary operation: the left side first, then the right.
	 *
	 * @param array<string, mixed> $node Node with op, left and right.
	 * @return float
	 */
	private function operation( array $node ): float {
		$left  = $this->node( $node['left'] );
		$right = $this->node( $node['right'] );
		switch ( $node['op'] ) {
			case '+':
				return $left + $right;
			case '-':
				return $left - $right;
			case '*':
				return $left * $right;
			default:
				return $this->divide( $left, $right );
		}
	}

	/**
	 * Division. The divisor is checked before dividing, so no PHP warning or error is raised.
	 *
	 * @param float $left  Dividend.
	 * @param float $right Divisor.
	 * @return float
	 */
	private function divide( float $left, float $right ): float {
		if ( 0.0 === $right ) {
			$this->fail( 'division_by_zero', __( 'A division by zero.', 'performant-quantity-calculator-for-woocommerce' ) );
		}
		return $left / $right;
	}

	/**
	 * A function call. Arguments are evaluated left to right.
	 *
	 * @param array<string, mixed> $node Node with name and args.
	 * @return float
	 */
	private function call( array $node ): float {
		$args = array();
		foreach ( $node['args'] as $arg ) {
			$args[] = $this->node( $arg );
		}
		switch ( $node['name'] ) {
			case 'ceil':
				return ceil( $args[0] );
			case 'floor':
				return floor( $args[0] );
			case 'abs':
				return abs( $args[0] );
			case 'round':
				return round( $args[0], 0, PHP_ROUND_HALF_UP );
			case 'sqrt':
				return $this->root( $args[0] );
			case 'min':
				return (float) min( $args[0], ...array_slice( $args, 1 ) );
			default:
				return (float) max( $args[0], ...array_slice( $args, 1 ) );
		}
	}

	/**
	 * Square root; a negative number is an error.
	 *
	 * @param float $x Number.
	 * @return float
	 */
	private function root( float $x ): float {
		if ( $x < 0.0 ) {
			$this->fail( 'sqrt_negative', __( 'A square root of a negative number.', 'performant-quantity-calculator-for-woocommerce' ) );
		}
		return sqrt( $x );
	}
}
