<?php
/**
 * Activation, the schema version, uninstall with "Keep data", multisite walks and the privacy text
 * (SPEC §11, §13, §14).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests;

use Performant\QuantityCalculator\CalculatorType;
use Performant\QuantityCalculator\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers Lifecycle.
 */
class LifecycleTest extends WP_UnitTestCase {

	private const OPTIONS = array( 'perfqty_db_version', 'perfqty_state', 'perfqty_keep_data' );

	/**
	 * Three calculators (published, draft, trashed), each with meta, and the three options.
	 *
	 * @return int[] Calculator ids.
	 */
	private function seed(): array {
		$ids = array();
		foreach ( array( 'publish', 'draft', 'trash' ) as $status ) {
			$id = self::factory()->post->create(
				array(
					'post_type'   => CalculatorType::POST_TYPE,
					'post_title'  => $status,
					'post_status' => $status,
				)
			);
			update_post_meta( $id, CalculatorType::META_DEFINITION, '{"inputs":[],"lines":[]}' );
			update_post_meta( $id, CalculatorType::META_FAILURE, '{"time":1}' );
			$ids[] = $id;
		}
		update_option( 'perfqty_db_version', Lifecycle::DB_VERSION, true );
		update_option( 'perfqty_state', array( 'last' => 1 ), false );
		return $ids;
	}

	private function calculator_count(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s", CalculatorType::POST_TYPE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	private function our_meta_count(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_perfqty_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	private function autoload_of( string $option ): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $option ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function test_install_writes_the_schema_version_autoloaded() {
		delete_option( 'perfqty_db_version' );
		Lifecycle::install();
		$this->assertSame( '1', (string) get_option( 'perfqty_db_version' ) );
		$this->assertContains( $this->autoload_of( 'perfqty_db_version' ), wp_autoload_values_to_autoload() );
		$this->assertTrue( post_type_exists( CalculatorType::POST_TYPE ) );
	}

	public function test_ensure_costs_no_query_when_current() {
		global $wpdb;
		Lifecycle::install();
		$before = $wpdb->num_queries;
		Lifecycle::ensure();
		$this->assertSame( $before, $wpdb->num_queries );
	}

	public function test_ensure_writes_the_version_when_missing() {
		delete_option( 'perfqty_db_version' );
		Lifecycle::ensure();
		$this->assertSame( '1', (string) get_option( 'perfqty_db_version' ) );
	}

	public function test_uninstall_site_removes_calculators_meta_and_options_but_not_products() {
		$this->seed();
		update_option( 'perfqty_keep_data', '', false );
		$product = self::factory()->post->create(
			array(
				'post_type'  => 'product',
				'post_title' => 'Tile',
			)
		);
		update_post_meta( $product, '_price', '9' );

		Lifecycle::uninstall_site();

		$this->assertSame( 0, $this->calculator_count() );
		$this->assertSame( 0, $this->our_meta_count() );
		foreach ( self::OPTIONS as $option ) {
			$this->assertFalse( get_option( $option ), $option );
		}
		$this->assertSame( 'Tile', get_post( $product )->post_title );
		$this->assertSame( '9', get_post_meta( $product, '_price', true ) );
	}

	public function test_uninstall_site_with_keep_data_keeps_calculators_and_version() {
		$ids = $this->seed();
		update_option( 'perfqty_keep_data', '1', false );

		Lifecycle::uninstall_site();

		$this->assertSame( 3, $this->calculator_count() );
		foreach ( $ids as $id ) {
			$this->assertNotSame( '', get_post_meta( $id, CalculatorType::META_DEFINITION, true ) );
		}
		$this->assertSame( '1', (string) get_option( 'perfqty_db_version' ) );
		$this->assertFalse( get_option( 'perfqty_state' ) );
		$this->assertFalse( get_option( 'perfqty_keep_data' ) );
	}

	public function test_uninstall_site_with_nothing_stored_completes() {
		foreach ( self::OPTIONS as $option ) {
			delete_option( $option );
		}
		Lifecycle::uninstall_site();
		$this->assertSame( 0, $this->calculator_count() );
	}

	public function test_uninstall_all_on_a_single_site() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Single site only.' );
		}
		$this->seed();
		Lifecycle::uninstall_all();
		$this->assertSame( 0, $this->calculator_count() );
		$this->assertFalse( get_option( 'perfqty_db_version' ) );
	}

	/**
	 * Uninstall walks every site of the network.
	 *
	 * @group multisite
	 */
	public function test_uninstall_all_walks_every_site() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$sites = array( get_current_blog_id(), self::factory()->blog->create(), self::factory()->blog->create() );
		foreach ( $sites as $site ) {
			switch_to_blog( $site );
			$this->seed();
			restore_current_blog();
		}

		Lifecycle::uninstall_all();

		foreach ( $sites as $site ) {
			switch_to_blog( $site );
			$this->assertSame( 0, $this->calculator_count(), "site $site" );
			$this->assertFalse( get_option( 'perfqty_db_version' ), "site $site" );
			restore_current_blog();
		}
	}

	/**
	 * Network activation sets up the main site only (§11).
	 *
	 * @group multisite
	 */
	public function test_network_activation_writes_the_version_on_the_main_site_only() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$other = self::factory()->blog->create();
		delete_option( 'perfqty_db_version' );

		Lifecycle::activate( true );

		$this->assertSame( '1', (string) get_option( 'perfqty_db_version' ) );
		switch_to_blog( $other );
		$this->assertFalse( get_option( 'perfqty_db_version' ) );
		restore_current_blog();
	}

	public function test_deactivate_unschedules_the_check_and_keeps_data() {
		$ids = $this->seed();
		wp_schedule_event( time() + 60, 'daily', 'perfqty_job_check' );
		wp_schedule_single_event( time() + 60, 'perfqty_job_check', array( 'continue' ) );
		update_option( 'perfqty_jobs', array( 'check' => array( 'lock' => 0 ) ), false );
		update_option( 'perfqty_events', array( array( 'type' => 'x' ) ), false );

		Lifecycle::deactivate( false );

		$this->assertFalse( wp_next_scheduled( 'perfqty_job_check' ) );
		$this->assertFalse( wp_next_scheduled( 'perfqty_job_check', array( 'continue' ) ) );
		$this->assertFalse( get_option( 'perfqty_jobs' ) );
		$this->assertSame( 3, $this->calculator_count() );
		$this->assertNotFalse( get_option( 'perfqty_state' ) );
		$this->assertNotFalse( get_option( 'perfqty_events' ) );
		$this->assertNotEmpty( $ids );
	}

	public function test_uninstall_removes_jobs_and_events_unless_keep_data() {
		update_option( 'perfqty_jobs', array( 'check' => array( 'lock' => 0 ) ), false );
		update_option( 'perfqty_events', array( array( 'type' => 'x' ) ), false );
		update_option( 'perfqty_keep_data', '1', false );
		Lifecycle::uninstall_site();
		$this->assertFalse( get_option( 'perfqty_jobs' ) );
		$this->assertNotFalse( get_option( 'perfqty_events' ) );

		update_option( 'perfqty_keep_data', '', false );
		Lifecycle::uninstall_site();
		$this->assertFalse( get_option( 'perfqty_events' ) );
	}

	/**
	 * Only a site with a live calculator has a daily check; deactivation clears every site (F6).
	 *
	 * @group multisite
	 */
	public function test_daily_check_is_per_site_and_network_deactivation_clears_all() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$sites = array( self::factory()->blog->create(), self::factory()->blog->create(), self::factory()->blog->create() );
		switch_to_blog( $sites[1] );
		$id = self::factory()->post->create(
			array(
				'post_type'   => CalculatorType::POST_TYPE,
				'post_status' => 'draft',
			)
		);
		update_post_meta( $id, CalculatorType::META_DEFINITION, '{"inputs":[{"key":"a"}],"lines":[{"product_id":1}]}' );
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'publish',
			)
		);
		\Performant\QuantityCalculator\Jobs::sync();
		restore_current_blog();

		Lifecycle::activate( true );

		foreach ( $sites as $i => $site ) {
			switch_to_blog( $site );
			$has = (bool) wp_next_scheduled( 'perfqty_job_check' );
			$this->assertSame( 1 === $i, $has, "site $site" );
			restore_current_blog();
		}

		Lifecycle::deactivate( true );

		foreach ( $sites as $site ) {
			switch_to_blog( $site );
			$this->assertFalse( wp_next_scheduled( 'perfqty_job_check' ), "site $site" );
			restore_current_blog();
		}
	}

	public function test_privacy_text_is_registered() {
		global $wp_current_filter;
		// WordPress accepts the text only in the admin, during admin_init.
		set_current_screen( 'dashboard' );
		$wp_current_filter[] = 'admin_init'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulates the hook.
		Lifecycle::add_privacy_text();
		array_pop( $wp_current_filter );
		set_current_screen( 'front' );
		$this->assertStringContainsString( 'Performant Quantity Calculator for WooCommerce', (string) wp_json_encode( \WP_Privacy_Policy_Content::get_suggested_policy_text() ) );
		$this->assertStringContainsString( 'stores nothing about the people', (string) wp_json_encode( \WP_Privacy_Policy_Content::get_suggested_policy_text() ) );
	}
}
