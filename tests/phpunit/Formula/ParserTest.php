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
}
