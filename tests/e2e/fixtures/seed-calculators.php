<?php
/**
 * Replaces every calculator with the fixture's three, for screen.spec.ts.
 * Run with: wp eval-file tests/e2e/fixtures/seed-calculators.php
 *
 * @package Performant\QuantityCalculator
 */

require_once dirname( __DIR__, 2 ) . '/fixtures/calculators/CalculatorsFixture.php';

foreach ( get_posts(
	array(
		'post_type'   => 'perfqty_calc',
		'post_status' => 'any',
		'numberposts' => 500,
		'fields'      => 'ids',
	)
) as $perfqty_id ) {
	wp_delete_post( $perfqty_id, true );
}
\Performant\QuantityCalculator\Tests\Fixtures\CalculatorsFixture::create();
