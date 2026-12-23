<?php
/**
 * Status header, milestone 2 lines (SPEC §8 F6).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests;

use Performant\QuantityCalculator\CalculatorType;
use Performant\QuantityCalculator\Status;
use Performant\QuantityCalculator\Tests\Fixtures\CalculatorsFixture;
use WP_UnitTestCase;

/**
 * Covers Status: the header's grey, green and cap lines, and how it is printed.
 */
class StatusTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( 'date_format', 'Y-m-d' );
		update_option( 'time_format', 'H:i' );
	}

	private function fixture(): array {
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		return CalculatorsFixture::create();
	}

	private function set_checked( int $id, ?string $utc ): void {
		if ( null === $utc ) {
			delete_post_meta( $id, CalculatorType::META_CHECKED );
			return;
		}
		update_post_meta( $id, CalculatorType::META_CHECKED, $utc );
	}

	public function test_no_calculators_is_grey_with_the_empty_state_and_add_action() {
		$header = Status::header();
		$this->assertSame( 'grey', $header['level'] );
		$this->assertSame( 'No calculators yet. Add one to turn measurements into a materials list.', $header['text'] );
		$this->assertSame(
			array(
				'label' => 'Add calculator',
				'url'   => admin_url( 'post-new.php?post_type=perfqty_calc' ),
			),
			$header['action']
		);
	}

	public function test_one_draft_calculator_is_grey_and_asks_to_publish() {
		self::factory()->post->create(
			array(
				'post_type'   => CalculatorType::POST_TYPE,
				'post_status' => 'draft',
			)
		);
		$header = Status::header();
		$this->assertSame( 'grey', $header['level'] );
		$this->assertSame( 'No calculator is live yet. Publish one to use it on your site.', $header['text'] );
		$this->assertNull( $header['action'] );
	}

	public function test_live_calculators_are_green_with_the_older_check_time_in_the_site_zone() {
		$ids = $this->fixture();
		update_option( 'timezone_string', 'Europe/Paris' );
		$this->set_checked( $ids['calculators']['wall'], '2026-06-02 08:00:00' );
		$this->set_checked( $ids['calculators']['states'], '2026-06-01 10:00:00' );

		$header = Status::header( $this->june() );
		$this->assertSame( 'green', $header['level'] );
		$this->assertSame( '2 calculators live. Products last checked 2026-06-01 12:00.', $header['text'] );
		$this->assertNull( $header['action'] );
	}

	public function test_one_live_calculator_uses_the_singular() {
		$ids = $this->fixture();
		wp_trash_post( $ids['calculators']['states'] );
		$this->set_checked( $ids['calculators']['wall'], '2026-06-01 10:00:00' );

		$header = Status::header( $this->june() );
		$this->assertSame( 'green', $header['level'] );
		$this->assertStringStartsWith( '1 calculator live. Products last checked ', $header['text'] );
	}

	public function test_live_calculator_without_a_check_time_says_not_checked_yet() {
		$ids = $this->fixture();
		$this->set_checked( $ids['calculators']['wall'], null );
		$this->set_checked( $ids['calculators']['states'], null );

		$this->assertSame( '2 calculators live. Products not checked yet.', Status::header()['text'] );
	}

	public function test_cap_is_amber_and_wins_over_green() {
		$this->fixture();
		add_filter( 'perfqty_max_calculators', fn() => 3 );

		$header = Status::header();
		$this->assertSame( 'amber', $header['level'] );
		$this->assertSame( CalculatorType::cap_message(), $header['text'] );
		$this->assertStringContainsString( '3 calculators is the limit.', $header['text'] );
		$this->assertNull( $header['action'] );
	}

	public function test_cap_clears_when_one_is_trashed() {
		$ids = $this->fixture();
		add_filter( 'perfqty_max_calculators', fn() => 3 );
		$this->assertSame( 'amber', Status::header()['level'] );

		wp_trash_post( $ids['calculators']['draft'] );
		$header = Status::header( $this->june() );
		$this->assertSame( 'green', $header['level'] );
		$this->assertStringStartsWith( '2 calculators live.', $header['text'] );
	}

	public function test_render_prints_a_notice_with_escaped_text() {
		ob_start();
		Status::render(
			array(
				'level'  => 'green',
				'text'   => 'Shop <b>bold</b>',
				'action' => null,
			)
		);
		$html = ob_get_clean();

		$this->assertStringContainsString( 'notice notice-success inline', $html );
		$this->assertStringContainsString( 'data-perfqty-notice', $html );
		$this->assertStringContainsString( 'Shop &lt;b&gt;bold&lt;/b&gt;', $html );
		$this->assertStringNotContainsString( '<b>', $html );
	}

	public function test_render_prints_the_action_as_a_button_link() {
		ob_start();
		Status::render( Status::header() );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'notice notice-info inline', $html );
		$this->assertStringContainsString( 'class="button"', $html );
		$this->assertStringContainsString( 'href="' . esc_url( admin_url( 'post-new.php?post_type=perfqty_calc' ) ) . '"', $html );
		$this->assertStringContainsString( 'Add calculator</a>', $html );
	}

	private function june(): int {
		return (int) strtotime( '2026-06-03 UTC' );
	}

	private const NOW = 1780000000; // 2026-05-28 in UTC.

	private function utc( int $ago ): string {
		return gmdate( 'Y-m-d H:i:s', self::NOW - $ago );
	}

	private function make_unavailable( int $id ): void {
		update_post_meta( $id, CalculatorType::META_PROBLEMS, wp_slash( '[{"line":1,"code":"unavailable"}]' ) );
	}

	private function record_failure( int $id, int $ago, string $code = 'division_by_zero' ): void {
		update_post_meta(
			$id,
			CalculatorType::META_FAILURE,
			wp_slash(
				(string) wp_json_encode(
					array(
						'code'   => $code,
						'line'   => 2,
						'inputs' => array( 'count' => 10 ),
						'time'   => $this->utc( $ago ),
					)
				)
			)
		);
	}

	private function stop_run(): void {
		update_option(
			'perfqty_state',
			array(
				'time'   => $this->utc( 60 ),
				'result' => 'stopped',
				'error'  => "Table 'x' is full",
			),
			false
		);
	}

	public function test_red_line_names_the_calculator_with_a_link() {
		$ids = $this->fixture();
		$this->make_unavailable( $ids['calculators']['wall'] );
		$header = Status::header( self::NOW );
		$this->assertSame( 'red', $header['level'] );
		$this->assertStringStartsWith( "1 calculator has an item that can't be bought: Wall. Choose another product for that line, or publish the product.", $header['text'] );
		$this->assertStringContainsString( 'href="' . esc_url( admin_url( 'post.php?post=' . $ids['calculators']['wall'] . '&action=edit' ) ) . '"', $header['html'] );
	}

	public function test_red_line_shows_three_names_then_an_ellipsis() {
		$this->fixture();
		for ( $i = 1; $i <= 2; $i++ ) {
			$id = self::factory()->post->create(
				array(
					'post_type'   => CalculatorType::POST_TYPE,
					'post_status' => 'draft',
					'post_title'  => "Extra $i",
				)
			);
			update_post_meta( $id, CalculatorType::META_DEFINITION, (string) get_post_meta( CalculatorType::live_ids()[0], CalculatorType::META_DEFINITION, true ) );
			wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => 'publish',
				)
			);
		}
		$live = CalculatorType::live_ids();
		$this->assertGreaterThanOrEqual( 4, count( $live ) );
		foreach ( $live as $id ) {
			$this->make_unavailable( $id );
		}
		$header = Status::header( self::NOW );
		$this->assertStringStartsWith( count( $live ) . ' calculators have an item', $header['text'] );
		$this->assertSame( 3, substr_count( $header['html'], '<a href' ) );
		$this->assertStringContainsString( ', ….', $header['text'] );
	}

	public function test_stopped_line_has_the_error_and_check_now() {
		$this->fixture();
		$this->stop_run();
		$header = Status::header( self::NOW );
		$this->assertSame( 'amber', $header['level'] );
		$this->assertStringContainsString( 'stopped on', $header['text'] );
		$this->assertStringContainsString( "Table 'x' is full. Press Check now to try again.", $header['text'] );
		$this->assertSame( 'check_now', $header['form'] );
	}

	public function test_not_run_line_uses_the_older_time() {
		$ids = $this->fixture();
		$this->set_checked( $ids['calculators']['wall'], $this->utc( 3 * DAY_IN_SECONDS ) );
		$this->set_checked( $ids['calculators']['states'], $this->utc( 3 * DAY_IN_SECONDS - 3600 ) );
		$header = Status::header( self::NOW );
		$this->assertSame( 'amber', $header['level'] );
		$this->assertSame( 'The daily product check has not run since ' . gmdate( 'Y-m-d H:i', self::NOW - 3 * DAY_IN_SECONDS ) . '.', $header['text'] );
		$this->assertSame( 'check_now', $header['form'] );
	}

	public function test_unchecked_calculator_does_not_trigger_not_run() {
		$ids = $this->fixture();
		$this->set_checked( $ids['calculators']['wall'], null );
		$this->set_checked( $ids['calculators']['states'], null );
		$this->assertSame( 'green', Status::header( self::NOW )['level'] );
	}

	public function test_failure_line_has_the_text_and_the_numbers() {
		$ids = $this->fixture();
		$this->record_failure( $ids['calculators']['states'], 2 * DAY_IN_SECONDS );
		$header = Status::header( self::NOW );
		$this->assertSame( 'amber', $header['level'] );
		$this->assertMatchesRegularExpression( '/^States could not work out a list on .+: A division by zero, in line 2\. Open it and try these numbers in the test panel: /', $header['text'] );
		$this->assertStringContainsString( 'count = 10', $header['text'] );
		$this->assertStringContainsString( 'href=', $header['html'] );
	}

	public function test_precedence() {
		$ids    = $this->fixture();
		$wall   = $ids['calculators']['wall'];
		$states = $ids['calculators']['states'];

		$this->stop_run();
		$this->make_unavailable( $wall );
		$this->assertSame( 'red', Status::header( self::NOW )['level'] );

		update_post_meta( $wall, CalculatorType::META_PROBLEMS, '[]' );
		$this->set_checked( $wall, $this->utc( 3 * DAY_IN_SECONDS ) );
		$this->assertStringContainsString( 'stopped on', Status::header( self::NOW )['text'] );

		delete_option( 'perfqty_state' );
		$this->record_failure( $states, 3600 );
		$this->assertStringContainsString( 'has not run since', Status::header( self::NOW )['text'] );

		$this->set_checked( $wall, $this->utc( 60 ) );
		add_filter( 'perfqty_max_calculators', fn() => 3 );
		$this->assertStringContainsString( 'could not work out', Status::header( self::NOW )['text'] );

		$this->record_failure( $states, 8 * DAY_IN_SECONDS );
		$this->assertStringContainsString( 'limit', Status::header( self::NOW )['text'] );
	}

	public function test_two_failures_show_the_more_recent() {
		$ids = $this->fixture();
		$this->record_failure( $ids['calculators']['wall'], 3 * DAY_IN_SECONDS );
		$this->record_failure( $ids['calculators']['states'], DAY_IN_SECONDS );
		$this->assertStringStartsWith( 'States could not', Status::header( self::NOW )['text'] );
	}

	public function test_check_now_button_is_disabled_during_a_run() {
		$this->fixture();
		$this->stop_run();
		ob_start();
		Status::render( Status::header( self::NOW ) );
		$this->assertStringNotContainsString( 'disabled', ob_get_clean() );

		\Performant\QuantityCalculator\Jobs::check_now();
		ob_start();
		Status::render( Status::header( self::NOW ) );
		$html = ob_get_clean();
		$this->assertMatchesRegularExpression( '/<button[^>]* disabled[^>]*>Check now/', $html );
	}

	public function test_diagnostics_has_the_facts_and_none_of_the_private_things() {
		$ids     = $this->fixture();
		$failure = array(
			'code'   => 'division_by_zero',
			'line'   => 2,
			'inputs' => array( 'length' => 12345.678 ),
			'time'   => gmdate( 'Y-m-d H:i:s' ),
		);
		update_post_meta( $ids['calculators']['states'], CalculatorType::META_FAILURE, wp_slash( (string) wp_json_encode( $failure ) ) );
		wp_trash_post( $ids['products']['adhesive'] );
		\Performant\QuantityCalculator\Core\Jobs::cancel_all( 'check' );
		\Performant\QuantityCalculator\Jobs::check_now();
		\Performant\QuantityCalculator\Core\Jobs::run( 'check' );

		$text = Status::diagnostics();
		$this->assertStringContainsString( 'WooCommerce: ' . WC_VERSION, $text );
		$this->assertStringContainsString( 'live: 2', $text );
		$this->assertStringContainsString( 'draft: 1', $text );
		$this->assertMatchesRegularExpression( '/#' . $ids['calculators']['wall'] . ' live, \d+ inputs, \d+ lines, problems: unavailable, failure: none/', $text );
		$this->assertMatchesRegularExpression( '/#' . $ids['calculators']['states'] . ' live, .*failure: division_by_zero \d{4}-/', $text );
		$this->assertMatchesRegularExpression( '/Last product check: .* UTC, finished/', $text );
		foreach ( array( 'Wall', 'States', 'Standard block', 'Corner block', 'Adhesive', 'Rebar', '12345.678', '4.50', '18.99', 'length', '*' ) as $private ) {
			$this->assertStringNotContainsString( $private, $text, $private );
		}
	}

	public function test_diagnostics_has_the_newest_20_events() {
		for ( $i = 1; $i <= 25; $i++ ) {
			\Performant\QuantityCalculator\Core\Events::record( 'diag_test', array( 'n' => $i ) );
		}
		$text = Status::diagnostics();
		$this->assertSame( 20, substr_count( $text, 'diag_test' ) );
		$this->assertStringContainsString( 'n=25', $text );
		$this->assertStringNotContainsString( 'n=5 ', $text . ' ' );
	}

	public function test_site_health_section_holds_the_same_text() {
		$info = Status::site_health( array() );
		$this->assertCount( 1, $info );
		$section = reset( $info );
		$this->assertSame( Status::diagnostics(), $section['fields']['diagnostics']['value'] );
		$this->assertFalse( $section['fields']['diagnostics']['private'] );
	}

	public function test_calculator_lines_are_the_same_from_the_screen_and_from_site_health() {
		$this->fixture();
		$ids = get_posts(
			array(
				'post_type'   => CalculatorType::POST_TYPE,
				'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'fields'      => 'ids',
				'numberposts' => -1,
			)
		);
		// Handed over in the list's order (newest first); the lines still come out by id ascending.
		$screen = Status::diagnostics( array_reverse( $ids ) );
		$lookup = Status::diagnostics();
		$info   = Status::site_health( array() );
		$health = reset( $info )['fields']['diagnostics']['value'];
		$pick   = static fn( string $text ): array => array_values( array_filter( explode( "\n", $text ), static fn( string $l ): bool => 0 === strpos( $l, 'Calculators:' ) || 1 === preg_match( '/^#\d+ /', $l ) ) );
		$lines  = $pick( $lookup );
		$this->assertGreaterThan( 1, count( $lines ) );
		$this->assertSame( $lines, $pick( $screen ) );
		$this->assertSame( $lines, $pick( $health ) );
		$numbers = array_map( static fn( string $l ): int => (int) substr( $l, 1 ), array_slice( $lines, 1 ) );
		$sorted  = $numbers;
		sort( $sorted );
		$this->assertSame( $sorted, $numbers );
	}
}
