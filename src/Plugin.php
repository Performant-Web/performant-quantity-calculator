<?php
/**
 * Plugin entry point.
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Whether WooCommerce is active and new enough.
	 *
	 * @var bool
	 */
	private static bool $woocommerce_ready = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		// Registered even without WooCommerce, where it prints nothing (SPEC §11).
		Front\Embed::hook();

		self::$woocommerce_ready = array() === Requirements::woocommerce_unmet( defined( 'WC_VERSION' ) ? (string) WC_VERSION : null );
		if ( self::$woocommerce_ready ) {
			self::wire();
		} else {
			add_action( 'admin_notices', array( Requirements::class, 'render_woocommerce_notice' ) );
		}

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfqty_loaded' );
	}

	/**
	 * Whether WooCommerce is active and at least Requirements::MIN_WC. Later components use it to stay quiet.
	 */
	public static function woocommerce_ready(): bool {
		return self::$woocommerce_ready;
	}

	/**
	 * Hook up the components; only when WooCommerce is ready.
	 */
	private static function wire(): void {
		// The action fires only when WooCommerce is active, at its init, which comes after plugins_loaded.
		add_action( 'before_woocommerce_init', array( self::class, 'declare_woocommerce_compatibility' ) );

		CalculatorType::hook();
		Lifecycle::hook();
		Jobs::hook();
		Rest::hook();
		Admin\Editor::hook();
		Admin\Screen::hook();
		add_filter( 'debug_information', array( Status::class, 'site_health' ) );
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'performant-quantity', Cli::class );
		}
	}

	/**
	 * Tell WooCommerce the plugin works with its order tables (HPOS) and the cart and checkout blocks
	 * (STANDARDS §7.3).
	 */
	public static function declare_woocommerce_compatibility(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PERFQTY_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PERFQTY_FILE, true );
		}
	}
}
