<?php
/**
 * The REST routes (SPEC §9). This one: the editor's test panel.
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Routes and the error shape (CORE C4: a WP_Error with a perfqty_ code, a translated message, and
 * a status in its data). POST /preview writes nothing and never records a failure (SPEC §8 F1, F6).
 */
final class Rest {

	public const NAMESPACE = 'performant-quantity/v1';

	/**
	 * Hook the routes.
	 */
	public static function hook(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	/**
	 * Register the routes.
	 */
	public static function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'preview' ),
				'permission_callback' => static fn(): bool => current_user_can( CalculatorType::capability() ),
			)
		);
	}

	/**
	 * POST /preview: a definition as the editor holds it, with test values (F1, F4 steps 3 to 6).
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function preview( WP_REST_Request $request ) {
		$body       = (array) $request->get_json_params();
		$raw        = $body['definition'] ?? null;
		$typed      = $body['inputs'] ?? array();
		$id         = (int) ( $body['calculator'] ?? 0 );
		$definition = is_array( $raw ) ? Definition::check( $raw ) : array( 'ok' => false );
		if ( empty( $definition['ok'] ) || ! isset( $definition['definition'] ) ) {
			return self::error(
				'perfqty_bad_definition',
				__( 'Fix the errors in the calculator first.', 'performant-quantity-calculator-for-woocommerce' ),
				400,
				array( 'errors' => (object) ( $definition['errors'] ?? array() ) )
			);
		}
		$definition = $definition['definition'];

		$parsed = Inputs::parse( $definition['inputs'], is_array( $typed ) ? $typed : array() );
		if ( empty( $parsed['ok'] ) || ! isset( $parsed['values'] ) ) {
			return self::error(
				'perfqty_bad_input',
				__( 'Check the values you entered.', 'performant-quantity-calculator-for-woocommerce' ),
				400,
				array( 'errors' => (object) ( $parsed['errors'] ?? array() ) )
			);
		}

		$result = Calculation::run( $definition, $parsed['values'] );
		if ( empty( $result['ok'] ) ) {
			$code = (string) $result['code'];
			return self::error(
				'perfqty_formula_failed',
				self::formula_text( $code ),
				422,
				array(
					'code' => $code,
					'line' => (int) $result['line'],
				)
			);
		}

		// Prices are this user's, so the cart (and its customer) must be loaded (F4 step 5).
		if ( function_exists( 'WC' ) && null === WC()->cart && function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}
		$check    = new ProductCheck();
		$rows     = $check->rows( $result['rows'] );
		$response = new WP_REST_Response(
			array(
				'version'    => Definition::version( $definition['inputs'] ),
				'rows'       => $rows,
				'addable'    => $check->addable( $rows ),
				'total_html' => $check->total_html( $rows ),
				'note'       => self::note( $definition, $id ),
			)
		);
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * The note under a list: the calculator's own, or the default, through perfqty_note.
	 *
	 * @param array<string, mixed> $definition A normalised definition.
	 * @param int                  $id         Calculator id, 0 when not saved yet.
	 */
	public static function note( array $definition, int $id ): string {
		$note = (string) ( $definition['note'] ?? '' );
		if ( '' === $note ) {
			$note = __( 'These quantities are estimates. Check them against your plans before you order.', 'performant-quantity-calculator-for-woocommerce' );
		}
		/**
		 * Filters the note shown under a list.
		 *
		 * @param string $note The note.
		 * @param int    $id   Calculator id (0 for one not yet saved).
		 */
		return (string) apply_filters( 'perfqty_note', $note, $id );
	}

	/**
	 * A refusal in CORE C4's shape.
	 *
	 * @param string               $code    A perfqty_ code.
	 * @param string               $message Translated message.
	 * @param int                  $status  HTTP status.
	 * @param array<string, mixed> $data    Extra data.
	 */
	public static function error( string $code, string $message, int $status, array $data = array() ): WP_Error {
		return new WP_Error( $code, $message, array_merge( array( 'status' => $status ), $data ) );
	}

	/**
	 * F2's text for a run-time failure's slug.
	 *
	 * @param string $code The slug.
	 */
	private static function formula_text( string $code ): string {
		switch ( $code ) {
			case 'division_by_zero':
				return __( 'A division by zero.', 'performant-quantity-calculator-for-woocommerce' );
			case 'sqrt_negative':
				return __( 'A square root of a negative number.', 'performant-quantity-calculator-for-woocommerce' );
		}
		return __( 'A result that is too large.', 'performant-quantity-calculator-for-woocommerce' );
	}
}
