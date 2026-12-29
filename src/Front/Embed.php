<?php
/**
 * The block, the shortcode, the form markup and the front-end assets (SPEC §8 F3, §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Front;

use Performant\QuantityCalculator\CalculatorType;
use Performant\QuantityCalculator\Definition;
use Performant\QuantityCalculator\Plugin;

/**
 * Registers the block and the shortcode, prints a live calculator's form and loads the assets only where one is printed.
 */
final class Embed {

	private const BLOCK     = 'performant/quantity-calculator';
	private const SHORTCODE = 'performant_quantity_calculator';

	/**
	 * Forms printed in this request; makes every field id unique.
	 *
	 * @var int
	 */
	private static int $printed = 0;

	/**
	 * Hook the component up. It stays hooked without WooCommerce and then prints nothing (SPEC §11).
	 */
	public static function hook(): void {
		add_action( 'init', array( self::class, 'register' ) );
		add_shortcode( self::SHORTCODE, array( self::class, 'shortcode' ) );
	}

	/**
	 * Register the assets and the block.
	 */
	public static function register(): void {
		wp_register_script(
			'perfqty-calculator',
			plugins_url( 'assets/', PERFQTY_FILE ) . 'calculator.js',
			array(),
			PERFQTY_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_register_style( 'perfqty-calculator', plugins_url( 'assets/calculator.css', PERFQTY_FILE ), array(), PERFQTY_VERSION );
		wp_register_script( 'perfqty-block', plugins_url( 'assets/', PERFQTY_FILE ) . 'block.js', array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-api-fetch', 'wp-i18n' ), PERFQTY_VERSION, true );
		wp_localize_script(
			'perfqty-block',
			'perfqtyBlock',
			array(
				'canManage' => CalculatorType::can_manage(),
				'screenUrl' => admin_url( 'admin.php?page=perfqty-calculators' ),
			)
		);

		register_block_type(
			self::BLOCK,
			array(
				'api_version'           => 3,
				'attributes'            => array(
					'id' => array(
						'type'    => 'integer',
						'default' => 0,
					),
				),
				'render_callback'       => array( self::class, 'render_block' ),
				'editor_script_handles' => array( 'perfqty-block' ),
			)
		);
	}

	/**
	 * The block's server render.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	public static function render_block( $attributes ): string {
		return self::render( absint( $attributes['id'] ?? 0 ) );
	}

	/**
	 * The shortcode.
	 *
	 * @param array<string, mixed>|string $atts Attributes ('' when there are none).
	 */
	public static function shortcode( $atts ): string {
		$atts = shortcode_atts( array( 'id' => 0 ), (array) $atts, self::SHORTCODE );
		return self::render( absint( $atts['id'] ) );
	}

	/**
	 * What to print for a calculator id (F3, first match).
	 *
	 * @param int $id Calculator id.
	 */
	public static function render( int $id ): string {
		if ( ! Plugin::woocommerce_ready() ) {
			return '';
		}
		if ( ! CalculatorType::is_live( $id ) ) {
			return self::unpublished( $id );
		}
		$definition = Definition::load( $id );
		if ( null === $definition ) {
			return '';
		}
		self::print_labels();
		wp_enqueue_script( 'perfqty-calculator' );
		wp_enqueue_style( 'perfqty-calculator' );
		return self::form( $id, $definition );
	}

	/**
	 * The note only people who manage calculators see.
	 *
	 * @param int $id Calculator id.
	 */
	private static function unpublished( int $id ): string {
		if ( ! CalculatorType::can_manage() ) {
			return '';
		}
		$html = '<p class="perfqty-notice">' . esc_html__( 'This calculator is not published.', 'performant-quantity-calculator-for-woocommerce' );
		if ( CalculatorType::POST_TYPE === get_post_type( $id ) ) {
			$html .= ' <a href="' . esc_url( (string) get_edit_post_link( $id, 'raw' ) ) . '">' . esc_html__( 'Edit calculator', 'performant-quantity-calculator-for-woocommerce' ) . '</a>';
		}
		return $html . '</p>';
	}

	/**
	 * Every front-end string, filterable.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		$labels = array(
			'calculate'    => __( 'Calculate', 'performant-quantity-calculator-for-woocommerce' ),
			'addToCart'    => __( 'Add to cart', 'performant-quantity-calculator-for-woocommerce' ),
			'working'      => __( 'Working out your list…', 'performant-quantity-calculator-for-woocommerce' ),
			'item'         => __( 'Item', 'performant-quantity-calculator-for-woocommerce' ),
			'quantity'     => __( 'Quantity', 'performant-quantity-calculator-for-woocommerce' ),
			'price'        => __( 'Price', 'performant-quantity-calculator-for-woocommerce' ),
			'total'        => __( 'Total', 'performant-quantity-calculator-for-woocommerce' ),
			'regularTotal' => __( 'Regular total:', 'performant-quantity-calculator-for-woocommerce' ),
			/* translators: %s: the amount saved on sale items. */
			'save'         => __( 'You save %s.', 'performant-quantity-calculator-for-woocommerce' ),
			/* translators: %s: the estimated total. */
			'estimated'    => __( 'Estimated total: %s. Delivery, discounts and final taxes are worked out in the cart.', 'performant-quantity-calculator-for-woocommerce' ),
			/* translators: %1$s: how many items can be added. */
			'addAll'       => __( 'Add %1$s items to cart', 'performant-quantity-calculator-for-woocommerce' ),
			/* translators: 1: how many items can be added, 2: how many items are in the list. */
			'addSome'      => __( 'Add %1$s of %2$s items to cart', 'performant-quantity-calculator-for-woocommerce' ),
			'samples'      => __( 'Samples', 'performant-quantity-calculator-for-woocommerce' ),
			/* translators: %s: the sample's label. */
			'addSample'    => __( 'Add a sample of %s', 'performant-quantity-calculator-for-woocommerce' ),
			'nothing'      => __( 'Nothing is needed for these measurements.', 'performant-quantity-calculator-for-woocommerce' ),
			'notAvailable' => __( 'Not available online', 'performant-quantity-calculator-for-woocommerce' ),
			'outOfStock'   => __( 'Out of stock', 'performant-quantity-calculator-for-woocommerce' ),
			/* translators: %s: the stock quantity. */
			'short'        => __( 'Only %s in stock', 'performant-quantity-calculator-for-woocommerce' ),
			'limited'      => __( 'Limited to 1 per order', 'performant-quantity-calculator-for-woocommerce' ),
			'enterNumber'  => __( 'Enter a number.', 'performant-quantity-calculator-for-woocommerce' ),
			'enterWhole'   => __( 'Enter a whole number.', 'performant-quantity-calculator-for-woocommerce' ),
			/* translators: 1: the smallest value, 2: the largest value. */
			'enterRange'   => __( 'Enter a number from %1$s to %2$s.', 'performant-quantity-calculator-for-woocommerce' ),
			'gone'         => __( 'This calculator is no longer available.', 'performant-quantity-calculator-for-woocommerce' ),
			'changed'      => __( 'This calculator has been updated. Check your measurements, then press Calculate.', 'performant-quantity-calculator-for-woocommerce' ),
			'failed'       => __( "This calculator can't work out a list for these numbers. Change them, or contact the store.", 'performant-quantity-calculator-for-woocommerce' ),
			'expired'      => __( 'Your session has expired. Reload the page and try again.', 'performant-quantity-calculator-for-woocommerce' ),
			'reload'       => __( 'Reload', 'performant-quantity-calculator-for-woocommerce' ),
			'unreachable'  => __( 'The calculator could not reach the store. Try again.', 'performant-quantity-calculator-for-woocommerce' ),
			'retry'        => __( 'Retry', 'performant-quantity-calculator-for-woocommerce' ),
			'added'        => __( 'Added to your cart:', 'performant-quantity-calculator-for-woocommerce' ),
			'notAdded'     => __( 'Not added:', 'performant-quantity-calculator-for-woocommerce' ),
			'nothingToAdd' => __( 'None of these items can be added to the cart.', 'performant-quantity-calculator-for-woocommerce' ),
			'viewCart'     => __( 'View cart', 'performant-quantity-calculator-for-woocommerce' ),
			/* translators: %s: an input's label. */
			'unitFor'      => __( 'Unit for %s', 'performant-quantity-calculator-for-woocommerce' ),
			'choose'       => __( 'Choose…', 'performant-quantity-calculator-for-woocommerce' ),
			'noscript'     => __( 'This calculator needs JavaScript.', 'performant-quantity-calculator-for-woocommerce' ),
		);
		/**
		 * Filters every string the calculator shows on the front end.
		 *
		 * @param array<string, string> $labels Labels by key.
		 */
		return (array) apply_filters( 'perfqty_labels', $labels );
	}

	/**
	 * Print the labels once per page, before the script.
	 */
	private static function print_labels(): void {
		if ( wp_script_is( 'perfqty-calculator', 'enqueued' ) ) {
			return;
		}
		wp_add_inline_script( 'perfqty-calculator', 'var perfqtyLabels = ' . wp_json_encode( self::labels() ) . ';', 'before' );
	}

	/**
	 * The form's markup. No product, price, formula or note is in it.
	 *
	 * @param int                  $id         Calculator id.
	 * @param array<string, mixed> $definition Stored definition.
	 */
	private static function form( int $id, array $definition ): string {
		++self::$printed;
		$n       = self::$printed;
		$labels  = self::labels();
		$version = (string) get_post_meta( $id, CalculatorType::META_VERSION, true );
		$attrs   = ' data-perfqty-calculator="' . esc_attr( (string) $id ) . '" data-perfqty-version="' . esc_attr( $version ) . '" data-perfqty-rest="' . esc_url( rest_url( 'performant-quantity/v1/' ) ) . '"';
		if ( is_user_logged_in() ) {
			$attrs .= ' data-perfqty-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '"';
		}

		$html = '<div class="perfqty"' . $attrs . '><form class="perfqty-form" novalidate>';
		foreach ( (array) $definition['inputs'] as $input ) {
			$html .= self::field( (array) $input, $n );
		}
		$html .= '<div class="perfqty-actions"><button type="submit" class="perfqty-calculate">' . esc_html( $labels['calculate'] ) . '</button></div>';
		$html .= '</form><div class="perfqty-results" aria-live="polite"></div>';
		$html .= '<div class="perfqty-actions"><button type="button" class="perfqty-add" disabled>' . esc_html( $labels['addToCart'] ) . '</button></div>';
		$html .= '<noscript>' . esc_html( $labels['noscript'] ) . '</noscript></div>';
		return $html;
	}

	/**
	 * One input's label, field, unit and help.
	 *
	 * @param array<string, mixed> $input Normalised input.
	 * @param int                  $n     The form's number on the page.
	 */
	private static function field( array $input, int $n ): string {
		$id   = 'perfqty-' . $n . '-' . (string) $input['key'];
		$help = (string) ( $input['help'] ?? '' );
		$type = (string) ( $input['type'] ?? '' );
		$html = '<div class="perfqty-field"><label for="' . esc_attr( $id ) . '">' . esc_html( (string) $input['label'] ) . '</label><span class="perfqty-control">';
		if ( 'choice' === $type ) {
			$html .= self::select( $input, $id, '' !== $help );
		} elseif ( 'feet_inches' === $type ) {
			$html .= self::feet_inches( $input, $id, '' !== $help );
		} else {
			$html .= self::number( $input, $id, '' !== $help );
		}
		if ( ! empty( $input['units'] ) ) {
			$html .= self::unit_select( $input, $id );
		} elseif ( '' !== (string) ( $input['unit'] ?? '' ) ) {
			$html .= '<span class="perfqty-unit">' . esc_html( (string) $input['unit'] ) . '</span>';
		}
		$html .= '</span>';
		if ( '' !== $help ) {
			$html .= '<small class="perfqty-help" id="' . esc_attr( $id ) . '-help">' . esc_html( $help ) . '</small>';
		}
		return $html . '</div>';
	}

	/**
	 * A number input. Its limits are data attributes the script turns into min, max and step.
	 *
	 * @param array<string, mixed> $input    Normalised input.
	 * @param string               $id       Field id.
	 * @param bool                 $has_help Whether a help line follows.
	 */
	private static function number( array $input, string $id, bool $has_help ): string {
		$default = $input['default'] ?? null;
		$html    = '<input type="number" inputmode="decimal" id="' . esc_attr( $id ) . '" name="' . esc_attr( (string) $input['key'] ) . '"';
		$html   .= ' value="' . esc_attr( null === $default ? '' : (string) $default ) . '"';
		$html   .= ' data-min="' . esc_attr( (string) $input['min'] ) . '" data-max="' . esc_attr( (string) $input['max'] ) . '" data-whole="' . ( ! empty( $input['whole'] ) ? '1' : '0' ) . '"';
		$html   .= $has_help ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : '';
		return $html . '>';
	}

	/**
	 * A choice input's drop-down: option keys as values, never the numbers behind them (F10).
	 *
	 * @param array<string, mixed> $input    Normalised input.
	 * @param string               $id       Field id.
	 * @param bool                 $has_help Whether a help line follows.
	 */
	private static function select( array $input, string $id, bool $has_help ): string {
		$default = (string) ( $input['default'] ?? '' );
		$html    = '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( (string) $input['key'] ) . '"';
		$html   .= $has_help ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : '';
		$html   .= '>';
		if ( '' === $default ) {
			$html .= '<option value="" selected>' . esc_html( self::labels()['choose'] ) . '</option>';
		}
		foreach ( (array) $input['options'] as $option ) {
			$key   = (string) $option['key'];
			$html .= '<option value="' . esc_attr( $key ) . '"' . selected( $default, $key, false ) . '>' . esc_html( (string) $option['label'] ) . '</option>';
		}
		return $html . '</select>';
	}

	/**
	 * A feet-and-inches field: text the server reads (F11). No limits, no step.
	 *
	 * @param array<string, mixed> $input    Normalised input.
	 * @param string               $id       Field id.
	 * @param bool                 $has_help Whether a help line follows.
	 */
	private static function feet_inches( array $input, string $id, bool $has_help ): string {
		$default = $input['default'] ?? null;
		$html    = '<input type="text" inputmode="text" autocomplete="off" id="' . esc_attr( $id ) . '" name="' . esc_attr( (string) $input['key'] ) . '"';
		$html   .= ' value="' . esc_attr( null === $default ? '' : (string) $default ) . '"';
		$html   .= $has_help ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : '';
		return $html . '>';
	}

	/**
	 * The unit switch after a field: the input's own unit first, then the others by name, never a factor (F11).
	 *
	 * @param array<string, mixed> $input Normalised input.
	 * @param string               $id    Field id.
	 */
	private static function unit_select( array $input, string $id ): string {
		$names = array_merge( array( (string) $input['unit'] ), array_map( static fn( $u ): string => (string) $u['unit'], (array) $input['units'] ) );
		/* translators: %s: an input's label. */
		$name = sprintf( self::labels()['unitFor'], (string) $input['label'] );
		$html = '<select class="perfqty-unit-select" data-perfqty-unit="' . esc_attr( (string) $input['key'] ) . '" id="' . esc_attr( $id ) . '-unit" aria-label="' . esc_attr( $name ) . '">';
		foreach ( $names as $i => $unit ) {
			$html .= '<option value="' . (int) $i . '">' . esc_html( $unit ) . '</option>';
		}
		return $html . '</select>';
	}
}
