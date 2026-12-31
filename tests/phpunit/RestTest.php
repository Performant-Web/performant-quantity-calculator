<?php
/**
 * Rest: POST /preview, POST /calculate and GET /calculators (SPEC §8 F1, F4; §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests;

use Performant\QuantityCalculator\Definition;
use Performant\QuantityCalculator\Tests\Fixtures\CalculatorsFixture;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers Rest.
 */
class RestTest extends WP_UnitTestCase {

	/**
	 * Fixture ids.
	 *
	 * @var array<string, array<string, int>>
	 */
	private array $ids = array();

	public function set_up(): void {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		update_option( 'woocommerce_calc_taxes', 'no' );
		$this->ids = CalculatorsFixture::create();
		rest_get_server();
		$this->as_user( 'administrator' );
	}

	/**
	 * Log in a new user of a role; the administrator also gets the capability WooCommerce's install gives.
	 *
	 * @param string $role Role.
	 */
	private function as_user( string $role ): void {
		$id = self::factory()->user->create( array( 'role' => $role ) );
		if ( 'administrator' === $role ) {
			get_userdata( $id )->add_cap( 'manage_woocommerce' );
		}
		wp_set_current_user( $id );
	}

	/**
	 * Send a preview.
	 *
	 * @param array<string, mixed> $definition Definition.
	 * @param array<string, mixed> $inputs     Typed values.
	 * @return \WP_REST_Response
	 */
	private function preview( array $definition, array $inputs ) {
		$request = new WP_REST_Request( 'POST', '/performant-quantity/v1/preview' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			(string) wp_json_encode(
				array(
					'calculator' => 0,
					'definition' => $definition,
					'inputs'     => $inputs,
				)
			)
		);
		return rest_do_request( $request );
	}

	/**
	 * The Wall definition, unsaved.
	 *
	 * @return array<string, mixed>
	 */
	private function wall(): array {
		return (array) Definition::load( $this->ids['calculators']['wall'] );
	}

	/**
	 * Wall values.
	 *
	 * @return array<string, string>
	 */
	private function values(): array {
		return array(
			'length'   => '40',
			'height'   => '8',
			'openings' => '21',
			'corners'  => '4',
		);
	}

	public function test_worked_example() {
		$response = $this->preview( $this->wall(), $this->values() );
		$data     = $response->get_data();
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 62, 28, 10, 1 ), wp_list_pluck( $data['rows'], 'quantity' ) );
		foreach ( $data['rows'] as $row ) {
			$this->assertNotSame( '', $row['working'] );
		}
		$this->assertSame( 4, $data['addable'] );
		$this->assertStringContainsString( 'estimates', $data['note'] );
		$this->assertSame( 12, strlen( $data['version'] ) );
		$this->assertStringContainsString( 'no-store', $response->get_headers()['Cache-Control'] );
	}

	public function test_refusals_and_no_writes() {
		$writes = 0;
		$count  = static function () use ( &$writes ) {
			++$writes;
		};
		add_action( 'added_post_meta', $count );
		add_action( 'updated_post_meta', $count );

		$bad                        = $this->wall();
		$bad['lines'][0]['formula'] = 'length *';
		$response                   = $this->preview( $bad, $this->values() );
		$data                       = $response->get_data();
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfqty_bad_definition', $data['code'] );
		$this->assertArrayHasKey( 'lines.0.formula', (array) $data['data']['errors'] );

		$response = $this->preview( $this->wall(), array_merge( $this->values(), array( 'corners' => '2.5' ) ) );
		$data     = $response->get_data();
		$errors   = (array) $data['data']['errors'];
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfqty_bad_input', $data['code'] );
		$this->assertSame( 'Enter a whole number.', $errors['corners'] );

		$zero                        = $this->wall();
		$zero['lines'][0]['formula'] = 'length / (height - 8)';
		$response                    = $this->preview( $zero, $this->values() );
		$data                        = $response->get_data();
		$this->assertSame( 422, $response->get_status() );
		$this->assertSame( 'perfqty_formula_failed', $data['code'] );
		$this->assertSame( 'division_by_zero', $data['data']['code'] );
		$this->assertSame( 1, $data['data']['line'] );

		$this->assertSame( 0, $writes );
		$this->assertSame( '', get_post_meta( $this->ids['calculators']['wall'], '_perfqty_failure', true ) );
	}

	public function test_permissions() {
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->preview( $this->wall(), $this->values() )->get_status() );
		$this->as_user( 'subscriber' );
		$this->assertSame( 403, $this->preview( $this->wall(), $this->values() )->get_status() );
	}

	public function test_note_filter() {
		add_filter( 'perfqty_note', static fn() => 'Custom note' );
		$this->assertSame( 'Custom note', $this->preview( $this->wall(), $this->values() )->get_data()['note'] );
	}

	/**
	 * Send a calculate request.
	 *
	 * @param int                  $id      Calculator id.
	 * @param array<string, mixed> $inputs  Typed values.
	 * @param array<string, mixed> $extra   Other body fields.
	 * @param string|null          $version Version; the calculator's own when null.
	 * @return \WP_REST_Response
	 */
	private function calculate( int $id, array $inputs, array $extra = array(), ?string $version = null ) {
		$request = new WP_REST_Request( 'POST', '/performant-quantity/v1/calculate' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			(string) wp_json_encode(
				$extra + array(
					'calculator' => $id,
					'version'    => $version ?? get_post_meta( $id, '_perfqty_version', true ),
					'inputs'     => $inputs,
				)
			)
		);
		return rest_do_request( $request );
	}

	public function test_calculate_worked_example_and_stock() {
		wp_set_current_user( 0 );
		$wall     = $this->ids['calculators']['wall'];
		$response = $this->calculate( $wall, $this->values() );
		$data     = $response->get_data();
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 62, 28, 10, 1 ), wp_list_pluck( $data['rows'], 'quantity' ) );
		foreach ( $data['rows'] as $row ) {
			$this->assertNotSame( '', $row['working'] );
		}
		$this->assertSame( 4, $data['addable'] );
		$this->assertSame( wc_price( 592.99 ), $data['total_html'] );
		$this->assertStringContainsString( 'estimates', $data['note'] );
		$this->assertStringContainsString( 'no-store', $response->get_headers()['Cache-Control'] );

		$data = $this->calculate( $wall, array_merge( $this->values(), array( 'length' => '400' ) ) )->get_data();
		$this->assertSame( 'short', $data['rows'][2]['state'] );
		$this->assertSame( 'Only 40 in stock', $data['rows'][2]['state_text'] );
		$this->assertSame( 3, $data['addable'] );
		$this->assertSame( wc_price( 3226.45 ), $data['total_html'] );
	}

	public function test_calculate_refusals() {
		wp_set_current_user( 0 );
		$wall = $this->ids['calculators']['wall'];
		$this->assertSame( 404, $this->calculate( $this->ids['calculators']['draft'], $this->values() )->get_status() );
		$this->assertSame( 404, $this->calculate( $this->ids['pages']['plain'], $this->values() )->get_status() );

		$response = $this->calculate( $wall, $this->values(), array(), 'old' );
		$data     = $response->get_data();
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perfqty_changed', $data['code'] );
		$this->assertSame( array( 'length', 'height', 'openings', 'corners' ), wp_list_pluck( $data['data']['form']['inputs'], 'key' ) );
		$this->assertSame( get_post_meta( $wall, '_perfqty_version', true ), $data['data']['form']['version'] );

		$this->assertSame( 200, $this->calculate( $wall, array_merge( $this->values(), array( 'openings' => '21,5' ) ) )->get_status() );
		foreach ( array( '21.5.1', '1e3', '' ) as $bad ) {
			$response = $this->calculate( $wall, array_merge( $this->values(), array( 'openings' => $bad ) ) );
			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( 'Enter a number.', ( (array) $response->get_data()['data']['errors'] )['openings'] );
		}

		$big = $this->calculate( $wall, $this->values(), array( 'pad' => str_repeat( 'x', 5000 ) ) );
		$this->assertSame( 413, $big->get_status() );
		$this->assertSame( 'perfqty_too_large', $big->get_data()['code'] );

		$plain = $this->calculate( $wall, $this->values() )->get_data();
		$more  = array(
			'product_id' => 999,
			'quantity'   => 50,
		);
		$extra = $this->calculate( $wall, $this->values(), $more )->get_data();
		$this->assertSame( $plain, $extra );
	}

	public function test_calculate_failure_is_recorded_once() {
		wp_set_current_user( 0 );
		$wall                              = $this->ids['calculators']['wall'];
		$definition                        = Definition::load( $wall );
		$definition['lines'][0]['formula'] = 'length / (height - 8)';
		Definition::store( $wall, $definition );
		$response = $this->calculate( $wall, $this->values() );
		$data     = $response->get_data();
		$this->assertSame( 422, $response->get_status() );
		$this->assertSame( 'perfqty_formula_failed', $data['code'] );
		$this->assertSame( 'division_by_zero', $data['data']['code'] );
		$this->assertSame( 1, $data['data']['line'] );
		$first = get_post_meta( $wall, '_perfqty_failure', true );
		$this->assertNotSame( '', $first );
		$this->calculate( $wall, $this->values() );
		$this->assertSame( $first, get_post_meta( $wall, '_perfqty_failure', true ) );
	}

	public function test_calculate_budget() {
		wp_set_current_user( 0 );
		$wall = $this->ids['calculators']['wall'];
		$this->calculate( $wall, $this->values() ); // Warm the caches a front-end request would have.
		$loads = 0;
		add_filter(
			'woocommerce_product_class',
			static function ( $name ) use ( &$loads ) {
				++$loads;
				return $name;
			}
		);
		$carts = did_action( 'woocommerce_load_cart_from_session' );
		$this->calculate( $wall, $this->values() );
		$this->assertSame( 5, $loads );
		$this->assertSame( $carts, did_action( 'woocommerce_load_cart_from_session' ) );

		global $wpdb;
		$wpdb->queries = array();
		$wpdb->flush();
		$mine = static function () use ( $wpdb ): int {
			$n = 0;
			foreach ( (array) $wpdb->queries as $q ) {
				if ( str_contains( $q[2], 'Performant\\QuantityCalculator\\' ) && ! preg_match( '/wc_get_product|WC_|wc_price|wc_get_price/', $q[2] ) ) {
					++$n;
				}
			}
			return $n;
		};
		$this->assertLessThanOrEqual( 3, $mine() );
	}

	public function test_calculate_loads_the_cart_for_a_logged_in_visitor() {
		$this->as_user( 'customer' );
		WC()->cart = null;
		$this->calculate( $this->ids['calculators']['wall'], $this->values() );
		$this->assertNotNull( WC()->cart );
	}

	public function test_calculators_list() {
		wp_set_current_user( 0 );
		$request = new WP_REST_Request( 'GET', '/performant-quantity/v1/calculators' );
		$this->assertSame( 401, rest_do_request( $request )->get_status() );
		$this->as_user( 'subscriber' );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );
		$this->as_user( 'author' );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				array(
					'id'   => $this->ids['calculators']['states'],
					'name' => 'States',
				),
				array(
					'id'   => $this->ids['calculators']['wall'],
					'name' => 'Wall',
				),
			),
			$response->get_data()
		);
	}

	public function test_floor_calculate_and_form() {
		wp_set_current_user( 0 );
		$floor = \Performant\QuantityCalculator\Tests\Fixtures\CalculatorsV02Fixture::floor();
		$id    = $floor['calculator'];
		$typed = array(
			'length' => '10.5',
			'width'  => '13.12336',
			'layout' => 'straight',
		);

		$data = $this->calculate( $id, $typed )->get_data();
		$this->assertSame( array( 38, 2 ), wp_list_pluck( $data['rows'], 'quantity' ) );
		$data = $this->calculate( $id, array_merge( $typed, array( 'layout' => 'diagonal' ) ) )->get_data();
		$this->assertSame( array( 44, 2, 16 ), wp_list_pluck( $data['rows'], 'quantity' ) );

		$bad = $this->calculate( $id, array_merge( $typed, array( 'layout' => '' ) ) );
		$this->assertSame( 400, $bad->get_status() );
		$bad_errors = (array) $bad->get_data()['data']['errors'];
		$this->assertSame( 'Choose an option.', $bad_errors['layout'] );

		$stale = $this->calculate( $id, $typed, array(), 'stale' );
		$this->assertSame( 409, $stale->get_status() );
		$form = $stale->get_data()['data']['form'];
		$this->assertSame( array( 'feet_inches', 'number', 'choice' ), wp_list_pluck( $form['inputs'], 'type' ) );
		$this->assertSame(
			array(
				array(
					'key'   => 'straight',
					'label' => 'Straight',
				),
				array(
					'key'   => 'diagonal',
					'label' => 'Diagonal',
				),
			),
			$form['inputs'][2]['options']
		);
		$this->assertStringNotContainsString( '1.15', (string) wp_json_encode( $form ) );
	}

	public function test_floor_samples() {
		wp_set_current_user( 0 );
		$floor = \Performant\QuantityCalculator\Tests\Fixtures\CalculatorsV02Fixture::floor();
		$id    = $floor['calculator'];
		$typed = array(
			'length' => '10.5',
			'width'  => '13.12336',
			'layout' => 'straight',
		);

		$data = $this->calculate( $id, $typed )->get_data();
		$this->assertSame( array( 38, 2 ), wp_list_pluck( $data['rows'], 'quantity' ) );
		$this->assertCount( 1, $data['samples'] );
		$this->assertSame( 'Tile sample', $data['samples'][0]['label'] );
		$this->assertSame( 1, $data['samples'][0]['line'] );
		$this->assertFalse( $data['samples'][0]['selected'] );
		$this->assertSame( 'ok', $data['samples'][0]['state'] );
		$this->assertStringContainsString( '1.00', $data['samples'][0]['price_html'] );
		$this->assertArrayNotHasKey( 'product_id', $data['samples'][0] );
		$this->assertStringContainsString( '159.58', $data['total_html'] );
		$this->assertSame( 0, $data['addable_samples'] );

		$ticked = $this->calculate( $id, $typed, array( 'samples' => array( 1, 1 ) ) )->get_data();
		$this->assertStringContainsString( '160.58', $ticked['total_html'] );
		$this->assertSame( 1, $ticked['addable_samples'] );
		$this->assertCount( 1, $ticked['samples'] );

		$ignored = $this->calculate(
			$id,
			$typed,
			array(
				'samples'    => array( 99, 2 ),
				'product_id' => $floor['products']['sale_brick'],
				'quantity'   => 50,
			)
		)->get_data();
		$this->assertSame( $data, $ignored );

		$diagonal = $this->calculate( $id, array_merge( $typed, array( 'layout' => 'diagonal' ) ) )->get_data();
		$this->assertSame( array( 1 ), wp_list_pluck( $diagonal['samples'], 'line' ) );
		$straight_trim = $this->calculate( $id, $typed )->get_data();
		$this->assertSame( array( 1 ), wp_list_pluck( $straight_trim['samples'], 'line' ) );

		$too_many = $this->calculate( $id, $typed, array( 'samples' => range( 1, 21 ) ) );
		$this->assertSame( 400, $too_many->get_status() );
		$this->assertSame( 'perfqty_bad_input', $too_many->get_data()['code'] );
	}

	public function test_floor_samples_state() {
		wp_set_current_user( 0 );
		$floor  = \Performant\QuantityCalculator\Tests\Fixtures\CalculatorsV02Fixture::floor();
		$typed  = array(
			'length' => '10.5',
			'width'  => '13.12336',
			'layout' => 'straight',
		);
		$sample = wc_get_product( $floor['products']['tile_sample'] );
		$sample->set_manage_stock( false );
		$sample->set_stock_status( 'outofstock' );
		$sample->save();
		$data = $this->calculate( $floor['calculator'], $typed )->get_data();
		$this->assertSame( 'out_of_stock', $data['samples'][0]['state'] );
		$this->assertSame( 'Out of stock', $data['samples'][0]['state_text'] );
		$ticked = $this->calculate( $floor['calculator'], $typed, array( 'samples' => array( 1 ) ) )->get_data();
		$this->assertSame( 0, $ticked['addable_samples'] );

		wp_update_post(
			array(
				'ID'          => $floor['products']['tile_sample'],
				'post_status' => 'trash',
			)
		);
		$this->assertSame( array(), $this->calculate( $floor['calculator'], $typed )->get_data()['samples'] );
	}

	public function test_floor_budget() {
		wp_set_current_user( 0 );
		$floor = \Performant\QuantityCalculator\Tests\Fixtures\CalculatorsV02Fixture::floor();
		$typed = array(
			'length' => '10.5',
			'width'  => '13',
			'layout' => 'diagonal',
		);
		$this->calculate( $floor['calculator'], $typed );
		global $wpdb;
		$wpdb->queries = array();
		$this->calculate( $floor['calculator'], $typed );
		$mine = 0;
		foreach ( (array) $wpdb->queries as $q ) {
			if ( str_contains( $q[2], 'Performant\\QuantityCalculator\\' ) && ! preg_match( '/wc_get_product|WC_|wc_price|wc_get_price/', $q[2] ) ) {
				++$mine;
			}
		}
		$this->assertLessThanOrEqual( 3, $mine );
	}

	public function test_floor_samples_budget() {
		wp_set_current_user( 0 );
		$floor = \Performant\QuantityCalculator\Tests\Fixtures\CalculatorsV02Fixture::floor();
		$typed = array(
			'length' => '10.5',
			'width'  => '13.12336',
			'layout' => 'straight',
		);
		$extra = array( 'samples' => array( 1 ) );
		$this->calculate( $floor['calculator'], $typed, $extra ); // Warm the caches a front-end request would have.
		$loads  = 0;
		$orders = 0;
		add_filter(
			'woocommerce_product_class',
			static function ( $name ) use ( &$loads ) {
				++$loads;
				return $name;
			}
		);
		$count = static function ( $value ) use ( &$orders ) {
			++$orders;
			return $value;
		};
		add_filter( 'woocommerce_order_query_args', $count );
		add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', $count );
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own switch.
		}
		global $wpdb;
		$wpdb->queries = array();
		$wpdb->get_var( 'SELECT 1' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Warm caches may mean the request makes no query, so prove recording is on first.
		$this->assertNotEmpty( $wpdb->queries, 'SAVEQUERIES is on, so the count below means something.' );
		$wpdb->queries = array();
		$data          = $this->calculate( $floor['calculator'], $typed, $extra )->get_data();
		$this->assertSame( 1, $data['addable_samples'] );
		$this->assertSame( 3, $loads, 'One load for each of Tile, Adhesive and the Tile sample.' );
		$this->assertSame( 0, $orders, 'No order query.' );
		$mine = 0;
		foreach ( (array) $wpdb->queries as $q ) {
			if ( str_contains( $q[2], 'Performant\\QuantityCalculator\\' ) && ! preg_match( '/wc_get_product|WC_|wc_price|wc_get_price/', $q[2] ) ) {
				++$mine;
			}
		}
		$this->assertLessThanOrEqual( 3, $mine );
	}

	public function test_units_in_a_request_and_in_the_form() {
		wp_set_current_user( 0 );
		$floor = \Performant\QuantityCalculator\Tests\Fixtures\CalculatorsV02Fixture::floor();
		$id    = $floor['calculator'];
		$typed = array(
			'length' => '10 ft 6 in',
			'width'  => '4',
			'layout' => 'straight',
		);

		$ok = $this->calculate( $id, $typed, array( 'units' => array( 'width' => 1 ) ) );
		$this->assertSame( 200, $ok->get_status() );
		$this->assertSame( array( 38, 2 ), wp_list_pluck( $ok->get_data()['rows'], 'quantity' ) );

		$bad = $this->calculate( $id, $typed, array( 'units' => array( 'width' => 2 ) ) );
		$this->assertSame( 400, $bad->get_status() );
		$this->assertSame( 'Choose a unit.', ( (array) $bad->get_data()['data']['errors'] )['width'] );
		$this->assertSame( 400, $this->calculate( $id, $typed, array( 'units' => array( 'layout' => 1 ) ) )->get_status() );

		$stale = $this->calculate( $id, $typed, array(), 'stale' );
		$form  = $stale->get_data()['data']['form'];
		$this->assertArrayNotHasKey( 'units', $form['inputs'][0] );
		$this->assertSame( array( 'm' ), $form['inputs'][1]['units'] );
		$this->assertStringNotContainsString( '3.28084', (string) wp_json_encode( $form ) );
	}
}
