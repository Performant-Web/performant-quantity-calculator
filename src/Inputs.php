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
	 * @param array<string, mixed>             $units  The request's units object: 0 or the 1-based unit, by key (F11).
	 * @return array{ok: bool, values?: array<string, float>, choices?: array<string, string>, notes?: array<string, string>, errors?: array<string, string>}
	 */
	public static function parse( array $inputs, array $typed, array $units = array() ): array {
		$values  = array();
		$choices = array();
		$notes   = array();
		$errors  = array();
		foreach ( $inputs as $input ) {
			$key    = (string) $input['key'];
			$result = 'choice' === ( $input['type'] ?? 'number' )
				? self::choice( $input, $typed[ $key ] ?? null )
				: self::read( $input, $typed[ $key ] ?? null, $units[ $key ] ?? null );
			if ( ! is_array( $result ) ) {
				$errors[ $key ] = $result;
				continue;
			}
			$values[ $key ] = $result['value'];
			if ( isset( $result['key'] ) ) {
				$choices[ $key ] = $result['key'];
			}
			if ( isset( $result['note'] ) ) {
				$notes[ $key ] = $result['note'];
			}
		}
		// A unit for a key that has none is a bad input too (F11).
		foreach ( $units as $key => $n ) {
			foreach ( $inputs as $input ) {
				if ( (string) $input['key'] === (string) $key && empty( $input['units'] ) && ! isset( $errors[ $key ] ) ) {
					$errors[ $key ] = self::choose_unit();
				}
			}
		}
		if ( array() !== $errors ) {
			return array(
				'ok'     => false,
				'errors' => $errors,
			);
		}
		return array(
			'ok'      => true,
			'values'  => $values,
			'choices' => $choices,
			'notes'   => $notes,
		);
	}

	/**
	 * A choice: the typed option key and that option's value, or the message for the shopper (F10).
	 *
	 * @param array<string, mixed> $input One choice input of the definition.
	 * @param mixed                $raw   The typed value, as sent.
	 * @return array{key: string, value: float}|string
	 */
	private static function choice( array $input, mixed $raw ): array|string {
		$text = is_string( $raw ) ? trim( $raw ) : null;
		foreach ( (array) ( $input['options'] ?? array() ) as $option ) {
			if ( null !== $text && (string) $option['key'] === $text ) {
				return array(
					'key'   => $text,
					'value' => (float) $option['value'],
				);
			}
		}
		return __( 'Choose an option.', 'performant-quantity-calculator-for-woocommerce' );
	}

	/**
	 * One field: its number (and the working's note for another unit), or the message for the shopper.
	 *
	 * @param array<string, mixed> $input One input of the definition.
	 * @param mixed                $raw   The typed value, as sent.
	 * @param mixed                $unit  The unit asked for: null, 0 for the own unit, or 1 to 3.
	 * @return array{value: float, note?: string}|string
	 */
	private static function read( array $input, mixed $raw, mixed $unit ): array|string {
		$list   = (array) ( $input['units'] ?? array() );
		$chosen = null;
		if ( null !== $unit ) {
			if ( ! is_int( $unit ) || $unit < 0 || $unit > count( $list ) || array() === $list ) {
				return self::choose_unit();
			}
			$chosen = $unit > 0 ? $list[ $unit - 1 ] : null;
		}
		$text = self::text( $raw );
		if ( 'feet_inches' === ( $input['type'] ?? '' ) ) {
			return self::feet_inches( $input, $text );
		}
		if ( null === $text || strlen( $text ) > self::MAX_LENGTH || 1 !== preg_match( self::PATTERN, $text ) ) {
			return __( 'Enter a number.', 'performant-quantity-calculator-for-woocommerce' );
		}
		$typed  = (float) str_replace( ',', '.', $text );
		$factor = null === $chosen ? 1.0 : (float) $chosen['factor'];
		$value  = null === $chosen ? $typed : Units::convert( $typed, $factor );
		if ( ! empty( $input['whole'] ) && 0.0 !== fmod( $value, 1.0 ) ) {
			return __( 'Enter a whole number.', 'performant-quantity-calculator-for-woocommerce' );
		}
		$refused = self::range( $input, $value, $factor );
		if ( null !== $refused ) {
			return $refused;
		}
		$out = array( 'value' => $value );
		if ( null !== $chosen ) {
			$out['note'] = Working::number( $typed ) . ' ' . $chosen['unit'] . ' = ' . Working::number( $value ) . ' ' . $input['unit'];
		}
		return $out;
	}

	/**
	 * A feet-and-inches field (F11).
	 *
	 * @param array<string, mixed> $input One input of the definition.
	 * @param string|null          $text  The trimmed text.
	 * @return array{value: float, note?: string}|string
	 */
	private static function feet_inches( array $input, ?string $text ): array|string {
		$read = ( null === $text || strlen( $text ) > self::MAX_LENGTH ) ? null : Units::feet_inches( $text );
		if ( null === $read ) {
			return __( 'Enter feet and inches, such as 5 ft 6 in.', 'performant-quantity-calculator-for-woocommerce' );
		}
		$refused = self::range( $input, $read['value'], 1.0 );
		if ( null !== $refused ) {
			return $refused;
		}
		$out = array( 'value' => $read['value'] );
		if ( $read['has_inches'] ) {
			$out['note'] = Working::number( $read['feet'] ) . ' ft ' . Working::number( $read['inches'] ) . ' in = ' . Working::number( $read['value'] ) . ' ft';
		}
		return $out;
	}

	/**
	 * The range message when the value (in the own unit) is outside min and max.
	 *
	 * @param array<string, mixed> $input  One input of the definition.
	 * @param float                $value  The value in the own unit.
	 * @param float                $factor The chosen unit's factor, 1 for the own unit.
	 */
	private static function range( array $input, float $value, float $factor ): ?string {
		$min = (float) $input['min'];
		$max = (float) $input['max'];
		if ( $value >= $min && $value <= $max ) {
			return null;
		}
		if ( 1.0 !== $factor ) {
			list( $min, $max ) = Units::limits( $min, $max, $factor );
		}
		/* translators: 1: smallest allowed value, 2: largest allowed value. */
		return sprintf( __( 'Enter a number from %1$s to %2$s.', 'performant-quantity-calculator-for-woocommerce' ), Working::number( $min ), Working::number( $max ) );
	}

	/**
	 * The message for a unit that isn't one the product offers.
	 *
	 * @return string
	 */
	private static function choose_unit(): string {
		return __( 'Choose a unit.', 'performant-quantity-calculator-for-woocommerce' );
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
