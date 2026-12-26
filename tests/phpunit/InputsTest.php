<?php
/**
 * The typed values of one request (SPEC §8 F4 step 3, §9, §12).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests;

use Performant\QuantityCalculator\Inputs;
use WP_UnitTestCase;

/**
 * Covers Inputs.
 */
class InputsTest extends WP_UnitTestCase {

	/**
	 * The Wall calculator's inputs (SPEC §12).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function wall_inputs(): array {
		return array(
			array(
				'key'   => 'length',
				'min'   => 1.0,
				'max'   => 1000.0,
				'whole' => false,
			),
			array(
				'key'   => 'height',
				'min'   => 1.0,
				'max'   => 40.0,
				'whole' => false,
			),
			array(
				'key'   => 'openings',
				'min'   => 0.0,
				'max'   => 10000.0,
				'whole' => false,
			),
			array(
				'key'   => 'corners',
				'min'   => 0.0,
				'max'   => 100.0,
				'whole' => true,
			),
		);
	}

	/**
	 * Parse with the Wall calculator's inputs.
	 *
	 * @param array<string, mixed> $typed Request inputs.
	 * @return array<string, mixed>
	 */
	private function wall( array $typed ): array {
		return Inputs::parse( $this->wall_inputs(), $typed );
	}

	/**
	 * Valid typed values are read as floats, in the definition's order.
	 */
	public function test_valid_values_are_read(): void {
		$r = $this->wall(
			array(
				'length'   => '40',
				'height'   => '8',
				'openings' => '21',
				'corners'  => '4',
			)
		);
		$this->assertTrue( $r['ok'] );
		$this->assertSame( array( 'length', 'height', 'openings', 'corners' ), array_keys( $r['values'] ) );
		$this->assertSame( array( 40.0, 8.0, 21.0, 4.0 ), array_values( $r['values'] ) );
		$this->assertIsFloat( $r['values']['length'] );
	}

	/**
	 * A comma is read as the decimal point.
	 */
	public function test_comma_is_a_decimal_point(): void {
		$r = $this->wall(
			array(
				'length'   => '40',
				'height'   => '8',
				'openings' => '21,5',
				'corners'  => '4',
			)
		);
		$this->assertTrue( $r['ok'] );
		$this->assertSame( 21.5, $r['values']['openings'] );
	}

	/**
	 * Values the pattern or length refuses say "Enter a number.".
	 */
	public function test_malformed_numbers_are_refused(): void {
		foreach ( array( '21.5.1', '1e3', '', '1.1234567', '1,000.5', '1234567890123456' ) as $bad ) {
			$r = $this->wall(
				array(
					'length'   => '40',
					'height'   => '8',
					'openings' => $bad,
					'corners'  => '4',
				)
			);
			$this->assertFalse( $r['ok'], $bad );
			$this->assertSame( array( 'openings' => 'Enter a number.' ), $r['errors'], $bad );
		}
	}

	/**
	 * A key the request leaves out says "Enter a number.".
	 */
	public function test_missing_key_is_refused(): void {
		$r = $this->wall(
			array(
				'length'   => '40',
				'height'   => '8',
				'openings' => '21',
			)
		);
		$this->assertFalse( $r['ok'] );
		$this->assertSame( array( 'corners' => 'Enter a number.' ), $r['errors'] );
	}

	/**
	 * Whole fields refuse a fraction.
	 */
	public function test_whole_field_refuses_a_fraction(): void {
		$r = $this->wall(
			array(
				'length'   => '40',
				'height'   => '8',
				'openings' => '21',
				'corners'  => '2.5',
			)
		);
		$this->assertFalse( $r['ok'] );
		$this->assertSame( array( 'corners' => 'Enter a whole number.' ), $r['errors'] );
	}

	/**
	 * Values outside the range name both limits.
	 */
	public function test_out_of_range_names_the_limits(): void {
		$r = $this->wall(
			array(
				'length'   => '0',
				'height'   => '8',
				'openings' => '21',
				'corners'  => '4',
			)
		);
		$this->assertFalse( $r['ok'] );
		$this->assertSame( array( 'length' => 'Enter a number from 1 to 1,000.' ), $r['errors'] );
	}

	/**
	 * A minimum of 0 accepts 0.
	 */
	public function test_zero_is_accepted_where_the_minimum_is_zero(): void {
		$r = $this->wall(
			array(
				'length'   => '40',
				'height'   => '8',
				'openings' => '0',
				'corners'  => '4',
			)
		);
		$this->assertTrue( $r['ok'] );
		$this->assertSame( 0.0, $r['values']['openings'] );
	}

	/**
	 * Keys the definition doesn't have, and the other request fields, change nothing.
	 */
	public function test_extra_keys_are_ignored(): void {
		$base  = array(
			'length'   => '40',
			'height'   => '8',
			'openings' => '21',
			'corners'  => '4',
		);
		$extra = $base + array(
			'product_id' => 99,
			'quantity'   => 1000,
		);
		$this->assertSame( $this->wall( $base ), $this->wall( $extra ) );
	}

	/**
	 * Every failing field gets its own message.
	 */
	public function test_every_failing_field_gets_a_message(): void {
		$r = $this->wall(
			array(
				'length'   => 'abc',
				'height'   => '41',
				'openings' => '21',
				'corners'  => '4',
			)
		);
		$this->assertFalse( $r['ok'] );
		$this->assertSame(
			array(
				'length' => 'Enter a number.',
				'height' => 'Enter a number from 1 to 40.',
			),
			$r['errors']
		);
	}

	/**
	 * Ints and floats are accepted as their string form; other types are refused without a notice.
	 */
	public function test_non_string_values(): void {
		$r = $this->wall(
			array(
				'length'   => 40,
				'height'   => 8.5,
				'openings' => array( 21 ),
				'corners'  => null,
			)
		);
		$this->assertFalse( $r['ok'] );
		$this->assertSame(
			array(
				'openings' => 'Enter a number.',
				'corners'  => 'Enter a number.',
			),
			$r['errors']
		);

		$ok = $this->wall(
			array(
				'length'   => 40,
				'height'   => 8.5,
				'openings' => 21,
				'corners'  => 4,
			)
		);
		$this->assertTrue( $ok['ok'] );
		$this->assertSame( 8.5, $ok['values']['height'] );
	}

	/**
	 * A request with no inputs object at all is refused, with a message per field.
	 */
	public function test_empty_request_refuses_every_field(): void {
		$r = $this->wall( array() );
		$this->assertFalse( $r['ok'] );
		$this->assertSame( array( 'length', 'height', 'openings', 'corners' ), array_keys( $r['errors'] ) );
	}

	/**
	 * A choice input.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function choice_inputs(): array {
		return array(
			array(
				'key'     => 'layout',
				'type'    => 'choice',
				'options' => array(
					array(
						'key'   => 'none',
						'label' => 'None',
						'value' => 0.0,
					),
					array(
						'key'   => 'diagonal',
						'label' => 'Diagonal',
						'value' => 1.15,
					),
				),
			),
		);
	}

	public function test_a_choice_reads_an_option_key() {
		$r = Inputs::parse( $this->choice_inputs(), array( 'layout' => 'none' ) );
		$this->assertTrue( $r['ok'] );
		$this->assertSame( array( 'layout' => 0.0 ), $r['values'] );
		$this->assertSame( array( 'layout' => 'none' ), $r['choices'] );
	}

	public function test_a_choice_refuses_empty_and_unknown_keys() {
		foreach ( array( '', 'nope', '1.15', null ) as $typed ) {
			$r = Inputs::parse( $this->choice_inputs(), array( 'layout' => $typed ) );
			$this->assertFalse( $r['ok'] );
			$this->assertSame( 'Choose an option.', $r['errors']['layout'] );
		}
		$this->assertFalse( Inputs::parse( $this->choice_inputs(), array() )['ok'] );
	}

	/**
	 * A width in feet with one other unit, metres (F11).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function width_inputs(): array {
		return array(
			array(
				'key'   => 'width',
				'unit'  => 'ft',
				'min'   => 1.0,
				'max'   => 100.0,
				'whole' => false,
				'units' => array(
					array(
						'unit'   => 'm',
						'factor' => 3.28084,
					),
				),
			),
			array(
				'key'   => 'plain',
				'unit'  => 'ft',
				'min'   => 0.0,
				'max'   => 10.0,
				'whole' => false,
			),
		);
	}

	/**
	 * Parse the width inputs with a typed width and units.
	 *
	 * @param string               $width Typed width.
	 * @param array<string, mixed> $units Units.
	 * @return array<string, mixed>
	 */
	private function width( string $width, array $units ): array {
		return Inputs::parse(
			$this->width_inputs(),
			array(
				'width' => $width,
				'plain' => '1',
			),
			$units
		);
	}

	public function test_a_bad_unit_is_choose_a_unit() {
		foreach ( array(
			array( 'width' => 2 ),
			array( 'width' => -1 ),
			array( 'width' => '1' ),
			array( 'plain' => 1 ),
			array( 'plain' => 0 ),
		) as $units ) {
			$r = $this->width( '4', $units );
			$this->assertFalse( $r['ok'] );
			$this->assertSame( 'Choose a unit.', array_values( $r['errors'] )[0] );
		}
		$this->assertTrue( $this->width( '4', array( 'nothing' => 5 ) )['ok'] );
	}

	public function test_a_value_in_another_unit_is_converted() {
		$r = $this->width( '4', array( 'width' => 1 ) );
		$this->assertEqualsWithDelta( 13.12336, $r['values']['width'], 1e-9 );
		$this->assertSame( '4 m = 13.1234 ft', $r['notes']['width'] );
	}

	public function test_the_smallest_value_the_range_text_gives_is_accepted() {
		$text = 'Enter a number from 0.3048 to 30.4799.';
		$this->assertSame( $text, $this->width( '0.3047', array( 'width' => 1 ) )['errors']['width'] );
		$this->assertSame( $text, $this->width( '30.48', array( 'width' => 1 ) )['errors']['width'] );
		$this->assertTrue( $this->width( '0.3048', array( 'width' => 1 ) )['ok'] );
		$this->assertTrue( $this->width( '30.4799', array( 'width' => 1 ) )['ok'] );
	}

	public function test_feet_and_inches_note_only_with_an_inches_part() {
		$inputs = array(
			array(
				'key'  => 'length',
				'type' => 'feet_inches',
				'unit' => 'ft',
				'min'  => 1.0,
				'max'  => 100.0,
			),
		);
		$this->assertSame( '10 ft 6 in = 10.5 ft', Inputs::parse( $inputs, array( 'length' => '10\'6"' ) )['notes']['length'] );
		$this->assertArrayNotHasKey( 'length', Inputs::parse( $inputs, array( 'length' => '10.5' ) )['notes'] );
		$this->assertSame( 'Enter a number from 1 to 100.', Inputs::parse( $inputs, array( 'length' => '101' ) )['errors']['length'] );
	}
}
