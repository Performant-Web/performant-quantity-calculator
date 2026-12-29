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
	public function get_regular_price(): string {
		return '';
	}
	public function is_on_sale(): bool {
		return false;
	}
	public function is_purchasable(): bool {
		return true;
	}
	public function get_stock_quantity(): ?int {
		return null;
	}
	public function get_id(): int {
		return 0;
	}
}
class WC_Product_Variation extends WC_Product {
	/** @return array<string, string> */
	public function get_variation_attributes(): array {
		return array();
	}
}
class WC_Cart {
	/**
	 * @return array<string, array<string, mixed>>
	 */
	public function get_cart(): array {
		return array();
	}
	/**
	 * @param array<string, string> $variation
	 * @param array<string, mixed>  $cart_item_data
	 */
	public function add_to_cart( int $product_id = 0, int $quantity = 1, int $variation_id = 0, array $variation = array(), array $cart_item_data = array() ): string|false {
		return $product_id > 0 ? (string) $quantity . (string) $variation_id . (string) count( $variation ) . (string) count( $cart_item_data ) : false;
	}
}
/** @return array<int|string, mixed> */
function wc_get_notices( string $notice_type = '' ): array {
	return '' === $notice_type ? array() : array();
}
/** @param array<int|string, mixed> $notices */
function wc_set_notices( array $notices ): void {
	unset( $notices );
}
function wc_get_cart_url(): string {
	return '';
}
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
	public ?WC_Cart $cart = null;
}
function WC(): WC_Stub {
	return new WC_Stub();
}
class WP_CLI {
	public static function error( string $message, bool $exit = true ): void {
	}
	public static function halt( int $code ): void {
	}
	public static function log( string $message ): void {
	}
	public static function add_command( string $name, string $callable ): void {
	}
}
