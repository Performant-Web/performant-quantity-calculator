<?php
/**
 * Rest: POST /cart and perfqty_added_to_cart (SPEC §8 F5; §9; §10; §11).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests;

use Performant\QuantityCalculator\Definition;
use Performant\QuantityCalculator\Tests\Doubles\CountingCart;
use Performant\QuantityCalculator\Tests\Fixtures\CalculatorsFixture;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers Rest::cart().
 */
class RestCartTest extends WP_UnitTestCase {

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
		wp_set_current_user( 0 );
		if ( null === WC()->cart ) {
			wc_load_cart();
		}
		WC()->cart->empty_cart();
		wc_clear_notices();
	}

	public function tear_down(): void {
		if ( function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->empty_cart();
			wc_clear_notices();
		}
		parent::tear_down();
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

	/**
	 * Send a cart request.
	 *
	 * @param int                  $id      Calculator id.
	 * @param array<string, mixed> $inputs  Typed values.
	 * @param array<string, mixed> $extra   Other body fields.
	 * @param string|null          $version Version; the calculator's own when null.
	 * @return \WP_REST_Response
	 */
	private function cart( int $id, array $inputs, array $extra = array(), ?string $version = null ) {
		$request = new WP_REST_Request( 'POST', '/performant-quantity/v1/cart' );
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

	public function test_worked_example() {
		$response = $this->cart( $this->ids['calculators']['wall'], $this->values() );
		$data     = $response->get_data();
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 62, 28, 10, 1 ), wp_list_pluck( $data['added'], 'quantity' ) );
		$this->assertSame( array( 'Standard block', 'Corner block - 90°', 'Rebar', 'Adhesive' ), wp_list_pluck( $data['added'], 'label' ) );
		$this->assertSame( array(), $data['not_added'] );
		$this->assertSame( wc_get_cart_url(), $data['cart_url'] );
		$this->assertStringContainsString( 'no-store', $response->get_headers()['Cache-Control'] );
		$this->assertCount( 4, WC()->cart->get_cart() );
		WC()->cart->calculate_totals();
		$this->assertEqualsWithDelta( 592.99, (float) WC()->cart->get_subtotal(), 0.001 );
	}

	public function test_partial_and_nothing_to_add() {
		$wall = $this->ids['calculators']['wall'];
		$data = $this->cart( $wall, array_merge( $this->values(), array( 'length' => '400' ) ) )->get_data();
		$this->assertCount( 3, $data['added'] );
		$this->assertSame(
			array(
				array(
					'label'    => 'Rebar',
					'quantity' => 70,
					'reason'   => 'Only 40 in stock',
				),
			),
			$data['not_added']
		);

		WC()->cart->empty_cart();
		$states = $this->cart( $this->ids['calculators']['states'], array( 'count' => '3' ) )->get_data();
		$this->assertSame( array( 'Standard block' ), wp_list_pluck( $states['added'], 'label' ) );
		$this->assertSame( array( 'Lintel', 'Rebar', 'Gauge' ), wp_list_pluck( $states['not_added'], 'label' ) );

		WC()->cart->empty_cart();
		$id         = $this->ids['calculators']['states'];
		$definition = Definition::load( $id );
		array_shift( $definition['lines'] );
		Definition::store( $id, $definition );
		$fired = 0;
		add_action(
			'perfqty_added_to_cart',
			static function () use ( &$fired ) {
				++$fired;
			}
		);
		$response = $this->cart( $id, array( 'count' => '3' ) );
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perfqty_nothing_to_add', $response->get_data()['code'] );

		$definition['lines'] = array();
		Definition::store( $id, $definition );
		$response = $this->cart( $id, array( 'count' => '3' ) );
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perfqty_nothing_to_add', $response->get_data()['code'] );
		$this->assertSame( 0, $fired );
		$this->assertCount( 0, WC()->cart->get_cart() );
	}

	public function test_refusals() {
		$wall = $this->ids['calculators']['wall'];
		$this->assertSame( 404, $this->cart( $this->ids['calculators']['draft'], $this->values() )->get_status() );

		$response = $this->cart( $wall, $this->values(), array(), 'old' );
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perfqty_changed', $response->get_data()['code'] );
		$this->assertArrayHasKey( 'form', $response->get_data()['data'] );

		$this->assertSame( 400, $this->cart( $wall, array_merge( $this->values(), array( 'openings' => '21.5.1' ) ) )->get_status() );
		$this->assertSame( 413, $this->cart( $wall, $this->values(), array( 'pad' => str_repeat( 'x', 5000 ) ) )->get_status() );

		$definition                        = Definition::load( $wall );
		$definition['lines'][0]['formula'] = 'length / (height - 8)';
		Definition::store( $wall, $definition );
		$response = $this->cart( $wall, $this->values() );
		$data     = $response->get_data();
		$this->assertSame( 422, $response->get_status() );
		$this->assertSame( 'division_by_zero', $data['data']['code'] );
		$this->assertSame( 1, $data['data']['line'] );
		$first = get_post_meta( $wall, '_perfqty_failure', true );
		$this->assertNotSame( '', $first );
		$this->cart( $wall, $this->values() );
		$this->assertSame( $first, get_post_meta( $wall, '_perfqty_failure', true ) );
		$this->assertCount( 0, WC()->cart->get_cart() );
	}

	public function test_body_cannot_change_products_or_quantities() {
		$p = $this->ids['products'];
		$this->cart(
			$this->ids['calculators']['wall'],
			$this->values(),
			array(
				'product_id' => $p['draft'],
				'quantity'   => 1000,
			)
		);
		$quantities = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			$quantities[ (int) ( $item['variation_id'] ? $item['variation_id'] : $item['product_id'] ) ] = (int) $item['quantity'];
		}
		$this->assertCount( 4, $quantities );
		$this->assertSame( 62, $quantities[ $p['standard'] ] );
		$this->assertArrayNotHasKey( $p['draft'], $quantities );
	}

	public function test_action_fires_once_with_values() {
		$calls = array();
		add_action(
			'perfqty_added_to_cart',
			static function ( $id, $added, $inputs ) use ( &$calls ) {
				$calls[] = array( $id, $added, $inputs );
			},
			10,
			3
		);
		$wall = $this->ids['calculators']['wall'];
		$this->cart( $wall, $this->values() );
		$this->assertCount( 1, $calls );
		$this->assertSame( $wall, $calls[0][0] );
		$this->assertCount( 4, $calls[0][1] );
		$this->assertEquals(
			array(
				'length'   => 40,
				'height'   => 8,
				'openings' => 21,
				'corners'  => 4,
			),
			$calls[0][2]
		);
	}

	public function test_one_cart_load_and_one_add_per_row() {
		WC()->cart = null;
		$loads     = 0;
		add_action(
			'woocommerce_load_cart_from_session',
			static function () use ( &$loads ) {
				++$loads;
			}
		);
		$this->cart( $this->ids['calculators']['wall'], $this->values() );
		$this->assertSame( 1, $loads );
		$this->assertNotNull( WC()->cart );
		WC()->cart->empty_cart();

		$cart = new CountingCart();
		WC()->cart = $cart;
		$this->cart( $this->ids['calculators']['wall'], $this->values() );
		$this->assertSame( 4, $cart->calls );
	}

	/**
	 * Create an order from the cart with HPOS on or off, and read it back.
	 *
	 * @param string $hpos yes or no.
	 * @dataProvider hpos_provider
	 */
	public function test_order_from_the_cart_and_no_order_queries( string $hpos ) {
		update_option( 'woocommerce_custom_orders_table_enabled', $hpos );
		if ( 'yes' === $hpos ) {
			\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class;
			$install = new \Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer();
			$install->create_database_tables();
		}
		global $wpdb;
		$wpdb->queries = array();
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true );
		}
		$this->cart( $this->ids['calculators']['wall'], $this->values() );
		$ours = 0;
		foreach ( (array) $wpdb->queries as $q ) {
			if ( str_contains( $q[2], 'Performant\\QuantityCalculator\\' ) && preg_match( '/wc_orders|shop_order|woocommerce_order_items/', $q[0] ) ) {
				++$ours;
			}
		}
		$this->assertSame( 0, $ours );

		WC()->cart->calculate_totals();
		$order = wc_get_order( WC()->checkout()->create_order( array( 'payment_method' => 'cod' ) ) );
		$this->assertNotFalse( $order );
		$found = array();
		foreach ( $order->get_items() as $item ) {
			$found[] = $item->get_quantity();
		}
		sort( $found );
		$this->assertSame( array( 1, 10, 28, 62 ), $found );
	}

	/**
	 * HPOS on and off.
	 *
	 * @return array<string, array<int, string>>
	 */
	public static function hpos_provider(): array {
		return array(
			'hpos off' => array( 'no' ),
			'hpos on'  => array( 'yes' ),
		);
	}
}
