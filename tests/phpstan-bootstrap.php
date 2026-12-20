<?php
/**
 * Constants PHPStan can't see (defined by WordPress at runtime).
 *
 * @package Performant\QuantityCalculator
 */

define( 'WP_UNINSTALL_PLUGIN', 'performant-quantity-calculator-for-woocommerce/performant-quantity-calculator-for-woocommerce.php' );

/*
 * The few WooCommerce symbols we call, as PHPStan stubs (WooCommerce is not a dev dependency).
 * Never loaded at runtime or by PHPUnit.
 */
// phpcs:disable Generic.Files.OneObjectStructurePerFile, Squiz.Commenting, WordPress.NamingConventions, Universal.Files
class WC_Product {
	public function get_status(): string {
		return '';
	}
	public function get_parent_id(): int {
		return 0;
	}
	/** @return array<string, string> */
	public function get_attributes(): array {
		return array();
	}
	public function is_type( string $type ): bool {
		return '' !== $type;
	}
}
class WC_Product_Variation extends WC_Product {}
function wc_get_product( int $id ): WC_Product|false {
	return $id > 0 ? new WC_Product() : false;
}
