<?php
/**
 * Minimum PHP and WordPress versions.
 *
 * Loaded before the version check, so it must parse on old PHP: no PHP 8 syntax.
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator;

/**
 * Checks the running PHP and WordPress against the minimums (80% rule, factory DECISIONS.md row 29).
 */
final class Requirements {

	const MIN_PHP = '8.0';
	const MIN_WP  = '6.8';
	const MIN_WC  = '11.2';

	/**
	 * Whether the running versions meet the minimums. No translation calls, so it is safe while plugins load.
	 *
	 * @param string $php_version Running PHP version.
	 * @param string $wp_version  Running WordPress version (pre-release suffixes allowed).
	 * @return bool
	 */
	public static function are_met( $php_version, $wp_version ) {
		return version_compare( $php_version, self::MIN_PHP, '>=' )
			&& version_compare( self::release( $wp_version ), self::MIN_WP, '>=' );
	}

	/**
	 * Unmet requirements as human-readable messages; empty when all are met.
	 *
	 * @param string $php_version Running PHP version.
	 * @param string $wp_version  Running WordPress version (pre-release suffixes allowed).
	 * @return string[]
	 */
	public static function unmet( $php_version, $wp_version ) {
		$unmet = array();
		if ( version_compare( $php_version, self::MIN_PHP, '<' ) ) {
			/* translators: 1: required PHP version, 2: running PHP version. */
			$unmet[] = sprintf( __( 'Performant Quantity Calculator for WooCommerce needs PHP %1$s or newer; this site runs %2$s.', 'performant-quantity-calculator-for-woocommerce' ), self::MIN_PHP, $php_version );
		}
		if ( version_compare( self::release( $wp_version ), self::MIN_WP, '<' ) ) {
			/* translators: 1: required WordPress version, 2: running WordPress version. */
			$unmet[] = sprintf( __( 'Performant Quantity Calculator for WooCommerce needs WordPress %1$s or newer; this site runs %2$s.', 'performant-quantity-calculator-for-woocommerce' ), self::MIN_WP, $wp_version );
		}
		return $unmet;
	}

	/**
	 * The WooCommerce requirement (SPEC §11, CORE C1) as messages; empty when it is met.
	 *
	 * @param string|null $wc_version Running WooCommerce version, or null when it is not active.
	 * @return string[]
	 */
	public static function woocommerce_unmet( $wc_version ) {
		if ( null !== $wc_version && version_compare( self::release( $wc_version ), self::MIN_WC, '>=' ) ) {
			return array();
		}
		/* translators: %s: required WooCommerce version. */
		return array( sprintf( __( 'Performant Quantity Calculator for WooCommerce needs WooCommerce %s or newer, active. It does nothing until then.', 'performant-quantity-calculator-for-woocommerce' ), self::MIN_WC ) );
	}

	/**
	 * Show the unmet WooCommerce requirement on the Plugins screen only.
	 *
	 * @return void
	 */
	public static function render_woocommerce_notice() {
		if ( self::on_plugins_screen() ) {
			self::print_notices( self::woocommerce_unmet( defined( 'WC_VERSION' ) ? (string) WC_VERSION : null ) );
		}
	}

	/**
	 * Show the unmet requirements on the Plugins screen only.
	 *
	 * @return void
	 */
	public static function render_notice() {
		if ( self::on_plugins_screen() ) {
			self::print_notices( self::unmet( PHP_VERSION, get_bloginfo( 'version' ) ) );
		}
	}

	/**
	 * Whether the current admin screen is the Plugins screen.
	 *
	 * @return bool
	 */
	private static function on_plugins_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && 'plugins' === $screen->id;
	}

	/**
	 * Print each message as an error notice.
	 *
	 * @param string[] $messages Messages.
	 * @return void
	 */
	private static function print_notices( $messages ) {
		foreach ( $messages as $message ) {
			printf( '<div class="notice notice-error" data-perfqty-notice><p>%s</p></div>', esc_html( $message ) );
		}
	}

	/**
	 * The release number without a pre-release suffix, so 6.8-RC1 counts as 6.8.
	 *
	 * @param string $version WordPress or WooCommerce version.
	 * @return string
	 */
	private static function release( $version ) {
		return (string) preg_replace( '/-.*$/', '', $version );
	}
}
