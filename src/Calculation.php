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

	private const MAX_LINES    = 20;
	private const MAX_QUANTITY = 1000000;

	/**
	 * Run a calculator's lines over the parsed values.
	 *
	 * @param array<string, mixed> $definition A normalised definition (Definition::check()).
	 * @param array<string, float> $values     Input values by key, from Inputs::parse().
	 * @return array<string, mixed> ok and rows, or ok, code and line (the first failing line, 1-based).
	 */
	public static function run( array $definition, array $values ): array {
		$waste = (float) ( $definition['waste'] ?? 0 );
		$keys  = array_map( 'strval', array_keys( $values ) );
		$rows  = array();
		$lines = array_slice( array_values( $definition['lines'] ?? array() ), 0, self::MAX_LINES );

		foreach ( $lines as $i => $line ) {
			$result = self::line( $line, $i + 1, $waste, $values, $keys );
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
	 * @return array{row?: array<string, mixed>, code?: string} Empty when the line gives no row.
	 */
	private static function line( array $line, int $number, float $waste, array $values, array $keys ): array {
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
				'working'    => Working::text( Working::expression( $parsed['tree'], $values ), $value, $added, $amount, $t, $multiple, $quantity ),
			),
		);
	}
}
