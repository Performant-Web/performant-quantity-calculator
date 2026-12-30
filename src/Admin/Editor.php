<?php
/**
 * The Calculator meta box: its form, its save, the draft and the cap on the add screen (SPEC §8 F1, §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Admin;

use Performant\QuantityCalculator\CalculatorType;
use Performant\QuantityCalculator\Definition;
use Performant\QuantityCalculator\ProductCheck;
use Performant\QuantityCalculator\Problems;
use WP_Post;

/**
 * Prints every field from the server, so the classic edit screen works without JavaScript; the editor
 * script (a later issue) adds the buttons and the test panel.
 */
final class Editor {

	public const FIELD  = 'perfqty';
	public const NONCE  = 'perfqty_editor_nonce';
	public const ACTION = 'perfqty_discard_draft';

	/**
	 * The check of the posted definition, once per request: raw, result, and the product loader.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $memo = null;

	/**
	 * Hook the component up.
	 */
	public static function hook(): void {
		add_action( 'add_meta_boxes_' . CalculatorType::POST_TYPE, array( self::class, 'add_meta_box' ) );
		add_filter( 'wp_insert_post_data', array( self::class, 'allow_valid' ), 10, 2 );
		add_action( 'save_post_' . CalculatorType::POST_TYPE, array( self::class, 'save' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'discard' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ), 20 );
	}

	/**
	 * Add the meta box; at the cap on the add screen, take the Publish box away.
	 *
	 * @param WP_Post $post The calculator.
	 */
	public static function add_meta_box( $post ): void {
		add_meta_box( 'perfqty-calculator', __( 'Calculator', 'performant-quantity-calculator-for-woocommerce' ), array( EditorForm::class, 'render' ), CalculatorType::POST_TYPE, 'normal', 'high' );
		if ( EditorForm::on_add_screen( $post ) ) {
			remove_meta_box( 'submitdiv', CalculatorType::POST_TYPE, 'side' );
		}
	}

	/**
	 * Load the editor script and WooCommerce's product search on our edit screens only.
	 */
	public static function enqueue(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$post   = get_post();
		if ( ! $screen || CalculatorType::POST_TYPE !== $screen->post_type || 'post' !== $screen->base || ! $post || EditorForm::on_add_screen( $post ) ) {
			return;
		}
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_style( 'perfqty-editor', plugins_url( 'assets/editor.css', PERFQTY_FILE ), array( 'woocommerce_admin_styles' ), PERFQTY_VERSION );
		wp_enqueue_script( 'perfqty-editor', plugins_url( 'assets/editor.js', PERFQTY_FILE ), array( 'jquery', 'wp-api-fetch', 'wc-enhanced-select' ), PERFQTY_VERSION, true );
		wp_localize_script( 'perfqty-editor', 'perfqtyEditor', self::script_settings( (int) $post->ID ) );
	}

	/**
	 * What editor.js needs: the route, the caps (the server checks them too), blank rows and the texts.
	 *
	 * @param int $id Calculator id.
	 * @return array<string, mixed>
	 */
	private static function script_settings( int $id ): array {
		return array(
			'route'    => 'performant-quantity/v1/preview',
			'post'     => $id,
			'caps'     => array(
				'inputs' => Definition::MAX_INPUTS,
				'lines'  => Definition::MAX_LINES,
			),
			'choice'   => EditorChoice::script_settings(),
			'units'    => EditorUnits::script_settings(),
			'blank'    => array(
				'inputs' => EditorForm::BLANK_INPUT,
				'lines'  => EditorForm::BLANK_LINE,
			),
			'singular' => array(
				'inputs' => __( 'input', 'performant-quantity-calculator-for-woocommerce' ),
				'lines'  => __( 'item', 'performant-quantity-calculator-for-woocommerce' ),
			),
			'labels'   => array(
				/* translators: 1: "input" or "item", 2: its number */
				'up'          => __( 'Move %1$s %2$d up', 'performant-quantity-calculator-for-woocommerce' ),
				/* translators: 1: "input" or "item", 2: its number */
				'down'        => __( 'Move %1$s %2$d down', 'performant-quantity-calculator-for-woocommerce' ),
				/* translators: 1: "input" or "item", 2: its number */
				'remove'      => __( 'Remove %1$s %2$d', 'performant-quantity-calculator-for-woocommerce' ),
				'upText'      => __( 'Move up', 'performant-quantity-calculator-for-woocommerce' ),
				'downText'    => __( 'Move down', 'performant-quantity-calculator-for-woocommerce' ),
				'removeText'  => __( 'Remove', 'performant-quantity-calculator-for-woocommerce' ),
				'actions'     => __( 'Move or remove', 'performant-quantity-calculator-for-woocommerce' ),
				'inputsAdd'   => __( 'Add input', 'performant-quantity-calculator-for-woocommerce' ),
				'linesAdd'    => __( 'Add item', 'performant-quantity-calculator-for-woocommerce' ),
				'testHeading' => __( 'Test', 'performant-quantity-calculator-for-woocommerce' ),
				'test'        => __( 'Test', 'performant-quantity-calculator-for-woocommerce' ),
				'fixFirst'    => __( 'Fix these first:', 'performant-quantity-calculator-for-woocommerce' ),
				/* translators: 1: the problem, 2: the item's number */
				'inLine'      => __( '%1$s, in line %2$d.', 'performant-quantity-calculator-for-woocommerce' ),
				'unreachable' => __( 'The test could not reach the server. Try again.', 'performant-quantity-calculator-for-woocommerce' ),
			),
			'list'     => array(
				'item'         => __( 'Item', 'performant-quantity-calculator-for-woocommerce' ),
				'quantity'     => __( 'Quantity', 'performant-quantity-calculator-for-woocommerce' ),
				'price'        => __( 'Price', 'performant-quantity-calculator-for-woocommerce' ),
				'total'        => __( 'Total', 'performant-quantity-calculator-for-woocommerce' ),
				'regularTotal' => __( 'Regular total:', 'performant-quantity-calculator-for-woocommerce' ),
				/* translators: %s: the amount saved on sale items. */
				'save'         => __( 'You save %s.', 'performant-quantity-calculator-for-woocommerce' ),
				'estimated'    => __( 'Estimated total:', 'performant-quantity-calculator-for-woocommerce' ),
				'delivery'     => __( 'Delivery, discounts and final taxes are worked out in the cart.', 'performant-quantity-calculator-for-woocommerce' ),
				'samples'      => __( 'Samples', 'performant-quantity-calculator-for-woocommerce' ),
				/* translators: %s: the sample's label. */
				'addSample'    => __( 'Add a sample of %s', 'performant-quantity-calculator-for-woocommerce' ),
				'nothing'      => __( 'Nothing is needed for these measurements.', 'performant-quantity-calculator-for-woocommerce' ),
			),
		);
	}

	/**
	 * What the owner posted, with untouched blank rows dropped.
	 *
	 * @param array<string, mixed> $post The unslashed `perfqty` array.
	 * @return array<string, mixed>
	 */
	public static function posted( array $post ): array {
		return array(
			'waste'  => self::scalar( $post['waste'] ?? '' ),
			'note'   => self::scalar( $post['note'] ?? '' ),
			'inputs' => self::rows( $post['inputs'] ?? array(), EditorForm::BLANK_INPUT, 'inputs' ),
			'lines'  => self::rows( $post['lines'] ?? array(), EditorForm::BLANK_LINE, 'lines' ),
		);
	}

	/**
	 * Posted rows without the untouched blank ones.
	 *
	 * @param mixed                $rows  Posted rows.
	 * @param array<string,string> $blank A blank row.
	 * @param string               $group `inputs` or `lines`: a choice input's options and a line's condition come with it.
	 * @return array<int, array<string, mixed>>
	 */
	private static function rows( $rows, array $blank, string $group ): array {
		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$row  = is_array( $row ) ? $row : array();
			$item = array();
			foreach ( $blank as $field => $unused ) {
				$item[ $field ] = self::scalar( $row[ $field ] ?? '' );
			}
			$extra = array();
			if ( 'inputs' === $group && 'choice' === $item['type'] ) {
				$extra['options'] = EditorChoice::posted_options( $row );
			} elseif ( 'inputs' === $group && 'choice' !== $item['type'] && array() !== EditorUnits::posted( $row ) ) {
				$extra['units'] = EditorUnits::posted( $row );
			} elseif ( 'lines' === $group && array() !== EditorChoice::posted_show_if( $row ) ) {
				$extra['show_if'] = EditorChoice::posted_show_if( $row );
			}
			if ( 'lines' === $group && array() !== EditorSample::posted( $row ) ) {
				$extra['sample'] = EditorSample::posted( $row );
			}
			if ( $item !== $blank || array() !== $extra ) {
				$out[] = $item + $extra;
			}
		}
		return $out;
	}

	/**
	 * A posted value as text.
	 *
	 * @param mixed $value A posted value.
	 */
	private static function scalar( $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * The checked posted definition for this request, or null when the request is not a valid save of ours.
	 *
	 * @param int $id Calculator id.
	 * @return array<string, mixed>|null
	 */
	private static function evaluate( int $id ): ?array {
		$nonce = isset( $_POST[ self::NONCE ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ self::NONCE ] ) ) : '';
		if ( $id < 1 || ! isset( $_POST[ self::FIELD ] ) || ! is_array( $_POST[ self::FIELD ] ) || false === wp_verify_nonce( $nonce, 'perfqty_editor_' . $id ) || ! current_user_can( 'edit_post', $id ) ) {
			return null;
		}
		$raw = self::posted( wp_unslash( $_POST[ self::FIELD ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Definition::check() sanitises every field.
		$key = $id . md5( (string) wp_json_encode( $raw ) );
		if ( null === self::$memo || self::$memo['key'] !== $key ) {
			$loader     = self::loader();
			self::$memo = array(
				'key'    => $key,
				'raw'    => $raw,
				'result' => Definition::check( $raw, $loader ),
				'loader' => $loader,
			);
		}
		return self::$memo;
	}

	/**
	 * A product loader that loads each product once (SPEC §10).
	 */
	private static function loader(): callable {
		$cache = array();
		return static function ( int $product_id ) use ( &$cache ) {
			if ( ! array_key_exists( $product_id, $cache ) ) {
				$cache[ $product_id ] = wc_get_product( $product_id );
			}
			return $cache[ $product_id ];
		};
	}

	/**
	 * Tell the guard a valid definition is on its way, so the status asked for is kept.
	 *
	 * @param array<string, mixed> $data    Slashed post data.
	 * @param array<string, mixed> $postarr Raw post array.
	 * @return array<string, mixed>
	 */
	public static function allow_valid( $data, $postarr = array() ) {
		$id = (int) ( $postarr['ID'] ?? 0 );
		if ( CalculatorType::POST_TYPE === $data['post_type'] ) {
			$memo = self::evaluate( $id );
			if ( null !== $memo && ! empty( $memo['result']['ok'] ) ) {
				CalculatorType::allow_publish( $id );
			}
		}
		return $data;
	}

	/**
	 * Store a valid definition and check its products; otherwise keep the text as a draft.
	 *
	 * @param int $id Calculator id.
	 */
	public static function save( $id ): void {
		$id = (int) $id;
		if ( $id < 1 || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $id ) ) {
			return;
		}
		$memo = self::evaluate( $id );
		if ( null === $memo ) {
			return;
		}
		if ( ! empty( $memo['result']['ok'] ) ) {
			Definition::store( $id, $memo['result']['definition'] );
			Problems::check( $id, new ProductCheck( $memo['loader'] ) );
		} else {
			Definition::store_draft( $id, $memo['raw'] );
		}
		self::$memo = null;
	}

	/**
	 * Discard the draft and go back to the editor.
	 */
	public static function discard(): void {
		$id    = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( $id < 1 || false === wp_verify_nonce( $nonce, 'perfqty_discard_' . $id ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'performant-quantity-calculator-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		Definition::discard_draft( $id );
		wp_safe_redirect( (string) get_edit_post_link( $id, 'raw' ) );
		exit;
	}
}
