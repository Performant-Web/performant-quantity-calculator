<?php
/**
 * Front\Embed: the block, the shortcode, the markup and the assets (SPEC §8 F3).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests;

use Performant\QuantityCalculator\Front\Embed;
use Performant\QuantityCalculator\Plugin;
use Performant\QuantityCalculator\Tests\Fixtures\CalculatorsFixture;
use Performant\QuantityCalculator\Tests\Fixtures\CalculatorsV02Fixture;
use WP_UnitTestCase;

/**
 * Covers Embed.
 */
class EmbedTest extends WP_UnitTestCase {

	/**
	 * Fixture ids.
	 *
	 * @var array<string, array<string, int>>
	 */
	private array $ids = array();

	public function set_up(): void {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		$this->ids = CalculatorsFixture::create();
		wp_dequeue_script( 'perfqty-calculator' );
		wp_dequeue_style( 'perfqty-calculator' );
	}

	public function tear_down(): void {
		remove_all_filters( 'perfqty_labels' );
		parent::tear_down();
	}

	public function test_wall_form_logged_out() {
		wp_set_current_user( 0 );
		$html = Embed::render( $this->ids['calculators']['wall'] );
		$this->assertSame( 4, substr_count( $html, 'type="number"' ) );
		$this->assertSame( 4, substr_count( $html, '<label for=' ) );
		$this->assertSame( 4, substr_count( $html, 'inputmode="decimal"' ) );
		foreach ( array( '<form class="perfqty-form" novalidate>', 'data-perfqty-calculator=', 'data-perfqty-version=', 'data-perfqty-rest=', 'data-min=', 'data-max=', 'data-whole="1"', 'aria-live="polite"', 'perfqty-add" disabled', '<noscript>This calculator needs JavaScript.</noscript>' ) as $part ) {
			$this->assertStringContainsString( $part, $html );
		}
		$this->assertStringNotContainsString( 'nonce', $html );
		$this->assertStringNotContainsString( 'product', $html );
		$this->assertStringNotContainsString( 'formula', $html );
		$this->assertStringNotContainsString( '5.33', $html );
		$this->assertStringNotContainsString( '4.50', $html );
	}

	public function test_nonce_when_logged_in() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertStringContainsString( 'data-perfqty-nonce=', Embed::render( $this->ids['calculators']['wall'] ) );
	}

	public function test_not_live_shows_a_note_to_managers_only() {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		get_userdata( $admin )->add_cap( 'manage_woocommerce' );
		wp_set_current_user( $admin );
		$draft = Embed::render( $this->ids['calculators']['draft'] );
		$this->assertStringContainsString( 'This calculator is not published.', $draft );
		$this->assertStringContainsString( 'Edit calculator', $draft );
		$page = Embed::render( $this->ids['pages']['plain'] );
		$this->assertStringContainsString( 'This calculator is not published.', $page );
		$this->assertStringNotContainsString( 'Edit calculator', $page );

		wp_set_current_user( 0 );
		$this->assertSame( '', Embed::render( $this->ids['calculators']['draft'] ) );
		$this->assertSame( '', Embed::render( $this->ids['pages']['plain'] ) );
	}

	public function test_shortcode_and_block_are_registered_and_render() {
		$this->assertTrue( shortcode_exists( 'performant_quantity_calculator' ) );
		$this->assertTrue( \WP_Block_Type_Registry::get_instance()->is_registered( 'performant/quantity-calculator' ) );
		$id = $this->ids['calculators']['wall'];
		$this->assertStringContainsString( 'data-perfqty-calculator="' . $id . '"', do_shortcode( '[performant_quantity_calculator id="' . $id . '"]' ) );
		$this->assertStringContainsString( 'data-perfqty-calculator="' . $id . '"', do_blocks( '<!-- wp:performant/quantity-calculator {"id":' . $id . '} /-->' ) );
	}

	public function test_assets_only_after_a_render() {
		$this->assertFalse( wp_script_is( 'perfqty-calculator', 'enqueued' ) );
		$this->assertFalse( wp_style_is( 'perfqty-calculator', 'enqueued' ) );
		Embed::render( $this->ids['calculators']['wall'] );
		$this->assertTrue( wp_script_is( 'perfqty-calculator', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'perfqty-calculator', 'enqueued' ) );
	}

	public function test_field_ids_are_unique_per_render() {
		$id = $this->ids['calculators']['wall'];
		$a  = Embed::render( $id );
		$b  = Embed::render( $id );
		preg_match_all( '/ id="(perfqty-[^"]+)"/', $a . $b, $m );
		$this->assertSame( count( $m[1] ), count( array_unique( $m[1] ) ) );
	}

	public function test_labels_filter() {
		add_filter( 'perfqty_labels', static fn( $l ) => array_merge( $l, array( 'calculate' => 'Work it out' ) ) );
		$this->assertStringContainsString( '>Work it out</button>', Embed::render( $this->ids['calculators']['wall'] ) );
		$this->assertStringContainsString( 'Work it out', implode( '', (array) wp_scripts()->get_data( 'perfqty-calculator', 'before' ) ) );
	}

	public function test_without_woocommerce_prints_nothing_but_stays_registered() {
		$flag = new \ReflectionProperty( Plugin::class, 'woocommerce_ready' );
		$flag->setAccessible( true );
		$flag->setValue( null, false );
		try {
			$this->assertSame( '', Embed::render( $this->ids['calculators']['wall'] ) );
			$this->assertTrue( shortcode_exists( 'performant_quantity_calculator' ) );
		} finally {
			$flag->setValue( null, true );
		}
	}

	/**
	 * The script reads these keys from perfqtyLabels; a missing one prints "undefined" on the page.
	 */
	public function test_labels_cover_every_key_the_script_reads() {
		$labels = Embed::labels();
		foreach ( array( 'addAll', 'addSome', 'addToCart', 'added', 'changed', 'estimated', 'expired', 'failed', 'gone', 'item', 'notAdded', 'nothing', 'nothingToAdd', 'price', 'quantity', 'reload', 'retry', 'total', 'unreachable', 'viewCart', 'working' ) as $key ) {
			$this->assertArrayHasKey( $key, $labels );
		}
		// calculator.js splits this at %s into the estimate and the delivery note, so both halves must exist.
		$this->assertSame( 1, substr_count( $labels['estimated'], '%s' ) );
		$parts = explode( '%s', $labels['estimated'] );
		$this->assertNotSame( '', trim( $parts[1] ?? '' ) );
	}

	public function test_shortcode_in_a_product_description_shows_the_form() {
		$id      = $this->ids['calculators']['wall'];
		$product = new \WC_Product_Simple();
		$product->set_name( 'Wall kit' );
		$product->set_status( 'publish' );
		$product->set_description( '[performant_quantity_calculator id="' . $id . '"]' );
		$product_id = $product->save();

		$this->go_to( get_permalink( $product_id ) );
		// The description goes through core's content filters, as a shopper's page does; the hook is core's, not ours.
		$html = apply_filters( 'the_content', get_post_field( 'post_content', $product_id ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$this->assertStringContainsString( 'perfqty-form', $html );
		$this->assertStringContainsString( 'Wall length', $html );
	}

	public function test_query_budget_and_no_product_load() {
		global $wpdb;
		$id = $this->ids['calculators']['wall'];
		clean_post_cache( $id );
		$before = $wpdb->num_queries;
		Embed::render( $id );
		$this->assertLessThanOrEqual( 3, $wpdb->num_queries - $before, implode( "\n", array_slice( array_column( (array) $wpdb->queries, 0 ), $before ) ) );
		$loaded = false;
		add_filter(
			'woocommerce_product_object_query_args',
			static function ( $a ) use ( &$loaded ) {
				$loaded = true;
				return $a;
			}
		);
		Embed::render( $id );
		$this->assertFalse( $loaded );
	}

	public function test_floor_choice_is_a_labelled_select_with_keys_only() {
		wp_set_current_user( 0 );
		$floor = \Performant\QuantityCalculator\Tests\Fixtures\CalculatorsV02Fixture::floor();
		$html  = Embed::render( $floor['calculator'] );
		$this->assertSame( 3, substr_count( $html, '<label for=' ) );
		$this->assertMatchesRegularExpression( '/<label for="(perfqty-\d+-layout)">Layout<\/label>.*?<select id="\1" name="layout">/', $html );
		$this->assertStringContainsString( '<option value="straight" selected=\'selected\'>Straight</option><option value="diagonal">Diagonal</option>', $html );
		$this->assertStringNotContainsString( '1.15', $html );
		$this->assertStringNotContainsString( 'Choose…', $html );
		$this->assertStringNotContainsString( 'product', $html );
		$this->assertStringNotContainsString( 'price', $html );
		$this->assertDoesNotMatchRegularExpression( '/<select[^>]*data-(min|max|whole|step)/', $html );
	}

	public function test_floor_width_has_a_unit_select_and_length_is_a_text_field() {
		wp_set_current_user( 0 );
		$floor                    = \Performant\QuantityCalculator\Tests\Fixtures\CalculatorsV02Fixture::floor();
		$def                      = \Performant\QuantityCalculator\Definition::load( $floor['calculator'] );
		$def['inputs'][0]['help'] = 'Such as 10 ft 6 in';
		$checked                  = \Performant\QuantityCalculator\Definition::check( $def );
		$this->assertTrue( ! empty( $checked['ok'] ) );
		\Performant\QuantityCalculator\Definition::store( $floor['calculator'], $checked['definition'] );
		$html = Embed::render( $floor['calculator'] );
		$this->assertStringContainsString( 'Such as 10 ft 6 in', $html );
		$this->assertMatchesRegularExpression( '/<select class="perfqty-unit-select" data-perfqty-unit="width" id="[^"]+" aria-label="Unit for Width"><option value="0">ft<\/option><option value="1">m<\/option><\/select>/', $html );
		$this->assertStringNotContainsString( '3.28084', $html );
		$this->assertMatchesRegularExpression( '/<input type="text"[^>]*name="length"[^>]*aria-describedby="[^"]*-help"/', $html );
		$this->assertDoesNotMatchRegularExpression( '/<input[^>]*name="length"[^>]*data-(min|max)/', $html );
	}

	public function test_a_choice_without_a_default_starts_with_choose() {
		wp_set_current_user( 0 );
		$floor = \Performant\QuantityCalculator\Tests\Fixtures\CalculatorsV02Fixture::floor();
		$def   = \Performant\QuantityCalculator\Definition::load( $floor['calculator'] );
		foreach ( $def['inputs'] as $k => $input ) {
			if ( 'layout' === $input['key'] ) {
				$def['inputs'][ $k ]['default'] = null;
			}
		}
		$checked = \Performant\QuantityCalculator\Definition::check( $def );
		$this->assertTrue( ! empty( $checked['ok'] ) );
		\Performant\QuantityCalculator\Definition::store( $floor['calculator'], $checked['definition'] );
		$html = Embed::render( $floor['calculator'] );
		$this->assertStringContainsString( '<option value="" selected>Choose…</option><option value="straight">Straight</option>', $html );
	}

	public function test_floor_page_budget_and_no_product_load() {
		global $wpdb;
		wp_set_current_user( 0 );
		$floor = \Performant\QuantityCalculator\Tests\Fixtures\CalculatorsV02Fixture::floor();
		$id    = $floor['calculator'];
		clean_post_cache( $id );
		$before = $wpdb->num_queries;
		Embed::render( $id );
		$this->assertLessThanOrEqual( 3, $wpdb->num_queries - $before, implode( "\n", array_slice( array_column( (array) $wpdb->queries, 0 ), $before ) ) );
		$loaded = false;
		add_filter(
			'woocommerce_product_object_query_args',
			static function ( $a ) use ( &$loaded ) {
				$loaded = true;
				return $a;
			}
		);
		Embed::render( $id );
		$this->assertFalse( $loaded );
	}

	public function test_the_floor_page_before_interaction_holds_no_sample_product_id_or_price() {
		$floor = CalculatorsV02Fixture::floor();
		$html  = Embed::render( $floor['calculator'] );
		$this->assertStringNotContainsString( 'sample', strtolower( $html ) );
		$this->assertStringNotContainsString( (string) $floor['products']['tile_sample'], $html );
		$this->assertStringNotContainsString( '1.00', $html );
		$this->assertStringNotContainsString( 'perfqty-samples', $html );
	}
}
