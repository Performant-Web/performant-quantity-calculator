<?php
/**
 * The REST routes (SPEC §9): the editor's test panel, the shopper's list and the block's chooser.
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
			'/calculate',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'calculate' ),
				'permission_callback' => static fn(): bool => function_exists( 'WC' ) && Plugin::woocommerce_ready(),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/cart',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'cart' ),
				'permission_callback' => static fn(): bool => function_exists( 'WC' ) && Plugin::woocommerce_ready(),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/calculators',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'calculators' ),
				'permission_callback' => static fn(): bool => current_user_can( 'edit_posts' ),
			)
		);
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

		$units  = $body['units'] ?? array();
		$parsed = Inputs::parse( $definition['inputs'], is_array( $typed ) ? $typed : array(), is_array( $units ) ? $units : array() );
		if ( empty( $parsed['ok'] ) || ! isset( $parsed['values'] ) ) {
			return self::error(
				'perfqty_bad_input',
				__( 'Check the values you entered.', 'performant-quantity-calculator-for-woocommerce' ),
				400,
				array( 'errors' => (object) ( $parsed['errors'] ?? array() ) )
			);
		}

		$result = Calculation::run( $definition, $parsed['values'], $parsed['choices'] ?? array(), $parsed['notes'] ?? array() );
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
		return self::answer( $result['rows'], Definition::version( $definition['inputs'] ), self::note( $definition, $id ) );
	}

	/**
	 * POST /calculate: the shopper's list (F4, steps 0 to 6).
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function calculate( WP_REST_Request $request ) {
		$run = self::run( $request );
		if ( $run instanceof WP_Error ) {
			return $run;
		}
		if ( self::has_session() ) {
			self::load_cart();
		}
		return self::answer( $run['rows'], $run['version'], self::note( $run['definition'], $run['id'] ) );
	}

	/**
	 * POST /cart: the same list, added to the cart (F5). The product and quantity are never read from the body.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function cart( WP_REST_Request $request ) {
		$run = self::run( $request );
		if ( $run instanceof WP_Error ) {
			return $run;
		}
		self::load_cart();
		$check = new ProductCheck();
		$rows  = $check->rows( $run['rows'] );
		if ( 0 === $check->addable( $rows ) ) {
			return self::error( 'perfqty_nothing_to_add', __( 'None of these items can be added to the cart.', 'performant-quantity-calculator-for-woocommerce' ), 409 );
		}
		$result = ( new CartAdder( $check ) )->add( $run['rows'], $rows );
		if ( $result['added'] ) {
			/**
			 * Fires after at least one row of a list was added to the cart.
			 *
			 * @param int                                                   $calculator_id Calculator id.
			 * @param array<int, array{label: string, quantity: int}>       $added         What was added.
			 * @param array<string, float>                                  $inputs        The parsed values.
			 */
			do_action( 'perfqty_added_to_cart', $run['id'], $result['added'], $run['values'] );
		}
		$result['cart_url'] = wc_get_cart_url();
		$response           = new WP_REST_Response( $result );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * F4 steps 0 to 4, shared by POST /calculate and POST /cart so they refuse alike.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return array{id: int, definition: array<string, mixed>, version: string, values: array<string, float>, rows: array<int, array<string, mixed>>}|WP_Error
	 */
	private static function run( WP_REST_Request $request ) {
		if ( strlen( (string) $request->get_body() ) > 4096 ) {
			return self::error( 'perfqty_too_large', __( 'That request is too large.', 'performant-quantity-calculator-for-woocommerce' ), 413 );
		}
		$body = (array) $request->get_json_params();
		$id   = (int) ( $body['calculator'] ?? 0 );
		// Only the id, the version and the typed values are read (SPEC §6.5).
		$definition = CalculatorType::is_live( $id ) ? Definition::load( $id ) : null;
		if ( null === $definition ) {
			return self::error( 'perfqty_not_found', __( 'This calculator is no longer available.', 'performant-quantity-calculator-for-woocommerce' ), 404 );
		}
		$version = Definition::version( (array) $definition['inputs'] );
		$sent    = $body['version'] ?? '';
		if ( ! is_string( $sent ) || (string) get_post_meta( $id, CalculatorType::META_VERSION, true ) !== $sent ) {
			return self::error(
				'perfqty_changed',
				__( 'This calculator has changed. Reload the page.', 'performant-quantity-calculator-for-woocommerce' ),
				409,
				array( 'form' => self::form( $definition, $version ) )
			);
		}
		$typed  = $body['inputs'] ?? array();
		$units  = $body['units'] ?? array();
		$parsed = Inputs::parse( (array) $definition['inputs'], is_array( $typed ) ? $typed : array(), is_array( $units ) ? $units : array() );
		if ( empty( $parsed['ok'] ) || ! isset( $parsed['values'] ) ) {
			return self::error(
				'perfqty_bad_input',
				__( 'Check the values you entered.', 'performant-quantity-calculator-for-woocommerce' ),
				400,
				array( 'errors' => (object) ( $parsed['errors'] ?? array() ) )
			);
		}
		$result = Calculation::run( $definition, $parsed['values'], $parsed['choices'] ?? array(), $parsed['notes'] ?? array() );
		if ( empty( $result['ok'] ) ) {
			$code = (string) $result['code'];
			$line = (int) $result['line'];
			Problems::record_failure( $id, $code, $line, $parsed['values'] );
			return self::error( 'perfqty_formula_failed', self::formula_text( $code ), 422, compact( 'code', 'line' ) );
		}
		return array(
			'id'         => $id,
			'definition' => $definition,
			'version'    => $version,
			'values'     => $parsed['values'],
			'rows'       => $result['rows'],
		);
	}

	/**
	 * Load the cart and its session once, when it is not loaded yet.
	 */
	private static function load_cart(): void {
		if ( null === WC()->cart && function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}
	}

	/**
	 * GET /calculators: the live calculators, by name, for the block's chooser.
	 */
	public static function calculators(): WP_REST_Response {
		$list = array();
		foreach ( CalculatorType::live_ids() as $id ) {
			$list[] = array(
				'id'   => $id,
				'name' => get_the_title( $id ),
			);
		}
		usort( $list, static fn( array $a, array $b ): int => strnatcasecmp( $a['name'], $b['name'] ) );
		$response = new WP_REST_Response( $list );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Is this a logged-in visitor, or one with a WooCommerce session cookie (F4 step 5)?
	 */
	private static function has_session(): bool {
		if ( is_user_logged_in() ) {
			return true;
		}
		foreach ( array_keys( $_COOKIE ) as $name ) {
			if ( str_starts_with( (string) $name, 'wp_woocommerce_session_' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The current form, for a page that is out of date (F4 step 2).
	 *
	 * @param array<string, mixed> $definition A stored definition.
	 * @param string               $version    Its form version.
	 * @return array<string, mixed>
	 */
	private static function form( array $definition, string $version ): array {
		$fields = array();
		foreach ( (array) $definition['inputs'] as $input ) {
			$field         = array_intersect_key( (array) $input, array_flip( array( 'key', 'label', 'unit', 'help', 'default', 'min', 'max', 'whole' ) ) );
			$field['type'] = (string) ( $input['type'] ?? 'number' );
			if ( 'choice' === $field['type'] ) {
				// Keys and labels only: the values stay on the server (F10).
				$field['options'] = array_map(
					static fn( $o ): array => array(
						'key'   => $o['key'],
						'label' => $o['label'],
					),
					(array) $input['options']
				);
			}
			if ( ! empty( $input['units'] ) ) {
				// Names in order, never the factors (F11).
				$field['units'] = array_map( static fn( $u ): string => (string) $u['unit'], (array) $input['units'] );
			}
			$fields[] = $field;
		}
		return array(
			'version' => $version,
			'inputs'  => $fields,
		);
	}

	/**
	 * F4's 200 answer for a successful calculation.
	 *
	 * @param array<int, array<string, mixed>> $calc_rows Calculation's rows.
	 * @param string                           $version   Form version.
	 * @param string                           $note      The note.
	 */
	private static function answer( array $calc_rows, string $version, string $note ): WP_REST_Response {
		$check    = new ProductCheck();
		$rows     = $check->rows( $calc_rows );
		$response = new WP_REST_Response(
			array(
				'version'     => $version,
				'rows'        => $rows,
				'addable'     => $check->addable( $rows ),
				'total_html'  => $check->total_html( $rows ),
				'saving_html' => $check->saving_html( $rows ),
				'note'        => $note,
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
	public static function formula_text( string $code ): string {
		switch ( $code ) {
			case 'division_by_zero':
				return __( 'A division by zero.', 'performant-quantity-calculator-for-woocommerce' );
			case 'sqrt_negative':
				return __( 'A square root of a negative number.', 'performant-quantity-calculator-for-woocommerce' );
		}
		return __( 'A result that is too large.', 'performant-quantity-calculator-for-woocommerce' );
	}
}
