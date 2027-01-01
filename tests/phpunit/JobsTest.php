<?php
/**
 * The product check job and its scheduling rules (SPEC §8 F6).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests;

use Performant\QuantityCalculator\CalculatorType;
use Performant\QuantityCalculator\Core\Events;
use Performant\QuantityCalculator\Core\Jobs as Runner;
use Performant\QuantityCalculator\Jobs;
use Performant\QuantityCalculator\Problems;
use Performant\QuantityCalculator\Tests\Fixtures\CalculatorsFixture;
use Performant\QuantityCalculator\Tests\Fixtures\CalculatorsV02Fixture;
use WP_UnitTestCase;

/**
 * Covers Jobs, on the WP-Cron path.
 */
class JobsTest extends WP_UnitTestCase {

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

	public function test_daily_schedule_follows_a_live_calculator() {
		$c = $this->ids['calculators'];
		Jobs::sync();
		$this->assertNotFalse( wp_next_scheduled( 'perfqty_job_check' ) );
		wp_trash_post( $c['wall'] );
		wp_trash_post( $c['states'] );
		$this->assertFalse( wp_next_scheduled( 'perfqty_job_check' ) );
		wp_untrash_post( $c['wall'] );
		wp_update_post(
			array(
				'ID'          => $c['wall'],
				'post_status' => 'publish',
			)
		);
		$this->assertNotFalse( wp_next_scheduled( 'perfqty_job_check' ) );
		$daily = array_filter(
			array_merge( ...array_values( _get_cron_array() ) ),
			static fn( $events, $hook ) => 'perfqty_job_check' === $hook,
			ARRAY_FILTER_USE_BOTH
		);
		$this->assertCount( 1, $daily );
		$this->assertCount( 1, reset( $daily ) );
	}

	public function test_check_runs_to_the_end_and_records_it() {
		$wall = $this->ids['calculators']['wall'];
		wp_trash_post( $this->ids['products']['adhesive'] );
		Runner::cancel_all( 'check' );
		$this->assertTrue( Jobs::check_now() );
		$this->assertFalse( Jobs::check_now() );
		Runner::run( 'check' );
		$this->assertSame(
			array(
				array(
					'line' => 4,
					'code' => 'unavailable',
				),
			),
			Problems::get( $wall )
		);
		$state = Jobs::last_run();
		$this->assertSame( 'finished', $state['result'] );
		$this->assertSame( 2, $state['checked'] );
		$this->assertSame( 1, $state['problems'] );
		$this->assertSame( '', $state['error'] );
		$events = array_values( array_filter( Events::recent(), static fn( $e ) => 'check_finished' === $e['type'] ) );
		$this->assertCount( 1, $events );
		$this->assertSame( 2, (int) $events[0]['context']['checked'] );
		$this->assertSame( 1, (int) $events[0]['context']['problems'] );
	}

	public function test_batches_of_ten() {
		add_filter( 'perfqty_max_calculators', static fn() => 100 );
		$source = $this->ids['calculators']['wall'];
		for ( $i = 0; $i < 21; $i++ ) {
			$id = self::factory()->post->create(
				array(
					'post_type'   => CalculatorType::POST_TYPE,
					'post_status' => 'draft',
				)
			);
			update_post_meta( $id, CalculatorType::META_DEFINITION, wp_slash( (string) get_post_meta( $source, CalculatorType::META_DEFINITION, true ) ) );
			wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => 'publish',
				)
			);
		}
		$this->assertCount( 23, CalculatorType::live_ids() );
		Runner::cancel_all( 'check' );
		Runner::run( 'check' );
		$progress = Jobs::progress();
		$this->assertSame( 10, $progress['checked'] );
		$this->assertSame( 23, $progress['total'] );
		Runner::run( 'check' );
		Runner::run( 'check' );
		$this->assertSame( 0, Jobs::progress()['total'] );
		$this->assertSame( 23, Jobs::last_run()['checked'] );
	}

	public function test_a_batch_checks_each_lines_sample_in_the_same_batch() {
		$floor  = CalculatorsV02Fixture::floor();
		$source = (string) get_post_meta( $floor['calculator'], CalculatorType::META_DEFINITION, true );
		$copies = array();
		for ( $i = 0; $i < 10; $i++ ) {
			$id = self::factory()->post->create(
				array(
					'post_type'   => CalculatorType::POST_TYPE,
					'post_status' => 'draft',
				)
			);
			update_post_meta( $id, CalculatorType::META_DEFINITION, wp_slash( $source ) );
			wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => 'publish',
				)
			);
			$copies[] = $id;
		}
		// A batch takes live calculators by ID, so the fixture's own calculators would use the slots first.
		foreach ( CalculatorType::live_ids() as $id ) {
			if ( ! in_array( $id, $copies, true ) ) {
				wp_trash_post( $id );
			}
		}
		$this->assertCount( 10, CalculatorType::live_ids() );
		wp_trash_post( $floor['products']['tile_sample'] );
		Runner::cancel_all( 'check' );
		Runner::run( 'check' );
		$this->assertSame( 10, Jobs::last_run()['checked'] );
		$sample = array(
			'line' => 1,
			'code' => 'unavailable',
			'part' => 'sample',
		);
		foreach ( $copies as $id ) {
			$this->assertContains( $sample, Problems::get( $id ), "Calculator $id did not check its sample in the batch." );
		}
	}

	public function test_a_database_error_stops_the_run() {
		$filter = static function ( $query ) {
			return str_contains( $query, '_perfqty_checked' ) && str_starts_with( ltrim( $query ), 'INSERT' ) ? 'INSERT INTO nowhere_at_all (x) VALUES (1)' : $query;
		};
		global $wpdb;
		$wpdb->suppress_errors( true );
		add_filter( 'query', $filter );
		Runner::run( 'check' );
		remove_filter( 'query', $filter );
		$wpdb->suppress_errors( false );
		$state = Jobs::last_run();
		$this->assertSame( 'stopped', $state['result'] );
		$this->assertNotSame( '', $state['error'] );
		$failures = array_filter( Events::recent(), static fn( $e ) => 'check_stopped' === $e['type'] );
		$this->assertCount( 1, $failures );
		$this->assertFalse( wp_next_scheduled( 'perfqty_job_check', array( 'continue' ) ) );
	}

	public function test_trashing_a_product_queues_one_run() {
		wp_trash_post( $this->ids['products']['adhesive'] );
		$next = wp_next_scheduled( 'perfqty_job_check', array( 'continue' ) );
		$this->assertGreaterThanOrEqual( time() + 55, $next );
		$this->assertLessThanOrEqual( time() + 65, $next );
		wp_trash_post( $this->ids['products']['lintel'] );
		$this->assertSame( $next, wp_next_scheduled( 'perfqty_job_check', array( 'continue' ) ) );
	}

	public function test_deleting_a_variation_queues_a_run() {
		$variation = self::factory()->post->create(
			array(
				'post_type'   => 'product_variation',
				'post_parent' => $this->ids['products']['adhesive'],
			)
		);
		Runner::cancel_all( 'check' );
		wp_delete_post( $variation, true );
		$this->assertNotFalse( wp_next_scheduled( 'perfqty_job_check', array( 'continue' ) ) );
	}

	public function test_no_run_when_nothing_is_live() {
		wp_trash_post( $this->ids['calculators']['wall'] );
		wp_trash_post( $this->ids['calculators']['states'] );
		Runner::cancel_all( 'check' );
		wp_trash_post( $this->ids['products']['adhesive'] );
		$this->assertFalse( wp_next_scheduled( 'perfqty_job_check', array( 'continue' ) ) );
	}

	public function test_saving_an_ordinary_post_makes_no_query_of_ours() {
		$ours  = 0;
		$count = static function ( $query ) use ( &$ours ) {
			$trace = wp_debug_backtrace_summary( null, 0, false ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			foreach ( $trace as $frame ) {
				if ( str_contains( (string) $frame, 'Performant\\QuantityCalculator\\' ) && ! str_contains( (string) $frame, 'Tests' ) ) {
					++$ours;
					break;
				}
			}
			return $query;
		};
		add_filter( 'query', $count );
		$id = self::factory()->post->create( array( 'post_type' => 'post' ) );
		wp_trash_post( $id );
		remove_filter( 'query', $count );
		$this->assertSame( 0, $ours );
	}
}
