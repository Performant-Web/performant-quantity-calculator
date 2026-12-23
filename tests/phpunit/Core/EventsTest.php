<?php
/**
 * The C6 event log.
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests\Core;

use Performant\QuantityCalculator\Core\Events;
use WP_UnitTestCase;

/**
 * Covers Events: order, age, cap, text length and autoload.
 */
class EventsTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		Events::clear();
	}

	public function test_recent_is_newest_first(): void {
		Events::record( 'a' );
		Events::failure( 'b', array( 'error' => 'x' ) );
		$recent = Events::recent();
		$this->assertSame( 'b', $recent[0]['type'] );
		$this->assertSame( 'failure', $recent[0]['level'] );
		$this->assertSame( 'a', $recent[1]['type'] );
		$this->assertCount( 1, Events::recent( 1 ) );
	}

	public function test_old_entry_is_dropped_on_next_write(): void {
		update_option(
			Events::OPTION,
			array(
				array(
					'time'    => gmdate( 'Y-m-d H:i:s', time() - 31 * DAY_IN_SECONDS ),
					'level'   => 'info',
					'type'    => 'old',
					'context' => array(),
				),
			),
			false
		);
		Events::record( 'new' );
		$types = array_column( Events::recent(), 'type' );
		$this->assertSame( array( 'new' ), $types );
	}

	public function test_cap_keeps_newest_thousand(): void {
		for ( $i = 1; $i <= 1005; $i++ ) {
			Events::record( 'e', array( 'n' => $i ) );
		}
		$all = Events::recent( 5000 );
		$this->assertCount( 1000, $all );
		$this->assertSame( 1005, $all[0]['context']['n'] );
		$this->assertSame( 6, $all[999]['context']['n'] );
	}

	public function test_long_strings_are_cut_to_200(): void {
		Events::failure( 'db', array( 'error' => str_repeat( 'x', 300 ) ) );
		$this->assertSame( 200, strlen( Events::recent( 1 )[0]['context']['error'] ) );
	}

	public function test_options_do_not_autoload(): void {
		Events::record( 'a' );
		update_option( 'perfqty_jobs', array( 'x' => array() ), false );
		wp_cache_delete( 'alloptions', 'options' );
		$alloptions = wp_load_alloptions( true );
		$this->assertArrayNotHasKey( 'perfqty_events', $alloptions );
		$this->assertArrayNotHasKey( 'perfqty_jobs', $alloptions );
	}
}
