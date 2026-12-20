<?php
/**
 * Formula text to a tree or an error (SPEC §8 F2, §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Formula;

use Exception;

/**
 * A hand-written tokenizer and recursive-descent parser. Nothing is ever run as code (SPEC §6.4).
 *
 * Tree nodes are plain arrays: num, key, pi, neg, op, group and call (see the issue for F2's shapes).
 */
final class Parser {

	public const FUNCTIONS = array(
		'ceil'  => array( 1, 1 ),
		'floor' => array( 1, 1 ),
		'round' => array( 1, 1 ),
		'abs'   => array( 1, 1 ),
		'sqrt'  => array( 1, 1 ),
		'min'   => array( 2, 10 ),
		'max'   => array( 2, 10 ),
	);

	public const RESERVED = array( 'ceil', 'floor', 'round', 'abs', 'sqrt', 'min', 'max', 'pi' );

	private const MAX_CHARS  = 500;
	private const MAX_TOKENS = 200;
	private const MAX_DEPTH  = 20;
	private const MAX_NUMBER = 15;

	/**
	 * Input keys of the calculator.
	 *
	 * @var string[]
	 */
	private array $keys;

	/**
	 * Tokens: type (num, name, op, lp, rp, comma, dot), text, pos.
	 *
	 * @var array<int, array{type: string, text: string, pos: int}>
	 */
	private array $tokens = array();

	/**
	 * Cursor into the tokens.
	 *
	 * @var int
	 */
	private int $i = 0;

	/**
	 * Bracket nesting so far.
	 *
	 * @var int
	 */
	private int $depth = 0;

	/**
	 * Length of the text in characters.
	 *
	 * @var int
	 */
	private int $len = 0;

	/**
	 * The failure being thrown.
	 *
	 * @var array{code: string, message: string, position: int|null}
	 */
	private array $error = array(
		'code'     => '',
		'message'  => '',
		'position' => null,
	);

	/**
	 * Parse a formula. Never throws, never prints.
	 *
	 * @param string   $formula The owner's text.
	 * @param string[] $keys    The calculator's input keys.
	 * @return array<string, mixed> ok and tree, or ok, code, message and position.
	 */
	public static function parse( string $formula, array $keys ): array {
		return ( new self( $keys ) )->run( $formula );
	}

	/**
	 * Constructor.
	 *
	 * @param string[] $keys Input keys.
	 */
	private function __construct( array $keys ) {
		$this->keys = $keys;
	}

	/**
	 * Run the checks in F2's order.
	 *
	 * @param string $formula Text.
	 * @return array<string, mixed>
	 */
	private function run( string $formula ): array {
		try {
			if ( '' === trim( $formula, " \t\r\n" ) ) {
				$this->fail( 'empty', __( 'Enter a formula.', 'performant-quantity-calculator-for-woocommerce' ) );
			}
			$chars = mb_str_split( $formula );
			if ( count( $chars ) > self::MAX_CHARS ) {
				$this->too_long();
			}
			$this->len = count( $chars );
			$this->tokenize( $chars );
			if ( count( $this->tokens ) > self::MAX_TOKENS ) {
				$this->too_long();
			}
			$tree = $this->expression();
			if ( $this->i < count( $this->tokens ) ) {
				$this->syntax( $this->tokens[ $this->i ]['pos'] );
			}
			$this->check_names( $tree );
			return array(
				'ok'   => true,
				'tree' => $tree,
			);
		} catch ( Exception $e ) {
			return array( 'ok' => false ) + $this->error;
		}
	}

	/**
	 * Fail with a code.
	 *
	 * @param string   $code     Slug.
	 * @param string   $message  Translated text.
	 * @param int|null $position 1-based position, if the text names one.
	 * @return never
	 * @throws Exception Always; caught in run().
	 */
	private function fail( string $code, string $message, ?int $position = null ): void {
		$this->error = array(
			'code'     => $code,
			'message'  => $message,
			'position' => $position,
		);
		throw new Exception( 'parse' );
	}

	/**
	 * Fail with too_long.
	 *
	 * @return never
	 */
	private function too_long(): void {
		$this->fail( 'too_long', __( 'The formula is too long (500 characters at most).', 'performant-quantity-calculator-for-woocommerce' ) );
	}

	/**
	 * Fail with bad_syntax.
	 *
	 * @param int $position 1-based position.
	 * @return never
	 */
	private function syntax( int $position ): void {
		/* translators: %d: position in the formula */
		$text = sprintf( __( 'The formula is incomplete or has a symbol out of place at position %d.', 'performant-quantity-calculator-for-woocommerce' ), $position );
		$this->fail( 'bad_syntax', $text, $position );
	}

	/**
	 * Split the text into tokens; the first foreign character is bad_character.
	 *
	 * @param string[] $chars Characters.
	 */
	private function tokenize( array $chars ): void {
		$n = count( $chars );
		$p = 0;
		while ( $p < $n ) {
			$c = $chars[ $p ];
			if ( 1 === preg_match( '/^[ \t\r\n]$/', $c ) ) {
				++$p;
			} elseif ( 1 === preg_match( '/^[0-9]$/', $c ) ) {
				$p = $this->read_number( $chars, $p );
			} elseif ( 1 === preg_match( '/^[a-z]$/', $c ) ) {
				$q = $p + 1;
				while ( $q < $n && 1 === preg_match( '/^[a-z0-9_]$/', $chars[ $q ] ) ) {
					++$q;
				}
				$this->add( 'name', implode( '', array_slice( $chars, $p, $q - $p ) ), $p );
				$p = $q;
			} else {
				$this->add( $this->symbol_type( $c, $p ), $c, $p );
				++$p;
			}
		}
	}

	/**
	 * The token type of a one-character symbol; any other character is bad_character.
	 *
	 * @param string $c Character.
	 * @param int    $p 0-based index.
	 */
	private function symbol_type( string $c, int $p ): string {
		$types = array(
			'+' => 'op',
			'-' => 'op',
			'*' => 'op',
			'/' => 'op',
			'(' => 'lp',
			')' => 'rp',
			',' => 'comma',
			'.' => 'dot',
		);
		if ( ! isset( $types[ $c ] ) ) {
			/* translators: 1: the character, 2: its position */
			$text = sprintf( __( 'Unexpected "%1$s" at position %2$d.', 'performant-quantity-calculator-for-woocommerce' ), $c, $p + 1 );
			$this->fail( 'bad_character', $text, $p + 1 );
		}
		return $types[ $c ];
	}

	/**
	 * Read digits with an optional point and more digits.
	 *
	 * @param string[] $chars Characters.
	 * @param int      $p     Start index.
	 * @return int Index after the number.
	 */
	private function read_number( array $chars, int $p ): int {
		$n = count( $chars );
		$q = $p;
		while ( $q < $n && 1 === preg_match( '/^[0-9]$/', $chars[ $q ] ) ) {
			++$q;
		}
		if ( $q + 1 < $n && '.' === $chars[ $q ] && 1 === preg_match( '/^[0-9]$/', $chars[ $q + 1 ] ) ) {
			++$q;
			while ( $q < $n && 1 === preg_match( '/^[0-9]$/', $chars[ $q ] ) ) {
				++$q;
			}
		}
		$this->add( 'num', implode( '', array_slice( $chars, $p, $q - $p ) ), $p );
		return $q;
	}

	/**
	 * Append a token.
	 *
	 * @param string $type  Token type.
	 * @param string $text  Its text.
	 * @param int    $index 0-based index of its first character.
	 */
	private function add( string $type, string $text, int $index ): void {
		$this->tokens[] = array(
			'type' => $type,
			'text' => $text,
			'pos'  => $index + 1,
		);
	}

	/**
	 * The token under the cursor, or null at the end.
	 *
	 * @return array{type: string, text: string, pos: int}|null
	 */
	private function peek(): ?array {
		return $this->tokens[ $this->i ] ?? null;
	}

	/**
	 * Position of the next token, or just past the end.
	 */
	private function here(): int {
		return $this->peek()['pos'] ?? $this->len + 1;
	}

	/**
	 * Is the next token of this type (and text, if given)?
	 *
	 * @param string $type Type.
	 * @param string $text Text, or '' for any.
	 */
	private function is( string $type, string $text = '' ): bool {
		$t = $this->peek();
		return null !== $t && $t['type'] === $type && ( '' === $text || $t['text'] === $text );
	}

	/**
	 * Expression: terms joined by + or -.
	 *
	 * @return array<string, mixed>
	 */
	private function expression(): array {
		return $this->binary( array( '+', '-' ), fn() => $this->term() );
	}

	/**
	 * Term: unary values joined by * or /.
	 *
	 * @return array<string, mixed>
	 */
	private function term(): array {
		return $this->binary( array( '*', '/' ), fn() => $this->unary() );
	}

	/**
	 * Left-associative binary level.
	 *
	 * @param string[] $ops  Operators of this level.
	 * @param callable $next Parser of the next level down.
	 * @return array<string, mixed>
	 */
	private function binary( array $ops, callable $next ): array {
		$left = $next();
		while ( $this->is( 'op' ) && in_array( $this->peek()['text'] ?? '', $ops, true ) ) {
			$op = $this->peek()['text'] ?? '';
			++$this->i;
			$left = array(
				'type'  => 'op',
				'op'    => $op,
				'left'  => $left,
				'right' => $next(),
			);
		}
		return $left;
	}

	/**
	 * Unary: one optional minus, then a primary.
	 *
	 * @return array<string, mixed>
	 */
	private function unary(): array {
		if ( $this->is( 'op', '-' ) ) {
			++$this->i;
			return array(
				'type' => 'neg',
				'arg'  => $this->primary(),
			);
		}
		return $this->primary();
	}

	/**
	 * Primary: number, name, call or bracketed expression.
	 *
	 * @return array<string, mixed>
	 */
	private function primary(): array {
		$t = $this->peek();
		if ( null === $t ) {
			$this->syntax( $this->len + 1 );
		}
		if ( 'num' === $t['type'] && strlen( $t['text'] ) <= self::MAX_NUMBER ) {
			++$this->i;
			return array(
				'type'  => 'num',
				'value' => (float) $t['text'],
				'text'  => $t['text'],
			);
		}
		if ( 'name' === $t['type'] ) {
			return $this->name();
		}
		if ( 'lp' === $t['type'] ) {
			$this->open();
			$inner = $this->expression();
			$this->close();
			return array(
				'type'  => 'group',
				'inner' => $inner,
			);
		}
		$this->syntax( $t['pos'] );
	}

	/**
	 * A name: a call when a bracket follows, otherwise a key or pi.
	 *
	 * @return array<string, mixed>
	 */
	private function name(): array {
		$t = $this->peek() ?? array(
			'type' => 'name',
			'text' => '',
			'pos'  => 0,
		);
		++$this->i;
		if ( $this->is( 'lp' ) ) {
			$this->open();
			$args = array( $this->expression() );
			while ( $this->is( 'comma' ) ) {
				++$this->i;
				$args[] = $this->expression();
			}
			$this->close();
			$range = self::FUNCTIONS[ $t['text'] ] ?? null;
			if ( null !== $range && ( count( $args ) < $range[0] || count( $args ) > $range[1] ) ) {
				$needs = 1 === $range[1] ? '1' : $range[0] . ' to ' . $range[1];
				/* translators: 1: function name, 2: how many values it takes */
				$text = sprintf( __( '"%1$s" takes %2$s value(s).', 'performant-quantity-calculator-for-woocommerce' ), $t['text'], $needs );
				$this->fail( 'wrong_count', $text, $t['pos'] );
			}
			return array(
				'type' => 'call',
				'name' => $t['text'],
				'args' => $args,
			);
		}
		if ( 'pi' === $t['text'] ) {
			return array( 'type' => 'pi' );
		}
		// A bare function name is reported where its bracket should be: the next token's position.
		if ( isset( self::FUNCTIONS[ $t['text'] ] ) ) {
			$this->syntax( $this->here() );
		}
		return array(
			'type' => 'key',
			'name' => $t['text'],
		);
	}

	/**
	 * Consume "(", counting the nesting.
	 */
	private function open(): void {
		if ( $this->depth >= self::MAX_DEPTH ) {
			$this->fail( 'too_deep', __( 'The formula has too many brackets inside each other.', 'performant-quantity-calculator-for-woocommerce' ), $this->here() );
		}
		++$this->depth;
		++$this->i;
	}

	/**
	 * Consume ")".
	 */
	private function close(): void {
		if ( ! $this->is( 'rp' ) ) {
			$this->syntax( $this->here() );
		}
		--$this->depth;
		++$this->i;
	}

	/**
	 * Report the first name, left to right, that is not a key, pi or a function call.
	 *
	 * @param array<string, mixed> $node Tree node.
	 */
	private function check_names( array $node ): void {
		$name = null;
		switch ( $node['type'] ) {
			case 'key':
				$name = in_array( $node['name'], $this->keys, true ) ? null : $node['name'];
				break;
			case 'call':
				$name = isset( self::FUNCTIONS[ $node['name'] ] ) ? null : $node['name'];
				break;
		}
		if ( null !== $name ) {
			/* translators: %s: the name */
			$text = sprintf( __( '"%s" is not an input of this calculator.', 'performant-quantity-calculator-for-woocommerce' ), $name );
			$this->fail( 'unknown_name', $text );
		}
		foreach ( array( 'arg', 'inner', 'left', 'right' ) as $field ) {
			if ( isset( $node[ $field ] ) ) {
				$this->check_names( $node[ $field ] );
			}
		}
		foreach ( $node['args'] ?? array() as $arg ) {
			$this->check_names( $arg );
		}
	}
}
