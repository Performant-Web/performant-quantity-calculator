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
	 * Leading parts: for each input the formula uses, in input order, "<input>: <option> = <value>; " for a
	 * choice (F10) and the input's note for another unit or feet and inches (F11).
	 *
	 * @param array<string, mixed>             $tree    Tree from Formula\Parser.
	 * @param array<int, array<string, mixed>> $inputs  The definition's inputs.
	 * @param array<string, string>            $choices Typed option key by input key.
	 * @param array<string, string>            $notes   Ready-made note by input key.
	 * @return string
	 */
	public static function leading( array $tree, array $inputs, array $choices, array $notes = array() ): string {
		$used = self::keys( $tree );
		$text = '';
		foreach ( $inputs as $input ) {
			$key = (string) $input['key'];
			if ( isset( $used[ $key ], $notes[ $key ] ) ) {
				$text .= $notes[ $key ] . '; ';
			}
			if ( 'choice' !== ( $input['type'] ?? '' ) || ! isset( $used[ $key ], $choices[ $key ] ) ) {
				continue;
			}
			foreach ( (array) $input['options'] as $option ) {
				if ( $option['key'] === $choices[ $key ] ) {
					$text .= sprintf(
						/* translators: 1: input label, 2: option label, 3: the option's value. */
						__( '%1$s: %2$s = %3$s', self::DOMAIN ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
						$input['label'],
						$option['label'],
						self::number( (float) $option['value'] )
					) . '; ';
				}
			}
		}
		return $text;
	}

	/**
	 * The input keys a tree uses, as array keys.
	 *
	 * @param array<string, mixed> $tree Tree from Formula\Parser.
	 * @return array<string, true>
	 */
	private static function keys( array $tree ): array {
		$found = array();
		switch ( $tree['type'] ) {
			case 'key':
				$found[ $tree['name'] ] = true;
				break;
			case 'neg':
				$found = self::keys( $tree['arg'] );
				break;
			case 'group':
				$found = self::keys( $tree['inner'] );
				break;
			case 'op':
				$found = self::keys( $tree['left'] ) + self::keys( $tree['right'] );
				break;
			case 'num':
			case 'pi':
				break;
			default:
				foreach ( $tree['args'] as $arg ) {
					$found += self::keys( $arg );
				}
		}
		return $found;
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
	 * @param string     $leading    From leading(): parts before the formula, each ending in "; ".
	 * @return string
	 */
	public static function text( string $expression, float $value, ?float $waste, float $amount, float $t, int $multiple, int $quantity, string $leading = '' ): string {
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
		return $leading . implode( '; ', $parts );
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
