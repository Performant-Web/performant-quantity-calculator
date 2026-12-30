<?php
/**
 * The v0.2 fixture's products (SPEC §12): the Floor calculator comes from floor().
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests\Fixtures;

use Performant\QuantityCalculator\CalculatorType;
use Performant\QuantityCalculator\Definition;
use RuntimeException;
use WC_Product_Simple;

/**
 * Creates the three v0.2 products on the current site. The v0.1 fixture is not changed.
 */
final class CalculatorsV02Fixture {

	/**
	 * Create the products and return their ids by key: tile, tile_sample, sale_brick.
	 *
	 * @return array<string, int>
	 * @throws RuntimeException When a product is not saved.
	 */
	public static function products(): array {
		if ( ! term_exists( 'small-parcel', 'product_shipping_class' ) ) {
			wp_insert_term( 'small-parcel', 'product_shipping_class', array( 'slug' => 'small-parcel' ) );
		}
		$class = get_term_by( 'slug', 'small-parcel', 'product_shipping_class' );

		return array(
			'tile'        => self::simple( 'Tile', '3.20' ),
			'tile_sample' => self::simple( 'Tile sample', '1.00', $class ? (int) $class->term_id : 0 ),
			'sale_brick'  => self::simple( 'Sale brick', '10.00', 0, '7.50' ),
		);
	}

	/**
	 * The Floor calculator (live, waste 10) and two pages, with and without its block (F10). Its
	 * length is feet and inches and its width has the unit "m" (F11); its Tile line offers the Tile sample, two per order (F12).
	 *
	 * @return array{calculator: int, products: array<string, int>, pages: array<string, int>}
	 * @throws RuntimeException When the definition, the calculator or a page is not created.
	 */
	public static function floor(): array {
		$products             = self::products();
		$products['adhesive'] = self::simple( 'Adhesive', '18.99' );
		$number               = static fn( string $key, string $label ): array => array(
			'key'   => $key,
			'label' => $label,
			'unit'  => 'ft',
			'min'   => 1,
			'max'   => 100,
		);
		$line                 = static fn( string $product, string $formula, bool $waste, array $extra = array() ): array => array(
			'product_id' => $products[ $product ],
			'formula'    => $formula,
			'waste'      => $waste,
		) + $extra;
		$checked              = Definition::check(
			array(
				'waste'  => 10,
				'note'   => '',
				'inputs' => array(
					array( 'type' => 'feet_inches' ) + $number( 'length', 'Length' ),
					$number( 'width', 'Width' ) + array(
						'units' => array(
							array(
								'unit'   => 'm',
								'factor' => 3.28084,
							),
						),
					),
					array(
						'key'     => 'layout',
						'label'   => 'Layout',
						'type'    => 'choice',
						'options' => array(
							array(
								'key'   => 'straight',
								'label' => 'Straight',
								'value' => 1,
							),
							array(
								'key'   => 'diagonal',
								'label' => 'Diagonal',
								'value' => 1.15,
							),
						),
						'default' => 'straight',
					),
				),
				'lines'  => array(
					$line(
						'tile',
						'length * width * layout / 4',
						true,
						array(
							'label'  => 'Tile',
							'sample' => array(
								'product_id'    => $products['tile_sample'],
								'max_per_order' => 2,
							),
						)
					),
					$line( 'adhesive', 'length * width / 100', false, array( 'label' => 'Adhesive' ) ),
					$line(
						'sale_brick',
						'(length + width) * 2 / 3',
						false,
						array(
							'label'   => 'Trim',
							'show_if' => array(
								'input' => 'layout',
								'is'    => array( 'diagonal' ),
							),
						)
					),
				),
			)
		);
		if ( empty( $checked['ok'] ) || ! isset( $checked['definition'] ) ) {
			throw new RuntimeException( 'Fixture: the Floor definition failed: ' . wp_json_encode( $checked['errors'] ?? array() ) );
		}
		$id = wp_insert_post(
			array(
				'post_type'   => CalculatorType::POST_TYPE,
				'post_title'  => 'Floor',
				'post_status' => 'draft',
			)
		);
		if ( ! is_int( $id ) || $id < 1 ) {
			throw new RuntimeException( 'Fixture: the Floor calculator was not created.' );
		}
		Definition::store( $id, $checked['definition'] );
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'publish',
			)
		);
		$intro = "<!-- wp:paragraph -->\n<p>Work out your floor.</p>\n<!-- /wp:paragraph -->";
		return array(
			'calculator' => $id,
			'products'   => $products,
			'pages'      => array(
				'plain' => self::page( 'Floor estimate', $intro ),
				'block' => self::page( 'Floor estimate with calculator', $intro . "\n\n" . '<!-- wp:performant/quantity-calculator {"id":' . $id . '} /-->' ),
			),
		);
	}

	/**
	 * A published page.
	 *
	 * @param string $title   Title.
	 * @param string $content Content.
	 * @throws RuntimeException When the page is not created.
	 */
	private static function page( string $title, string $content ): int {
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_title'   => $title,
				'post_content' => $content,
				'post_status'  => 'publish',
			)
		);
		if ( ! is_int( $id ) || $id < 1 ) {
			throw new RuntimeException( "Fixture: page {$title} was not created." );
		}
		return $id;
	}

	/**
	 * One simple product.
	 *
	 * @param string $name     Name.
	 * @param string $regular  Regular price.
	 * @param int    $class_id Shipping class term id, 0 for none.
	 * @param string $sale     Sale price, empty for none.
	 * @throws RuntimeException When the product is not saved.
	 */
	private static function simple( string $name, string $regular, int $class_id = 0, string $sale = '' ): int {
		$product = new WC_Product_Simple();
		$product->set_name( $name );
		$product->set_regular_price( $regular );
		$product->set_status( 'publish' );
		if ( '' !== $sale ) {
			$product->set_sale_price( $sale );
		}
		if ( $class_id > 0 ) {
			$product->set_shipping_class_id( $class_id );
		}
		$id = $product->save();
		if ( $id < 1 ) {
			throw new RuntimeException( "Fixture: product {$name} was not created." );
		}
		return $id;
	}
}
