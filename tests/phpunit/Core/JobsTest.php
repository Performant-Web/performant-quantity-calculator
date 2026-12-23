<?php
/**
 * The C5 job runner, WP-Cron path.
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests\Core;

use Performant\QuantityCalculator\Core\Events;
use Performant\QuantityCalculator\Core\Jobs;
use WP_UnitTestCase;

/**
 * Covers Jobs. WooCommerce may load Action Scheduler here, so a filter forces the WP-Cron path.
 */
class JobsTest extends WP_UnitTestCase {

	/**
	 * Items handled.
	 *
	 * @var int
	 */
	private int $handled = 0;

	/**
	 * Whether the callback throws.
	 *
	 * @var bool
	 */
	private bool $throw = false;

	/**
	 * Callback calls.
	 *
	 * @var int
	 */
	private int $calls = 0;

	public function set_up(): void {
		parent::set_up();
		add_filter( 'perfqty_use_action_scheduler', '__return_false' );
		Events::clear();
		Jobs::cancel_all( 'count' );
		Jobs::register(
			'count',
			array(
				'batch'      => 2,
				'time_limit' => 10,
				'callback'   => fn( array $progress, int $batch ): array => $this->step( $progress, $batch ),
			)
		);
	}

	public function tear_down(): void {
		Jobs::cancel_all( 'count' );
		remove_all_actions( 'perfqty_job_count' );
		parent::tear_down();
	}

	private function step( array $progress, int $batch ): array {
		++$this->calls;
		if ( $this->throw ) {
			throw new \RuntimeException( 'boom' );
		}
		$offset         = (int) ( $progress['offset'] ?? 0 );
		$this->handled += min( $batch, 5 - $offset );
		$offset        += $batch;
		return array(
			'offset' => $offset,
			'done'   => $offset >= 5,
		);
	}

	private function set_lock( int $age ): void {
		update_option(
			'perfqty_jobs',
			array(
				'count' => array(
					'progress' => array(),
					'lock'     => time() - $age,
					'waiting'  => false,
				),
			),
			false
		);
	}

	public function test_batches_follow_up_until_done(): void {
		Jobs::run( 'count' );
		$this->assertNotFalse( wp_next_scheduled( 'perfqty_job_count', array( 'continue' ) ) );
		$this->assertSame( 2, Jobs::status( 'count' )['progress']['offset'] );
		wp_clear_scheduled_hook( 'perfqty_job_count', array( 'continue' ) );
		Jobs::run( 'count' );
		wp_clear_scheduled_hook( 'perfqty_job_count', array( 'continue' ) );
		Jobs::run( 'count' );
		$this->assertSame( 5, $this->handled );
		$this->assertSame( array(), get_option( 'perfqty_jobs' )['count']['progress'] );
		$this->assertFalse( wp_next_scheduled( 'perfqty_job_count', array( 'continue' ) ) );
	}

	public function test_daily_schedule_and_cancel(): void {
		Jobs::schedule_daily( 'count' );
		Jobs::schedule_daily( 'count' );
		$found = 0;
		foreach ( _get_cron_array() as $events ) {
			if ( isset( $events['perfqty_job_count'] ) ) {
				$found += count( $events['perfqty_job_count'] );
			}
		}
		$this->assertSame( 1, $found );
		$this->assertGreaterThan( 0, Jobs::next_run( 'count' ) );
		Jobs::unschedule_daily( 'count' );
		$this->assertSame( 0, Jobs::next_run( 'count' ) );

		Jobs::schedule_daily( 'count' );
		Jobs::run( 'count' );
		Jobs::cancel_all( 'count' );
		$this->assertSame( 0, Jobs::next_run( 'count' ) );
		$this->assertFalse( wp_next_scheduled( 'perfqty_job_count', array( 'continue' ) ) );
		$this->assertFalse( get_option( 'perfqty_jobs' ) );
	}

	public function test_start_lock_and_status(): void {
		$this->assertTrue( Jobs::start( 'count' ) );
		$this->assertFalse( Jobs::start( 'count', 60 ) );
		$this->assertTrue( Jobs::status( 'count' )['waiting'] );
		Jobs::cancel_all( 'count' );

		$this->set_lock( 1 );
		$this->assertTrue( Jobs::status( 'count' )['running'] );
		Jobs::run( 'count' );
		$this->assertSame( 0, $this->calls );

		$this->set_lock( 31 );
		$this->assertFalse( Jobs::status( 'count' )['running'] );
		Jobs::run( 'count' );
		$this->assertSame( 1, $this->calls );
	}

	public function test_run_to_end_and_failure(): void {
		Jobs::run_to_end( 'count' );
		$this->assertSame( 5, $this->handled );
		$this->assertFalse( wp_next_scheduled( 'perfqty_job_count', array( 'continue' ) ) );

		$this->throw = true;
		Jobs::run( 'count' );
		$recent = Events::recent();
		$this->assertCount( 1, $recent );
		$this->assertSame( 'job_failed', $recent[0]['type'] );
		$this->assertSame( 'count', $recent[0]['context']['job'] );
		$this->assertFalse( Jobs::status( 'count' )['running'] );
		$this->assertFalse( wp_next_scheduled( 'perfqty_job_count', array( 'continue' ) ) );
	}
}
