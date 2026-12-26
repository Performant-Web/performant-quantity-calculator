<?php
/**
 * The working text (SPEC §8 F2, §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests\Formula;

use Performant\QuantityCalculator\Formula\Parser;
use Performant\QuantityCalculator\Formula\Working;
use WP_UnitTestCase;

/**
 * Covers Formula\Working.
 */
class WorkingTest extends WP_UnitTestCase {

	/**
	 * Write a formula with values.
	 *
	 * @param string $formula Text.
	 * @param array  $values  Values.
	 * @return string
	 */
	private function write( string $formula, array $values ): string {
		$r = Parser::parse( $formula, array_keys( $values ) );
		$this->assertTrue( $r['ok'], $formula );
		return Working::expression( $r['tree'], $values );
	}

	public function test_expressions(): void {
		$v = array(
			'length'   => 40.0,
			'height'   => 8.0,
			'openings' => 21.0,
			'corners'  => 4.0,
		);
		$this->assertSame( '(40 × 8 − 21) ÷ 5.33', $this->write( '(length * height - openings) / 5.33', $v ) );
		$this->assertSame( '4 × ceil(8 ÷ 1.33)', $this->write( 'corners * ceil(height / 1.33)', $v ) );
		$this->assertSame( '40 × 3 ÷ 20', $this->write( 'length * 3 / 20', $v ) );
		$this->assertSame( '(40 × 8 − 21) ÷ 750', $this->write( '(length * height - openings) / 750', $v ) );
	}

	public function test_odd_shapes(): void {
		$v = array( 'length' => 3.0 );
		$this->assertSame( '((3))', $this->write( '((length))', $v ) );
		$this->assertSame( 'min(3, 2)', $this->write( 'min(length, 2)', $v ) );
		$this->assertSame( '−3', $this->write( '-length', $v ) );
		$this->assertSame( '2 − −3', $this->write( '2 - -3', $v ) );
		$this->assertSame( 'pi × 3', $this->write( 'pi * length', $v ) );
	}

	public function test_number(): void {
		$this->assertSame( '3,179', Working::number( 3179.0 ) );
		$this->assertSame( '0.3987', Working::number( 0.39866 ) );
		$this->assertSame( '6.6', Working::number( 6.6 ) );
		$this->assertSame( '3', Working::number( 3.00004 ) );
		$this->assertSame( '−2', Working::number( -2.0 ) );
	}

	public function test_worked_example(): void {
		$this->assertSame(
			'(40 × 8 − 21) ÷ 5.33 = 56.0976; + 10% waste = 61.7073; rounded up to 62',
			Working::text( '(40 × 8 − 21) ÷ 5.33', 56.0976, 10.0, 61.7073, 61.7073, 1, 62 )
		);
		$this->assertSame( '4 × ceil(8 ÷ 1.33) = 28', Working::text( '4 × ceil(8 ÷ 1.33)', 28.0, null, 28.0, 28.0, 1, 28 ) );
		$this->assertSame(
			'40 × 3 ÷ 20 = 6; + 10% waste = 6.6; rounded up to a multiple of 10 = 10',
			Working::text( '40 × 3 ÷ 20', 6.0, 10.0, 6.6, 0.66, 10, 10 )
		);
		$this->assertSame(
			'(40 × 8 − 21) ÷ 750 = 0.3987; rounded up to 1',
			Working::text( '(40 × 8 − 21) ÷ 750', 0.39866, null, 0.39866, 0.39866, 1, 1 )
		);
	}

	public function test_parts_omitted_and_multiple(): void {
		$this->assertSame( 'x = 5', Working::text( 'x', 5.0, null, 5.0, 5.0, 1, 5 ) );
		$this->assertStringEndsWith( '; rounded up to a multiple of 12 = 72', Working::text( 'x', 61.7073, null, 61.7073, 5.14, 12, 72 ) );
	}

	public function test_leading_part_for_a_choice_the_formula_uses() {
		$inputs  = array(
			array(
				'key'     => 'layout',
				'label'   => 'Layout',
				'type'    => 'choice',
				'options' => array(
					array(
						'key'   => 'diagonal',
						'label' => 'Diagonal',
						'value' => 1.15,
					),
				),
			),
			array(
				'key'   => 'length',
				'label' => 'Length',
			),
		);
		$used    = array(
			'type'  => 'op',
			'op'    => '*',
			'left'  => array(
				'type' => 'key',
				'name' => 'length',
			),
			'right' => array(
				'type' => 'key',
				'name' => 'layout',
			),
		);
		$unused  = array(
			'type' => 'key',
			'name' => 'length',
		);
		$choices = array( 'layout' => 'diagonal' );
		$this->assertSame( 'Layout: Diagonal = 1.15; ', Working::leading( $used, $inputs, $choices ) );
		$this->assertSame( '', Working::leading( $unused, $inputs, $choices ) );
	}

	public function test_leading_notes_come_in_input_order() {
		$inputs = array(
			array(
				'key'  => 'length',
				'type' => 'feet_inches',
			),
			array(
				'key'  => 'width',
				'type' => 'number',
			),
		);
		$tree   = array(
			'type'  => 'op',
			'op'    => '*',
			'left'  => array(
				'type' => 'key',
				'name' => 'width',
			),
			'right' => array(
				'type' => 'key',
				'name' => 'length',
			),
		);
		$notes  = array(
			'length' => '10 ft 6 in = 10.5 ft',
			'width'  => '4 m = 13.1234 ft',
		);
		$this->assertSame( '10 ft 6 in = 10.5 ft; 4 m = 13.1234 ft; ', Working::leading( $tree, $inputs, array(), $notes ) );
	}

	/**
	 * Two used choices appear in input order (B before A), not in the order the formula names them (A before B).
	 */
	public function test_leading_two_used_choices_come_in_input_order() {
		$inputs  = array(
			array(
				'key'     => 'b_choice',
				'label'   => 'Second',
				'type'    => 'choice',
				'options' => array(
					array(
						'key'   => 'x',
						'label' => 'Ex',
						'value' => 2.0,
					),
				),
			),
			array(
				'key'     => 'a_choice',
				'label'   => 'First',
				'type'    => 'choice',
				'options' => array(
					array(
						'key'   => 'y',
						'label' => 'Why',
						'value' => 0.5,
					),
				),
			),
		);
		$tree    = array(
			'type'  => 'op',
			'op'    => '*',
			'left'  => array(
				'type' => 'key',
				'name' => 'a_choice',
			),
			'right' => array(
				'type' => 'key',
				'name' => 'b_choice',
			),
		);
		$choices = array(
			'a_choice' => 'y',
			'b_choice' => 'x',
		);
		$this->assertSame( 'Second: Ex = 2; First: Why = 0.5; ', Working::leading( $tree, $inputs, $choices ) );
	}
}
