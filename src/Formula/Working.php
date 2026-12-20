<?php
/**
 * The working: how a quantity was reached, as one line of text (SPEC §8 F2, §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Formula;

/**
 * Writes the formula from its tree and joins the parts. It computes nothing beyond formatting.
 */
final class Working {

	private const DOMAIN = 'performant-quantity-calculator-for-woocommerce';

	private const SYMBOLS = array(
		'+' => '+',
		'-' => "\u{2212}",
		'*' => "\u{00D7}",
		'/' => "\u{00F7}",
	);

	/**
	 * The formula written from the tree, each key replaced by its typed value.
	 *
	 * @param array<string, mixed> $tree   Tree from Formula\Parser.
	 * @param array<string, float> $values Input values by key.
	 * @return string
	 */
	public static function expression( array $tree, array $values ): string {
		switch ( $tree['type'] ) {
			case 'num':
				return self::number( (float) $tree['value'] );
			case 'pi':
				return 'pi';
			case 'key':
				return self::number( (float) $values[ $tree['name'] ] );
			case 'neg':
				return self::SYMBOLS['-'] . self::expression( $tree['arg'], $values );
			case 'group':
				return '(' . self::expression( $tree['inner'], $values ) . ')';
			case 'op':
				return self::expression( $tree['left'], $values ) . ' ' . self::SYMBOLS[ $tree['op'] ] . ' ' . self::expression( $tree['right'], $values );
			default:
				$args = array();
				foreach ( $tree['args'] as $arg ) {
					$args[] = self::expression( $arg, $values );
				}
				return $tree['name'] . '(' . implode( ', ', $args ) . ')';
		}
	}

	/**
	 * The full working, parts joined with "; ".
	 *
	 * @param string     $expression From expression().
	 * @param float      $value      The formula's value.
	 * @param float|null $waste      Waste percent, or null when none was added.
	 * @param float      $amount     The amount after waste.
	 * @param float      $t          The amount in whole units of the multiple (a whole number needs no rounding).
	 * @param int        $multiple   Sold in multiples of this.
	 * @param int        $quantity   The final quantity.
	 * @return string
	 */
	public static function text( string $expression, float $value, ?float $waste, float $amount, float $t, int $multiple, int $quantity ): string {
		$parts = array( $expression . ' = ' . self::number( $value ) );
		if ( null !== $waste ) {
			/* translators: 1: waste percentage number, 2: the amount with waste added. */
			$parts[] = sprintf( __( '+ %1$s%% waste = %2$s', self::DOMAIN ), self::number( $waste ), self::number( $amount ) ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
		}
		if ( floor( $t ) !== $t ) {
			$parts[] = 1 === $multiple
				/* translators: %s: the rounded-up quantity. */
				? sprintf( __( 'rounded up to %s', self::DOMAIN ), self::number( (float) $quantity ) ) // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
				/* translators: 1: the pack multiple, 2: the rounded-up quantity. */
				: sprintf( __( 'rounded up to a multiple of %1$s = %2$s', self::DOMAIN ), self::number( (float) $multiple ), self::number( (float) $quantity ) ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
		}
		return implode( '; ', $parts );
	}

	/**
	 * A number with at most 4 decimal places, trailing zeros removed, in the site's number format.
	 *
	 * @param float $n Number.
	 * @return string
	 */
	public static function number( float $n ): string {
		$rounded  = round( $n, 4 );
		$fixed    = rtrim( rtrim( sprintf( '%.4F', abs( $rounded ) ), '0' ), '.' );
		$dot      = strpos( $fixed, '.' );
		$decimals = false === $dot ? 0 : strlen( $fixed ) - $dot - 1;
		$text     = number_format_i18n( abs( $rounded ), $decimals );
		return $rounded < 0 ? self::SYMBOLS['-'] . $text : $text;
	}
}
