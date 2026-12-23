<?php
/**
 * The WP-CLI commands' results and exit codes (SPEC §8 F7).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests;

use Performant\QuantityCalculator\CalculatorType;
use Performant\QuantityCalculator\Cli;
use Performant\QuantityCalculator\Core\Events;
use Performant\QuantityCalculator\Core\Jobs as Runner;
use Performant\QuantityCalculator\Lifecycle;
use Performant\QuantityCalculator\Tests\Fixtures\CalculatorsFixture;
use WP_UnitTestCase;

/**
 * Covers Cli's result methods; the printing is WP-CLI's.
 */
class CliTest extends WP_UnitTestCase {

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
		add_filter( 'perfqty_use_action_scheduler', '__return_false' );
		Events::clear();
		Runner::cancel_all( 'check' );
		delete_option( 'perfqty_state' );
		$this->ids = CalculatorsFixture::create();
		Runner::cancel_all( 'check' );
	}

	private function wall_args( array $replace = array() ): array {
		$values = array_merge(
			array(
				'length'   => '40',
				'height'   => '8',
				'openings' => '21',
				'corners'  => '4',
			),
			$replace
		);
		$args   = array( $this->ids['calculators']['wall'] );
		foreach ( $values as $key => $value ) {
			if ( null !== $value ) {
				$args[] = $key . '=' . $value;
			}
		}
		return $args;
	}

	public function test_the_wall_example_prints_with_its_working() {
		$result = ( new Cli() )->calc_result( $this->wall_args(), array() );
		$this->assertSame( 0, $result['code'] );
		$this->assertSame( array( 62, 28, 10, 1 ), array_column( $result['items'], 'quantity' ) );
		foreach ( $result['items'] as $item ) {
			$this->assertNotSame( '', $item['working'] );
		}
		$this->assertSame( array( 'line', 'label', 'quantity', 'state', 'working' ), array_keys( $result['items'][0] ) );
	}

	public function test_refused_values_exit_2() {
		$cli = new Cli();
		$this->assertSame( 2, $cli->calc_result( $this->wall_args( array( 'height' => 'abc' ) ), array() )['code'] );
		$missing = $cli->calc_result( $this->wall_args( array( 'corners' => null ) ), array() );
		$this->assertSame( 2, $missing['code'] );
		$this->assertStringContainsString( 'Missing value for corners.', $missing['message'] );
		$this->assertSame( 2, $cli->calc_result( array_merge( $this->wall_args(), array( 'colour=red' ) ), array() )['code'] );
		$this->assertSame( 2, $cli->calc_result( array_merge( $this->wall_args(), array( 'colour' ) ), array() )['code'] );
		$this->assertSame( 2, $cli->calc_result( array( $this->ids['calculators']['draft'], 'length=1' ), array() )['code'] );
		$this->assertSame( 2, $cli->calc_result( $this->wall_args(), array( 'format' => 'xml' ) )['code'] );
	}

	public function test_a_failing_formula_exits_1_and_records_nothing() {
		$id         = $this->ids['calculators']['wall'];
		$definition = json_decode( (string) get_post_meta( $id, CalculatorType::META_DEFINITION, true ), true );

		$definition['lines'][0]['formula'] = 'length / (height - 8)';
		update_post_meta( $id, CalculatorType::META_DEFINITION, wp_slash( (string) wp_json_encode( $definition ) ) );
		$result = ( new Cli() )->calc_result( $this->wall_args(), array() );
		$this->assertSame( 1, $result['code'] );
		$this->assertStringContainsString( 'In line 1.', $result['message'] );
		$this->assertSame( '', (string) get_post_meta( $id, CalculatorType::META_FAILURE, true ) );
	}

	public function test_no_rows_is_exit_0_with_a_message() {
		$id         = $this->ids['calculators']['wall'];
		$definition = json_decode( (string) get_post_meta( $id, CalculatorType::META_DEFINITION, true ), true );

		$definition['lines'] = array( $definition['lines'][1] );
		update_post_meta( $id, CalculatorType::META_DEFINITION, wp_slash( (string) wp_json_encode( $definition ) ) );
		$result = ( new Cli() )->calc_result( $this->wall_args( array( 'corners' => '0' ) ), array() );
		$this->assertSame( 0, $result['code'] );
		$this->assertSame( array(), $result['items'] );
		$this->assertSame( 'Nothing is needed for these measurements.', $result['message'] );
	}

	public function test_calc_does_not_load_the_cart() {
		$loads = 0;
		$probe = static function () use ( &$loads ) {
			++$loads;
		};
		add_action( 'woocommerce_load_cart_from_session', $probe );
		$before = WC()->cart;
		( new Cli() )->calc_result( $this->wall_args(), array() );
		remove_action( 'woocommerce_load_cart_from_session', $probe );
		$this->assertSame( 0, $loads );
		$this->assertSame( $before, WC()->cart );
	}

	public function test_list_has_the_columns_and_states() {
		$c = $this->ids['calculators'];
		update_post_meta( $c['states'], CalculatorType::META_DRAFT, '{}' );
		$result = ( new Cli() )->list_result();
		$this->assertSame( 0, $result['code'] );
		$by_id = array_column( $result['items'], null, 'id' );
		$this->assertSame( 'live', $by_id[ $c['wall'] ]['status'] );
		$this->assertSame( 'changes', $by_id[ $c['states'] ]['status'] );
		$this->assertSame( 'draft', $by_id[ $c['draft'] ]['status'] );
		$this->assertSame( array( 'id', 'name', 'status', 'inputs', 'lines', 'problems', 'checked' ), array_keys( $by_id[ $c['wall'] ] ) );
		$this->assertSame( 4, $by_id[ $c['wall'] ]['inputs'] );
		$this->assertSame( 4, $by_id[ $c['wall'] ]['lines'] );
	}

	public function test_check_reports_a_trashed_product() {
		wp_trash_post( $this->ids['products']['adhesive'] );
		Runner::cancel_all( 'check' );
		$result = ( new Cli() )->check_result();
		$this->assertSame( 0, $result['code'] );
		$wall = array_values( array_filter( $result['items'], fn( $i ) => $i['calculator'] === $this->ids['calculators']['wall'] ) );
		$this->assertCount( 1, $wall );
		$this->assertSame( 4, $wall[0]['line'] );
		$this->assertSame( 'unavailable', $wall[0]['code'] );
	}

	public function test_check_refuses_while_one_is_running() {
		Runner::start( 'check' );
		$result = ( new Cli() )->check_result();
		$this->assertSame( 1, $result['code'] );
		$this->assertSame( 'A check is already running.', $result['message'] );
	}

	public function test_check_stops_on_a_database_error() {
		global $wpdb;
		$filter = static function ( $query ) {
			return str_contains( $query, '_perfqty_checked' ) && str_starts_with( ltrim( $query ), 'INSERT' ) ? 'INSERT INTO nowhere_at_all (x) VALUES (1)' : $query;
		};
		$wpdb->suppress_errors( true );
		add_filter( 'query', $filter );
		$result = ( new Cli() )->check_result();
		remove_filter( 'query', $filter );
		$wpdb->suppress_errors( false );
		$this->assertSame( 1, $result['code'] );
		$this->assertStringStartsWith( 'The product check stopped:', $result['message'] );
	}

	/**
	 * Multisite: the first command sets up the site.
	 *
	 * @group multisite
	 */
	public function test_the_first_command_sets_the_version_and_schedules_the_check() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		delete_option( Lifecycle::OPTION_VERSION );
		Runner::cancel_all( 'check' );
		( new Cli() )->list_result();
		$this->assertNotFalse( get_option( Lifecycle::OPTION_VERSION ) );
		$this->assertNotFalse( wp_next_scheduled( 'perfqty_job_check' ) );
	}
}
