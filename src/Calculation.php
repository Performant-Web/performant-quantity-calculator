<?php
/**
 * Typed values to rows: F2's steps (SPEC §8 F2, §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator;

use Performant\QuantityCalculator\Formula\Evaluator;
use Performant\QuantityCalculator\Formula\Parser;
use Performant\QuantityCalculator\Formula\Working;

/**
 * Pure: no query, no product load, no option read, no output. Every quantity is rounded up
 * (SPEC §6.1) and every row carries its working (SPEC §6.2).
 */
final class Calculation {

	private const MAX_QUANTITY = 1000000;

	/**
	 * Run a calculator's lines over the parsed values.
	 *
	 * @param array<string, mixed>  $definition A normalised definition (Definition::check()).
	 * @param array<string, float>  $values     Input values by key, from Inputs::parse().
	 * @param array<string, string> $choices    Typed option key of each choice input, from Inputs::parse().
	 * @param array<string, string> $notes      Working's note for each input typed in another unit or as feet and inches (F11).
	 * @return array<string, mixed> ok and rows, or ok, code and line (the first failing line, 1-based).
	 */
	public static function run( array $definition, array $values, array $choices = array(), array $notes = array() ): array {
		$waste = (float) ( $definition['waste'] ?? 0 );
		$keys  = array_map( 'strval', array_keys( $values ) );
		$rows  = array();
		$lines = array_slice( array_values( $definition['lines'] ?? array() ), 0, Definition::MAX_LINES );

		foreach ( $lines as $i => $line ) {
			// Step 0: a hidden line gives no row and its formula is not run (F10).
			if ( ! Conditions::shown( (array) $line, $choices ) ) {
				continue;
			}
			$result = self::line( $line, $i + 1, $waste, $values, $keys, self::leading( $definition, $choices, $notes ) );
			if ( isset( $result['code'] ) ) {
				return array(
					'ok'   => false,
					'code' => $result['code'],
					'line' => $i + 1,
				);
			}
			if ( isset( $result['row'] ) ) {
				$rows[] = $result['row'];
			}
		}
		return array(
			'ok'   => true,
			'rows' => $rows,
		);
	}

	/**
	 * One line: its row, null for no row, or an error code.
	 *
	 * @param array<string, mixed> $line   The line.
	 * @param int                  $number 1-based line number.
	 * @param float                $waste  The calculator's waste percent.
	 * @param array<string, float> $values Input values.
	 * @param string[]             $keys   Input keys.
	 * @param callable             $lead   Gives the working's leading part for a formula's tree.
	 * @return array{row?: array<string, mixed>, code?: string} Empty when the line gives no row.
	 */
	private static function line( array $line, int $number, float $waste, array $values, array $keys, callable $lead ): array {
		$parsed = Parser::parse( (string) ( $line['formula'] ?? '' ), $keys );
		if ( empty( $parsed['ok'] ) ) {
			return array( 'code' => (string) $parsed['code'] );
		}
		$evaluated = Evaluator::evaluate( $parsed['tree'], $values );
		if ( empty( $evaluated['ok'] ) ) {
			return array( 'code' => (string) $evaluated['code'] );
		}

		$value    = (float) $evaluated['value'];
		$multiple = max( 1, (int) ( $line['multiple'] ?? 1 ) );
		$added    = ! empty( $line['waste'] ) && $waste > 0 ? $waste : null;
		$amount   = null === $added ? $value : $value * ( 1 + $added / 100 );
		$t        = round( $amount / $multiple, 6, PHP_ROUND_HALF_UP );
		if ( $t <= 0 ) {
			return array();
		}
		// Compared as floats so a huge value cannot overflow the integer.
		$units = ceil( $t ) * $multiple;
		if ( $units > self::MAX_QUANTITY ) {
			return array( 'code' => 'too_large' );
		}
		$quantity = (int) $units;

		return array(
			'row' => array(
				'line'       => $number,
				'product_id' => (int) ( $line['product_id'] ?? 0 ),
				'label'      => (string) ( $line['label'] ?? '' ),
				'explain'    => (string) ( $line['explain'] ?? '' ),
				'value'      => $value,
				'amount'     => $amount,
				'quantity'   => $quantity,
				'working'    => Working::text( Working::expression( $parsed['tree'], $values ), $value, $added, $amount, $t, $multiple, $quantity, $lead( $parsed['tree'] ) ),
			),
		);
	}

	/**
	 * A function from a formula's tree to the working's leading part (F10).
	 *
	 * @param array<string, mixed>  $definition A normalised definition.
	 * @param array<string, string> $choices    Typed option keys.
	 * @param array<string, string> $notes      Notes of F11.
	 */
	private static function leading( array $definition, array $choices, array $notes ): callable {
		$inputs = (array) ( $definition['inputs'] ?? array() );
		return static fn( array $tree ): string => Working::leading( $tree, $inputs, $choices, $notes );
	}
}
