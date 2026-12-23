<?php
/**
 * Rest: POST /preview (SPEC §8 F1, F4; §9).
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
}
