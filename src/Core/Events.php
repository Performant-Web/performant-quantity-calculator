<?php
/**
 * The C6 event log: a short, bounded list of what the background work did.
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Core;

/**
 * One option, autoload off. Entries older than 30 days are dropped on each write, then the oldest beyond 1,000.
 * Callers pass counts, ids and error text only: never an IP, a user id or a typed value (SPEC §6.8).
 */
final class Events {

	public const OPTION = 'perfqty_events';

	private const MAX_AGE  = 30 * DAY_IN_SECONDS;
	private const MAX_ROWS = 1000;
	private const MAX_TEXT = 200;

	/**
	 * Add an info entry.
	 *
	 * @param string       $type    What happened.
	 * @param array<mixed> $context Scalar values only.
	 */
	public static function record( string $type, array $context = array() ): void {
		self::add( 'info', $type, $context );
	}

	/**
	 * Add a failure entry.
	 *
	 * @param string       $code    The failure code.
	 * @param array<mixed> $context Scalar values only, such as the database error.
	 */
	public static function failure( string $code, array $context = array() ): void {
		self::add( 'failure', $code, $context );
	}

	/**
	 * The newest entries first.
	 *
	 * @param int $limit How many to return.
	 * @return array<int, array{time: string, level: string, type: string, context: array<mixed>}>
	 */
	public static function recent( int $limit = 20 ): array {
		$entries = self::load();
		$keys    = array_keys( $entries );
		// Newest first by time, then by position (later written first).
		usort(
			$keys,
			static fn( int $a, int $b ): int => array( $entries[ $b ]['time'], $b ) <=> array( $entries[ $a ]['time'], $a )
		);
		$sorted = array();
		foreach ( array_slice( $keys, 0, max( 0, $limit ) ) as $key ) {
			$sorted[] = $entries[ $key ];
		}
		return $sorted;
	}

	/**
	 * Delete every entry.
	 */
	public static function clear(): void {
		delete_option( self::OPTION );
	}

	/**
	 * Append an entry, then trim by age and count.
	 *
	 * @param string       $level   info or failure.
	 * @param string       $type    The type or code.
	 * @param array<mixed> $context Context values.
	 */
	private static function add( string $level, string $type, array $context ): void {
		$entries   = self::load();
		$entries[] = array(
			'time'    => gmdate( 'Y-m-d H:i:s' ),
			'level'   => $level,
			'type'    => $type,
			'context' => self::clean( $context ),
		);
		update_option( self::OPTION, self::trim( $entries ), false );
	}

	/**
	 * Drop old entries, then the oldest beyond the cap.
	 *
	 * @param array<mixed> $entries All entries, oldest written first.
	 * @return array<mixed>
	 */
	private static function trim( array $entries ): array {
		$cutoff  = gmdate( 'Y-m-d H:i:s', time() - self::MAX_AGE );
		$entries = array_values(
			array_filter( $entries, static fn( array $e ): bool => $e['time'] >= $cutoff )
		);
		if ( count( $entries ) > self::MAX_ROWS ) {
			// Stable: the sort keeps written order for equal times.
			$indexed = array_map( null, $entries, array_keys( $entries ) );
			usort( $indexed, static fn( array $a, array $b ): int => array( $a[0]['time'], $a[1] ) <=> array( $b[0]['time'], $b[1] ) );
			$entries = array_column( array_slice( $indexed, -self::MAX_ROWS ), 0 );
		}
		return $entries;
	}

	/**
	 * Keep scalars only; cut strings to 200 characters.
	 *
	 * @param array<mixed> $context Raw context.
	 * @return array<mixed>
	 */
	private static function clean( array $context ): array {
		$clean = array();
		foreach ( $context as $key => $value ) {
			if ( is_string( $value ) ) {
				$clean[ $key ] = mb_substr( $value, 0, self::MAX_TEXT );
			} elseif ( is_scalar( $value ) || null === $value ) {
				$clean[ $key ] = $value;
			}
		}
		return $clean;
	}

	/**
	 * The stored list.
	 *
	 * @return array<int, array{time: string, level: string, type: string, context: array<mixed>}>
	 */
	private static function load(): array {
		$stored = get_option( self::OPTION, array() );
		return is_array( $stored ) ? array_values( $stored ) : array();
	}
}
