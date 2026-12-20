<?php
/**
 * The formula parser (SPEC §8 F2).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests\Formula;

use Performant\QuantityCalculator\Formula\Parser;
use WP_UnitTestCase;

/**
 * Covers Formula\Parser.
 */
class ParserTest extends WP_UnitTestCase {

	private const PARSE_SLUGS = array( 'empty', 'too_long', 'bad_character', 'bad_syntax', 'too_deep', 'wrong_count', 'unknown_name' );

	/**
	 * The vectors file's rows.
	 *
	 * @return array<string, array>
	 */
	public function vectors(): array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$rows = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/fixtures/formulas.json' ), true );
		$out  = array();
		foreach ( $rows as $i => $row ) {
			$out[ $i . ': ' . $row['note'] ] = array( $row );
		}
		return $out;
	}

	/**
	 * Each vector row parses or gives its slug.
	 *
	 * @dataProvider vectors
	 * @param array $row Vector.
	 */
	public function test_vectors( array $row ): void {
		$r = Parser::parse( $row['formula'], array_keys( $row['inputs'] ) );
		if ( in_array( $row['error'], self::PARSE_SLUGS, true ) ) {
			$this->assertFalse( $r['ok'], $row['formula'] );
			$this->assertSame( $row['error'], $r['code'], $row['formula'] );
		} else {
			$this->assertTrue( $r['ok'], $row['formula'] . ' ' . ( $r['message'] ?? '' ) );
		}
	}

	private function code( string $formula, array $keys = array() ): string {
		$r = Parser::parse( $formula, $keys );
		return $r['ok'] ? 'ok' : $r['code'];
	}

	public function test_bad_character_positions(): void {
		$r = Parser::parse( "system('ls')", array() );
		$this->assertSame( 'bad_character', $r['code'] );
		$this->assertSame( 8, $r['position'] );
		$this->assertStringContainsString( "'", $r['message'] );
		$this->assertSame( 1, Parser::parse( '$x', array( 'x' ) )['position'] );
		$this->assertSame( 8, Parser::parse( 'length ^ 2', array( 'length' ) )['position'] );
	}

	public function test_named_errors(): void {
		foreach ( array( '1e3', '--2', '+2', '5.', 'ceil', '(1 + 2', str_repeat( '1', 16 ) ) as $f ) {
			$this->assertSame( 'bad_syntax', $this->code( $f ), $f );
		}
		$this->assertSame( 'unknown_name', $this->code( 'width * 2', array( 'length', 'height' ) ) );
		$this->assertSame( 'unknown_name', $this->code( 'foo(2)' ) );
		$this->assertSame( 'too_deep', $this->code( str_repeat( '(', 21 ) . '1' . str_repeat( ')', 21 ) ) );
		$this->assertSame( 'too_long', $this->code( str_repeat( '1', 501 ) ) );
		$this->assertSame( 'empty', $this->code( '   ' ) );
	}

	public function test_wrong_count_messages(): void {
		$this->assertStringContainsString( '2 to 10', Parser::parse( 'min(1)', array() )['message'] );
		$this->assertStringContainsString( '1 value', Parser::parse( 'ceil(1, 2)', array() )['message'] );
	}

	public function test_tree_keeps_brackets(): void {
		$r = Parser::parse( '(length * height - openings) / 5.33', array( 'length', 'height', 'openings' ) );
		$this->assertSame( 'op', $r['tree']['type'] );
		$this->assertSame( '/', $r['tree']['op'] );
		$this->assertSame( 'group', $r['tree']['left']['type'] );
		$r = Parser::parse( '((length))', array( 'length' ) );
		$this->assertSame( 'group', $r['tree']['type'] );
		$this->assertSame( 'group', $r['tree']['inner']['type'] );
		$this->assertSame( 'key', $r['tree']['inner']['inner']['type'] );
	}

	public function test_character_error_beats_earlier_syntax_error(): void {
		$this->assertSame( 'bad_character', $this->code( '1 + * 2 $' ) );
	}

	public function test_too_deep_position_is_the_21st_bracket(): void {
		$r = Parser::parse( str_repeat( '(', 21 ) . '1' . str_repeat( ')', 21 ), array() );
		$this->assertSame( 'too_deep', $r['code'] );
		$this->assertSame( 21, $r['position'] );
	}

	public function test_too_deep_position_counts_a_call_bracket(): void {
		$r = Parser::parse( 'ceil(' . str_repeat( '(', 20 ) . '1' . str_repeat( ')', 21 ), array() );
		$this->assertSame( 'too_deep', $r['code'] );
		$this->assertSame( 25, $r['position'] );
	}

	public function test_wrong_count_position_is_the_function_name(): void {
		$r = Parser::parse( 'min(1)', array() );
		$this->assertSame( 'wrong_count', $r['code'] );
		$this->assertSame( 1, $r['position'] );
		$r = Parser::parse( '2 + ceil(1, 2)', array() );
		$this->assertSame( 'wrong_count', $r['code'] );
		$this->assertSame( 5, $r['position'] );
	}

	public function test_bad_syntax_positions(): void {
		$r = Parser::parse( '(1 + 2', array() );
		$this->assertSame( 'bad_syntax', $r['code'] );
		$this->assertSame( 7, $r['position'] );
		$r = Parser::parse( '1 + * 2', array() );
		$this->assertSame( 'bad_syntax', $r['code'] );
		$this->assertSame( 5, $r['position'] );
	}

	public function test_positions_are_null_where_the_decision_says(): void {
		$this->assertNull( Parser::parse( '   ', array() )['position'] );
		$this->assertNull( Parser::parse( str_repeat( '1', 501 ), array() )['position'] );
		$this->assertNull( Parser::parse( 'width * 2', array( 'length' ) )['position'] );
	}
}
