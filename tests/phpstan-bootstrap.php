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
	public function get_name(): string {
		return '';
	}
	public function get_permalink(): string {
		return '';
	}
	public function is_in_stock(): bool {
		return true;
	}
	public function has_enough_stock( int $quantity ): bool {
		return $quantity > 0;
	}
	public function is_sold_individually(): bool {
		return false;
	}
	public function is_purchasable(): bool {
		return true;
	}
	public function get_stock_quantity(): ?int {
		return null;
	}
}
class WC_Product_Variation extends WC_Product {}
function wc_get_product( int $id ): WC_Product|false {
	return $id > 0 ? new WC_Product() : false;
}
/** @param array<string, mixed> $args */
function wc_get_price_to_display( WC_Product $product, array $args = array() ): float|string {
	return isset( $args['qty'] ) ? 0.0 : '';
}
function wc_price( float|string $price ): string {
	return (string) $price;
}
function wc_get_price_decimals(): int {
	return 2;
}
function wc_tax_enabled(): bool {
	return true;
}
function wc_stock_amount( mixed $amount ): int {
	return (int) $amount;
}
class WC_Countries {
	public function inc_tax_or_vat(): string {
		return '';
	}
	public function ex_tax_or_vat(): string {
		return '';
	}
}
class WC_Stub {
	public WC_Countries $countries;
}
function WC(): WC_Stub {
	return new WC_Stub();
}
