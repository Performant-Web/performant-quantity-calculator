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

		$header = Status::header();
		$this->assertSame( 'green', $header['level'] );
		$this->assertSame( '2 calculators live. Products last checked 2026-06-01 12:00.', $header['text'] );
		$this->assertNull( $header['action'] );
	}

	public function test_one_live_calculator_uses_the_singular() {
		$ids = $this->fixture();
		wp_trash_post( $ids['calculators']['states'] );
		$this->set_checked( $ids['calculators']['wall'], '2026-06-01 10:00:00' );

		$header = Status::header();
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
		$header = Status::header();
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
}
