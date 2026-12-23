<?php
/**
 * Creates the calculators fixture's products only (no calculators), for editor.spec.ts.
 * Run with: wp eval-file tests/e2e/fixtures/seed-products.php
 *
 * @package Performant\QuantityCalculator
 */

require_once dirname( __DIR__, 2 ) . '/fixtures/calculators/CalculatorsFixture.php';

$perfqty_method = new ReflectionMethod( 'Performant\QuantityCalculator\Tests\Fixtures\CalculatorsFixture', 'products' );
$perfqty_method->setAccessible( true );
$perfqty_method->invoke( null );
