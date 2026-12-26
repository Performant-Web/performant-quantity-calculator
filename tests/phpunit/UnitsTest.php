<?php
/**
 * Other units and feet and inches (SPEC §8 F11, §12).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests;

use Performant\QuantityCalculator\Inputs;
use Performant\QuantityCalculator\Units;
use WP_UnitTestCase;

/**
 * Covers Units with tests/fixtures/units.json.
 */
class UnitsTest extends WP_UnitTestCase {

	/**
	 * The vectors file.
	 *
	 * @return array<string, mixed>
	 */
	private function vectors(): array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local fixture.
		$data = json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/units.json' ), true );
		$this->assertIsArray( $data );
		return $data;
	}

	public function test_every_feet_and_inches_row() {
		$input = array(
			'key'  => 'length',
			'type' => 'feet_inches',
			'unit' => 'ft',
			'min'  => 0.0,
			'max'  => 1000.0,
		);
		foreach ( $this->vectors()['feet_inches'] as $row ) {
			$r = Inputs::parse( array( $input ), array( 'length' => $row['text'] ) );
			if ( isset( $row['error'] ) ) {
				$this->assertFalse( $r['ok'], $row['text'] );
				$this->assertSame( $row['error'], $r['errors']['length'], $row['text'] );
			} else {
				$this->assertTrue( $r['ok'], $row['text'] );
				$this->assertEqualsWithDelta( $row['value'], $r['values']['length'], 1e-9, $row['text'] );
			}
		}
	}

	public function test_conversions() {
		foreach ( $this->vectors()['conversions'] as $row ) {
			$this->assertEqualsWithDelta( $row['value'], Units::convert( $row['typed'], $row['factor'] ), 1e-9 );
		}
	}

	public function test_equal_forms_are_equal() {
		$values = array();
		foreach ( array( '10\'6"', '10 ft 6.0 in', '10.5' ) as $text ) {
			$values[] = Units::feet_inches( $text )['value'];
		}
		$this->assertSame( array( 10.5, 10.5, 10.5 ), $values );
	}

	public function test_limits_round_inward() {
		list( $min, $max ) = Units::limits( 1.0, 100.0, 3.28084 );
		$this->assertSame( 0.3048, $min );
		$this->assertSame( 30.4799, $max );
		$this->assertGreaterThanOrEqual( 1.0, $min * 3.28084 );
		$this->assertLessThanOrEqual( 100.0, $max * 3.28084 );
	}
}
