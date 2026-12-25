<?php
/**
 * Whether a line is shown for the typed answers (SPEC §8 F10, §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator;

/**
 * Pure: reads a line's show_if and the typed option keys. It never runs a formula.
 */
final class Conditions {

	/**
	 * Is this line shown? A line with no condition always is.
	 *
	 * @param array<string, mixed>  $line    A line of a normalised definition.
	 * @param array<string, string> $choices Typed option key by choice input key.
	 */
	public static function shown( array $line, array $choices ): bool {
		$show = $line['show_if'] ?? null;
		if ( ! is_array( $show ) || empty( $show['input'] ) ) {
			return true;
		}
		return in_array( $choices[ (string) $show['input'] ] ?? null, (array) ( $show['is'] ?? array() ), true );
	}
}
