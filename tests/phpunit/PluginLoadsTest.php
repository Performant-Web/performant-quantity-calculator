<?php
/**
 * Smoke test: the plugin bootstraps inside WordPress.
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests;

use Performant\QuantityCalculator\Plugin;
use WP_UnitTestCase;

/**
 * Covers the bootstrap file.
 */
class PluginLoadsTest extends WP_UnitTestCase {

	public function test_constants_are_defined() {
		$this->assertTrue( defined( 'PERFQTY_VERSION' ) );
		$this->assertTrue( defined( 'PERFQTY_FILE' ) );
		$this->assertTrue( defined( 'PERFQTY_DIR' ) );
		$this->assertFileExists( PERFQTY_FILE );
	}

	public function test_version_constant_matches_the_header_and_the_readme() {
		$data = get_plugin_data( PERFQTY_FILE, false, false );
		$this->assertSame( $data['Version'], PERFQTY_VERSION );
		$this->assertStringContainsString( 'Stable tag: ' . PERFQTY_VERSION . "\n", (string) file_get_contents( PERFQTY_DIR . '/readme.txt' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
	}

	public function test_classes_autoload() {
		$this->assertTrue( class_exists( Plugin::class ) );
	}

	public function test_woocommerce_features_are_declared() {
		if ( ! class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			$this->markTestSkipped( 'WooCommerce is not loaded.' );
		}
		$this->assertTrue( Plugin::woocommerce_ready() );
		// Declared on before_woocommerce_init while the suite booted; WooCommerce refuses a later declaration.
		$plugin = plugin_basename( PERFQTY_FILE );
		foreach ( array( 'custom_order_tables', 'cart_checkout_blocks' ) as $feature ) {
			$compatible = \Automattic\WooCommerce\Utilities\FeaturesUtil::get_compatible_plugins_for_feature( $feature );
			$this->assertContains( $plugin, $compatible['compatible'], $feature );
		}
	}

	public function test_boot_runs_once() {
		Plugin::boot();
		$this->assertSame( 1, did_action( 'perfqty_loaded' ) );
	}
}
