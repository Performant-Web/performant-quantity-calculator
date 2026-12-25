<?php
/**
 * The choice and condition fields of the Calculator meta box: drawn and read (SPEC §8 F10, §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Admin;

use Performant\QuantityCalculator\Definition\InputRules;

/**
 * A choice input's options table and default, and a line's "Show only when". Printed by the server so the
 * classic edit screen works without JavaScript; assets/src/editor-choice.js adds the buttons and keeps the
 * condition's boxes in step with the options.
 */
final class EditorChoice {

	/** The values of a blank option row, which is dropped when left untouched. */
	public const BLANK_OPTION = array(
		'key'   => '',
		'label' => '',
		'value' => '',
	);

	/**
	 * The options table and the default of one input row (hidden by CSS and disabled unless the input is a choice).
	 *
	 * @param int                  $i      Input row number.
	 * @param array<string, mixed> $row    The row.
	 * @param array<string,string> $errs   Errors, by path.
	 * @param bool                 $choice Whether the row is a choice input.
	 */
	public static function panel( int $i, array $row, array $errs, bool $choice ): void {
		$p       = "inputs.$i";
		$options = array_values( array_filter( (array) ( $row['options'] ?? array() ), 'is_array' ) );
		$labels  = array(
			'label' => __( 'Label', 'performant-quantity-calculator-for-woocommerce' ),
			'key'   => __( 'Key', 'performant-quantity-calculator-for-woocommerce' ),
			'value' => __( 'Value', 'performant-quantity-calculator-for-woocommerce' ),
		);
		echo '<div class="perfqty-choice">';
		if ( isset( $errs[ "$p.options" ] ) ) {
			EditorForm::error( "inputs-$i-options", $errs[ "$p.options" ] );
		}
		echo '<div class="perfqty-scroll"><table class="widefat perfqty-options" data-perfqty-options><thead><tr>';
		foreach ( $labels as $label ) {
			echo '<th scope="col">' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$shown   = $options;
		$shown[] = self::BLANK_OPTION;
		foreach ( $shown as $j => $option ) {
			echo '<tr data-perfqty-option-row>';
			foreach ( $labels as $field => $label ) {
				echo '<td>';
				EditorForm::field( "$p.options.$j.$field", $label, $option[ $field ] ?? '', $errs, 'text', array( 'disabled' => ! $choice ) );
				echo '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div><p class="perfqty-default">';
		$choices = array( '' => __( 'No default', 'performant-quantity-calculator-for-woocommerce' ) );
		foreach ( $options as $option ) {
			if ( '' !== EditorForm::text( $option['key'] ?? '' ) ) {
				$choices[ EditorForm::text( $option['key'] ) ] = EditorForm::text( $option['label'] ?? '' );
			}
		}
		$opts = array(
			'choices'  => $choices,
			'disabled' => ! $choice,
			'suffix'   => '-choice',
		);
		EditorForm::field( "$p.default", __( 'Default', 'performant-quantity-calculator-for-woocommerce' ), $row['default'] ?? '', $errs, 'select', $opts );
		echo '</p></div>';
	}

	/**
	 * A line's "Show only when": a select of the choice inputs and a check box for each option of each.
	 *
	 * @param int                  $i      Line row number.
	 * @param array<string, mixed> $row    The row.
	 * @param array<string,string> $errs   Errors, by path.
	 * @param array<int, mixed>    $inputs The calculator's inputs.
	 */
	public static function condition( int $i, array $row, array $errs, array $inputs ): void {
		$show   = is_array( $row['show_if'] ?? null ) ? $row['show_if'] : array();
		$chosen = EditorForm::text( $show['input'] ?? '' );
		$is     = array_map( 'strval', array_filter( (array) ( $show['is'] ?? array() ), 'is_scalar' ) );
		$path   = "lines.$i.show_if";
		$select = array( '' => __( 'Always', 'performant-quantity-calculator-for-woocommerce' ) );
		$groups = array();
		foreach ( $inputs as $input ) {
			$key = is_array( $input ) ? EditorForm::text( $input['key'] ?? '' ) : '';
			if ( '' !== $key && 'choice' === ( $input['type'] ?? '' ) ) {
				$label          = EditorForm::text( $input['label'] ?? '' );
				$select[ $key ] = '' === $label ? $key : $label;
				$groups[ $key ] = array_filter( (array) ( $input['options'] ?? array() ), 'is_array' );
			}
		}
		if ( '' !== $chosen && ! isset( $select[ $chosen ] ) ) {
			$select[ $chosen ] = $chosen;
		}
		echo '<div data-perfqty-condition>';
		EditorForm::field( "$path.input", __( 'Show only when', 'performant-quantity-calculator-for-woocommerce' ), $chosen, isset( $errs[ $path ] ) ? array( "$path.input" => $errs[ $path ] ) : array(), 'select', array( 'choices' => $select ) );
		foreach ( $groups as $key => $options ) {
			printf( '<fieldset data-perfqty-group="%s"%s><legend class="screen-reader-text">%s</legend>', esc_attr( (string) $key ), (string) $key === $chosen ? '' : ' hidden disabled', esc_html( $select[ $key ] ) );
			foreach ( $options as $option ) {
				$value = EditorForm::text( $option['key'] ?? '' );
				printf( '<label><input type="checkbox" name="%s[lines][%d][show_if][is][]" value="%s"%s> %s</label> ', esc_attr( Editor::FIELD ), (int) $i, esc_attr( $value ), checked( (string) $key === $chosen && in_array( $value, $is, true ), true, false ), esc_html( EditorForm::text( $option['label'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
			}
			echo '</fieldset>';
		}
		echo '</div>';
	}

	/**
	 * The options an input row posted, without untouched blank rows.
	 *
	 * @param array<string, mixed> $row A posted input row.
	 * @return array<int, array<string, string>>
	 */
	public static function posted_options( array $row ): array {
		$out = array();
		foreach ( is_array( $row['options'] ?? null ) ? $row['options'] : array() as $option ) {
			$option = is_array( $option ) ? $option : array();
			$item   = array();
			foreach ( self::BLANK_OPTION as $field => $unused ) {
				$item[ $field ] = EditorForm::text( $option[ $field ] ?? '' );
			}
			if ( self::BLANK_OPTION !== $item ) {
				$out[] = $item;
			}
		}
		return $out;
	}

	/**
	 * The condition a line row posted: empty when "Always".
	 *
	 * @param array<string, mixed> $row A posted line row.
	 * @return array{input?: string, is?: string[]}
	 */
	public static function posted_show_if( array $row ): array {
		$show  = is_array( $row['show_if'] ?? null ) ? $row['show_if'] : array();
		$input = EditorForm::text( $show['input'] ?? '' );
		if ( '' === $input ) {
			return array();
		}
		$is = array();
		foreach ( is_array( $show['is'] ?? null ) ? $show['is'] : array() as $answer ) {
			if ( is_scalar( $answer ) ) {
				$is[] = (string) $answer;
			}
		}
		return array(
			'input' => $input,
			'is'    => $is,
		);
	}

	/**
	 * The texts and numbers editor-choice.js needs.
	 *
	 * @return array<string, mixed>
	 */
	public static function script_settings(): array {
		return array(
			'maxOptions' => InputRules::MAX_OPTIONS,
			'blank'      => self::BLANK_OPTION,
			'labels'     => array(
				/* translators: %s: an option's label */
				'up'        => __( 'Move %s up', 'performant-quantity-calculator-for-woocommerce' ),
				/* translators: %s: an option's label */
				'down'      => __( 'Move %s down', 'performant-quantity-calculator-for-woocommerce' ),
				/* translators: %s: an option's label */
				'remove'    => __( 'Remove %s', 'performant-quantity-calculator-for-woocommerce' ),
				'option'    => __( 'option', 'performant-quantity-calculator-for-woocommerce' ),
				'addText'   => __( 'Add option', 'performant-quantity-calculator-for-woocommerce' ),
				'noDefault' => __( 'No default', 'performant-quantity-calculator-for-woocommerce' ),
				'always'    => __( 'Always', 'performant-quantity-calculator-for-woocommerce' ),
				'choose'    => __( 'Choose…', 'performant-quantity-calculator-for-woocommerce' ),
				/* translators: %s: a choice input's label */
				'whenIs'    => __( '%s is', 'performant-quantity-calculator-for-woocommerce' ),
			),
		);
	}
}
