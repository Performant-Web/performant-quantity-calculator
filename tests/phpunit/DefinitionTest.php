<?php
/**
 * The definition's rules, version and storage (SPEC §8 F1, §12).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests;

use Performant\QuantityCalculator\CalculatorType;
use Performant\QuantityCalculator\Definition;
use WC_Helper_Product;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * Covers Definition. Skips without WooCommerce.
 */
class DefinitionTest extends WP_UnitTestCase {

	/**
	 * Simple product id.
	 *
	 * @var int
	 */
	private int $simple;

	/**
	 * Variation id.
	 *
	 * @var int
	 */
	private int $variation;

	/**
	 * Variable product id.
	 *
	 * @var int
	 */
	private int $variable;

	public function set_up(): void {
		parent::set_up();
		if ( ! function_exists( 'wc_get_product' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		$p = new WC_Product_Simple();
		$p->set_name( 'Block' );
		$p->set_status( 'publish' );
		$p->save();
		$this->simple = $p->get_id();

		$v = new WC_Product_Variable();
		$v->set_name( 'Corner' );
		$v->set_status( 'publish' );
		$attr = new \WC_Product_Attribute();
		$attr->set_name( 'Angle' );
		$attr->set_options( array( '90', '45' ) );
		$attr->set_visible( true );
		$attr->set_variation( true );
		$v->set_attributes( array( $attr ) );
		$v->save();
		$var = new WC_Product_Variation();
		$var->set_parent_id( $v->get_id() );
		$var->set_attributes( array( 'angle' => '90' ) );
		$var->set_status( 'publish' );
		$var->save();
		$this->variation = $var->get_id();
		$this->variable  = $v->get_id();
	}

	private function wall(): array {
		$in = fn( $k, $min, $max, $whole = false, $def = null ) => array(
			'key'     => $k,
			'label'   => ucfirst( $k ),
			'unit'    => 'ft',
			'min'     => $min,
			'max'     => $max,
			'whole'   => $whole,
			'default' => $def,
		);
		$ln = fn( $id, $f ) => array(
			'product_id' => $id,
			'formula'    => $f,
		);
		return array(
			'waste'  => 10,
			'inputs' => array( $in( 'length', 1, 1000 ), $in( 'height', 1, 40 ), $in( 'openings', 0, 10000, false, 0 ), $in( 'corners', 0, 100, true, 4 ) ),
			'lines'  => array(
				$ln( $this->simple, '(length * height - openings) / 5.33' ),
				$ln( $this->variation, 'corners * ceil(height / 1.33)' ),
				$ln( $this->simple, 'length * 3 / 20' ) + array( 'multiple' => 10 ),
				$ln( $this->simple, '(length * height - openings) / 750' ) + array( 'waste' => false ),
			),
		);
	}

	private function errors( array $def ): array {
		$r = Definition::check( $def );
		$this->assertFalse( $r['ok'] );
		return $r['errors'];
	}

	public function test_wall_is_valid_and_stored() {
		$r = Definition::check( $this->wall() );
		$this->assertTrue( $r['ok'] );
		$id = self::factory()->post->create( array( 'post_type' => CalculatorType::POST_TYPE ) );
		update_post_meta( $id, CalculatorType::META_DRAFT, 'x' );
		update_post_meta( $id, CalculatorType::META_FAILURE, 'x' );
		Definition::store( $id, $r['definition'] );
		$stored = Definition::load( $id );
		$this->assertCount( 4, $stored['inputs'] );
		$this->assertCount( 4, $stored['lines'] );
		$this->assertSame( 12, strlen( get_post_meta( $id, CalculatorType::META_VERSION, true ) ) );
		$this->assertSame( '', get_post_meta( $id, CalculatorType::META_DRAFT, true ) );
		$this->assertSame( '', get_post_meta( $id, CalculatorType::META_FAILURE, true ) );
	}

	public function test_empty_and_caps() {
		$e = $this->errors( array() );
		$this->assertSame( 'Add at least one input.', $e['inputs'] );
		$this->assertSame( 'Add at least one item.', $e['lines'] );
		$d           = $this->wall();
		$d['inputs'] = array_fill( 0, 13, $d['inputs'][0] );
		$d['lines']  = array_fill( 0, 21, $d['lines'][0] );
		$e           = $this->errors( $d );
		$this->assertSame( 'A calculator can have 12 inputs.', $e['inputs'] );
		$this->assertSame( 'A calculator can have 20 items.', $e['lines'] );
	}

	public function test_keys() {
		$d                     = $this->wall();
		$d['inputs'][0]['key'] = 'Bad';
		$d['inputs'][1]['key'] = 'ceil';
		$d['inputs'][3]['key'] = 'openings';
		$e                     = $this->errors( $d );
		$this->assertSame( 'Use a lower-case letter, then letters, digits or underscores, 20 at most.', $e['inputs.0.key'] );
		$this->assertSame( '"ceil" is a reserved word. Choose another key.', $e['inputs.1.key'] );
		$this->assertSame( 'Two inputs use the key "openings".', $e['inputs.3.key'] );
	}

	public function test_duplicate_key_on_second() {
		$d                     = $this->wall();
		$d['inputs'][1]['key'] = 'length';
		$e                     = $this->errors( $d );
		$this->assertSame( 'Two inputs use the key "length".', $e['inputs.1.key'] );
		$this->assertArrayNotHasKey( 'inputs.0.key', $e );
	}

	public function test_label_range_default_and_limits() {
		$d                         = $this->wall();
		$d['inputs'][0]['label']   = '';
		$d['inputs'][1]['min']     = 40;
		$d['inputs'][2]['default'] = 20000;
		$d['inputs'][3]['default'] = 2.5;
		$d['inputs'][0]['unit']    = str_repeat( 'a', 21 );
		$e                         = $this->errors( $d );
		$this->assertSame( 'Enter a label.', $e['inputs.0.label'] );
		$this->assertSame( 'The smallest value must be less than the largest.', $e['inputs.1.min'] );
		$this->assertSame( 'The default must be between the smallest and largest values.', $e['inputs.2.default'] );
		$this->assertSame( 'The default must be between the smallest and largest values.', $e['inputs.3.default'] );
		$this->assertSame( '20 characters at most.', $e['inputs.0.unit'] );
	}

	public function test_line_rules() {
		$d                         = $this->wall();
		$d['lines'][0]['multiple'] = 0;
		$d['lines'][1]['label']    = str_repeat( 'a', 81 );
		$d['waste']                = 50.5;
		$d['note']                 = str_repeat( 'a', 301 );
		$e                         = $this->errors( $d );
		$this->assertSame( 'Enter a whole number from 1 to 10,000.', $e['lines.0.multiple'] );
		$this->assertSame( '80 characters at most.', $e['lines.1.label'] );
		$this->assertSame( 'Enter a percentage from 0 to 50.', $e['waste'] );
		$this->assertSame( '300 characters at most.', $e['note'] );
		$d          = $this->wall();
		$d['waste'] = '1.234';
		$this->assertSame( 'Enter a percentage from 0 to 50.', $this->errors( $d )['waste'] );
	}

	public function test_products() {
		$refused = 'Choose a simple product or one variation.';
		$draft   = new WC_Product_Simple();
		$draft->set_status( 'draft' );
		$draft->save();
		$group = new \WC_Product_Grouped();
		$group->set_status( 'publish' );
		$group->save();
		$d = $this->wall();
		foreach ( array( $this->variable, $group->get_id(), $draft->get_id(), 0 ) as $i => $id ) {
			$d['lines'][ $i ]['product_id'] = $id;
		}
		$e = $this->errors( $d );
		foreach ( array( 0, 1, 2, 3 ) as $i ) {
			$this->assertSame( $refused, $e[ "lines.$i.product_id" ] );
		}
	}

	public function test_open_attribute() {
		$var = wc_get_product( $this->variation );
		$var->set_attributes( array( 'angle' => '' ) );
		$var->save();
		$d                           = $this->wall();
		$d['lines'][0]['product_id'] = $this->variation;
		$this->assertSame(
			'This variation leaves an attribute open. Choose a variation with every attribute set.',
			$this->errors( $d )['lines.0.product_id']
		);
	}

	public function test_formulas() {
		$keys   = array( 'length', 'height', 'openings', 'corners' );
		$bad    = array(
			array( "system('ls')", 'bad_character' ),
			array( '$x', 'bad_character' ),
			array( 'length ^ 2', 'bad_character' ),
			array( '1e3', 'bad_syntax' ),
		);
		$d      = $this->wall();
		$parsed = array();
		foreach ( $bad as $i => $case ) {
			$d['lines'][ $i ]['formula'] = $case[0];
			$parsed[ $i ]                = \Performant\QuantityCalculator\Formula\Parser::parse( $case[0], $keys );
			$this->assertSame( $case[1], $parsed[ $i ]['code'] );
		}
		$e = $this->errors( $d );
		foreach ( $bad as $i => $case ) {
			$this->assertSame( $parsed[ $i ]['message'], $e[ "lines.$i.formula" ], $case[0] );
		}
		$fresh                        = $this->wall();
		$fresh['lines'][0]['formula'] = 'width * 2';
		$unknown                      = \Performant\QuantityCalculator\Formula\Parser::parse( 'width * 2', $keys );
		$this->assertSame( 'unknown_name', $unknown['code'] );
		$this->assertSame( $unknown['message'], $this->errors( $fresh )['lines.0.formula'] );
	}

	public function test_min_max_bounds() {
		$d                     = $this->wall();
		$d['inputs'][0]['min'] = -1000000001;
		$this->assertSame( 'The smallest value must be less than the largest.', $this->errors( $d )['inputs.0.min'] );
		$d                     = $this->wall();
		$d['inputs'][0]['max'] = 1000000001;
		$this->assertSame( 'The smallest value must be less than the largest.', $this->errors( $d )['inputs.0.min'] );
		$d                     = $this->wall();
		$d['inputs'][0]['min'] = 'abc';
		$this->assertSame( 'The smallest value must be less than the largest.', $this->errors( $d )['inputs.0.min'] );
		$d                     = $this->wall();
		$d['inputs'][0]['min'] = -1000000000;
		$d['inputs'][0]['max'] = 1000000000;
		$this->assertTrue( Definition::check( $d )['ok'] );
	}

	public function test_three_errors() {
		$d                         = $this->wall();
		$d['inputs'][0]['label']   = '';
		$d['lines'][0]['formula']  = '';
		$d['lines'][1]['multiple'] = 0;
		$this->assertCount( 3, $this->errors( $d ) );
	}

	public function test_version() {
		$base                     = Definition::check( $this->wall() )['definition'];
		$v                        = Definition::version( $base['inputs'] );
		$d                        = $this->wall();
		$d['lines'][0]['formula'] = 'length';
		$d['note']                = 'x';
		$d['waste']               = 20;
		$this->assertSame( $v, Definition::version( Definition::check( $d )['definition']['inputs'] ) );
		foreach ( array( 'unit', 'help' ) as $f ) {
			$d                    = $this->wall();
			$d['inputs'][0][ $f ] = 'zz';
			$this->assertNotSame( $v, Definition::version( Definition::check( $d )['definition']['inputs'] ), $f );
		}
		$d           = $this->wall();
		$d['inputs'] = array( $d['inputs'][1], $d['inputs'][0], $d['inputs'][2], $d['inputs'][3] );
		$this->assertNotSame( $v, Definition::version( Definition::check( $d )['definition']['inputs'] ) );
	}

	public function test_defaults_and_sanitising() {
		$d = array(
			'inputs' => array(
				array(
					'key'   => 'a',
					'label' => '<b>Block</b>',
				),
			),
			'lines'  => array(
				array(
					'product_id' => $this->simple,
					'formula'    => 'a',
				),
			),
		);
		$r = Definition::check( $d )['definition'];
		$this->assertSame( 'Block', $r['inputs'][0]['label'] );
		$this->assertSame( 0.0, $r['inputs'][0]['min'] );
		$this->assertSame( 100000.0, $r['inputs'][0]['max'] );
		$this->assertNull( $r['inputs'][0]['default'] );
		$this->assertSame( 1, $r['lines'][0]['multiple'] );
		$this->assertTrue( $r['lines'][0]['waste'] );
		$this->assertSame( 0.0, $r['waste'] );
	}

	public function test_drafts() {
		$id  = self::factory()->post->create( array( 'post_type' => CalculatorType::POST_TYPE ) );
		$def = Definition::check( $this->wall() )['definition'];
		Definition::store( $id, $def );
		$version = get_post_meta( $id, CalculatorType::META_VERSION, true );
		Definition::store_draft( $id, array( 'waste' => 5 ) );
		$this->assertEquals( $def, Definition::load( $id ) );
		$this->assertSame( $version, get_post_meta( $id, CalculatorType::META_VERSION, true ) );
		$this->assertNotSame( '', get_post_meta( $id, CalculatorType::META_DRAFT, true ) );
		Definition::discard_draft( $id );
		$this->assertSame( '', get_post_meta( $id, CalculatorType::META_DRAFT, true ) );
		$this->assertEquals( $def, Definition::load( $id ) );
	}

	/**
	 * One option.
	 *
	 * @param string $key   Key.
	 * @param string $label Label.
	 * @param mixed  $value Value.
	 * @return array<string, mixed>
	 */
	private function opt( string $key, string $label = 'L', mixed $value = 1 ): array {
		return array(
			'key'   => $key,
			'label' => $label,
			'value' => $value,
		);
	}

	/**
	 * Replacement options with no default.
	 *
	 * @param array<int, array<string, mixed>> $options Options.
	 * @return array<string, mixed>
	 */
	private function opts( array $options ): array {
		return array(
			'options' => $options,
			'default' => '',
		);
	}

	/**
	 * A show_if.
	 *
	 * @param string   $input Input key.
	 * @param string[] $is    Option keys.
	 * @return array<string, mixed>
	 */
	private function show( string $input, array $is ): array {
		return array(
			'input' => $input,
			'is'    => $is,
		);
	}

	/**
	 * A wall with a choice input "layout" (input 4) and, when given, a condition on line 0.
	 *
	 * @param array<string, mixed> $choice Replacements for the choice input.
	 * @param array<string, mixed> $show   The show_if of line 0; none when empty.
	 * @return array<string, mixed>
	 */
	private function with_choice( array $choice = array(), array $show = array() ): array {
		$def             = $this->wall();
		$def['inputs'][] = $choice + array(
			'key'     => 'layout',
			'label'   => 'Layout',
			'type'    => 'choice',
			'unit'    => 'ft',
			'min'     => 5,
			'max'     => 6,
			'whole'   => true,
			'options' => array( $this->opt( 'straight', 'Straight' ), $this->opt( 'diagonal', 'Diagonal', '1.15' ) ),
			'default' => 'straight',
		);
		if ( array() !== $show ) {
			$def['lines'][0]['show_if'] = $show;
		}
		return $def;
	}

	public function test_choice_is_normalised_and_drops_number_fields() {
		$r = Definition::check( $this->with_choice( array(), $this->show( 'layout', array( 'diagonal' ) ) ) );
		$this->assertTrue( $r['ok'] );
		$layout = $r['definition']['inputs'][4];
		$this->assertSame( 'choice', $layout['type'] );
		$this->assertSame( 'straight', $layout['default'] );
		foreach ( array( 'min', 'max', 'whole', 'unit' ) as $dropped ) {
			$this->assertArrayNotHasKey( $dropped, $layout );
		}
		$this->assertSame( 1.15, $layout['options'][1]['value'] );
		$this->assertSame( array( 'diagonal' ), $r['definition']['lines'][0]['show_if']['is'] );
		$this->assertArrayNotHasKey( 'show_if', $r['definition']['lines'][1] );
		$this->assertArrayNotHasKey( 'type', $r['definition']['inputs'][0] );
	}

	public function test_choice_error_table() {
		$key_text = 'Use a lower-case letter, then letters, digits or underscores, 20 at most.';
		$many     = array_map( fn( $i ) => $this->opt( 'o' . $i ), range( 1, 21 ) );
		$cases    = array(
			array( array( 'type' => 'bogus' ), 'inputs.4.type', 'Choose a type.' ),
			array( array( 'type' => 'other' ), 'inputs.4.type', 'Choose a type.' ),
			array( array( 'options' => array( $this->opt( 'a' ) ) ), 'inputs.4.options', 'Add at least two options.' ),
			array( $this->opts( $many ), 'inputs.4.options', 'A choice can have 20 options.' ),
			array( array( 'options' => array( $this->opt( 'A B' ), $this->opt( 'b' ) ) ), 'inputs.4.options.0.key', $key_text ),
			array( $this->opts( array( $this->opt( 'a' ), $this->opt( 'a' ) ) ), 'inputs.4.options.1.key', 'Two options use the key "a".' ),
			array( $this->opts( array( $this->opt( 'a', '' ), $this->opt( 'b' ) ) ), 'inputs.4.options.0.label', 'Enter a label.' ),
			array( $this->opts( array( $this->opt( 'a', 'A', 'x' ), $this->opt( 'b' ) ) ), 'inputs.4.options.0.value', 'Enter a number for this option.' ),
			array( $this->opts( array( $this->opt( 'a', 'A', 1e10 ), $this->opt( 'b' ) ) ), 'inputs.4.options.0.value', 'Enter a number for this option.' ),
			array( $this->opts( array( $this->opt( 'a', 'A', '0.1234567' ), $this->opt( 'b' ) ) ), 'inputs.4.options.0.value', 'Enter a number for this option.' ),
			array( array( 'default' => 'nope' ), 'inputs.4.default', 'Choose one of the options as the default.' ),
		);
		foreach ( $cases as $case ) {
			$errors = $this->errors( $this->with_choice( $case[0] ) );
			$this->assertSame( $case[2], $errors[ $case[1] ] ?? null, $case[1] );
		}
		// Reserved words are fine as option keys, and a value of 0 is accepted.
		$ok = Definition::check( $this->with_choice( $this->opts( array( $this->opt( 'pi', 'Pi', 0 ), $this->opt( 'sqrt' ) ) ) ) );
		$this->assertTrue( $ok['ok'] );
	}

	public function test_show_if_error_table() {
		$text = 'Choose a choice input for this condition.';
		foreach ( array( 'length', 'nope' ) as $input ) {
			$e = $this->errors( $this->with_choice( array(), $this->show( $input, array( 'a' ) ) ) );
			$this->assertSame( $text, $e['lines.0.show_if'] );
		}
		foreach ( array( array(), array( 'other' ) ) as $is ) {
			$e = $this->errors( $this->with_choice( array(), $this->show( 'layout', $is ) ) );
			$this->assertSame( "Choose at least one of the input's options.", $e['lines.0.show_if'] );
		}
	}

	public function test_removing_a_named_option_makes_the_save_invalid() {
		$def                         = $this->with_choice( array(), $this->show( 'layout', array( 'diagonal' ) ) );
		$def['inputs'][4]['options'] = array( $this->opt( 'straight' ), $this->opt( 'other' ) );
		$this->assertArrayHasKey( 'lines.0.show_if', $this->errors( $def ) );
	}

	public function test_version_follows_options_not_conditions() {
		$base = Definition::check( $this->with_choice( array(), $this->show( 'layout', array( 'diagonal' ) ) ) )['definition'];
		$cond = Definition::check( $this->with_choice( array(), $this->show( 'layout', array( 'straight' ) ) ) )['definition'];
		$this->assertSame( Definition::version( $base['inputs'] ), Definition::version( $cond['inputs'] ) );

		$more                           = $this->with_choice( array(), $this->show( 'layout', array( 'diagonal' ) ) );
		$more['inputs'][4]['options'][] = $this->opt( 'third', 'Third', 2 );
		$changed                        = Definition::check( $more )['definition'];
		$this->assertNotSame( Definition::version( $base['inputs'] ), Definition::version( $changed['inputs'] ) );
	}

	public function test_a_v01_definition_loads_unchanged() {
		$first  = Definition::check( $this->wall() )['definition'];
		$second = Definition::check( $first )['definition'];
		$this->assertSame( $first, $second );
		$this->assertArrayNotHasKey( 'type', $first['inputs'][0] );
		$this->assertArrayNotHasKey( 'show_if', $first['lines'][0] );
	}

	/**
	 * The Wall with its first input changed.
	 *
	 * @param array<string, mixed> $change Fields to set.
	 * @return array<string, mixed>
	 */
	private function with_first( array $change ): array {
		$def              = $this->wall();
		$def['inputs'][0] = $change + $def['inputs'][0];
		return $def;
	}

	public function test_unit_switch_error_table() {
		$u    = fn( $unit, $factor ) => array(
			'unit'   => $unit,
			'factor' => $factor,
		);
		$name = 'Enter a unit name (20 characters at most) that is different from the others.';
		$fact = 'Enter a factor from 0.000001 to 1,000,000.';
		$rows = array(
			array( array( $u( 'm', 2 ), $u( 'a', 1 ), $u( 'b', 1 ), $u( 'c', 1 ) ), 'inputs.0.units', 'A unit switch can have 3 other units.' ),
			array( array( $u( '', 1 ) ), 'inputs.0.units.0.unit', $name ),
			array( array( $u( str_repeat( 'x', 21 ), 1 ) ), 'inputs.0.units.0.unit', $name ),
			array( array( $u( 'ft', 1 ) ), 'inputs.0.units.0.unit', $name ),
			array( array( $u( 'm', 2 ), $u( 'm', 2 ) ), 'inputs.0.units.1.unit', $name ),
			array( array( $u( 'm', 0 ) ), 'inputs.0.units.0.factor', $fact ),
			array( array( $u( 'm', 1000000.5 ) ), 'inputs.0.units.0.factor', $fact ),
			array( array( $u( 'm', 1.0000001 ) ), 'inputs.0.units.0.factor', $fact ),
		);
		foreach ( $rows as $row ) {
			$e = $this->errors( $this->with_first( array( 'units' => $row[0] ) ) );
			$this->assertSame( $row[2], $e[ $row[1] ] );
		}
		$e = $this->errors(
			$this->with_first(
				array(
					'units' => array( $u( 'm', 2 ) ),
					'whole' => true,
				)
			)
		);
		$this->assertSame( "Whole numbers can't be combined with a unit switch.", $e['inputs.0.whole'] );
		$ok = Definition::check( $this->with_first( array( 'units' => array( $u( 'mm', 0.000001 ), $u( 'km', 1000000 ) ) ) ) );
		$this->assertTrue( $ok['ok'] );
		$this->assertSame( 'mm', $ok['definition']['inputs'][0]['units'][0]['unit'] );
	}

	public function test_feet_and_inches_rules() {
		$feet = array( 'type' => 'feet_inches' );
		$e    = $this->errors( $this->with_first( $feet + array( 'whole' => true ) ) );
		$this->assertSame( "Feet and inches can't be limited to whole numbers.", $e['inputs.0.whole'] );
		$e = $this->errors(
			$this->with_first(
				$feet + array(
					'units' => array(
						array(
							'unit'   => 'm',
							'factor' => 2,
						),
					),
				)
			)
		);
		$this->assertSame( "Feet and inches can't have a unit switch.", $e['inputs.0.units'] );
		$e = $this->errors( $this->with_first( $feet + array( 'min' => -1 ) ) );
		$this->assertSame( 'The smallest value must be 0 or more.', $e['inputs.0.min'] );

		$r = Definition::check( $this->with_first( $feet + array( 'unit' => 'metres' ) ) );
		$this->assertTrue( $r['ok'] );
		$this->assertSame( 'ft', $r['definition']['inputs'][0]['unit'] );
		$this->assertSame( 'feet_inches', $r['definition']['inputs'][0]['type'] );
		$this->assertFalse( $r['definition']['inputs'][0]['whole'] );
	}
}
