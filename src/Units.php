<?php
/**
 * Other units and feet and inches, to a number in the input's own unit (SPEC §8 F11, §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator;

/**
 * Pure: reads text and multiplies by a factor the owner typed. No conversion table ships: a wrong
 * shipped factor would round a quantity wrongly (SPEC §6.1, §15 question 6).
 */
final class Units {

	private const NUMBER = '(?:[0-9]+(?:[.,][0-9]{0,6})?|[.,][0-9]{1,6})';

	private const WHOLE = '[0-9]+';

	/**
	 * Read feet and inches. Returns the value in feet, the feet and inches parts, and whether an
	 * inches part was typed; or null when the text is not in the F11 grammar.
	 *
	 * @param string $text The typed text, trimmed, 15 characters at most (checked by the caller).
	 * @return array{value: float, feet: float, inches: float, has_inches: bool}|null
	 */
	public static function feet_inches( string $text ): ?array {
		if ( 1 === preg_match( '/\A' . self::NUMBER . '\z/', $text ) ) {
			$feet = self::float( $text );
			return array(
				'value'      => $feet,
				'feet'       => $feet,
				'inches'     => 0.0,
				'has_inches' => false,
			);
		}
		$feet_part   = '(?:(?P<feet>' . self::NUMBER . ")\\s*(?:'|\u{2032}|\u{2019}|ft))?";
		$inches_part = '(?:(?P<inches>' . self::NUMBER . ")\\s*(?:\"|\u{2033}|\u{201D}|in))?";
		if ( 1 !== preg_match( '/\A' . $feet_part . '\s*' . $inches_part . '\z/iu', $text, $m ) ) {
			return null;
		}
		// An unmatched group before a matched one comes back as "", so test for text, not isset().
		$has_feet   = '' !== ( $m['feet'] ?? '' );
		$has_inches = '' !== ( $m['inches'] ?? '' );
		if ( ! $has_feet && ! $has_inches ) {
			return null;
		}
		$feet   = $has_feet ? self::float( $m['feet'] ) : 0.0;
		$inches = $has_inches ? self::float( $m['inches'] ) : 0.0;
		if ( $has_inches && ( $inches >= 12 || ( $has_feet && 1 !== preg_match( '/\A' . self::WHOLE . '\z/', $m['feet'] ) ) ) ) {
			return null;
		}
		return array(
			'value'      => $feet + $inches / 12,
			'feet'       => $feet,
			'inches'     => $inches,
			'has_inches' => $has_inches,
		);
	}

	/**
	 * A typed value in another unit as a number of the input's own unit.
	 *
	 * @param float $typed  The number typed.
	 * @param float $factor How many of the own unit one of the typed unit equals.
	 */
	public static function convert( float $typed, float $factor ): float {
		return $typed * $factor;
	}

	/**
	 * The limits of a range shown beside a field in another unit: the smallest rounded up and the
	 * largest rounded down to 4 decimals, so a number the text allows is always accepted.
	 *
	 * @param float $min    Smallest, in the own unit.
	 * @param float $max    Largest, in the own unit.
	 * @param float $factor The unit's factor.
	 * @return array{0: float, 1: float}
	 */
	public static function limits( float $min, float $max, float $factor ): array {
		return array(
			ceil( $min / $factor * 10000 ) / 10000,
			floor( $max / $factor * 10000 ) / 10000,
		);
	}

	/**
	 * A typed number as a float, "," read as ".".
	 *
	 * @param string $text Digits with an optional separator.
	 */
	private static function float( string $text ): float {
		return (float) str_replace( ',', '.', $text );
	}
}
