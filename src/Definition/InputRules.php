<?php
/**
 * The input rules of a definition: keys, types, limits and a choice's options (SPEC §8 F1, F10, §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Definition;

use Performant\QuantityCalculator\Definition;
use Performant\QuantityCalculator\Formula\Parser;

/**
 * Checks what the owner typed for the inputs. Split from Definition by job (SPEC §9).
 */
final class InputRules {

	private const BOUND = 1000000000;

	public const MAX_OPTIONS = 20;

	private const MAX_UNITS = 3;

	/**
	 * Check the inputs; fills $keys with those whose key passed its own rule and $choices with the
	 * option keys of each valid choice input.
	 *
	 * @param mixed                   $raw     Typed inputs.
	 * @param array<string,string>    $errors  Errors, by path.
	 * @param string[]                $keys    Valid keys, filled here.
	 * @param array<string, string[]> $choices Option keys by choice input key, filled here.
	 * @return array<int, array<string, mixed>>
	 */
	public static function inputs( mixed $raw, array &$errors, array &$keys, array &$choices ): array {
		$list = is_array( $raw ) ? array_values( $raw ) : array();
		if ( array() === $list ) {
			$errors['inputs'] = __( 'Add at least one input.', 'performant-quantity-calculator-for-woocommerce' );
		} elseif ( count( $list ) > Definition::MAX_INPUTS ) {
			$errors['inputs'] = __( 'A calculator can have 12 inputs.', 'performant-quantity-calculator-for-woocommerce' );
		}
		$out  = array();
		$seen = array();
		foreach ( array_slice( $list, 0, Definition::MAX_INPUTS ) as $i => $item ) {
			$item  = is_array( $item ) ? $item : array();
			$p     = "inputs.$i.";
			$key   = self::key( $item['key'] ?? '', $p . 'key', $seen, $errors );
			$label = Definition::text( $item['label'] ?? '', 80, $p . 'label', $errors );
			if ( '' === $label && ! isset( $errors[ $p . 'label' ] ) ) {
				$errors[ $p . 'label' ] = __( 'Enter a label.', 'performant-quantity-calculator-for-woocommerce' );
			}
			if ( isset( $errors[ $p . 'key' ] ) ) {
				$key = (string) ( $item['key'] ?? '' );
			} else {
				$keys[] = $key;
			}
			$seen[] = $key;
			$type   = self::type( $item['type'] ?? '', $p . 'type', $errors );
			$help   = Definition::text( $item['help'] ?? '', 200, $p . 'help', $errors );
			if ( 'choice' === $type ) {
				$options = self::options( $item, $p, $errors );
				if ( ! isset( $errors[ $p . 'key' ] ) ) {
					$choices[ $key ] = array_map( 'strval', array_column( $options['options'], 'key' ) );
				}
				$out[] = array(
					'key'   => $key,
					'label' => $label,
					'type'  => 'choice',
				) + $options + array( 'help' => $help );
				continue;
			}
			$feet  = 'feet_inches' === $type;
			$unit  = $feet ? 'ft' : Definition::text( $item['unit'] ?? '', 20, $p . 'unit', $errors );
			$entry = array(
				'key'   => $key,
				'label' => $label,
				'unit'  => $unit,
			) + self::limits( $item, $p, $errors, $feet ) + array( 'help' => $help );
			$units = $feet ? array() : self::units( $item, $unit, $p, $errors );
			if ( $feet ) {
				$entry = array( 'type' => 'feet_inches' ) + $entry;
				self::feet_rules( $item, $p, $errors );
			} elseif ( array() !== $units ) {
				$entry['units'] = $units;
				if ( $entry['whole'] ) {
					$errors[ $p . 'whole' ] = __( "Whole numbers can't be combined with a unit switch.", 'performant-quantity-calculator-for-woocommerce' );
				}
			}
			// A v0.1 input has no type or units, so its form version is unchanged (SPEC §9 v0.2 data).
			$out[] = $entry;
		}
		return $out;
	}

	/**
	 * An input's type.
	 *
	 * @param mixed                $raw    Typed type.
	 * @param string               $path   Error path.
	 * @param array<string,string> $errors Errors, by path.
	 */
	private static function type( mixed $raw, string $path, array &$errors ): string {
		if ( null === $raw || '' === $raw ) {
			return 'number';
		}
		if ( in_array( $raw, array( 'number', 'choice', 'feet_inches' ), true ) ) {
			return $raw;
		}
		$errors[ $path ] = __( 'Choose a type.', 'performant-quantity-calculator-for-woocommerce' );
		return 'number';
	}

	/**
	 * Check a key against its rule, uniqueness and, for an input, the reserved words.
	 *
	 * @param mixed                $raw    Typed key.
	 * @param string               $path   Error path.
	 * @param string[]             $seen   Keys of earlier siblings.
	 * @param array<string,string> $errors Errors, by path.
	 * @param bool                 $option True for an option's key: reserved words are allowed.
	 */
	public static function key( mixed $raw, string $path, array $seen, array &$errors, bool $option = false ): string {
		$key = is_string( $raw ) ? trim( $raw ) : '';
		if ( 1 !== preg_match( '/\A[a-z][a-z0-9_]{0,19}\z/', $key ) ) {
			$errors[ $path ] = __( 'Use a lower-case letter, then letters, digits or underscores, 20 at most.', 'performant-quantity-calculator-for-woocommerce' );
		} elseif ( in_array( $key, $seen, true ) && $option ) {
			/* translators: %s: the key */
			$errors[ $path ] = sprintf( __( 'Two options use the key "%s".', 'performant-quantity-calculator-for-woocommerce' ), $key );
		} elseif ( in_array( $key, $seen, true ) ) {
			/* translators: %s: the key */
			$errors[ $path ] = sprintf( __( 'Two inputs use the key "%s".', 'performant-quantity-calculator-for-woocommerce' ), $key );
		} elseif ( ! $option && in_array( $key, Parser::RESERVED, true ) ) {
			/* translators: %s: the key */
			$errors[ $path ] = sprintf( __( '"%s" is a reserved word. Choose another key.', 'performant-quantity-calculator-for-woocommerce' ), $key );
		}
		return $key;
	}

	/**
	 * A choice's options and default.
	 *
	 * @param array<string, mixed> $item   Typed input.
	 * @param string               $p      Path prefix.
	 * @param array<string,string> $errors Errors, by path.
	 * @return array{options: array<int, array<string, mixed>>, default: string|null}
	 */
	private static function options( array $item, string $p, array &$errors ): array {
		$list = is_array( $item['options'] ?? null ) ? array_values( $item['options'] ) : array();
		if ( count( $list ) < 2 ) {
			$errors[ $p . 'options' ] = __( 'Add at least two options.', 'performant-quantity-calculator-for-woocommerce' );
		} elseif ( count( $list ) > self::MAX_OPTIONS ) {
			$errors[ $p . 'options' ] = __( 'A choice can have 20 options.', 'performant-quantity-calculator-for-woocommerce' );
		}
		$out  = array();
		$seen = array();
		foreach ( array_slice( $list, 0, self::MAX_OPTIONS ) as $j => $option ) {
			$option = is_array( $option ) ? $option : array();
			$q      = "{$p}options.$j.";
			$key    = self::key( $option['key'] ?? '', $q . 'key', $seen, $errors, true );
			$label  = Definition::text( $option['label'] ?? '', 80, $q . 'label', $errors );
			if ( '' === $label && ! isset( $errors[ $q . 'label' ] ) ) {
				$errors[ $q . 'label' ] = __( 'Enter a label.', 'performant-quantity-calculator-for-woocommerce' );
			}
			$value = Definition::number( $option['value'] ?? null );
			if ( null === $value || abs( $value ) > self::BOUND || round( $value, 6 ) !== $value ) {
				$errors[ $q . 'value' ] = __( 'Enter a number for this option.', 'performant-quantity-calculator-for-woocommerce' );
			}
			$seen[] = $key;
			$out[]  = array(
				'key'   => $key,
				'label' => $label,
				'value' => (float) $value,
			);
		}
		$default = $item['default'] ?? null;
		$default = is_string( $default ) ? trim( $default ) : $default;
		if ( null !== $default && '' !== $default && ( ! is_string( $default ) || ! in_array( $default, $seen, true ) || isset( $errors[ $p . 'options' ] ) ) ) {
			$errors[ $p . 'default' ] = __( 'Choose one of the options as the default.', 'performant-quantity-calculator-for-woocommerce' );
		}
		return array(
			'options' => $out,
			'default' => ( is_string( $default ) && '' !== $default ) ? $default : null,
		);
	}

	/**
	 * Check min, max, whole and default of one number input.
	 *
	 * @param array<string, mixed> $item   Typed input.
	 * @param string               $p      Path prefix.
	 * @param array<string,string> $errors Errors, by path.
	 * @param bool                 $feet   True for a feet-and-inches input: never whole (F11).
	 * @return array<string, mixed>
	 */
	private static function limits( array $item, string $p, array &$errors, bool $feet = false ): array {
		$min   = Definition::number( $item['min'] ?? 0 );
		$max   = Definition::number( $item['max'] ?? 100000 );
		$whole = ! $feet && filter_var( $item['whole'] ?? false, FILTER_VALIDATE_BOOLEAN );
		$range = null !== $min && null !== $max && $min < $max && abs( $min ) <= self::BOUND && abs( $max ) <= self::BOUND;
		if ( ! $range ) {
			$errors[ $p . 'min' ] = __( 'The smallest value must be less than the largest.', 'performant-quantity-calculator-for-woocommerce' );
		}
		$raw_default = $item['default'] ?? null;
		$default     = ( null === $raw_default || '' === $raw_default ) ? null : Definition::number( $raw_default );
		if ( null !== $raw_default && '' !== $raw_default && ( null === $default || ( $range && ( $default < $min || $default > $max ) ) || ( $whole && 0.0 !== fmod( $default, 1.0 ) ) ) ) {
			$errors[ $p . 'default' ] = __( 'The default must be between the smallest and largest values.', 'performant-quantity-calculator-for-woocommerce' );
		}
		return array(
			'min'     => (float) $min,
			'max'     => (float) $max,
			'whole'   => $whole,
			'default' => $default,
		);
	}

	/**
	 * The rules only a feet-and-inches input has (F11): not whole, no unit switch, a smallest value of 0 or more.
	 *
	 * @param array<string, mixed> $item   Typed input.
	 * @param string               $p      Path prefix.
	 * @param array<string,string> $errors Errors, by path.
	 */
	private static function feet_rules( array $item, string $p, array &$errors ): void {
		if ( filter_var( $item['whole'] ?? false, FILTER_VALIDATE_BOOLEAN ) ) {
			$errors[ $p . 'whole' ] = __( "Feet and inches can't be limited to whole numbers.", 'performant-quantity-calculator-for-woocommerce' );
		}
		if ( is_array( $item['units'] ?? null ) && array() !== $item['units'] ) {
			$errors[ $p . 'units' ] = __( "Feet and inches can't have a unit switch.", 'performant-quantity-calculator-for-woocommerce' );
		}
		$min = Definition::number( $item['min'] ?? 0 );
		if ( null !== $min && $min < 0 ) {
			$errors[ $p . 'min' ] = __( 'The smallest value must be 0 or more.', 'performant-quantity-calculator-for-woocommerce' );
		}
	}

	/**
	 * The other units of a number input: 0 to 3, each a name and a factor (F11).
	 *
	 * @param array<string, mixed> $item   Typed input.
	 * @param string               $own    The input's own unit.
	 * @param string               $p      Path prefix.
	 * @param array<string,string> $errors Errors, by path.
	 * @return array<int, array{unit: string, factor: float}>
	 */
	private static function units( array $item, string $own, string $p, array &$errors ): array {
		$list = is_array( $item['units'] ?? null ) ? array_values( $item['units'] ) : array();
		if ( count( $list ) > self::MAX_UNITS ) {
			$errors[ $p . 'units' ] = __( 'A unit switch can have 3 other units.', 'performant-quantity-calculator-for-woocommerce' );
		}
		$out  = array();
		$seen = array( $own );
		foreach ( array_slice( $list, 0, self::MAX_UNITS ) as $j => $row ) {
			$row  = is_array( $row ) ? $row : array();
			$name = is_string( $row['unit'] ?? null ) ? trim( $row['unit'] ) : '';
			if ( '' === $name || mb_strlen( $name ) > 20 || in_array( $name, $seen, true ) ) {
				$errors[ "{$p}units.$j.unit" ] = __( 'Enter a unit name (20 characters at most) that is different from the others.', 'performant-quantity-calculator-for-woocommerce' );
			}
			$factor = Definition::number( $row['factor'] ?? null );
			if ( null === $factor || $factor < 0.000001 || $factor > 1000000 || round( $factor, 6 ) !== $factor ) {
				$errors[ "{$p}units.$j.factor" ] = __( 'Enter a factor from 0.000001 to 1,000,000.', 'performant-quantity-calculator-for-woocommerce' );
			}
			$seen[] = $name;
			$out[]  = array(
				'unit'   => $name,
				'factor' => (float) $factor,
			);
		}
		return $out;
	}
}
