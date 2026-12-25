<?php
/**
 * Two calculators on pages, one over a product on sale (Sale brick) and one over a product not on sale (Tile), for F9.
 * Run with: wp eval-file tests/e2e/fixtures/seed-sale.php
 *
 * @package Performant\QuantityCalculator
 */

use Performant\QuantityCalculator\CalculatorType;
use Performant\QuantityCalculator\Definition;

require_once dirname( __DIR__, 2 ) . '/fixtures/calculators-v02/CalculatorsV02Fixture.php';

foreach ( array( 'Sale estimate', 'Full price estimate' ) as $perfqty_title ) {
	foreach ( get_posts(
		array(
			'post_type'   => 'page',
			'title'       => $perfqty_title,
			'post_status' => 'any',
			'numberposts' => 20,
			'fields'      => 'ids',
		)
	) as $perfqty_old ) {
		wp_delete_post( $perfqty_old, true );
	}
}

$perfqty_products = \Performant\QuantityCalculator\Tests\Fixtures\CalculatorsV02Fixture::products();
foreach ( array(
	'Sale estimate'       => 'sale_brick',
	'Full price estimate' => 'tile',
) as $perfqty_title => $perfqty_key ) {
	$perfqty_checked = Definition::check(
		array(
			'waste'  => 0,
			'note'   => '',
			'inputs' => array(
				array(
					'key'     => 'count',
					'label'   => 'Count',
					'unit'    => '',
					'min'     => 1,
					'max'     => 100,
					'whole'   => true,
					'default' => 16,
				),
			),
			'lines'  => array(
				array(
					'product_id' => $perfqty_products[ $perfqty_key ],
					'formula'    => 'count',
					'waste'      => false,
					'multiple'   => 1,
				),
			),
		)
	);
	$perfqty_id      = wp_insert_post(
		array(
			'post_type'   => CalculatorType::POST_TYPE,
			'post_title'  => $perfqty_title,
			'post_status' => 'draft',
		)
	);
	Definition::store( $perfqty_id, $perfqty_checked['definition'] );
	wp_update_post(
		array(
			'ID'          => $perfqty_id,
			'post_status' => 'publish',
		)
	);
	wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_title'   => $perfqty_title,
			'post_status'  => 'publish',
			'post_content' => '[performant_quantity_calculator id="' . $perfqty_id . '"]',
		)
	);
}
