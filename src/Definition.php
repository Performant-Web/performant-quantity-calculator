<?php
/**
 * A calculator's definition: check, normalise, version and store (SPEC §8 F1, §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator;

use Performant\QuantityCalculator\Definition\InputRules;
use Performant\QuantityCalculator\Formula\Parser;
use WC_Product_Variation;

/**
 * Checks what the owner typed, in the order of F1's field table, and returns every error.
 * It checks no capability: its callers (the editor's save, POST /preview) do.
 */
final class Definition {

	// Public: the editor script gets these as its caps, and Calculation reads MAX_LINES, so they cannot drift (SPEC §9).
	public const MAX_INPUTS = 12;
	public const MAX_LINES  = 20;

	/**
	 * Check and normalise a definition as typed.
	 *
	 * @param array<string, mixed> $raw  The editor's text decoded, or an array from a fixture.
	 * @param callable|null        $load Loads a product by id; defaults to wc_get_product(). The editor's save passes a memoising one.
	 * @return array{ok: bool, definition?: array<string, mixed>, errors?: array<string, string>}
	 */
	public static function check( array $raw, ?callable $load = null ): array {
		$errors     = array();
		$definition = array();

		$waste = self::number( $raw['waste'] ?? 0 );
		if ( null === $waste || $waste < 0 || $waste > 50 || round( $waste, 2 ) !== $waste ) {
			$errors['waste'] = __( 'Enter a percentage from 0 to 50.', 'performant-quantity-calculator-for-woocommerce' );
		}
		$definition['waste'] = (float) $waste;

		$definition['note'] = self::text( $raw['note'] ?? '', 300, 'note', $errors, true );

		$keys                 = array();
		$choices              = array();
		$definition['inputs'] = InputRules::inputs( $raw['inputs'] ?? null, $errors, $keys, $choices );
		$definition['lines']  = self::lines( $raw['lines'] ?? null, $keys, $choices, $errors, $load ?? 'wc_get_product' );

		if ( array() !== $errors ) {
			return array(
				'ok'     => false,
				'errors' => $errors,
			);
		}
		return array(
			'ok'         => true,
			'definition' => $definition,
		);
	}

	/**
	 * The form's version: 12 characters of the MD5 of the normalised inputs.
	 *
	 * @param array<int, array<string, mixed>> $inputs Normalised inputs.
	 */
	public static function version( array $inputs ): string {
		return substr( md5( (string) wp_json_encode( $inputs ) ), 0, 12 );
	}

	/**
	 * The stored definition, or null when missing or not a JSON object.
	 *
	 * @param int $id Calculator id.
	 * @return array<string, mixed>|null
	 */
	public static function load( int $id ): ?array {
		$json = (string) get_post_meta( $id, CalculatorType::META_DEFINITION, true );
		if ( ! str_starts_with( ltrim( $json ), '{' ) ) {
			return null;
		}
		$decoded = json_decode( $json, true );
		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * Store a valid definition and clear the draft and the failure (F1, Saving).
	 *
	 * @param positive-int         $id         Calculator id.
	 * @param array<string, mixed> $definition Normalised definition.
	 */
	public static function store( int $id, array $definition ): void {
		update_post_meta( $id, CalculatorType::META_DEFINITION, wp_slash( (string) wp_json_encode( $definition ) ) );
		update_post_meta( $id, CalculatorType::META_VERSION, self::version( (array) ( $definition['inputs'] ?? array() ) ) );
		delete_post_meta( $id, CalculatorType::META_DRAFT );
		delete_post_meta( $id, CalculatorType::META_FAILURE );
	}

	/**
	 * Keep what was typed, leaving the stored definition alone.
	 *
	 * @param positive-int         $id  Calculator id.
	 * @param array<string, mixed> $raw What was typed.
	 */
	public static function store_draft( int $id, array $raw ): void {
		update_post_meta( $id, CalculatorType::META_DRAFT, wp_slash( (string) wp_json_encode( $raw ) ) );
	}

	/**
	 * Delete the draft only.
	 *
	 * @param positive-int $id Calculator id.
	 */
	public static function discard_draft( int $id ): void {
		delete_post_meta( $id, CalculatorType::META_DRAFT );
	}

	/**
	 * Check the lines.
	 *
	 * @param mixed                   $raw     Typed lines.
	 * @param string[]                $keys    Input keys that passed their own rule.
	 * @param array<string, string[]> $choices Option keys by choice input key.
	 * @param array<string,string>    $errors  Errors, by path.
	 * @param callable                $load    Loads a product by id.
	 * @return array<int, array<string, mixed>>
	 */
	private static function lines( mixed $raw, array $keys, array $choices, array &$errors, callable $load ): array {
		$list = is_array( $raw ) ? array_values( $raw ) : array();
		if ( array() === $list ) {
			$errors['lines'] = __( 'Add at least one item.', 'performant-quantity-calculator-for-woocommerce' );
		} elseif ( count( $list ) > self::MAX_LINES ) {
			$errors['lines'] = __( 'A calculator can have 20 items.', 'performant-quantity-calculator-for-woocommerce' );
		}
		$out     = array();
		$parents = array();
		foreach ( array_slice( $list, 0, self::MAX_LINES ) as $i => $item ) {
			$item = is_array( $item ) ? $item : array();
			$p    = "lines.$i.";
			$id   = absint( $item['product_id'] ?? 0 );
			$err  = self::product_error( $id, $parents, $load );
			if ( null !== $err ) {
				$errors[ $p . 'product_id' ] = $err;
			}
			$label   = self::text( $item['label'] ?? '', 80, $p . 'label', $errors );
			$formula = is_string( $item['formula'] ?? null ) ? $item['formula'] : '';
			$parsed  = Parser::parse( $formula, $keys );
			if ( empty( $parsed['ok'] ) ) {
				$errors[ $p . 'formula' ] = (string) $parsed['message'];
			}
			$entry = array(
				'product_id' => $id,
				'label'      => $label,
				'formula'    => $formula,
				'waste'      => filter_var( $item['waste'] ?? true, FILTER_VALIDATE_BOOLEAN ),
				'multiple'   => self::multiple( $item['multiple'] ?? 1, $p . 'multiple', $errors ),
				'explain'    => self::text( $item['explain'] ?? '', 200, $p . 'explain', $errors ),
			);
			$show  = self::show_if( $item['show_if'] ?? null, $choices, $p . 'show_if', $errors );
			if ( null !== $show ) {
				$entry['show_if'] = $show;
			}
			$out[] = $entry;
		}
		return $out;
	}

	/**
	 * A line's condition: null when it has none, else { input, is }.
	 *
	 * @param mixed                   $raw     Typed condition.
	 * @param array<string, string[]> $choices Option keys by choice input key.
	 * @param string                  $path    Error path.
	 * @param array<string,string>    $errors  Errors, by path.
	 * @return array{input: string, is: string[]}|null
	 */
	private static function show_if( mixed $raw, array $choices, string $path, array &$errors ): ?array {
		if ( null === $raw || '' === $raw || array() === $raw ) {
			return null;
		}
		$raw   = is_array( $raw ) ? $raw : array();
		$input = is_string( $raw['input'] ?? null ) ? $raw['input'] : '';
		$is    = is_array( $raw['is'] ?? null ) ? array_values( array_unique( array_filter( $raw['is'], 'is_string' ) ) ) : array();
		if ( ! isset( $choices[ $input ] ) ) {
			$errors[ $path ] = __( 'Choose a choice input for this condition.', 'performant-quantity-calculator-for-woocommerce' );
		} elseif ( array() === $is || array() !== array_diff( $is, $choices[ $input ] ) ) {
			$errors[ $path ] = __( 'Choose at least one of the input\'s options.', 'performant-quantity-calculator-for-woocommerce' );
		}
		return array(
			'input' => $input,
			'is'    => $is,
		);
	}

	/**
	 * Why a product cannot be a line, or null when it can. One wc_get_product() per product and parent.
	 *
	 * @param int              $id      Product id.
	 * @param array<int, bool> $parents Parent ids already checked, by id (filled here).
	 * @param callable         $load    Loads a product by id.
	 */
	private static function product_error( int $id, array &$parents, callable $load ): ?string {
		$refused = __( 'Choose a simple product or one variation.', 'performant-quantity-calculator-for-woocommerce' );
		$product = $id > 0 ? $load( $id ) : false;
		if ( ! $product || 'publish' !== $product->get_status() ) {
			return $refused;
		}
		if ( $product instanceof WC_Product_Variation ) {
			$parent_id = $product->get_parent_id();
			if ( ! isset( $parents[ $parent_id ] ) ) {
				$parent                = $load( $parent_id );
				$parents[ $parent_id ] = $parent && $parent->is_type( 'variable' ) && 'publish' === $parent->get_status();
			}
			if ( ! $parents[ $parent_id ] ) {
				return $refused;
			}
			return in_array( '', array_map( 'strval', $product->get_attributes() ), true )
				? __( 'This variation leaves an attribute open. Choose a variation with every attribute set.', 'performant-quantity-calculator-for-woocommerce' )
				: null;
		}
		return $product->is_type( 'simple' ) ? null : $refused;
	}

	/**
	 * A line's "sold in multiples of": a whole number from 1 to 10,000.
	 *
	 * @param mixed                $raw    Typed value.
	 * @param string               $path   Error path.
	 * @param array<string,string> $errors Errors, by path.
	 */
	private static function multiple( mixed $raw, string $path, array &$errors ): int {
		$n = self::number( $raw );
		if ( null === $n || 0.0 !== fmod( $n, 1.0 ) || $n < 1 || $n > 10000 ) {
			$errors[ $path ] = __( 'Enter a whole number from 1 to 10,000.', 'performant-quantity-calculator-for-woocommerce' );
			return 1;
		}
		return (int) $n;
	}

	/**
	 * Plain text, with its length limit checked after sanitising.
	 *
	 * @param mixed                $raw      Typed text.
	 * @param int                  $limit    Characters at most.
	 * @param string               $path     Error path.
	 * @param array<string,string> $errors   Errors, by path.
	 * @param bool                 $multiline Keep line breaks (the note).
	 */
	public static function text( mixed $raw, int $limit, string $path, array &$errors, bool $multiline = false ): string {
		$raw  = is_string( $raw ) ? $raw : '';
		$text = $multiline ? sanitize_textarea_field( $raw ) : sanitize_text_field( $raw );
		if ( mb_strlen( $text ) > $limit ) {
			/* translators: %d: characters allowed */
			$errors[ $path ] = sprintf( __( '%d characters at most.', 'performant-quantity-calculator-for-woocommerce' ), $limit );
		}
		return $text;
	}

	/**
	 * A number typed as a number or as text with "." as the decimal point; null when it is neither.
	 *
	 * @param mixed $raw Typed value.
	 */
	public static function number( mixed $raw ): ?float {
		if ( is_int( $raw ) || is_float( $raw ) ) {
			return (float) $raw;
		}
		if ( is_string( $raw ) && 1 === preg_match( '/\A\s*-?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)\s*\z/', $raw ) ) {
			return (float) trim( $raw );
		}
		return null;
	}
}
