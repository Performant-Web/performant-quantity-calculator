<?php
/**
 * Typed values of one request to numbers, with the per-field errors (SPEC §8 F4 step 3, §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator;

use Performant\QuantityCalculator\Formula\Working;

/**
 * Reads what the shopper typed. The browser's values are checked here and nowhere else; nothing
 * from the request is trusted beyond these numbers (SPEC §6.5).
 */
final class Inputs {

	/**
	 * Digits, an optional leading minus, and at most one separator (. or ,) with 6 decimals; or a
	 * bare fraction such as ".5". Anchored with \A and \z so a trailing newline does not pass.
	 */
	private const PATTERN = '/\A-?(?:[0-9]+(?:[.,][0-9]{0,6})?|[.,][0-9]{1,6})\z/';

	private const MAX_LENGTH = 15;

	/**
	 * Turn the typed values into numbers, checking every field.
	 *
	 * @param array<int, array<string, mixed>> $inputs A normalised definition's inputs (key, min, max, whole).
	 * @param array<string, mixed>             $typed  The request's inputs object.
	 * @return array{ok: bool, values?: array<string, float>, errors?: array<string, string>}
	 */
	public static function parse( array $inputs, array $typed ): array {
		$values = array();
		$errors = array();
		foreach ( $inputs as $input ) {
			$key    = (string) $input['key'];
			$result = self::read( $input, $typed[ $key ] ?? null );
			if ( is_string( $result ) ) {
				$errors[ $key ] = $result;
			} else {
				$values[ $key ] = $result;
			}
		}
		if ( array() !== $errors ) {
			return array(
				'ok'     => false,
				'errors' => $errors,
			);
		}
		return array(
			'ok'     => true,
			'values' => $values,
		);
	}

	/**
	 * One field: its number, or the message for the shopper.
	 *
	 * @param array<string, mixed> $input One input of the definition.
	 * @param mixed                $raw   The typed value, as sent.
	 * @return float|string
	 */
	private static function read( array $input, mixed $raw ): float|string {
		$text = self::text( $raw );
		if ( null === $text || strlen( $text ) > self::MAX_LENGTH || 1 !== preg_match( self::PATTERN, $text ) ) {
			return __( 'Enter a number.', 'performant-quantity-calculator-for-woocommerce' );
		}
		$value = (float) str_replace( ',', '.', $text );
		if ( ! empty( $input['whole'] ) && 0.0 !== fmod( $value, 1.0 ) ) {
			return __( 'Enter a whole number.', 'performant-quantity-calculator-for-woocommerce' );
		}
		$min = (float) $input['min'];
		$max = (float) $input['max'];
		if ( $value < $min || $value > $max ) {
			/* translators: 1: smallest allowed value, 2: largest allowed value. */
			return sprintf( __( 'Enter a number from %1$s to %2$s.', 'performant-quantity-calculator-for-woocommerce' ), Working::number( $min ), Working::number( $max ) );
		}
		return $value;
	}

	/**
	 * The typed value as trimmed text. Numbers sent as JSON are read as their text; anything else
	 * (an array, null, a bool) has no text and is refused.
	 *
	 * @param mixed $raw The typed value, as sent.
	 * @return string|null
	 */
	private static function text( mixed $raw ): ?string {
		if ( is_int( $raw ) || is_float( $raw ) ) {
			$raw = (string) $raw;
		}
		return is_string( $raw ) ? trim( $raw ) : null;
	}
}
