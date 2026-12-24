<?php
/**
 * The calculators lab's products, calculators and pages (SPEC §12).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Tests\Fixtures;

use Performant\QuantityCalculator\CalculatorType;
use Performant\QuantityCalculator\Definition;
use RuntimeException;
use WC_Product;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;

/**
 * Creates the fixture on the current site through WooCommerce's and our own code.
 */
final class CalculatorsFixture {

	/**
	 * Create everything and return the ids.
	 *
	 * @return array{products: array<string, int>, calculators: array<string, int>, pages: array<string, int>}
	 * @throws RuntimeException Naming the step that failed.
	 */
	public static function create(): array {
		$products = self::products();
		$wall     = self::calculator( 'Wall', 'publish', self::wall( $products ) );
		$states   = self::calculator( 'States', 'publish', self::states( $products ) );
		$draft    = self::calculator( 'Draft calculator', 'draft', self::draft( $products ) );

		$intro = "<!-- wp:paragraph -->\n<p>Work out what your wall needs.</p>\n<!-- /wp:paragraph -->";
		$block = '<!-- wp:performant/quantity-calculator {"id":' . $wall . '} /-->';
		$short = '[performant_quantity_calculator id="' . $wall . '"]';

		return array(
			'products'    => $products,
			'calculators' => array(
				'wall'   => $wall,
				'states' => $states,
				'draft'  => $draft,
			),
			'pages'       => array(
				'plain'     => self::page( 'Wall estimate', $intro ),
				'block'     => self::page( 'Wall estimate with calculator', $intro . "\n\n" . $block ),
				'shortcode' => self::page( 'Wall estimate shortcode', $intro . "\n\n" . $short ),
			),
		);
	}

	/**
	 * The large run (SPEC §12): 50 live calculators of 20 lines over 20 simple products.
	 *
	 * @return array{products: array<int, int>, calculators: array<int, int>}
	 * @throws RuntimeException Naming the step that failed.
	 */
	public static function large(): array {
		$products = array();
		for ( $i = 1; $i <= 20; $i++ ) {
			$products[] = self::simple( "Large product {$i}", '2.50' );
		}
		$lines = array();
		foreach ( $products as $product ) {
			$lines[] = self::line( $product, 'count * 2' );
		}
		$calculators = array();
		for ( $i = 1; $i <= 50; $i++ ) {
			$calculators[] = self::calculator(
				"Large calculator {$i}",
				'publish',
				array(
					'waste'  => 0,
					'note'   => '',
					'inputs' => array( self::input( 'count', 'Count', '', 1, 100, 1, true ) ),
					'lines'  => $lines,
				)
			);
		}
		return array(
			'products'    => $products,
			'calculators' => $calculators,
		);
	}

	/**
	 * The seven products (the Corner block with its two variations).
	 *
	 * @return array<string, int>
	 */
	private static function products(): array {
		$ids = array();

		$ids['standard'] = self::simple( 'Standard block', '4.50' );

		$corner = new WC_Product_Variable();
		$corner->set_name( 'Corner block' );
		$corner->set_status( 'publish' );
		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( 'Angle' );
		$attribute->set_options( array( '90°', '45°' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );
		$corner->set_attributes( array( $attribute ) );
		$ids['corner'] = self::save( $corner, 'Corner block' );
		foreach ( array(
			'corner_90' => array( '90°', '6.25' ),
			'corner_45' => array( '45°', '6.75' ),
		) as $name => $variation ) {
			$v = new WC_Product_Variation();
			$v->set_parent_id( $ids['corner'] );
			$v->set_status( 'publish' );
			$v->set_attributes( array( 'angle' => $variation[0] ) );
			$v->set_regular_price( $variation[1] );
			$ids[ $name ] = self::save( $v, 'Corner block ' . $variation[0] );
		}
		WC_Product_Variable::sync( $ids['corner'] );

		$ids['rebar']    = self::simple(
			'Rebar',
			'12.00',
			array(
				'manage_stock'   => true,
				'stock_quantity' => 40,
				'backorders'     => 'no',
			)
		);
		$ids['adhesive'] = self::simple( 'Adhesive', '18.99' );
		$ids['lintel']   = self::simple( 'Lintel', '9.00', array( 'stock_status' => 'outofstock' ) );
		$ids['gauge']    = self::simple( 'Gauge', '25.00', array( 'sold_individually' => true ) );
		$ids['draft']    = self::simple( 'Draft block', '3.00', array( 'status' => 'draft' ) );

		return $ids;
	}

	/**
	 * A simple product.
	 *
	 * @param string               $name  Name.
	 * @param string               $price Regular price.
	 * @param array<string, mixed> $set   Other properties, by setter name without "set_".
	 */
	private static function simple( string $name, string $price, array $set = array() ): int {
		$product = new WC_Product_Simple();
		$product->set_name( $name );
		$product->set_regular_price( $price );
		$product->set_status( 'publish' );
		foreach ( $set as $property => $value ) {
			$product->{ 'set_' . $property }( $value );
		}
		return self::save( $product, $name );
	}

	/**
	 * Save a product or fail loudly.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $step    Its name, for the error.
	 * @throws RuntimeException When the product has no id after saving.
	 */
	private static function save( WC_Product $product, string $step ): int {
		$id = $product->save();
		if ( $id < 1 ) {
			throw new RuntimeException( "Fixture: product {$step} was not created." );
		}
		return $id;
	}

	/**
	 * Check, create and store a calculator.
	 *
	 * @param string               $title  Title.
	 * @param string               $status Post status.
	 * @param array<string, mixed> $raw    The definition as an owner would type it.
	 * @throws RuntimeException When the post or the definition fails.
	 */
	private static function calculator( string $title, string $status, array $raw ): int {
		$checked = Definition::check( $raw );
		if ( empty( $checked['ok'] ) || ! isset( $checked['definition'] ) ) {
			throw new RuntimeException( "Fixture: definition of {$title} failed: " . wp_json_encode( $checked['errors'] ?? array() ) );
		}
		$id = wp_insert_post(
			array(
				'post_type'   => CalculatorType::POST_TYPE,
				'post_title'  => $title,
				'post_status' => 'draft',
			)
		);
		if ( ! is_int( $id ) || $id < 1 ) {
			throw new RuntimeException( "Fixture: calculator {$title} was not created." );
		}
		Definition::store( $id, $checked['definition'] );
		if ( 'draft' !== $status ) {
			wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => $status,
				)
			);
		}
		return $id;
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
	 * One input.
	 *
	 * @param string   $key     Key.
	 * @param string   $label   Label.
	 * @param string   $unit    Unit.
	 * @param int      $min     Smallest.
	 * @param int      $max     Largest.
	 * @param int|null $start   Default.
	 * @param bool     $whole   Whole numbers only.
	 * @return array<string, mixed>
	 */
	private static function input( string $key, string $label, string $unit, int $min, int $max, ?int $start = null, bool $whole = false ): array {
		return array(
			'key'     => $key,
			'label'   => $label,
			'unit'    => $unit,
			'min'     => $min,
			'max'     => $max,
			'whole'   => $whole,
			'default' => $start,
		);
	}

	/**
	 * One line.
	 *
	 * @param int    $product  Product id.
	 * @param string $formula  Formula.
	 * @param bool   $waste    Waste applies.
	 * @param int    $multiple Sold in multiples of.
	 * @return array<string, mixed>
	 */
	private static function line( int $product, string $formula, bool $waste = true, int $multiple = 1 ): array {
		return array(
			'product_id' => $product,
			'formula'    => $formula,
			'waste'      => $waste,
			'multiple'   => $multiple,
		);
	}

	/**
	 * The Wall calculator (SPEC §12).
	 *
	 * @param array<string, int> $p Product ids.
	 * @return array<string, mixed>
	 */
	private static function wall( array $p ): array {
		return array(
			'waste'  => 10,
			'note'   => '',
			'inputs' => array(
				self::input( 'length', 'Wall length', 'ft', 1, 1000 ),
				self::input( 'height', 'Wall height', 'ft', 1, 40 ),
				self::input( 'openings', 'Doors and windows', 'sq ft', 0, 10000, 0 ),
				self::input( 'corners', 'Corners', '', 0, 100, 4, true ),
			),
			'lines'  => array(
				self::line( $p['standard'], '(length * height - openings) / 5.33' ),
				self::line( $p['corner_90'], 'corners * ceil(height / 1.33)', false ),
				self::line( $p['rebar'], 'length * 3 / 20', true, 10 ),
				self::line( $p['adhesive'], '(length * height - openings) / 750', false ),
			),
		);
	}

	/**
	 * The States calculator: one line in each of ok, out_of_stock, short and limited.
	 *
	 * @param array<string, int> $p Product ids.
	 * @return array<string, mixed>
	 */
	private static function states( array $p ): array {
		return array(
			'waste'  => 0,
			'note'   => '',
			'inputs' => array( self::input( 'count', 'Count', '', 1, 100, 1, true ) ),
			'lines'  => array(
				self::line( $p['standard'], 'count' ),
				self::line( $p['lintel'], 'count' ),
				self::line( $p['rebar'], '50' ),
				self::line( $p['gauge'], '2' ),
			),
		);
	}

	/**
	 * The draft calculator's definition.
	 *
	 * @param array<string, int> $p Product ids.
	 * @return array<string, mixed>
	 */
	private static function draft( array $p ): array {
		return array(
			'waste'  => 0,
			'note'   => '',
			'inputs' => array( self::input( 'count', 'Count', '', 1, 100, 1, true ) ),
			'lines'  => array( self::line( $p['standard'], 'count' ) ),
		);
	}
}
