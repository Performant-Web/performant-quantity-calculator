<?php
/**
 * Reading a POST body: the typed values, the units and the ticked samples (SPEC §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator;

/**
 * Only the typed values, the units and the sample line numbers are read; a product, a quantity
 * or a price in the body is never looked at (SPEC §6.5).
 */
final class RestRequest {

	/**
	 * Parse the typed values and units of a body against a definition's inputs.
	 *
	 * @param array<int, mixed>    $inputs A definition's inputs.
	 * @param array<string, mixed> $body   The decoded body.
	 * @return array<string, mixed> Inputs::parse()'s answer.
	 */
	public static function parse( array $inputs, array $body ): array {
		$typed = $body['inputs'] ?? array();
		$units = $body['units'] ?? array();
		return Inputs::parse( $inputs, is_array( $typed ) ? $typed : array(), is_array( $units ) ? $units : array() );
	}

	/**
	 * The ticked line numbers, once each; null when there are more than 20.
	 *
	 * @param array<string, mixed> $body The decoded body.
	 * @return int[]|null
	 */
	public static function samples( array $body ): ?array {
		$raw = $body['samples'] ?? array();
		if ( ! is_array( $raw ) ) {
			return array();
		}
		if ( count( $raw ) > Samples::MAX_TICKED ) {
			return null;
		}
		$lines = array();
		foreach ( $raw as $line ) {
			if ( is_int( $line ) || ( is_string( $line ) && ctype_digit( $line ) ) ) {
				$lines[] = (int) $line;
			}
		}
		return array_values( array_unique( $lines ) );
	}

	/**
	 * The current form, for a page that is out of date (F4 step 2).
	 *
	 * @param array<string, mixed> $definition A stored definition.
	 * @param string               $version    Its form version.
	 * @return array<string, mixed>
	 */
	public static function form( array $definition, string $version ): array {
		$fields = array();
		foreach ( (array) $definition['inputs'] as $input ) {
			$field         = array_intersect_key( (array) $input, array_flip( array( 'key', 'label', 'unit', 'help', 'default', 'min', 'max', 'whole' ) ) );
			$field['type'] = (string) ( $input['type'] ?? 'number' );
			if ( 'choice' === $field['type'] ) {
				// Keys and labels only: the values stay on the server (F10).
				$field['options'] = array_map(
					static fn( $o ): array => array(
						'key'   => $o['key'],
						'label' => $o['label'],
					),
					(array) $input['options']
				);
			}
			if ( ! empty( $input['units'] ) ) {
				// Names in order, never the factors (F11).
				$field['units'] = array_map( static fn( $u ): string => (string) $u['unit'], (array) $input['units'] );
			}
			$fields[] = $field;
		}
		return array(
			'version' => $version,
			'inputs'  => $fields,
		);
	}
}
