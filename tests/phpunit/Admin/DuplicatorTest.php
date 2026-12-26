<?php
/**
 * Admin\Duplicator and the Copy action (SPEC §8 F8).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests\Admin;

use Performant\QuantityCalculator\Admin\Screen;
use Performant\QuantityCalculator\Admin\ScreenView;
use Performant\QuantityCalculator\CalculatorType;
use Performant\QuantityCalculator\Calculation;
use Performant\QuantityCalculator\Definition;
use Performant\QuantityCalculator\Tests\Fixtures\CalculatorsFixture;
use RuntimeException;
use WP_UnitTestCase;
use WPDieException;

/**
 * Covers copying through Screen::load().
 */
class DuplicatorTest extends WP_UnitTestCase {

	/**
	 * Fixture ids.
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
		$this->ids = CalculatorsFixture::create()['calculators'];
	}

	public function tear_down(): void {
		$_GET     = array();
		$_REQUEST = array();
		parent::tear_down();
	}

	private function copy( int $id, ?string $nonce = null ): string {
		$_REQUEST = array(
			'perfqty_action' => 'copy',
			'id'             => (string) $id,
			'_wpnonce'       => $nonce ?? wp_create_nonce( 'perfqty_copy_' . $id ),
		);
		$_GET     = $_REQUEST; // phpcs:ignore WordPress.Security.NonceVerification
		try {
			Screen::load();
		} catch ( RuntimeException $e ) {
			return $e->getMessage();
		}
		return '';
	}

	private function total(): int {
		return (int) ( new \WP_Query( array( 'post_type' => CalculatorType::POST_TYPE, 'post_status' => 'any', 'fields' => 'ids', 'posts_per_page' => -1 ) ) )->found_posts; // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound,WordPress.WP.PostsPerPage.posts_per_page_posts_per_page
	}

	private function copy_id( string $location ): int {
		$this->assertMatchesRegularExpression( '/post\.php\?post=(\d+)&action=edit/', $location );
		preg_match( '/post=(\d+)/', $location, $m );
		return (int) $m[1];
	}

	public function test_the_wall_is_copied_as_a_draft_and_the_wall_is_unchanged() {
		$wall = $this->ids['wall'];
		update_post_meta( $wall, CalculatorType::META_FAILURE, '{"code":"x"}' );
		$before = get_post_meta( $wall );
		$copy   = $this->copy_id( $this->copy( $wall ) );

		$this->assertSame( 'draft', get_post_status( $copy ) );
		$this->assertSame( 'Copy of Wall', get_the_title( $copy ) );
		$this->assertSame( get_post_meta( $wall, CalculatorType::META_DEFINITION, true ), get_post_meta( $copy, CalculatorType::META_DEFINITION, true ) );
		$this->assertSame( get_post_meta( $wall, CalculatorType::META_VERSION, true ), get_post_meta( $copy, CalculatorType::META_VERSION, true ) );
		foreach ( array( CalculatorType::META_DRAFT, CalculatorType::META_FAILURE ) as $key ) {
			$this->assertSame( '', get_post_meta( $copy, $key, true ), $key );
		}
		$this->assertNotSame( '', (string) get_post_meta( $copy, CalculatorType::META_CHECKED, true ), 'The product check ran.' );
		$this->assertSame( $before, get_post_meta( $wall ) );
	}

	public function test_the_published_copy_calculates_like_the_wall() {
		$values = array(
			'length'   => 40.0,
			'height'   => 8.0,
			'openings' => 21.0,
			'corners'  => 4.0,
		);
		$copy   = $this->copy_id( $this->copy( $this->ids['wall'] ) );
		wp_update_post( array( 'ID' => $copy, 'post_status' => 'publish' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$rows = Calculation::run( (array) Definition::load( $copy ), $values )['rows'];
		$this->assertSame( array( 62, 28, 10, 1 ), array_column( $rows, 'quantity' ) );
	}

	/**
	 * SPEC §12 edge case: a copy made while the source has an unsaved edit copies what was last saved, never the draft.
	 */
	public function test_a_live_calculator_with_a_draft_copies_the_stored_definition_only() {
		$wall = $this->ids['wall'];
		update_post_meta( $wall, CalculatorType::META_DRAFT, '{"waste":1}' );
		$copy = $this->copy_id( $this->copy( $wall ) );
		$this->assertSame( '', get_post_meta( $copy, CalculatorType::META_DRAFT, true ) );
		$this->assertSame( get_post_meta( $wall, CalculatorType::META_DEFINITION, true ), get_post_meta( $copy, CalculatorType::META_DEFINITION, true ) );
	}

	public function test_an_untitled_source_is_named_by_its_id() {
		$wall = $this->ids['wall'];
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_title' => '' ), array( 'ID' => $wall ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		clean_post_cache( $wall );
		$copy = $this->copy_id( $this->copy( $wall ) );
		$this->assertSame( 'Copy of Calculator ' . $wall, get_the_title( $copy ) );
	}

	public function test_at_the_cap_nothing_is_created() {
		add_filter( 'perfqty_max_calculators', fn() => 3 );
		$this->assertTrue( CalculatorType::at_cap() );
		$count = $this->total();
		$this->assertSame( admin_url( 'admin.php?page=perfqty-calculators&done=cap' ), $this->copy( $this->ids['wall'] ) );
		$this->assertSame( $count, $this->total() );
	}

	public function test_without_a_stored_definition_nothing_is_created() {
		$none = self::factory()->post->create( array( 'post_type' => CalculatorType::POST_TYPE, 'post_status' => 'draft', 'post_title' => 'Empty' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$html = $this->list_html();
		$this->assertStringNotContainsString( 'perfqty_action=copy&#038;id=' . $none, $html );
		$this->assertStringContainsString( 'perfqty_action=copy&#038;id=' . $this->ids['wall'], $html );
		$count = $this->total();
		$this->assertSame( admin_url( 'admin.php?page=perfqty-calculators&done=no_definition' ), $this->copy( $none ) );
		$this->assertSame( $count, $this->total() );
		$_GET['done'] = 'no_definition';
		$this->assertStringContainsString( 'be copied until it has a valid definition.', $this->list_html() );
	}

	public function test_a_trashed_source_is_not_there_any_more() {
		wp_trash_post( $this->ids['wall'] );
		$count = $this->total();
		$this->assertSame( admin_url( 'admin.php?page=perfqty-calculators&done=gone' ), $this->copy( $this->ids['wall'] ) );
		$this->assertSame( $count, $this->total() );
		$_GET['done'] = 'gone';
		$this->assertStringContainsString( 'That calculator is not there any more.', $this->list_html() );
	}

	public function test_a_missing_nonce_creates_nothing() {
		$count = $this->total();
		try {
			$this->copy( $this->ids['wall'], 'bad' );
			$this->fail( 'No expired page.' );
		} catch ( WPDieException $e ) {
			$this->assertStringContainsString( 'link you followed has expired', $e->getMessage() );
		}
		$this->assertSame( $count, $this->total() );
	}

	public function test_a_subscriber_gets_403_and_nothing_is_created() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$count = $this->total();
		$this->expectException( WPDieException::class );
		try {
			$this->copy( $this->ids['wall'] );
		} finally {
			$this->assertSame( $count, $this->total() );
		}
	}

	public function test_a_line_with_a_trashed_product_is_copied_and_the_check_records_it() {
		$product = $this->ids['wall'];
		$def     = (array) Definition::load( $product );
		$line    = $def['lines'][0]['product_id'];
		wp_trash_post( (int) $line );
		$copy = $this->copy_id( $this->copy( $product ) );
		$this->assertSame( 1, ( (array) json_decode( (string) get_post_meta( $copy, CalculatorType::META_PROBLEMS, true ), true ) )[0]['line'] );
	}

	public function test_the_copy_stays_inside_the_budget() {
		global $wpdb;
		$wall       = $this->ids['wall'];
		$definition = get_post_meta( $wall, CalculatorType::META_DEFINITION, true );
		$version    = get_post_meta( $wall, CalculatorType::META_VERSION, true );

		// WordPress's own cost of the same writes (SPEC §10: the budget is what we add on top of it).
		$before   = $wpdb->num_queries;
		$baseline = wp_insert_post( array( 'post_type' => CalculatorType::POST_TYPE, 'post_status' => 'draft', 'post_title' => 'Copy of Wall' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		update_post_meta( $baseline, CalculatorType::META_DEFINITION, wp_slash( $definition ) );
		update_post_meta( $baseline, CalculatorType::META_VERSION, wp_slash( $version ) );
		$baseline_queries = $wpdb->num_queries - $before;

		// Count the products the copy loads: the factory filter runs once per load (WooCommerce's WC_Product_Factory::get_product_classname()).
		$loads = 0;
		$count = static function ( $class_name ) use ( &$loads ) {
			++$loads;
			return $class_name;
		};
		add_filter( 'woocommerce_product_class', $count );
		$before = $wpdb->num_queries;
		$this->copy_id( $this->copy( $wall ) );
		$copy_queries = $wpdb->num_queries - $before;
		remove_filter( 'woocommerce_product_class', $count );

		$this->assertLessThanOrEqual( 12, $copy_queries - $baseline_queries, 'Our queries above the baseline of the same writes.' );

		// One load per line, and one per distinct parent: the Wall's corner variation has one parent. Read after the count, so these loads are not counted.
		$lines   = Definition::load( $wall )['lines'];
		$parents = array();
		foreach ( $lines as $line ) {
			$product = wc_get_product( $line['product_id'] );
			if ( $product && $product->get_parent_id() > 0 ) {
				$parents[ $product->get_parent_id() ] = true;
			}
		}
		$this->assertSame( count( $lines ) + count( $parents ), $loads, 'Product loads: one per line and per distinct parent.' );
	}

	private function list_html(): string {
		ob_start();
		ScreenView::render();
		return (string) ob_get_clean();
	}
}
