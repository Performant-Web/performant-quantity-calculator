<?php
/**
 * Admin\Editor: the meta box, the save, the draft and the cap (SPEC §8 F1).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests\Admin;

use Performant\QuantityCalculator\Admin\Editor;
use Performant\QuantityCalculator\Admin\EditorChoice;
use Performant\QuantityCalculator\Admin\EditorForm;
use Performant\QuantityCalculator\Calculation;
use Performant\QuantityCalculator\CalculatorType;
use Performant\QuantityCalculator\Definition;
use Performant\QuantityCalculator\Problems;
use Performant\QuantityCalculator\Tests\Fixtures\CalculatorsFixture;
use Performant\QuantityCalculator\Tests\Fixtures\CalculatorsV02Fixture;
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

	public function test_each_product_picker_has_a_label_naming_its_row() {
		$html = $this->box( (int) CalculatorsV02Fixture::floor()['calculator'] );
		preg_match_all( '/<select class="wc-product-search" id="([^"]+)"/', $html, $pickers );
		$this->assertNotEmpty( $pickers[1] );
		foreach ( $pickers[1] as $id ) {
			$this->assertMatchesRegularExpression( '/<label for="' . preg_quote( $id, '/' ) . '" class="screen-reader-text">[^<]* for item \d+<\/label>/', $html );
		}
		$this->assertStringContainsString( 'Sample product for item 1', $html );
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

	public function test_a_save_with_a_sample_stays_within_the_budget() {
		$form = $this->floor_form();
		$id   = $this->new_calculator();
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
		// Three line products (Tile, Adhesive, Sale brick) and the Tile sample: four loads, no variation parent.
		$this->assertSame( 4, $loads );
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

	/**
	 * The Floor calculator as the form posts it: every value text, a choice's options and a line's condition nested.
	 *
	 * @return array<string, mixed>
	 */
	private function floor_form(): array {
		$floor = CalculatorsV02Fixture::floor();
		$d     = (array) Definition::load( $floor['calculator'] );
		$text  = static function ( $row ) use ( &$text ) {
			if ( is_array( $row ) ) {
				return array_map( $text, $row );
			}
			return is_bool( $row ) ? ( $row ? '1' : '0' ) : (string) $row;
		};
		return array(
			'waste'  => (string) $d['waste'],
			'note'   => (string) $d['note'],
			'inputs' => $text( $d['inputs'] ),
			'lines'  => $text( $d['lines'] ),
		);
	}

	public function test_the_floor_form_is_saved_as_the_server_rules_store_it() {
		$form = $this->floor_form();
		$id   = $this->new_calculator();
		$this->submit( $id, $form );

		$ids    = get_posts(
			array(
				'post_type' => CalculatorType::POST_TYPE,
				'title'     => 'Floor',
				'fields'    => 'ids',
			)
		);
		$floor  = (array) Definition::load( (int) $ids[0] );
		$stored = (array) Definition::load( $id );
		$this->assertFalse( metadata_exists( 'post', $id, CalculatorType::META_DRAFT ) );
		$this->assertSame( 'choice', $stored['inputs'][2]['type'] );
		$this->assertSame( 'straight', $stored['inputs'][2]['default'] );
		$this->assertSame( array( 'straight', 'diagonal' ), array_column( $stored['inputs'][2]['options'], 'key' ) );
		$this->assertSame( 1.15, $stored['inputs'][2]['options'][1]['value'] );
		$this->assertSame( array( 'diagonal' ), $stored['lines'][2]['show_if']['is'] );
		$this->assertSame( $floor['inputs'], $stored['inputs'] );
		$this->assertSame( $floor['lines'], $stored['lines'] );
	}

	/**
	 * The fields of the server-drawn form, as a browser without JavaScript sends them: names and values,
	 * no disabled field, a checkbox only when ticked, a select's chosen option (or its first).
	 *
	 * @param string $html The meta box.
	 * @return array<string, mixed> The posted `perfqty` array.
	 */
	private function posted_by_a_browser_without_js( string $html ): array {
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM property names.
		$doc = new \DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?>' . $html );
		$pairs = array();
		foreach ( ( new \DOMXPath( $doc ) )->query( '//input[@name] | //select[@name] | //textarea[@name]' ) as $field ) {
			$name = $field->getAttribute( 'name' );
			if ( 0 !== strpos( $name, 'perfqty[' ) || $field->hasAttribute( 'disabled' ) ) {
				continue;
			}
			if ( 'select' === $field->tagName ) {
				$value = null;
				foreach ( $field->getElementsByTagName( 'option' ) as $option ) {
					$value = $value ?? $option->getAttribute( 'value' );
					if ( $option->hasAttribute( 'selected' ) ) {
						$value = $option->getAttribute( 'value' );
					}
				}
			} elseif ( 'textarea' === $field->tagName ) {
				$value = $field->textContent;
			} elseif ( in_array( $field->getAttribute( 'type' ), array( 'checkbox', 'radio' ), true ) ) {
				if ( ! $field->hasAttribute( 'checked' ) ) {
					continue;
				}
				$value = $field->hasAttribute( 'value' ) ? $field->getAttribute( 'value' ) : 'on';
			} else {
				$value = $field->getAttribute( 'value' );
			}
			$pairs[] = rawurlencode( $name ) . '=' . rawurlencode( (string) $value );
		}
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		parse_str( implode( '&', $pairs ), $posted );
		return $posted['perfqty'] ?? array();
	}

	public function test_the_server_drawn_form_posted_without_javascript_saves_the_floor_definition() {
		$floor_id = (int) CalculatorsV02Fixture::floor()['calculator'];
		$posted   = $this->posted_by_a_browser_without_js( $this->box( $floor_id ) );
		$this->assertSame( 'choice', $posted['inputs'][2]['type'] );
		$this->assertNotEmpty( $posted['lines'][2]['show_if']['input'] );
		$id = $this->new_calculator();
		$this->submit( $id, $posted );

		$this->assertFalse( metadata_exists( 'post', $id, CalculatorType::META_DRAFT ) );
		$floor  = (array) Definition::load( $floor_id );
		$stored = (array) Definition::load( $id );
		$this->assertSame( 'choice', $stored['inputs'][2]['type'] );
		$this->assertNotEmpty( $stored['lines'][2]['show_if'] );
		// Self-check: upper-casing every option label in EditorChoice::posted_options() makes this assertion fail.
		$this->assertSame( $floor['inputs'], $stored['inputs'] );
		$this->assertSame( $floor['lines'], $stored['lines'] );
	}

	public function test_the_blank_rows_of_the_form_change_nothing() {
		$form                         = $this->floor_form();
		$form['inputs'][]             = array_merge( EditorForm::BLANK_INPUT, array( 'options' => array( EditorChoice::BLANK_OPTION ) ) );
		$form['lines'][]              = array_merge( EditorForm::BLANK_LINE, array( 'show_if' => array( 'input' => '' ) ) );
		$form['inputs'][0]['options'] = array( EditorChoice::BLANK_OPTION );
		$id                           = $this->new_calculator();
		$this->submit( $id, $form );
		$this->assertCount( 3, (array) Definition::load( $id )['inputs'] );
		$this->assertCount( 3, (array) Definition::load( $id )['lines'] );
	}

	/**
	 * Each F10 error: the changes to the Floor form (path to value), the id of the field and the text.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
	 */
	public static function f10_errors(): array {
		$straight = array(
			'key'   => 'straight',
			'label' => 'Straight',
			'value' => '1',
		);
		return array(
			'type'          => array( array( 'inputs.2.type' => 'weird' ), 'inputs-2-type', 'Choose a type.' ),
			'one option'    => array(
				array(
					'inputs.2.options'   => array( $straight ),
					'inputs.2.default'   => '',
					'lines.2.show_if.is' => array( 'straight' ),
				),
				'inputs-2-options',
				'Add at least two options.',
			),
			'option key'    => array( array( 'inputs.2.options.0.key' => 'Bad Key' ), 'inputs-2-options-0-key', 'Use a lower-case letter, then letters, digits or underscores, 20 at most.' ),
			'duplicate key' => array( array( 'inputs.2.options.1.key' => 'straight' ), 'inputs-2-options-1-key', 'Two options use the key "straight".' ),
			'option label'  => array( array( 'inputs.2.options.0.label' => '' ), 'inputs-2-options-0-label', 'Enter a label.' ),
			'option value'  => array( array( 'inputs.2.options.1.value' => 'abc' ), 'inputs-2-options-1-value', 'Enter a number for this option.' ),
			'default'       => array( array( 'inputs.2.default' => 'nope' ), 'inputs-2-default-choice', 'Choose one of the options as the default.' ),
			'not a choice'  => array( array( 'lines.2.show_if.input' => 'length' ), 'lines-2-show_if-input', 'Choose a choice input for this condition.' ),
			'no answer'     => array( array( 'lines.2.show_if.is' => array() ), 'lines-2-show_if-input', "Choose at least one of the input's options." ),
		);
	}

	/**
	 * Set a value in the form at a dotted path.
	 *
	 * @param array<string, mixed> $form  The form.
	 * @param string               $path  Dotted path.
	 * @param mixed                $value The value.
	 */
	private function set_at( array &$form, string $path, $value ): void {
		$node = &$form;
		foreach ( explode( '.', $path ) as $step ) {
			$node = &$node[ $step ];
		}
		$node = $value;
	}

	/**
	 * Each F10 error is beside its field and the draft keeps what was typed.
	 *
	 * @dataProvider f10_errors
	 *
	 * @param array<string, mixed> $changes Changes to the Floor form.
	 * @param string               $field   Id suffix of the field (and of its error).
	 * @param string               $text    The error text.
	 */
	public function test_each_f10_error_is_beside_its_field_and_the_draft_keeps_the_typing( $changes, $field, $text ) {
		$form = $this->floor_form();
		foreach ( $changes as $path => $value ) {
			$this->set_at( $form, $path, $value );
		}
		$id = $this->new_calculator();
		$this->submit( $id, $form );

		$this->assertNull( Definition::load( $id ) );
		$draft = json_decode( (string) get_post_meta( $id, CalculatorType::META_DRAFT, true ), true );
		$this->assertSame( $form['inputs'][2]['type'], $draft['inputs'][2]['type'] );
		if ( 'choice' === $form['inputs'][2]['type'] ) { // A type that is not a choice has no options to keep.
			$this->assertSame( $form['inputs'][2]['options'], $draft['inputs'][2]['options'] );
		}
		$this->assertSame( $form['lines'][2]['show_if'], $draft['lines'][2]['show_if'] ?? null );
		$html = $this->box( $id );
		if ( 'inputs-2-options' !== $field ) { // Skipped for the options table as a whole: it has no field of its own to point at.
			$this->assertMatchesRegularExpression( '/id="perfqty-f-' . $field . '"[^>]*aria-describedby="perfqty-err-' . $field . '"/', $html );
		}
		$this->assertMatchesRegularExpression( '/<p class="error-message" id="perfqty-err-' . $field . '">' . preg_quote( esc_html( $text ), '/' ) . '<\/p>/', $html );
	}

	/**
	 * Each F11 error: the changes to the Floor form, the id of the field and the text.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
	 */
	public static function f11_errors(): array {
		$unit = static fn( $name, $factor ) => array(
			'unit'   => $name,
			'factor' => $factor,
		);
		return array(
			'a 4th unit'       => array( array( 'inputs.1.units' => array( $unit( 'a', '1' ), $unit( 'b', '2' ), $unit( 'c', '3' ), $unit( 'd', '4' ) ) ), 'inputs-1-units', 'A unit switch can have 3 other units.' ),
			'a repeated unit'  => array( array( 'inputs.1.units.0.unit' => 'ft' ), 'inputs-1-units-0-unit', 'Enter a unit name (20 characters at most) that is different from the others.' ),
			'a factor'         => array( array( 'inputs.1.units.0.factor' => '0' ), 'inputs-1-units-0-factor', 'Enter a factor from 0.000001 to 1,000,000.' ),
			'whole with units' => array( array( 'inputs.1.whole' => '1' ), 'inputs-1-whole', "Whole numbers can't be combined with a unit switch." ),
			'feet whole'       => array(
				array(
					'inputs.0.whole' => '1',
				),
				'inputs-0-whole',
				"Feet and inches can't be limited to whole numbers.",
			),
			'feet with units'  => array( array( 'inputs.0.units' => array( $unit( 'm', '3.28084' ) ) ), 'inputs-0-units', "Feet and inches can't have a unit switch." ),
			'feet min'         => array( array( 'inputs.0.min' => '-1' ), 'inputs-0-min', 'The smallest value must be 0 or more.' ),
		);
	}

	/**
	 * Each F11 error is beside its field.
	 *
	 * @dataProvider f11_errors
	 *
	 * @param array<string, mixed> $changes Changes to the Floor form.
	 * @param string               $field   Id suffix of the field (and of its error).
	 * @param string               $text    The error text.
	 */
	public function test_each_f11_error_is_beside_its_field( $changes, $field, $text ) {
		$form = $this->floor_form();
		foreach ( $changes as $path => $value ) {
			$this->set_at( $form, $path, $value );
		}
		$id = $this->new_calculator();
		$this->submit( $id, $form );

		$this->assertNull( Definition::load( $id ) );
		$html = $this->box( $id );
		$this->assertMatchesRegularExpression( '/<p class="error-message" id="perfqty-err-' . $field . '">' . preg_quote( esc_html( $text ), '/' ) . '<\/p>/', $html );
	}

	public function test_the_form_draws_the_other_units_and_the_feet_and_inches_type() {
		$html = $this->box( (int) CalculatorsV02Fixture::floor()['calculator'] );
		$this->assertStringContainsString( '<option value="feet_inches" selected', $html );
		$this->assertStringContainsString( 'name="perfqty[inputs][1][units][0][factor]"', $html );
		$this->assertStringContainsString( 'value="3.28084"', $html );
	}

	public function test_the_form_draws_the_options_and_the_condition_of_the_floor_calculator() {
		$html = $this->box( (int) CalculatorsV02Fixture::floor()['calculator'] );
		$this->assertStringContainsString( 'name="perfqty[inputs][2][type]"', $html );
		$this->assertStringContainsString( '<option value="choice" selected', $html );
		$this->assertStringContainsString( 'name="perfqty[inputs][2][options][1][value]"', $html );
		$this->assertStringContainsString( 'name="perfqty[lines][2][show_if][input]"', $html );
		$this->assertMatchesRegularExpression( '/name="perfqty\[lines\]\[2\]\[show_if\]\[is\]\[\]" value="diagonal" checked/', $html );
	}

	/**
	 * Each F12 error: the changes to the Floor form (line 1 is the Tile line, which offers the sample), the field's id and the text.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
	 */
	public static function f12_errors(): array {
		return array(
			'a missing product' => array( array( 'lines.0.sample.product_id' => '999999' ), 'lines-0-sample-product_id', 'Choose a simple product or one variation.' ),
			'the own product'   => array( array( 'lines.0.sample.product_id' => 'own' ), 'lines-0-sample-product_id', 'Choose a different product for the sample.' ),
			'a limit'           => array( array( 'lines.0.sample.max_per_order' => '11' ), 'lines-0-sample-max_per_order', 'Enter a whole number from 1 to 10.' ),
			'a long label'      => array( array( 'lines.0.sample.label' => str_repeat( 'a', 81 ) ), 'lines-0-sample-label', '80 characters at most.' ),
			'an open attribute' => array( array( 'lines.0.sample.product_id' => 'open' ), 'lines-0-sample-product_id', 'This variation leaves an attribute open. Choose a variation with every attribute set.' ),
		);
	}

	/**
	 * A variation whose one attribute is left as "Any" (an empty value), for the F12 "open" error.
	 */
	private function open_variation(): int {
		$parent = new \WC_Product_Variable();
		$parent->set_name( 'Open corner' );
		$parent->set_status( 'publish' );
		$attr = new \WC_Product_Attribute();
		$attr->set_name( 'Angle' );
		$attr->set_options( array( '90', '45' ) );
		$attr->set_visible( true );
		$attr->set_variation( true );
		$parent->set_attributes( array( $attr ) );
		$parent->save();
		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_attributes( array( 'angle' => '' ) );
		$variation->set_status( 'publish' );
		$variation->save();
		return $variation->get_id();
	}

	/**
	 * Each F12 error is beside its field.
	 *
	 * @dataProvider f12_errors
	 *
	 * @param array<string, mixed> $changes Changes to the Floor form.
	 * @param string               $field   Id suffix of the field (and of its error).
	 * @param string               $text    The error text.
	 */
	public function test_each_f12_error_is_beside_its_field( $changes, $field, $text ) {
		$form = $this->floor_form();
		foreach ( $changes as $path => $value ) {
			if ( 'own' === $value ) {
				$value = $form['lines'][0]['product_id'];
			} elseif ( 'open' === $value ) {
				$value = $this->open_variation();
			}
			$this->set_at( $form, $path, $value );
		}
		$id = $this->new_calculator();
		$this->submit( $id, $form );

		$this->assertNull( Definition::load( $id ) );
		$html = $this->box( $id );
		$this->assertMatchesRegularExpression( '/<p class="error-message" id="perfqty-err-' . $field . '">' . preg_quote( esc_html( $text ), '/' ) . '<\/p>/', $html );
	}

	public function test_the_saved_sample_shows_its_price_and_shipping_class() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$html = $this->box( (int) CalculatorsV02Fixture::floor()['calculator'] );
		$this->assertStringContainsString( 'name="perfqty[lines][0][sample][max_per_order]"', $html );
		$this->assertMatchesRegularExpression( '/data-perfqty-sample-facts>.*1\.00.*small-parcel.*Edit product/s', $html );
	}

	public function test_a_line_without_a_sample_posts_none() {
		$form = $this->floor_form();
		$this->set_at(
			$form,
			'lines.1.sample',
			array(
				'product_id'    => '',
				'label'         => '',
				'max_per_order' => '1',
			)
		);
		$id = $this->new_calculator();
		$this->submit( $id, $form );
		$this->assertArrayNotHasKey( 'sample', (array) Definition::load( $id )['lines'][1] );
	}
}
