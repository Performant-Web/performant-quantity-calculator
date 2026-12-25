<?php
/**
 * Conditions: whether a line is shown (SPEC §8 F10).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests;

use Performant\QuantityCalculator\Conditions;
use PHPUnit\Framework\TestCase;

/**
 * Covers Conditions.
 */
class ConditionsTest extends TestCase {

	public function test_a_line_without_a_condition_is_shown() {
		$this->assertTrue( Conditions::shown( array( 'formula' => '1' ), array() ) );
		$this->assertTrue( Conditions::shown( array( 'show_if' => array() ), array() ) );
	}

	public function test_a_line_is_shown_only_for_its_answers() {
		$line = array(
			'show_if' => array(
				'input' => 'layout',
				'is'    => array( 'diagonal', 'herringbone' ),
			),
		);
		$this->assertTrue( Conditions::shown( $line, array( 'layout' => 'diagonal' ) ) );
		$this->assertTrue( Conditions::shown( $line, array( 'layout' => 'herringbone' ) ) );
		$this->assertFalse( Conditions::shown( $line, array( 'layout' => 'straight' ) ) );
		$this->assertFalse( Conditions::shown( $line, array() ) );
	}
}
