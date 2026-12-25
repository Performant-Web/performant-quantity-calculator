<?php
/**
 * The Floor calculator and its pages (F10), fresh. Run with: wp eval-file tests/e2e/fixtures/seed-floor.php
 *
 * @package Performant\QuantityCalculator
 */

use Performant\QuantityCalculator\CalculatorType;

require_once dirname( __DIR__, 2 ) . '/fixtures/calculators-v02/CalculatorsV02Fixture.php';

foreach ( array(
	'page'                    => array( 'Floor estimate', 'Floor estimate with calculator' ),
	CalculatorType::POST_TYPE => array( 'Floor' ),
) as $perfqty_type => $perfqty_titles ) {
	foreach ( $perfqty_titles as $perfqty_title ) {
		foreach ( get_posts(
			array(
				'post_type'   => $perfqty_type,
				'title'       => $perfqty_title,
				'post_status' => 'any',
				'numberposts' => 20,
				'fields'      => 'ids',
			)
		) as $perfqty_old ) {
			wp_delete_post( $perfqty_old, true );
		}
	}
}

\Performant\QuantityCalculator\Tests\Fixtures\CalculatorsV02Fixture::floor();
