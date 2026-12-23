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
	 * Load WooCommerce's product search on our edit screens only.
	 */
	public static function enqueue(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && CalculatorType::POST_TYPE === $screen->post_type && 'post' === $screen->base ) {
			wp_enqueue_style( 'woocommerce_admin_styles' );
			wp_enqueue_script( 'wc-enhanced-select' );
		}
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
			'inputs' => self::rows( $post['inputs'] ?? array(), EditorForm::BLANK_INPUT ),
			'lines'  => self::rows( $post['lines'] ?? array(), EditorForm::BLANK_LINE ),
		);
	}

	/**
	 * Posted rows without the untouched blank ones.
	 *
	 * @param mixed                $rows  Posted rows.
	 * @param array<string,string> $blank A blank row.
	 * @return array<int, array<string, string>>
	 */
	private static function rows( $rows, array $blank ): array {
		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$row  = is_array( $row ) ? $row : array();
			$item = array();
			foreach ( $blank as $field => $unused ) {
				$item[ $field ] = self::scalar( $row[ $field ] ?? '' );
			}
			if ( $item !== $blank ) {
				$out[] = $item;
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
