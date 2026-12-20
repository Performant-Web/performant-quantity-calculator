<?php
/**
 * Plugin Name:       Performant Quantity Calculator for WooCommerce
 * Description:       Shoppers enter their measurements and get a materials list with the working shown. One click adds every item to the WooCommerce cart.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * WC requires at least: 11.2
 * WC tested up to:     11.3
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-quantity-calculator-for-woocommerce
 *
 * @package Performant\QuantityCalculator
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFQTY_VERSION', '0.1.0' );
define( 'PERFQTY_FILE', __FILE__ );
define( 'PERFQTY_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\QuantityCalculator\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\QuantityCalculator\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\QuantityCalculator\Autoloader::register( __DIR__ . '/src' );

register_activation_hook( __FILE__, array( Performant\QuantityCalculator\Lifecycle::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Performant\QuantityCalculator\Lifecycle::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( Performant\QuantityCalculator\Plugin::class, 'boot' ) );
