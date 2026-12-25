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

	private const MAX_OPTIONS = 20;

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
			$unit  = Definition::text( $item['unit'] ?? '', 20, $p . 'unit', $errors );
			$entry = array(
				'key'   => $key,
				'label' => $label,
				'unit'  => $unit,
			) + self::limits( $item, $p, $errors ) + array( 'help' => $help );
			// A v0.1 input has no type, so its form version is unchanged (SPEC §9 v0.2 data).
			$out[] = $entry;
		}
		return $out;
	}

	/**
	 * An input's type. feet_inches is accepted here but has no rules until F11, so it is refused.
	 *
	 * @param mixed                $raw    Typed type.
	 * @param string               $path   Error path.
	 * @param array<string,string> $errors Errors, by path.
	 */
	private static function type( mixed $raw, string $path, array &$errors ): string {
		if ( null === $raw || '' === $raw ) {
			return 'number';
		}
		if ( 'number' === $raw || 'choice' === $raw ) {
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
	 * @return array<string, mixed>
	 */
	private static function limits( array $item, string $p, array &$errors ): array {
		$min   = Definition::number( $item['min'] ?? 0 );
		$max   = Definition::number( $item['max'] ?? 100000 );
		$whole = filter_var( $item['whole'] ?? false, FILTER_VALIDATE_BOOLEAN );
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
}
