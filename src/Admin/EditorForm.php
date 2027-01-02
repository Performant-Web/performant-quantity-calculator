<?php
/**
 * The Calculator meta box's form, printed by the server (SPEC §8 F1, §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Admin;

use Performant\QuantityCalculator\CalculatorType;
use Performant\QuantityCalculator\Definition;
use WP_Post;

/**
 * Prints every field, so the classic edit screen works without JavaScript; the editor script (a later
 * issue) adds the buttons and the test panel. Saving is Editor's job.
 */
final class EditorForm {

	/** The inputs-table fields a choice input does not have. */
	private const NUMBER_ONLY = array( 'min', 'max', 'whole', 'default' );

	/** The values of a blank row, which is dropped when left untouched. */
	public const BLANK_INPUT = array(
		'key'     => '',
		'label'   => '',
		'type'    => 'number',
		'unit'    => '',
		'min'     => '0',
		'max'     => '100000',
		'whole'   => '0',
		'default' => '',
		'help'    => '',
	);
	public const BLANK_LINE  = array(
		'product_id' => '',
		'label'      => '',
		'formula'    => '',
		'waste'      => '1',
		'multiple'   => '1',
		'explain'    => '',
	);

	/**
	 * Whether this is the add screen of a calculator that cannot be added (the cap never refuses a save).
	 *
	 * @param WP_Post $post The calculator.
	 */
	public static function on_add_screen( $post ): bool {
		return 'auto-draft' === $post->post_status && CalculatorType::at_cap();
	}

	/**
	 * Print the meta box.
	 *
	 * @param WP_Post $post The calculator.
	 */
	public static function render( $post ): void {
		if ( self::on_add_screen( $post ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( CalculatorType::cap_message() ) . '</p></div>';
			return;
		}
		$id    = (int) $post->ID;
		$draft = json_decode( (string) get_post_meta( $id, CalculatorType::META_DRAFT, true ), true );
		$errs  = array();
		if ( is_array( $draft ) ) {
			$errs = (array) ( Definition::check( $draft )['errors'] ?? array() );
			$data = $draft;
			self::print_draft_notice( $id, $errs );
		} else {
			$data = (array) Definition::load( $id );
		}
		wp_nonce_field( 'perfqty_editor_' . $id, Editor::NONCE );
		if ( CalculatorType::is_live( $id ) ) {
			printf( '<p><label for="perfqty-shortcode">%s</label> <input type="text" id="perfqty-shortcode" class="code" readonly value="%s" size="40"></p>', esc_html__( 'Shortcode', 'performant-quantity-calculator-for-woocommerce' ), esc_attr( '[performant_quantity_calculator id="' . $id . '"]' ) );
		}
		$inputs = (array) ( $data['inputs'] ?? array() );
		self::table( 'inputs', __( 'Inputs', 'performant-quantity-calculator-for-woocommerce' ), self::BLANK_INPUT, self::input_labels(), $inputs, $errs, $inputs );
		self::table( 'lines', __( 'Items', 'performant-quantity-calculator-for-woocommerce' ), self::BLANK_LINE, self::line_labels(), (array) ( $data['lines'] ?? array() ), $errs, $inputs );
		echo '<p>';
		self::field( 'waste', __( 'Waste allowance (%)', 'performant-quantity-calculator-for-woocommerce' ), $data['waste'] ?? 10, $errs, 'number' );
		echo '</p><p>';
		self::field( 'note', __( 'Note', 'performant-quantity-calculator-for-woocommerce' ), $data['note'] ?? '', $errs, 'textarea' );
		echo '</p><div data-perfqty-test-panel></div>';
	}

	/**
	 * The notice over a draft, with every error and the Discard link.
	 *
	 * @param int                  $id   Calculator id.
	 * @param array<string,string> $errs Errors, by path.
	 */
	private static function print_draft_notice( int $id, array $errs ): void {
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=' . Editor::ACTION . '&post=' . $id ), 'perfqty_discard_' . $id );
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'These changes are not live yet. Fix the errors and save.', 'performant-quantity-calculator-for-woocommerce' ) . '</p><ul>';
		foreach ( $errs as $message ) {
			echo '<li>' . esc_html( $message ) . '</li>';
		}
		echo '</ul><p><a href="' . esc_url( $url ) . '">' . esc_html__( 'Discard changes', 'performant-quantity-calculator-for-woocommerce' ) . '</a></p></div>';
	}

	/**
	 * A table of rows, ending with one blank row.
	 *
	 * @param string               $group  `inputs` or `lines`.
	 * @param string               $title  Heading.
	 * @param array<string,string> $blank  Blank row.
	 * @param array<string,string> $labels Column labels, by field.
	 * @param array<int, mixed>    $rows   Rows to show.
	 * @param array<string,string> $errs   Errors, by path.
	 * @param array<int, mixed>    $inputs The calculator's inputs, for each line's condition.
	 */
	private static function table( string $group, string $title, array $blank, array $labels, array $rows, array $errs, array $inputs ): void {
		echo '<h3>' . esc_html( $title ) . '</h3>';
		if ( isset( $errs[ $group ] ) ) {
			self::error( $group, $errs[ $group ] );
		}
		echo '<table class="widefat striped" data-perfqty-rows="' . esc_attr( $group ) . '"><thead><tr>';
		foreach ( $labels as $label ) {
			echo '<th scope="col">' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$rows   = array_values( $rows );
		$rows[] = $blank;
		foreach ( $rows as $i => $row ) {
			$row    = is_array( $row ) ? $row : array();
			$type   = 'inputs' === $group && in_array( $row['type'] ?? '', array( 'choice', 'feet_inches' ), true ) ? (string) $row['type'] : 'number';
			$choice = 'choice' === $type;
			$feet   = 'feet_inches' === $type;
			echo 'inputs' === $group ? '<tr data-perfqty-type="' . esc_attr( $type ) . '">' : '<tr>';
			foreach ( $labels as $field => $label ) {
				$cell = 'inputs' === $group ? self::input_cell( $field, $choice ) : '';
				echo '<td' . $cell . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed strings.
				if ( 'show_if' === $field ) {
					EditorChoice::condition( $i, $row, $errs, $inputs );
				} elseif ( 'sample' === $field ) {
					EditorSample::render( $i, $row, $errs );
				} else {
					$kind = 'type' === $field ? 'select' : self::type( $field );
					$opts = array(
						'choices'  => array(
							'number'      => __( 'Number', 'performant-quantity-calculator-for-woocommerce' ),
							'choice'      => __( 'Choice', 'performant-quantity-calculator-for-woocommerce' ),
							'feet_inches' => __( 'Feet and inches', 'performant-quantity-calculator-for-woocommerce' ),
						),
						'disabled' => ( $choice && in_array( $field, self::NUMBER_ONLY, true ) ) || ( $feet && 'whole' === $field ),
					);
					echo 'unit' === $field ? '<div class="perfqty-number">' : '';
					$value = $feet && 'unit' === $field ? 'ft' : ( $row[ $field ] ?? '' );
					self::field( "$group.$i.$field", $label, $value, $errs, $kind, array( 'disabled' => $opts['disabled'] || ( $choice && 'unit' === $field ) || ( $feet && 'unit' === $field ) ) + $opts );
					echo 'unit' === $field ? '</div>' : '';
					if ( 'unit' === $field ) {
						EditorUnits::panel( $i, $row, $errs, 'number' === $type );
						EditorChoice::panel( $i, $row, $errs, $choice );
					}
				}
				echo '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * The attributes of an inputs-table cell: the options table takes the place of the number fields of a choice.
	 *
	 * @param string $field  Field name.
	 * @param bool   $choice Whether the row is a choice input.
	 */
	private static function input_cell( string $field, bool $choice ): string {
		if ( 'unit' === $field ) {
			return $choice ? ' class="perfqty-unit-cell" colspan="5"' : ' class="perfqty-unit-cell"';
		}
		if ( 'whole' === $field ) {
			return ' class="perfqty-number perfqty-whole"';
		}
		return in_array( $field, array( 'min', 'max', 'default' ), true ) ? ' class="perfqty-number"' : '';
	}

	/**
	 * Print one field with its label, its error and its WooCommerce product search when it is the product.
	 *
	 * @param string               $path  Dotted path, such as `lines.0.formula`.
	 * @param string               $label Label.
	 * @param mixed                $value Value.
	 * @param array<string,string> $errs  Errors, by path.
	 * @param string               $type  text, number, textarea, checkbox, select or product.
	 * @param array<string, mixed> $opts  `choices` (value to text) of a select; `disabled`; `placeholder`; `suffix` for an id that would repeat.
	 */
	public static function field( string $path, string $label, $value, array $errs, string $type, array $opts = array() ): void {
		$slug  = str_replace( '.', '-', $path ) . ( $opts['suffix'] ?? '' );
		$id    = 'perfqty-f-' . $slug;
		$name  = Editor::FIELD . '[' . str_replace( '.', '][', $path ) . ']';
		$error = $errs[ $path ] ?? null;
		$attrs = sprintf( 'id="%s" name="%s"', esc_attr( $id ), esc_attr( $name ) ) . ( empty( $opts['disabled'] ) ? '' : ' disabled' );
		if ( ! empty( $opts['suffix'] ) ) {
			$attrs .= sprintf( ' data-perfqty-id-suffix="%s"', esc_attr( $opts['suffix'] ) );
		}
		if ( ! empty( $opts['placeholder'] ) ) {
			$attrs .= sprintf( ' placeholder="%s"', esc_attr( (string) $opts['placeholder'] ) );
		}
		if ( null !== $error ) {
			$attrs .= sprintf( ' aria-invalid="true" aria-describedby="perfqty-err-%s"', esc_attr( $slug ) );
		}
		$label = self::picker_label( $path, $label, $type );
		printf( '<label for="%s"%s>%s</label> ', esc_attr( $id ), 'checkbox' === $type || 'product' === $type || str_contains( $path, '.' ) ? ' class="screen-reader-text"' : '', esc_html( $label ) );
		if ( 'textarea' === $type ) {
			printf( '<textarea %s rows="2" cols="60">%s</textarea>', $attrs, esc_textarea( self::text( $value ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
		} elseif ( 'checkbox' === $type ) {
			$on = is_bool( $value ) ? $value : filter_var( $value, FILTER_VALIDATE_BOOLEAN );
			printf( '<input type="hidden" name="%s" value="0"%s><input type="checkbox" %s value="1"%s>', esc_attr( $name ), empty( $opts['disabled'] ) ? '' : ' disabled', $attrs, checked( $on, true, false ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} elseif ( 'select' === $type ) {
			printf( '<select %s>', $attrs ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			foreach ( (array) ( $opts['choices'] ?? array() ) as $choice => $text ) {
				printf( '<option value="%s"%s>%s</option>', esc_attr( (string) $choice ), selected( self::text( $value ), (string) $choice, false ), esc_html( (string) $text ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</select>';
		} elseif ( 'product' === $type ) {
			self::product_select( $attrs, (int) $value );
		} else {
			printf( '<input type="text" %s value="%s"%s>', $attrs, esc_attr( self::text( $value ) ), 'number' === $type ? ' inputmode="decimal"' : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( null !== $error ) {
			self::error( $slug, $error );
		}
	}

	/**
	 * A product picker's label names its row ("Product for item 2"), so the picker has a name of its own.
	 *
	 * @param string $path  Field path.
	 * @param string $label The field's label.
	 * @param string $type  Field type.
	 */
	private static function picker_label( string $path, string $label, string $type ): string {
		if ( 'product' !== $type || ! preg_match( '/^lines\.(\d+)\./', $path, $m ) ) {
			return $label;
		}
		/* translators: 1: a field's name ("Product" or "Sample product"), 2: the item's number */
		return sprintf( __( '%1$s for item %2$d', 'performant-quantity-calculator-for-woocommerce' ), $label, (int) $m[1] + 1 );
	}

	/**
	 * WooCommerce's own product search, with the saved product as the selected option.
	 *
	 * @param string $attrs Escaped id and name attributes.
	 * @param int    $id    Saved product id, or 0.
	 */
	private static function product_select( string $attrs, int $id ): void {
		$product = $id > 0 ? wc_get_product( $id ) : false;
		$option  = $product ? sprintf( '<option value="%d" selected>%s</option>', $id, esc_html( wp_strip_all_tags( method_exists( $product, 'get_formatted_name' ) ? $product->get_formatted_name() : $product->get_name() ) ) ) : '';
		printf( '<select class="wc-product-search" %s data-placeholder="%s" data-action="woocommerce_json_search_products_and_variations" data-allow_clear="true">%s</select>', $attrs, esc_attr__( 'Search for a product', 'performant-quantity-calculator-for-woocommerce' ), $option ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Print an error under its field.
	 *
	 * @param string $slug  Error id suffix.
	 * @param string $error Message.
	 */
	public static function error( string $slug, string $error ): void {
		// error-message is WordPress's own error text colour (wp-admin/css/common.css), so the screen stays native.
		printf( '<p class="error-message" id="perfqty-err-%s">%s</p>', esc_attr( $slug ), esc_html( $error ) );
	}

	/**
	 * A stored or typed value as text.
	 *
	 * @param mixed $value Value.
	 */
	public static function text( $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * The kind of control for a field.
	 *
	 * @param string $field Field name.
	 */
	private static function type( string $field ): string {
		if ( in_array( $field, array( 'whole', 'waste' ), true ) ) {
			return 'checkbox';
		}
		return 'product_id' === $field ? 'product' : 'text';
	}

	/**
	 * Column labels of the inputs table.
	 *
	 * @return array<string,string>
	 */
	private static function input_labels(): array {
		return array(
			'key'     => __( 'Key', 'performant-quantity-calculator-for-woocommerce' ),
			'label'   => __( 'Label', 'performant-quantity-calculator-for-woocommerce' ),
			'type'    => __( 'Type', 'performant-quantity-calculator-for-woocommerce' ),
			'unit'    => __( 'Unit', 'performant-quantity-calculator-for-woocommerce' ),
			'min'     => __( 'Smallest', 'performant-quantity-calculator-for-woocommerce' ),
			'max'     => __( 'Largest', 'performant-quantity-calculator-for-woocommerce' ),
			'whole'   => __( 'Whole numbers only', 'performant-quantity-calculator-for-woocommerce' ),
			'default' => __( 'Default', 'performant-quantity-calculator-for-woocommerce' ),
			'help'    => __( 'Help', 'performant-quantity-calculator-for-woocommerce' ),
		);
	}

	/**
	 * Column labels of the items table.
	 *
	 * @return array<string,string>
	 */
	private static function line_labels(): array {
		return array(
			'product_id' => __( 'Product', 'performant-quantity-calculator-for-woocommerce' ),
			'label'      => __( 'Label', 'performant-quantity-calculator-for-woocommerce' ),
			'formula'    => __( 'Formula', 'performant-quantity-calculator-for-woocommerce' ),
			'waste'      => __( 'Add waste', 'performant-quantity-calculator-for-woocommerce' ),
			'multiple'   => __( 'Sold in multiples of', 'performant-quantity-calculator-for-woocommerce' ),
			'explain'    => __( 'Explanation', 'performant-quantity-calculator-for-woocommerce' ),
			'show_if'    => __( 'Show only when', 'performant-quantity-calculator-for-woocommerce' ),
			'sample'     => __( 'Offer a sample', 'performant-quantity-calculator-for-woocommerce' ),
		);
	}
}
