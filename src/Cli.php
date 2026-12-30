<?php
/**
 * WP-CLI: wp performant-quantity list, calc and check (SPEC §8 F7, §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator;

use Performant\QuantityCalculator\Core\Jobs as Runner;

/**
 * Each command is a result method (testable without a shell) and a thin printer. A person at the
 * shell counts as the owner, so no capability is checked.
 *
 * Exit codes: 0 finished, 1 stopped on an error, 2 a value we check and refuse.
 */
final class Cli {

	/**
	 * Per-site set-up before every command (SPEC §11).
	 */
	private static function prepare(): void {
		Lifecycle::ensure();
		if ( 0 === Runner::next_run( Jobs::JOB ) ) {
			Jobs::sync();
		}
	}

	/**
	 * List the calculators.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table, json or csv. Default table.
	 *
	 * @param array<int, string>   $args  Positional arguments.
	 * @param array<string, mixed> $assoc Named arguments.
	 */
	public function list( $args = array(), $assoc = array() ): void {
		unset( $args );
		$this->print_result( $this->list_result(), array( 'id', 'name', 'status', 'inputs', 'lines', 'problems', 'checked' ), (string) ( $assoc['format'] ?? 'table' ) );
	}

	/**
	 * Work out a live calculator's list for the given measurements.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : The calculator's id.
	 *
	 * <key=value>...
	 * : A value for every input.
	 *
	 * [--samples=<lines>]
	 * : Line numbers whose sample to print as a further row, such as 1,3.
	 *
	 * [--format=<format>]
	 * : table or json. Default table.
	 *
	 * @param array<int, string>   $args  Positional arguments.
	 * @param array<string, mixed> $assoc Named arguments.
	 */
	public function calc( $args = array(), $assoc = array() ): void {
		$this->print_result( $this->calc_result( $args, $assoc ), array( 'line', 'label', 'quantity', 'state', 'working' ), (string) ( $assoc['format'] ?? 'table' ) );
	}

	/**
	 * Run the product check to the end and print the problems found.
	 *
	 * @param array<int, string>   $args  Positional arguments.
	 * @param array<string, mixed> $assoc Named arguments.
	 */
	public function check( $args = array(), $assoc = array() ): void {
		unset( $args, $assoc );
		$this->print_result( $this->check_result(), array( 'calculator', 'name', 'line', 'code' ), 'table' );
	}

	/**
	 * The calculators, by ascending id.
	 *
	 * @return array{code: int, items: array<int, array<string, mixed>>, message: string}
	 */
	public function list_result(): array {
		self::prepare();
		$ids   = get_posts(
			array(
				'post_type'      => CalculatorType::POST_TYPE,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- The hard cap on calculators (§9).
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		$items = array();
		foreach ( $ids as $id ) {
			$id         = (int) $id;
			$definition = (array) Definition::load( $id );
			$items[]    = array(
				'id'       => $id,
				'name'     => get_the_title( $id ),
				'status'   => CalculatorType::state( $id ),
				'inputs'   => count( (array) ( $definition['inputs'] ?? array() ) ),
				'lines'    => count( (array) ( $definition['lines'] ?? array() ) ),
				'problems' => count( Problems::get( $id ) ),
				'checked'  => (string) Problems::checked( $id ),
			);
		}
		return array(
			'code'    => 0,
			'items'   => $items,
			'message' => array() === $items ? __( 'No calculators yet.', 'performant-quantity-calculator-for-woocommerce' ) : '',
		);
	}

	/**
	 * F4's steps 1 and 3 to 5 for a live calculator: no session, no recorded failure.
	 *
	 * @param array<int, string>   $args  The id, then key=value pairs.
	 * @param array<string, mixed> $assoc Named arguments.
	 * @return array{code: int, items: array<int, array<string, mixed>>, message: string}
	 */
	public function calc_result( array $args, array $assoc ): array {
		self::prepare();
		if ( ! in_array( $assoc['format'] ?? 'table', array( 'table', 'json' ), true ) ) {
			return self::refuse( __( 'The format must be table or json.', 'performant-quantity-calculator-for-woocommerce' ) );
		}
		$id         = (int) array_shift( $args );
		$definition = CalculatorType::is_live( $id ) ? Definition::load( $id ) : null;
		if ( null === $definition ) {
			/* translators: %d: calculator id. */
			return self::refuse( sprintf( __( 'Calculator %d is not live.', 'performant-quantity-calculator-for-woocommerce' ), $id ) );
		}
		$typed = self::typed( $args, (array) $definition['inputs'] );
		if ( is_string( $typed ) ) {
			return self::refuse( $typed );
		}
		$parsed = Inputs::parse( (array) $definition['inputs'], $typed );
		if ( empty( $parsed['ok'] ) || ! isset( $parsed['values'] ) ) {
			$lines = array();
			foreach ( (array) ( $parsed['errors'] ?? array() ) as $key => $text ) {
				$lines[] = $key . ': ' . $text;
			}
			return self::refuse( implode( "\n", $lines ) );
		}
		$result = Calculation::run( $definition, $parsed['values'], $parsed['choices'] ?? array(), $parsed['notes'] ?? array() );
		if ( empty( $result['ok'] ) ) {
			/* translators: 1: what went wrong, 2: the line's number. */
			$text = sprintf( __( '%1$s In line %2$d.', 'performant-quantity-calculator-for-woocommerce' ), Rest::formula_text( (string) $result['code'] ), (int) $result['line'] );
			return array(
				'code'    => 1,
				'items'   => array(),
				'message' => $text,
			);
		}
		$items = array();
		$check = new ProductCheck();
		foreach ( $check->rows( $result['rows'] ) as $row ) {
			$items[] = array(
				'line'     => $row['line'],
				'label'    => $row['label'],
				'quantity' => $row['quantity'],
				'state'    => $row['state'],
				'working'  => $row['working'],
			);
		}
		foreach ( self::samples( $assoc, $definition, $result['rows'], $check ) as $sample ) {
			$items[] = array(
				'line'     => $sample['line'],
				'label'    => $sample['label'],
				'quantity' => 1,
				'state'    => $sample['state'],
				'working'  => __( 'A sample', 'performant-quantity-calculator-for-woocommerce' ),
			);
		}
		return array(
			'code'    => 0,
			'items'   => $items,
			'message' => array() === $items ? __( 'Nothing is needed for these measurements.', 'performant-quantity-calculator-for-woocommerce' ) : '',
		);
	}

	/**
	 * The samples named by --samples=<line>,… that their lines offer (F12). No orders are read.
	 *
	 * @param array<string, mixed>             $assoc      Named arguments.
	 * @param array<string, mixed>             $definition The calculator's definition.
	 * @param array<int, array<string, mixed>> $rows       Calculation's rows.
	 * @param ProductCheck                     $check      The product check.
	 * @return array<int, array<string, mixed>>
	 */
	private static function samples( array $assoc, array $definition, array $rows, ProductCheck $check ): array {
		$named = array_map( 'intval', array_filter( explode( ',', (string) ( $assoc['samples'] ?? '' ) ), 'ctype_digit' ) );
		if ( array() === $named ) {
			return array();
		}
		$entries = Samples::entries( $definition, $rows, array_slice( array_unique( $named ), 0, Samples::MAX_TICKED ), $check );
		return array_values( array_filter( $entries, static fn( array $e ): bool => ! empty( $e['selected'] ) ) );
	}

	/**
	 * Run the product check here, to the end.
	 *
	 * @return array{code: int, items: array<int, array<string, mixed>>, message: string}
	 */
	public function check_result(): array {
		self::prepare();
		$status = Runner::status( Jobs::JOB );
		if ( $status['waiting'] || ! Jobs::run_now() ) {
			return array(
				'code'    => 1,
				'items'   => array(),
				'message' => __( 'A check is already running.', 'performant-quantity-calculator-for-woocommerce' ),
			);
		}
		$last = Jobs::last_run();
		if ( null === $last || 'finished' !== $last['result'] ) {
			/* translators: %s: the error. */
			$text = sprintf( __( 'The product check stopped: %s', 'performant-quantity-calculator-for-woocommerce' ), null === $last ? '' : $last['error'] );
			return array(
				'code'    => 1,
				'items'   => array(),
				'message' => $text,
			);
		}
		$items = array();
		foreach ( CalculatorType::live_ids() as $id ) {
			foreach ( Problems::get( $id ) as $problem ) {
				$items[] = array(
					'calculator' => $id,
					'name'       => get_the_title( $id ),
					'line'       => (int) $problem['line'],
					'code'       => (string) $problem['code'],
				);
			}
		}
		if ( 0 === $last['problems'] ) {
			/* translators: %d: number of calculators checked. */
			$text = sprintf( __( 'Checked %d calculators: no problems found.', 'performant-quantity-calculator-for-woocommerce' ), $last['checked'] );
		} else {
			/* translators: 1: number of calculators checked, 2: how many have problems. */
			$text = sprintf( __( 'Checked %1$d calculators: %2$d with problems.', 'performant-quantity-calculator-for-woocommerce' ), $last['checked'], $last['problems'] );
		}
		return array(
			'code'    => 0,
			'items'   => $items,
			'message' => $text,
		);
	}

	/**
	 * Split key=value arguments and require every input of the definition, with no extras.
	 *
	 * @param array<int, string>               $args   The pairs.
	 * @param array<int, array<string, mixed>> $inputs The definition's inputs.
	 * @return array<string, string>|string The typed values, or the refusal.
	 */
	private static function typed( array $args, array $inputs ) {
		$keys  = array_map( static fn( $input ) => (string) $input['key'], $inputs );
		$typed = array();
		foreach ( $args as $arg ) {
			$arg = (string) $arg;
			$at  = strpos( $arg, '=' );
			$key = false === $at ? $arg : substr( $arg, 0, $at );
			if ( false === $at || ! in_array( $key, $keys, true ) ) {
				/* translators: %s: the key. */
				return sprintf( __( 'Unknown key %s.', 'performant-quantity-calculator-for-woocommerce' ), $key );
			}
			$typed[ $key ] = substr( $arg, $at + 1 );
		}
		foreach ( $keys as $key ) {
			if ( ! isset( $typed[ $key ] ) ) {
				/* translators: %s: the key. */
				return sprintf( __( 'Missing value for %s.', 'performant-quantity-calculator-for-woocommerce' ), $key );
			}
		}
		return $typed;
	}

	/**
	 * A value we check and refuse: exit 2.
	 *
	 * @param string $message What to say.
	 * @return array{code: int, items: array<int, array<string, mixed>>, message: string}
	 */
	private static function refuse( string $message ): array {
		return array(
			'code'    => 2,
			'items'   => array(),
			'message' => $message,
		);
	}

	/**
	 * Print a result and exit with its code. WP_CLI::halt() takes any code (WP-CLI's php/class-wp-cli.php).
	 *
	 * @param array{code: int, items: array<int, array<string, mixed>>, message: string} $result  The result.
	 * @param string[]                                                                   $columns Columns.
	 * @param string                                                                     $format  Output format.
	 */
	private function print_result( array $result, array $columns, string $format ): void {
		if ( 0 !== $result['code'] ) {
			\WP_CLI::error( $result['message'], false );
			\WP_CLI::halt( $result['code'] );
		}
		if ( array() !== $result['items'] ) {
			\WP_CLI\Utils\format_items( $format, $result['items'], $columns );
		}
		if ( '' !== $result['message'] ) {
			\WP_CLI::log( $result['message'] );
		}
	}
}
