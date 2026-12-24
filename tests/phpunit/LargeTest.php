<?php
/**
 * SPEC §10 at 50 calculators of 20 lines (SPEC §12's large calculators fixture). Nightly: run with --group large.
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests;

use Performant\QuantityCalculator\Admin\ScreenView;
use Performant\QuantityCalculator\CalculatorType;
use Performant\QuantityCalculator\Core\Jobs as Runner;
use Performant\QuantityCalculator\Core\Events;
use Performant\QuantityCalculator\Jobs;
use Performant\QuantityCalculator\Tests\Fixtures\CalculatorsFixture;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * The caps and query budgets hold at the largest size. Wall-clock time is recorded, not asserted.
 *
 * @group large
 */
class LargeTest extends WP_UnitTestCase {

	/**
	 * Fixture ids.
	 *
	 * @var array{products: array<int, int>, calculators: array<int, int>}
	 */
	private array $ids;

	public function set_up(): void {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		add_filter( 'perfqty_use_action_scheduler', '__return_false' );
		Events::clear();
		delete_option( 'perfqty_state' );
		$this->ids = CalculatorsFixture::large();
		Runner::cancel_all( 'check' );
		rest_get_server();
	}

	/**
	 * Count the queries of ours the callback makes (on multisite WordPress also loads users and sites, which are not ours).
	 *
	 * @param callable $run What to measure.
	 * @return string[] The queries.
	 */
	private function queries_of( callable $run ): array {
		global $wpdb;
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own switch.
		}
		$wpdb->queries = array();
		$run();
		return array_values( array_filter( array_column( $wpdb->queries, 0 ), fn( $sql ) => ! preg_match( '/wptests_(users|usermeta|sitemeta)\b/', $sql ) ) );
	}

	public function test_the_fixture_is_fifty_live_calculators_of_twenty_lines() {
		$this->assertCount( 50, $this->ids['calculators'] );
		$this->assertCount( 50, CalculatorType::live_ids() );
		$this->assertCount( 20, \Performant\QuantityCalculator\Definition::load( $this->ids['calculators'][49] )['lines'] );
	}

	public function test_the_screen_costs_ten_queries_or_fewer() {
		$first    = $this->ids['calculators'][0];
		$block    = '<!-- wp:performant/quantity-calculator {"id":' . $first . '} /-->';
		$short    = '[performant_quantity_calculator id="' . $first . '"]';
		$cart     = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => $block,
			)
		);
		$checkout = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_content' => $short,
			)
		);
		update_option( 'woocommerce_cart_page_id', $cart );
		update_option( 'woocommerce_checkout_page_id', $checkout );
		wp_cache_flush();
		$html = '';
		$ours = $this->queries_of(
			function () use ( &$html ) {
				ob_start();
				ScreenView::render();
				$html = (string) ob_get_clean();
			}
		);
		$this->assertSame( 50, substr_count( $html, '<tr><td' ) );
		$this->assertGreaterThanOrEqual( 1, count( $ours ), 'No query was counted.' );
		$this->assertLessThanOrEqual( 10, count( $ours ), implode( "\n", $ours ) );
	}

	public function test_calculate_on_twenty_lines_costs_three_queries_or_fewer() {
		wp_set_current_user( 0 );
		$id      = $this->ids['calculators'][0];
		$request = new WP_REST_Request( 'POST', '/performant-quantity/v1/calculate' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			(string) wp_json_encode(
				array(
					'calculator' => $id,
					'version'    => get_post_meta( $id, '_perfqty_version', true ),
					'inputs'     => array( 'count' => '3' ),
				)
			)
		);
		$this->assertSame( 200, rest_do_request( $request )->get_status() ); // Warm what a front-end request has loaded.
		global $wpdb;
		$wpdb->queries = array();
		$start         = microtime( true );
		$response      = rest_do_request( $request );
		fwrite( STDERR, sprintf( "\nlarge: POST /calculate on 20 lines took %.0f ms (recorded, not asserted).\n", ( microtime( true ) - $start ) * 1000 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- The nightly's log.
		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( 20, $response->get_data()['rows'] );
		$mine = 0;
		foreach ( (array) $wpdb->queries as $q ) {
			if ( str_contains( $q[2], 'Performant\\QuantityCalculator\\' ) && ! preg_match( '/wc_get_product|WC_|wc_price|wc_get_price/', $q[2] ) ) {
				++$mine;
			}
		}
		$this->assertLessThanOrEqual( 3, $mine );
	}

	public function test_the_product_check_on_fifty_calculators_takes_five_batches() {
		$this->assertCount( 50, CalculatorType::live_ids() );
		$batches = 0;
		do {
			Runner::run( 'check' );
			++$batches;
			$progress = Jobs::progress();
		} while ( $progress['total'] > 0 && $batches < 10 );
		$this->assertSame( 5, $batches );
		$this->assertSame( 50, Jobs::last_run()['checked'] );
	}

	public function test_the_cap_holds_at_fifty() {
		$this->assertSame( 50, CalculatorType::max() );
		$this->assertTrue( CalculatorType::at_cap(), 'The 51st calculator is refused.' );
		$this->assertStringContainsString( '50 calculators is the limit', CalculatorType::cap_message() );
	}
}
