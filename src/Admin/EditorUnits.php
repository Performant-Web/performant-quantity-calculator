<?php
/**
 * The "Other units" table of the Calculator meta box: drawn and read (SPEC §8 F11, §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Admin;

use Performant\QuantityCalculator\Definition\InputRules;

/**
 * A number input's other units, up to three rows of a unit name and a factor. Printed by the server so the
 * classic edit screen works without JavaScript; assets/src/editor-choice.js adds the buttons.
 */
final class EditorUnits {

	/** The values of a blank row, which is dropped when left untouched. */
	public const BLANK_UNIT = array(
		'unit'   => '',
		'factor' => '',
	);

	/**
	 * The table of one input row (hidden by CSS and disabled unless the input is a number).
	 *
	 * @param int                  $i      Input row number.
	 * @param array<string, mixed> $row    The row.
	 * @param array<string,string> $errs   Errors, by path.
	 * @param bool                 $number Whether the row is a number input.
	 */
	public static function panel( int $i, array $row, array $errs, bool $number ): void {
		$p     = "inputs.$i";
		$units = array_values( array_filter( (array) ( $row['units'] ?? array() ), 'is_array' ) );
		$own   = EditorForm::text( $row['unit'] ?? '' );
		echo '<div class="perfqty-units"><strong>' . esc_html__( 'Other units', 'performant-quantity-calculator-for-woocommerce' ) . '</strong>';
		if ( isset( $errs[ "$p.units" ] ) ) {
			EditorForm::error( "inputs-$i-units", $errs[ "$p.units" ] );
		}
		echo '<table class="widefat perfqty-units-table" data-perfqty-units><thead><tr><th scope="col">' . esc_html__( 'Unit', 'performant-quantity-calculator-for-woocommerce' ) . '</th><th scope="col">';
		/* translators: %s: the input's own unit, or "its own unit" when it has none. */
		echo esc_html( sprintf( __( 'Factor: how many %s one of this unit is', 'performant-quantity-calculator-for-woocommerce' ), '' === $own ? __( 'its own unit', 'performant-quantity-calculator-for-woocommerce' ) : $own ) );
		echo '</th></tr></thead><tbody>';
		$shown   = $units;
		$shown[] = self::BLANK_UNIT;
		foreach ( $shown as $j => $unit ) {
			echo '<tr data-perfqty-unit-row>';
			foreach ( array(
				'unit'   => __( 'Unit', 'performant-quantity-calculator-for-woocommerce' ),
				'factor' => __( 'Factor', 'performant-quantity-calculator-for-woocommerce' ),
			) as $field => $label ) {
				echo '<td>';
				EditorForm::field( "$p.units.$j.$field", $label, $unit[ $field ] ?? '', $errs, 'text', array( 'disabled' => ! $number ) );
				echo '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * The units an input row posted, without untouched blank rows.
	 *
	 * @param array<string, mixed> $row A posted input row.
	 * @return array<int, array<string, string>>
	 */
	public static function posted( array $row ): array {
		$out = array();
		foreach ( is_array( $row['units'] ?? null ) ? $row['units'] : array() as $unit ) {
			$unit = is_array( $unit ) ? $unit : array();
			$item = array();
			foreach ( self::BLANK_UNIT as $field => $unused ) {
				$item[ $field ] = EditorForm::text( $unit[ $field ] ?? '' );
			}
			if ( self::BLANK_UNIT !== $item ) {
				$out[] = $item;
			}
		}
		return $out;
	}

	/**
	 * The texts and numbers editor-choice.js needs.
	 *
	 * @return array<string, mixed>
	 */
	public static function script_settings(): array {
		return array(
			'max'    => InputRules::MAX_UNITS,
			'labels' => array(
				'addText' => __( 'Add unit', 'performant-quantity-calculator-for-woocommerce' ),
				/* translators: %s: a unit's name */
				'remove'  => __( 'Remove %s', 'performant-quantity-calculator-for-woocommerce' ),
				'unit'    => __( 'unit', 'performant-quantity-calculator-for-woocommerce' ),
				/* translators: %s: an input's label */
				'unitFor' => __( 'Unit for %s', 'performant-quantity-calculator-for-woocommerce' ),
			),
		);
	}
}
