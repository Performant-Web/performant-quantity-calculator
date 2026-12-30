<?php
/**
 * The stored problems and failures of a calculator (SPEC §8 F6, §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator;

/**
 * Reads and writes `_perfqty_problems`, `_perfqty_checked` and `_perfqty_failure`.
 * Keeps nothing about a shopper (SPEC §6.8): the failure holds a code, a line, the numbers and a time.
 * It checks no capability: its callers do.
 */
final class Problems {

	private const FAILURE_GAP    = 3600;
	private const RECENT_SECONDS = 604800;
	private const TIME_FORMAT    = 'Y-m-d H:i:s';

	/**
	 * Check every line's product and store the problems and the time.
	 *
	 * @param int               $id    Calculator id.
	 * @param ProductCheck|null $check Product check (tests pass one to count loads).
	 * @return array<int, array{line: int, code: string}>
	 */
	public static function check( int $id, ?ProductCheck $check = null ): array {
		if ( $id <= 0 ) {
			return array();
		}
		$definition = Definition::load( $id );
		if ( null === $definition ) {
			return array();
		}
		$check    = $check ?? new ProductCheck();
		$problems = array();
		foreach ( array_values( (array) ( $definition['lines'] ?? array() ) ) as $i => $line ) {
			$product_id = is_array( $line ) ? absint( $line['product_id'] ?? 0 ) : 0;
			if ( $check->unavailable( $product_id ) ) {
				$problems[] = array(
					'line' => $i + 1,
					'code' => 'unavailable',
				);
			}
			$sample = is_array( $line ) && is_array( $line['sample'] ?? null ) ? absint( $line['sample']['product_id'] ?? 0 ) : 0;
			if ( $sample > 0 && $check->unavailable( $sample ) ) {
				$problems[] = array(
					'line' => $i + 1,
					'code' => 'unavailable',
					'part' => 'sample',
				);
			}
		}
		update_post_meta( $id, CalculatorType::META_PROBLEMS, wp_slash( (string) wp_json_encode( $problems ) ) );
		update_post_meta( $id, CalculatorType::META_CHECKED, gmdate( self::TIME_FORMAT ) );
		return $problems;
	}

	/**
	 * The stored problems; empty when missing or not valid JSON.
	 *
	 * @param int $id Calculator id.
	 * @return array<int, array{line: int, code: string}>
	 */
	public static function get( int $id ): array {
		$decoded = json_decode( (string) get_post_meta( $id, CalculatorType::META_PROBLEMS, true ), true );
		return is_array( $decoded ) ? array_values( $decoded ) : array();
	}

	/**
	 * The UTC time of the last check, or null.
	 *
	 * @param int $id Calculator id.
	 */
	public static function checked( int $id ): ?string {
		$time = (string) get_post_meta( $id, CalculatorType::META_CHECKED, true );
		return '' === $time ? null : $time;
	}

	/**
	 * Record a failure unless one was recorded in the last hour.
	 *
	 * @param int                 $id     Calculator id.
	 * @param string              $code   F2 slug.
	 * @param int                 $line   1-based line.
	 * @param array<string,mixed> $values Numbers from Inputs::parse(), by key.
	 * @param int|null            $now    Unix time; defaults to now.
	 * @return bool Whether it was written.
	 */
	public static function record_failure( int $id, string $code, int $line, array $values, ?int $now = null ): bool {
		if ( $id <= 0 || ! metadata_exists( 'post', $id, CalculatorType::META_DEFINITION ) ) {
			return false;
		}
		$now      = $now ?? time();
		$existing = self::failure( $id );
		$then     = null === $existing ? false : strtotime( (string) ( $existing['time'] ?? '' ) . ' UTC' );
		if ( false !== $then && $now - $then < self::FAILURE_GAP ) {
			return false;
		}
		$inputs = array();
		foreach ( $values as $key => $value ) {
			if ( is_int( $value ) || is_float( $value ) ) {
				$inputs[ (string) $key ] = $value;
			}
		}
		$failure = array(
			'code'   => $code,
			'line'   => $line,
			'inputs' => (object) $inputs,
			'time'   => gmdate( self::TIME_FORMAT, $now ),
		);
		update_post_meta( $id, CalculatorType::META_FAILURE, wp_slash( (string) wp_json_encode( $failure ) ) );
		return true;
	}

	/**
	 * The stored failure, or null.
	 *
	 * @param int $id Calculator id.
	 * @return array<string, mixed>|null
	 */
	public static function failure( int $id ): ?array {
		$decoded = json_decode( (string) get_post_meta( $id, CalculatorType::META_FAILURE, true ), true );
		return is_array( $decoded ) && isset( $decoded['time'] ) ? $decoded : null;
	}

	/**
	 * The failure when it is within the last 7 days, else null.
	 *
	 * @param int      $id  Calculator id.
	 * @param int|null $now Unix time; defaults to now.
	 * @return array<string, mixed>|null
	 */
	public static function recent_failure( int $id, ?int $now = null ): ?array {
		$failure = self::failure( $id );
		if ( null === $failure ) {
			return null;
		}
		$then = strtotime( (string) $failure['time'] . ' UTC' );
		return ( false !== $then && ( $now ?? time() ) - $then <= self::RECENT_SECONDS ) ? $failure : null;
	}
}
