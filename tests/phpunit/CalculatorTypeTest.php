<?php
/**
 * The calculator post type, capability, guard and cap (SPEC §8 F1).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests;

use Performant\QuantityCalculator\CalculatorType as T;
use WP_UnitTestCase;

/**
 * Covers CalculatorType.
 */
class CalculatorTypeTest extends WP_UnitTestCase {

	private const DEF = '{"inputs":[{"id":"a"}],"lines":[{"id":"b"}]}';

	private function make( array $args = array() ): int {
		$base = array(
			'post_type'  => T::POST_TYPE,
			'post_title' => 'X',
		);
		return self::factory()->post->create( array_merge( $base, $args ) );
	}

	private function set( int $id, array $fields ): void {
		wp_update_post( array( 'ID' => $id ) + $fields );
	}

	private function user( string $role ): int {
		return self::factory()->user->create( array( 'role' => $role ) );
	}

	/**
	 * Undo test_capabilities: it re-registers the type under a filter, and registration is global, so put the default back.
	 */
	public function tear_down(): void {
		remove_all_filters( 'perfqty_capability' );
		T::register();
		parent::tear_down();
	}

	public function test_post_type_arguments() {
		$o = get_post_type_object( T::POST_TYPE );
		$this->assertFalse( $o->public );
		$this->assertFalse( $o->publicly_queryable );
		$this->assertFalse( $o->has_archive );
		$this->assertTrue( $o->show_ui );
		$this->assertFalse( $o->show_in_menu );
		$this->assertFalse( $o->show_in_rest );
		$this->assertTrue( post_type_supports( T::POST_TYPE, 'title' ) );
		$this->assertFalse( post_type_supports( T::POST_TYPE, 'revisions' ) );
	}

	public function test_capabilities() {
		$id = $this->make();
		// WooCommerce's installer gives shop managers this; the test database may not have run it.
		$shop = $this->user( 'subscriber' );
		get_userdata( $shop )->add_cap( 'manage_woocommerce' );
		$this->assertTrue( user_can( $shop, 'edit_post', $id ) );
		$this->assertTrue( user_can( $shop, get_post_type_object( T::POST_TYPE )->cap->publish_posts ) );
		$this->assertTrue( user_can( $shop, 'delete_post', $id ) );
		foreach ( array( 'subscriber', 'author', 'editor' ) as $role ) {
			$this->assertFalse( user_can( $this->user( $role ), 'edit_post', $id ), $role );
		}
		add_filter( 'perfqty_capability', fn() => 'manage_options' );
		T::register(); // The capability is read when the type is registered.
		$this->assertFalse( user_can( $shop, 'edit_post', $id ) );
		$this->assertTrue( user_can( $this->user( 'administrator' ), 'edit_post', $id ) );
	}

	/**
	 * Runs after test_capabilities in declaration order: it sees the capability that tear_down() restored.
	 */
	public function test_capability_restored_for_later_tests() {
		$this->assertSame( 'manage_woocommerce', get_post_type_object( T::POST_TYPE )->cap->edit_posts );
	}

	public function test_meta_registered_not_in_rest() {
		foreach ( array( T::META_DEFINITION, T::META_VERSION, T::META_DRAFT, T::META_PROBLEMS, T::META_CHECKED, T::META_FAILURE ) as $key ) {
			$this->assertTrue( registered_meta_key_exists( 'post', $key, T::POST_TYPE ), $key );
			$this->assertFalse( get_registered_meta_keys( 'post', T::POST_TYPE )[ $key ]['show_in_rest'] );
		}
	}

	public function test_untitled_is_named() {
		$id = $this->make( array( 'post_title' => '' ) );
		$this->assertSame( "Calculator $id", get_post( $id )->post_title );
		$id2 = $this->make();
		$this->set( $id2, array( 'post_title' => '' ) );
		$this->assertSame( "Calculator $id2", get_post( $id2 )->post_title );
	}

	public function test_publish_guard() {
		foreach ( array( 'publish', 'future', 'pending', 'private' ) as $status ) {
			$args = 'future' === $status ? array( 'post_date' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ) : array();
			$id   = $this->make( array_merge( array( 'post_status' => $status ), $args ) );
			$this->assertSame( 'draft', get_post( $id )->post_status, $status );
		}
		$id = $this->make();
		$this->set( $id, array( 'post_status' => 'publish' ) );
		$this->assertSame( 'draft', get_post( $id )->post_status );
		T::allow_publish( $id );
		$this->set( $id, array( 'post_status' => 'publish' ) );
		$this->assertSame( 'publish', get_post( $id )->post_status );

		$id2 = $this->make();
		update_post_meta( $id2, T::META_DEFINITION, self::DEF );
		$this->set( $id2, array( 'post_status' => 'publish' ) );
		$this->assertSame( 'publish', get_post( $id2 )->post_status );
	}

	public function test_password_is_ignored() {
		$id = $this->make();
		update_post_meta( $id, T::META_DEFINITION, self::DEF );
		$this->set(
			$id,
			array(
				'post_status'   => 'publish',
				'post_password' => 'secret',
			)
		);
		$this->assertTrue( T::is_live( $id ) );
		$this->assertContains( $id, T::live_ids() );
	}

	public function test_is_live_and_live_ids() {
		$a = $this->make();
		$b = $this->make();
		$c = $this->make();
		foreach ( array( $a, $b, $c ) as $id ) {
			update_post_meta( $id, T::META_DEFINITION, self::DEF );
		}
		$this->set( $b, array( 'post_status' => 'publish' ) );
		$this->set( $a, array( 'post_status' => 'publish' ) );
		$this->set( $c, array( 'post_status' => 'private' ) );
		$page = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		update_post_meta( $page, T::META_DEFINITION, self::DEF );
		$this->assertTrue( T::is_live( $a ) );
		$this->assertFalse( T::is_live( $c ) );
		$this->assertFalse( T::is_live( $page ) );
		$this->assertFalse( T::is_live( 999999 ) );
		$d = $this->make();
		$this->assertFalse( T::is_live( $d ) );
		update_post_meta( $d, T::META_DEFINITION, 'not json' );
		$this->assertFalse( T::is_live( $d ) );
		$this->assertSame( array( $a, $b ), T::live_ids() );
		wp_trash_post( $a );
		$this->assertFalse( T::is_live( $a ) );
	}

	public function test_cap() {
		for ( $i = 0; $i < 49; $i++ ) {
			$this->make();
		}
		for ( $i = 0; $i < 3; $i++ ) {
			$this->make( array( 'post_status' => 'trash' ) );
		}
		$this->assertFalse( T::at_cap() );
		$this->make( array( 'post_status' => 'draft' ) );
		$this->assertTrue( T::at_cap() );
		add_filter( 'perfqty_max_calculators', fn() => 60 );
		$this->assertFalse( T::at_cap() );
		add_filter( 'perfqty_max_calculators', fn() => 1000, 20 );
		$this->assertSame( 500, T::max() );
		add_filter( 'perfqty_max_calculators', fn() => 0, 30 );
		$this->assertSame( 1, T::max() );
		$this->assertStringContainsString( '1 calculators is the limit.', T::cap_message() );
	}
}
