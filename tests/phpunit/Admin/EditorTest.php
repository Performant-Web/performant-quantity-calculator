<?php
/**
 * Admin\Editor: the meta box, the save, the draft and the cap (SPEC §8 F1).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests\Admin;

use Performant\QuantityCalculator\Admin\Editor;
use Performant\QuantityCalculator\Admin\EditorForm;
use Performant\QuantityCalculator\Calculation;
use Performant\QuantityCalculator\CalculatorType;
use Performant\QuantityCalculator\Definition;
use Performant\QuantityCalculator\Problems;
use Performant\QuantityCalculator\Tests\Fixtures\CalculatorsFixture;
use RuntimeException;
use WP_UnitTestCase;

/**
 * Covers Editor.
 */
class EditorTest extends WP_UnitTestCase {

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
		$user      = self::factory()->user->create( array( 'role' => 'shop_manager' ) );
		get_userdata( $user )->add_cap( 'manage_woocommerce' );
		wp_set_current_user( $user );
	}

	public function tear_down(): void {
		$_POST = array();
		$_GET  = array();
		parent::tear_down();
	}

	/**
	 * A stored definition as the form posts it: every value text.
	 *
	 * @param int $id Calculator id.
	 * @return array<string, mixed>
	 */
	private function form_of( int $id ): array {
		$d    = (array) Definition::load( $id );
		$form = array(
			'waste'  => (string) $d['waste'],
			'note'   => (string) $d['note'],
			'inputs' => array(),
			'lines'  => array(),
		);
		foreach ( $d['inputs'] as $row ) {
			$row['whole']     = $row['whole'] ? '1' : '0';
			$row['default']   = null === $row['default'] ? '' : (string) $row['default'];
			$form['inputs'][] = array_map( 'strval', $row );
		}
		foreach ( $d['lines'] as $row ) {
			$row['waste']    = $row['waste'] ? '1' : '0';
			$form['lines'][] = array_map( 'strval', $row );
		}
		return $form;
	}

	/**
	 * Post a form for a calculator and save it with a status, as the edit screen does.
	 *
	 * @param int                  $id     Calculator id.
	 * @param array<string, mixed> $form   The form.
	 * @param string               $status Status asked for.
	 */
	private function submit( int $id, array $form, string $status = 'publish' ): void {
		$_POST = array(
			'perfqty'              => wp_slash( $form ),
			'perfqty_editor_nonce' => wp_create_nonce( 'perfqty_editor_' . $id ),
		);
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => $status,
			)
		);
	}

	/**
	 * A new calculator, as the edit screen's auto-draft becomes one.
	 */
	private function new_calculator(): int {
		return (int) self::factory()->post->create(
			array(
				'post_type'   => CalculatorType::POST_TYPE,
				'post_status' => 'draft',
			)
		);
	}

	/**
	 * The meta box's HTML.
	 *
	 * @param int $id Calculator id.
	 */
	private function box( int $id ): string {
		ob_start();
		EditorForm::render( get_post( $id ) );
		return (string) ob_get_clean();
	}

	/**
	 * The caps editor.js gets are the caps Definition enforces, so the two cannot drift (SPEC §6.9, §9).
	 */
	public function test_script_caps_are_the_definition_caps() {
		$method = new \ReflectionMethod( Editor::class, 'script_settings' );
		$method->setAccessible( true );
		$settings = $method->invoke( null, $this->ids['calculators']['wall'] );

		$this->assertSame( Definition::MAX_INPUTS, $settings['caps']['inputs'] );
		$this->assertSame( Definition::MAX_LINES, $settings['caps']['lines'] );
		$this->assertSame( 12, $settings['caps']['inputs'] );
		$this->assertSame( 20, $settings['caps']['lines'] );
	}

	public function test_valid_wall_is_stored_and_published() {
		$id = $this->new_calculator();
		$this->submit( $id, $this->form_of( $this->ids['calculators']['wall'] ) );
		$d = Definition::load( $id );
		$this->assertCount( 4, $d['inputs'] );
		$this->assertCount( 4, $d['lines'] );
		$this->assertSame( 12, strlen( (string) get_post_meta( $id, CalculatorType::META_VERSION, true ) ) );
		$this->assertSame( array(), Problems::get( $id ) );
		$this->assertSame( '[]', get_post_meta( $id, CalculatorType::META_PROBLEMS, true ) );
		$this->assertNotNull( Problems::checked( $id ) );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertStringContainsString( '[performant_quantity_calculator id=&quot;' . $id . '&quot;]', $this->box( $id ) );
	}

	public function test_invalid_edit_of_live_calculator_becomes_a_draft() {
		$id      = $this->ids['calculators']['wall'];
		$version = get_post_meta( $id, CalculatorType::META_VERSION, true );
		$stored  = get_post_meta( $id, CalculatorType::META_DEFINITION, true );
		$form    = $this->form_of( $id );

		$form['lines'][0]['formula'] = 'length *';
		$this->submit( $id, $form );

		$this->assertSame( $stored, get_post_meta( $id, CalculatorType::META_DEFINITION, true ) );
		$this->assertSame( $version, get_post_meta( $id, CalculatorType::META_VERSION, true ) );
		$draft = json_decode( (string) get_post_meta( $id, CalculatorType::META_DRAFT, true ), true );
		$this->assertSame( 'length *', $draft['lines'][0]['formula'] );
		$html = $this->box( $id );
		$this->assertStringContainsString( 'These changes are not live yet. Fix the errors and save.', $html );
		$this->assertStringContainsString( 'name="perfqty[lines][0][formula]"', $html );
		$this->assertStringContainsString( 'aria-describedby="perfqty-err-lines-0-formula"', $html );
		$this->assertStringContainsString( 'The formula is incomplete or has a symbol out of place at position', $html );
		$this->assertStringContainsString( 'Discard changes', $html );
		$typed  = array(
			'length'   => 40.0,
			'height'   => 8.0,
			'openings' => 21.0,
			'corners'  => 4.0,
		);
		$result = Calculation::run( (array) Definition::load( $id ), $typed );
		$this->assertSame( 62, $result['rows'][0]['quantity'] );
	}

	public function test_field_error_is_styled_by_a_wordpress_class_not_inline() {
		$id   = $this->ids['calculators']['wall'];
		$form = $this->form_of( $id );

		$form['lines'][0]['formula'] = 'length *';
		$this->submit( $id, $form );
		$html = $this->box( $id );
		$this->assertStringContainsString( 'id="perfqty-err-lines-0-formula"', $html );
		$this->assertStringContainsString( 'class="error-message"', $html );
		$this->assertStringNotContainsString( 'style=', $html );
	}

	public function test_discard_with_a_valid_nonce() {
		$id = $this->ids['calculators']['wall'];
		Definition::store_draft( $id, array( 'waste' => '1' ) );
		$_GET = array(
			'post'     => (string) $id,
			'_wpnonce' => wp_create_nonce( 'perfqty_discard_' . $id ),
		);
		add_filter(
			'wp_redirect',
			static function ( $location ) {
				throw new RuntimeException( (string) $location );
			}
		);
		try {
			Editor::discard();
			$this->fail( 'No redirect.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( get_edit_post_link( $id, 'raw' ), $e->getMessage() );
		}
		$this->assertFalse( metadata_exists( 'post', $id, CalculatorType::META_DRAFT ) );
	}

	public function test_discard_with_a_bad_nonce_dies_with_403() {
		$id = $this->ids['calculators']['wall'];
		Definition::store_draft( $id, array( 'waste' => '1' ) );
		$_GET   = array(
			'post'     => (string) $id,
			'_wpnonce' => 'bad',
		);
		$status = 0;
		add_filter(
			'wp_die_handler',
			static function () use ( &$status ) {
				return static function ( $message, $title, $args ) use ( &$status ) {
					$status = $args['response'] ?? var_export( $args, true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
					throw new RuntimeException( 'died' );
				};
			}
		);
		try {
			Editor::discard();
			$this->fail( 'Did not die.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 403, $status );
		}
		$this->assertTrue( metadata_exists( 'post', $id, CalculatorType::META_DRAFT ) );
	}

	public function test_new_calculator_with_bad_definition_stays_a_draft() {
		$p    = $this->ids['products'];
		$id   = $this->new_calculator();
		$form = $this->form_of( $this->ids['calculators']['wall'] );

		$form['inputs'][1]['key'] = 'length';
		$this->submit( $id, $form );
		$this->assertSame( 'draft', get_post_status( $id ) );
		$this->assertStringContainsString( 'Two inputs use the key &quot;length&quot;.', $this->box( $id ) );

		foreach ( array( $p['corner'], $p['draft'] ) as $product ) {
			$form                           = $this->form_of( $this->ids['calculators']['wall'] );
			$form['lines'][0]['product_id'] = (string) $product;
			$this->submit( $id, $form );
			$this->assertStringContainsString( 'Choose a simple product or one variation.', $this->box( $id ) );
			$this->assertSame( 'draft', get_post_status( $id ) );
		}
		$grouped = new \WC_Product_Grouped();
		$grouped->set_name( 'Group' );
		$grouped->set_status( 'publish' );
		$form                           = $this->form_of( $this->ids['calculators']['wall'] );
		$form['lines'][0]['product_id'] = (string) $grouped->save();
		$this->submit( $id, $form );
		$this->assertStringContainsString( 'Choose a simple product or one variation.', $this->box( $id ) );
	}

	public function test_cap_replaces_the_editor_on_the_add_screen() {
		add_filter( 'perfqty_max_calculators', static fn() => 3 );
		global $wp_meta_boxes;
		$screen = CalculatorType::POST_TYPE;
		add_meta_box( 'submitdiv', 'Publish', '__return_empty_string', $screen, 'side', 'core' );
		$auto = self::factory()->post->create_and_get(
			array(
				'post_type'   => $screen,
				'post_status' => 'auto-draft',
			)
		);
		Editor::add_meta_box( $auto );
		$this->assertEmpty( $wp_meta_boxes[ $screen ]['side']['core']['submitdiv'] );
		ob_start();
		EditorForm::render( $auto );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( CalculatorType::cap_message(), html_entity_decode( $html ) );
		$this->assertStringNotContainsString( 'perfqty[inputs]', $html );
	}

	/**
	 * Make a screen current, as the admin does before admin_enqueue_scripts.
	 *
	 * @param string $screen Screen id, such as `perfqty_calc` or `dashboard`.
	 * @param int    $post   Post id for the global post, 0 for none.
	 */
	private function enqueue_on( string $screen, int $post ): void {
		wp_dequeue_script( 'perfqty-editor' );
		wp_deregister_script( 'perfqty-editor' );
		$GLOBALS['post'] = $post ? get_post( $post ) : null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Sets the screen up for the test.
		set_current_screen( $screen );
		Editor::enqueue();
	}

	public function test_script_is_enqueued_on_the_calculator_edit_screen_only() {
		$this->enqueue_on( 'dashboard', 0 );
		$this->assertFalse( wp_script_is( 'perfqty-editor', 'enqueued' ) );
		$this->enqueue_on( 'post', self::factory()->post->create() );
		$this->assertFalse( wp_script_is( 'perfqty-editor', 'enqueued' ) );
		$this->enqueue_on( CalculatorType::POST_TYPE, $this->ids['calculators']['wall'] );
		$this->assertTrue( wp_script_is( 'perfqty-editor', 'enqueued' ) );
		$this->assertStringContainsString( 'perfqtyEditor', (string) wp_scripts()->get_data( 'perfqty-editor', 'data' ) );
	}

	public function test_stylesheet_is_enqueued_on_the_calculator_edit_screen_only() {
		wp_dequeue_style( 'perfqty-editor' );
		$this->enqueue_on( 'dashboard', 0 );
		$this->assertFalse( wp_style_is( 'perfqty-editor', 'enqueued' ) );
		$this->enqueue_on( CalculatorType::POST_TYPE, $this->ids['calculators']['wall'] );
		$this->assertTrue( wp_style_is( 'perfqty-editor', 'enqueued' ) );
	}

	public function test_script_is_not_enqueued_on_the_add_screen_at_the_cap() {
		add_filter( 'perfqty_max_calculators', static fn() => 3 );
		$auto = self::factory()->post->create(
			array(
				'post_type'   => CalculatorType::POST_TYPE,
				'post_status' => 'auto-draft',
			)
		);
		$this->enqueue_on( CalculatorType::POST_TYPE, $auto );
		$this->assertFalse( wp_script_is( 'perfqty-editor', 'enqueued' ) );
	}

	public function test_valid_save_stays_within_the_budget() {
		$id   = $this->new_calculator();
		$form = $this->form_of( $this->ids['calculators']['wall'] );
		global $wpdb;
		$loads = 0;
		add_filter(
			'woocommerce_product_class',
			static function ( $class_name ) use ( &$loads ) {
				++$loads;
				return $class_name;
			}
		);
		$http = 0;
		add_filter(
			'pre_http_request',
			static function ( $pre ) use ( &$http ) {
				++$http;
				return $pre;
			}
		);
		if ( defined( 'SAVEQUERIES' ) && ! SAVEQUERIES ) {
			$this->markTestSkipped( 'SAVEQUERIES is false, so the queries cannot be counted.' );
		}
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own constant.
		}
		$wpdb->queries = array();
		$this->submit( $id, $form );
		// Prove the measurement worked: an empty list would pass every bound below.
		$this->assertNotEmpty( $wpdb->queries, 'SAVEQUERIES recorded nothing.' );
		$ours = array();
		foreach ( $wpdb->queries as $query ) {
			if ( 1 === preg_match( '/Performant\\\\QuantityCalculator\\\\(?!Tests)/', (string) $query[2] ) ) {
				$ours[] = $query[0];
			}
		}
		$this->assertGreaterThanOrEqual( 1, count( $ours ), 'The save wrote no query of ours; the stack filter matched nothing.' );
		$this->assertLessThanOrEqual( 16, count( $ours ), implode( "\n", $ours ) );
		// Four line products plus the Corner block's parent: five loads, no more, no fewer.
		$this->assertSame( 5, $loads );
		$this->assertSame( 0, $http );
	}

	public function test_a_subscriber_changes_nothing() {
		$id = $this->ids['calculators']['wall'];
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$stored = get_post_meta( $id, CalculatorType::META_DEFINITION, true );
		$form   = $this->form_of( $id );

		$form['waste'] = '20';
		$_POST         = array(
			'perfqty'              => wp_slash( $form ),
			'perfqty_editor_nonce' => wp_create_nonce( 'perfqty_editor_' . $id ),
		);
		Editor::save( $id );
		$this->assertSame( $stored, get_post_meta( $id, CalculatorType::META_DEFINITION, true ) );
		$this->assertFalse( metadata_exists( 'post', $id, CalculatorType::META_DRAFT ) );
	}
}
