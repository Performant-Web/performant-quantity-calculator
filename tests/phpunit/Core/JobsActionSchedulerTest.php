<?php
/**
 * The C5 job runner, Action Scheduler path.
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests\Core;

use Performant\QuantityCalculator\Core\Jobs;
use WP_UnitTestCase;

/**
 * Recording stubs stand in for Action Scheduler; run in a separate process so they can be defined.
 */
class JobsActionSchedulerTest extends WP_UnitTestCase {

	/**
	 * An unfinished run queues one Action Scheduler action and no WP-Cron event.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_follow_up_goes_to_action_scheduler(): void {
		$stubbed = ! function_exists( 'as_schedule_single_action' );
		if ( $stubbed ) {
			$GLOBALS['perfqty_as_calls'] = array();
			require __DIR__ . '/../Doubles/action-scheduler-stubs.php';
		}

		Jobs::register(
			'count',
			array(
				'batch'      => 2,
				'time_limit' => 10,
				'callback'   => static fn(): array => array( 'done' => false ),
			)
		);
		Jobs::run( 'count' );

		$this->assertSame( 'action-scheduler', Jobs::runner() );
		$this->assertFalse( wp_next_scheduled( 'perfqty_job_count', array( 'continue' ) ) );
		if ( $stubbed ) {
			$this->assertCount( 1, $GLOBALS['perfqty_as_calls'] );
			$call = $GLOBALS['perfqty_as_calls'][0];
			$this->assertSame( 'perfqty_job_count', $call['hook'] );
			$this->assertSame( array( 'continue' ), $call['args'] );
			$this->assertSame( 'perfqty', $call['group'] );
			return;
		}
		$this->assertTrue( as_has_scheduled_action( 'perfqty_job_count', array( 'continue' ), 'perfqty' ) );
		Jobs::cancel_all( 'count' );
	}
}
