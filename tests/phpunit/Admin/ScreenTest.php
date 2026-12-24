<?php
/**
 * Admin\Screen: the list, the trash view, Keep data and the redirect (SPEC §8 F6).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests\Admin;

use Performant\QuantityCalculator\Admin\Screen;
use Performant\QuantityCalculator\Admin\ScreenView;
use Performant\QuantityCalculator\CalculatorType;
use Performant\QuantityCalculator\Core\Jobs as Runner;
use Performant\QuantityCalculator\Tests\Fixtures\CalculatorsFixture;
use RuntimeException;
use WP_UnitTestCase;
use WPDieException;

/**
 * Covers Screen and ScreenView.
 */
class ScreenTest extends WP_UnitTestCase {

	/**
	 * Fixture calculator ids.
	 *
	 * @var array<string, int>
	 */
	private array $ids = array();

	public function set_up(): void {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		$user = self::factory()->user->create( array( 'role' => 'shop_manager' ) );
		get_userdata( $user )->add_cap( 'manage_woocommerce' );
		wp_set_current_user( $user );
		add_filter(
			'wp_redirect',
			static function ( $location ) {
				throw new RuntimeException( (string) $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			}
		);
	}

	public function tear_down(): void {
		$_GET                      = array();
		$_POST                     = array();
		$_REQUEST                  = array();
		$_SERVER['REQUEST_METHOD'] = 'GET';
		unset( $GLOBALS['typenow'] );
		parent::tear_down();
	}

	private function fixture(): array {
		$all       = CalculatorsFixture::create();
		$this->ids = $all['calculators'];
		return $all;
	}

	private function html(): string {
		ob_start();
		ScreenView::render();
		return (string) ob_get_clean();
	}

	/**
	 * Run the screen's load as a request and return where it redirected, or '' when it drew the page.
	 *
	 * @param array<string, mixed> $args   Request arguments.
	 * @param string               $method GET or POST.
	 */
	private function request( array $args, string $method = 'GET' ): string {
		$_SERVER['REQUEST_METHOD'] = $method;
		$_REQUEST                  = $args;
		$_GET                      = 'GET' === $method ? $args : array();
		$_POST                     = 'POST' === $method ? $args : array();
		try {
			Screen::load();
		} catch ( RuntimeException $e ) {
			return $e->getMessage();
		}
		return '';
	}

	private function nonce( string $action, int $id ): string {
		return wp_create_nonce( 'perfqty_' . $action . '_' . $id );
	}

	public function test_wordpress_list_redirects_to_our_screen_keeping_trashed() {
		$GLOBALS['typenow'] = CalculatorType::POST_TYPE; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$_GET['trashed']    = '1';
		try {
			Screen::redirect_list();
			$this->fail( 'No redirect.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( admin_url( 'admin.php?page=perfqty-calculators&done=trashed' ), $e->getMessage() );
		}
	}

	public function test_other_post_types_are_not_redirected() {
		$GLOBALS['typenow'] = 'post'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		Screen::redirect_list();
		$this->assertTrue( true );
	}

	public function test_the_list_shows_status_counts_and_shortcodes() {
		$this->fixture();
		$html = $this->html();
		$this->assertSame( 3, substr_count( $html, '<tr><td' ) );
		$this->assertStringContainsString( '[performant_quantity_calculator id="' . $this->ids['wall'] . '"]', $html );
		$this->assertSame( 2, substr_count( $html, '<td>Live</td>' ) );
		$this->assertSame( 1, substr_count( $html, '<td>Draft</td>' ) );
		$this->assertStringContainsString( 'Add calculator', $html );
		$this->assertStringNotContainsString( 'disabled', $html );
	}

	public function test_no_calculators_prints_the_empty_state_and_no_table() {
		$html = $this->html();
		$this->assertStringContainsString( 'No calculators yet.', $html );
		$this->assertStringNotContainsString( '<table', $html );
	}

	public function test_a_published_calculator_with_a_draft_shows_changes_not_live() {
		$this->fixture();
		update_post_meta( $this->ids['wall'], CalculatorType::META_DRAFT, '{"x":1}' );
		$this->assertStringContainsString( '<td>Changes not live</td>', $this->html() );
	}

	public function test_trash_then_restore_then_delete() {
		$this->fixture();
		$id = $this->ids['wall'];

		$to = $this->request(
			array(
				'perfqty_action' => 'trash',
				'id'             => $id,
				'_wpnonce'       => $this->nonce( 'trash', $id ),
			)
		);
		$this->assertStringContainsString( 'done=trashed', $to );
		$this->assertSame( 'trash', get_post_status( $id ) );

		$_GET = array( 'view' => 'trash' );
		$this->assertStringContainsString( 'Trash (1)', $this->html() );

		$to = $this->request(
			array(
				'perfqty_action' => 'restore',
				'id'             => $id,
				'_wpnonce'       => $this->nonce( 'restore', $id ),
			)
		);
		$this->assertStringContainsString( 'done=restored', $to );
		$this->assertSame( 'draft', get_post_status( $id ) );
		$this->assertNotSame( '', (string) get_post_meta( $id, CalculatorType::META_DEFINITION, true ) );

		wp_trash_post( $id );
		$args = array(
			'perfqty_action' => 'delete',
			'id'             => $id,
			'_wpnonce'       => $this->nonce( 'delete', $id ),
		);
		$this->assertSame( '', $this->request( $args ) );
		$_GET = $args;
		$this->assertStringContainsString( 'Delete &quot;Wall&quot; for good? This cannot be undone.', $this->html() );

		$args['perfqty_action'] = 'delete_now';
		$this->assertStringContainsString( 'done=deleted', $this->request( $args, 'POST' ) );
		$this->assertNull( get_post( $id ) );
		$this->assertSame( '', (string) get_post_meta( $id, CalculatorType::META_DEFINITION, true ) );
	}

	public function test_a_link_cannot_delete_without_the_question() {
		$this->fixture();
		$id = $this->ids['wall'];
		wp_trash_post( $id );
		$this->request(
			array(
				'perfqty_action' => 'delete_now',
				'id'             => $id,
				'_wpnonce'       => $this->nonce( 'delete', $id ),
			)
		);
		$this->assertSame( 'trash', get_post_status( $id ) );
	}

	public function test_restore_is_refused_at_the_cap() {
		$this->fixture();
		wp_trash_post( $this->ids['wall'] );
		add_filter( 'perfqty_max_calculators', static fn() => 3 );
		self::factory()->post->create( array( 'post_type' => CalculatorType::POST_TYPE ) );
		$this->assertTrue( CalculatorType::at_cap() );

		$id = $this->ids['wall'];
		$to = $this->request(
			array(
				'perfqty_action' => 'restore',
				'id'             => $id,
				'_wpnonce'       => $this->nonce( 'restore', $id ),
			)
		);
		$this->assertStringContainsString( 'done=cap', $to );
		$this->assertSame( 'trash', get_post_status( $id ) );

		$_GET = array( 'done' => 'cap' );
		$html = $this->html();
		$this->assertStringContainsString( '3 calculators is the limit.', $html );
		$this->assertMatchesRegularExpression( '/<button[^>]*page-title-action[^>]*disabled/', $html );
	}

	public function test_a_bad_nonce_dies_with_403() {
		$this->fixture();
		try {
			$this->request(
				array(
					'perfqty_action' => 'trash',
					'id'             => $this->ids['wall'],
					'_wpnonce'       => 'bad',
				)
			);
			$this->fail( 'Expected wp_die.' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 403, $e->getCode() );
		}
		$this->assertSame( 'publish', get_post_status( $this->ids['wall'] ) );
	}

	public function test_a_subscriber_cannot_load_the_page() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->expectException( WPDieException::class );
		Screen::load();
	}

	public function test_keep_data_is_stored_with_autoload_off() {
		$to = $this->request(
			array(
				'perfqty_action'    => 'keep_data',
				'perfqty_keep_data' => '1',
				'_wpnonce'          => wp_create_nonce( 'perfqty_keep_data' ),
			),
			'POST'
		);
		$this->assertStringContainsString( 'done=keep', $to );
		$this->assertSame( '1', get_option( 'perfqty_keep_data' ) );
		$this->assertStringContainsString( 'checked', $this->html() );
		global $wpdb;
		$this->assertSame( 'off', $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", 'perfqty_keep_data' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$this->request(
			array(
				'perfqty_action' => 'keep_data',
				'_wpnonce'       => wp_create_nonce( 'perfqty_keep_data' ),
			),
			'POST'
		);
		$this->assertSame( '0', get_option( 'perfqty_keep_data' ) );
	}

	public function test_the_foot_has_the_diagnostics_in_a_readonly_textarea() {
		$this->fixture();
		$html = $this->html();
		$this->assertMatchesRegularExpression( '/<details><summary>Copy diagnostics<\/summary>.*<textarea[^>]* readonly>.*live: 2.*<\/textarea><\/details>/s', $html );
	}

	public function test_fifty_calculators_cost_ten_queries_and_no_product() {
		$ids = $this->fixture();
		update_option( 'woocommerce_cart_page_id', $ids['pages']['block'] );
		update_option( 'woocommerce_checkout_page_id', $ids['pages']['shortcode'] );
		for ( $i = 0; $i < 47; $i++ ) {
			self::factory()->post->create(
				array(
					'post_type'   => CalculatorType::POST_TYPE,
					'post_status' => 'publish',
				)
			);
		}
		wp_cache_flush();
		global $wpdb;
		// Count products loaded: the same probe EditorTest uses for the save budget. The screen must load none.
		$products = 0;
		add_filter(
			'woocommerce_product_class',
			static function ( $class_name ) use ( &$products ) {
				++$products;
				return $class_name;
			}
		);
		// Count our queries: on multisite WordPress also loads the super admin list and the user, which are not ours.
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own switch.
		}
		$wpdb->queries = array();
		$before        = $wpdb->num_queries;
		$html          = $this->html();
		$this->assertSame( 50, substr_count( $html, '<tr><td' ) );
		$this->assertStringContainsString( 'id="perfqty-diagnostics"', $html );
		// Prove the measurement worked: an empty count would pass the bound below.
		$this->assertGreaterThanOrEqual( 1, $wpdb->num_queries - $before, 'SAVEQUERIES recorded nothing.' );
		$this->assertSame( 0, $products, 'The screen loaded a product.' );
		$product_sql = array_filter( array_column( $wpdb->queries, 0 ), fn( $sql ) => 1 === preg_match( "/'product(_variation)?'/", $sql ) );
		$this->assertSame( array(), array_values( $product_sql ), 'A query read a product post.' );
		$ours = array_filter( array_column( $wpdb->queries, 0 ), fn( $sql ) => ! preg_match( '/wptests_(users|usermeta|sitemeta)\b/', $sql ) );
		$this->assertGreaterThanOrEqual( 1, count( $ours ), 'No query of ours was counted.' );
		$this->assertLessThanOrEqual( 10, count( $ours ), implode( "\n", $ours ) );
	}

	private function check_args( string $nonce = '' ): array {
		return array(
			'perfqty_action' => 'check_now',
			'_wpnonce'       => '' === $nonce ? wp_create_nonce( 'perfqty_check_now' ) : $nonce,
		);
	}

	public function test_check_now_queues_one_run_and_a_second_press_queues_nothing() {
		$this->fixture();
		Runner::cancel_all( 'check' );
		$first = $this->request( $this->check_args(), 'POST' );
		$this->assertStringContainsString( 'done=check_started', $first );
		$this->assertTrue( Runner::status( 'check' )['waiting'] );
		$second = $this->request( $this->check_args(), 'POST' );
		$this->assertStringContainsString( 'done=check_running', $second );
		$this->assertTrue( Runner::status( 'check' )['waiting'] );
		Runner::cancel_all( 'check' );
	}

	public function test_check_now_refuses_a_bad_nonce_and_a_subscriber() {
		Runner::cancel_all( 'check' );
		try {
			$this->request( $this->check_args( 'bad' ), 'POST' );
			$this->fail( 'Expected wp_die.' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 403, $e->getCode() );
		}
		$this->assertFalse( Runner::status( 'check' )['waiting'] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->expectException( WPDieException::class );
		$this->request( $this->check_args(), 'POST' );
	}

	public function test_a_get_of_check_now_changes_nothing() {
		Runner::cancel_all( 'check' );
		$this->assertSame( '', $this->request( $this->check_args() ) );
		$this->assertFalse( Runner::status( 'check' )['waiting'] );
	}

	public function test_the_button_is_enabled_and_there_is_no_line_without_a_run() {
		$this->fixture();
		Runner::cancel_all( 'check' );
		$html = $this->html();
		$this->assertStringNotContainsString( 'Checking products', $html );
		$this->assertMatchesRegularExpression( '/<button[^>]*>Check now/', $html );
		$this->assertDoesNotMatchRegularExpression( '/<button[^>]*disabled[^>]*>Check now/', $html );
	}

	public function test_a_waiting_run_disables_the_button_and_prints_the_line() {
		$this->fixture();
		Runner::cancel_all( 'check' );
		Runner::start( 'check' );
		$html = $this->html();
		$live = count( CalculatorType::live_ids() );
		$this->assertStringContainsString( "Checking products: 0 of {$live} calculators done. Reload this page to see the result.", $html );
		$this->assertMatchesRegularExpression( '/<button[^>]*disabled[^>]*>Check now/', $html );
		Runner::cancel_all( 'check' );
	}

	public function test_loading_the_screen_schedules_the_daily_check_only_with_a_live_calculator() {
		Runner::unschedule_daily( 'check' );
		$this->request( array() );
		$this->assertSame( 0, Runner::next_run( 'check' ) );
		$this->fixture();
		Runner::unschedule_daily( 'check' );
		$this->request( array() );
		$this->assertGreaterThan( 0, Runner::next_run( 'check' ) );
	}
}
