<?php
/**
 * Test-only German translation (QUALITY §3 `textdomain.spec`), in the PHP translation file format
 * WordPress 6.5+ reads. tests/ never ships (.distignore); no bundled translations ship (SPEC §11).
 *
 * tests/e2e/org/textdomain.spec.ts copies it into wp-content/languages/plugins/ and removes it afterwards.
 *
 * @package Performant\QuantityCalculator
 */

return array(
	'domain'   => 'performant-quantity-calculator-for-woocommerce',
	'language' => 'de_DE',
	'messages' => array(
		'Quantity Calculators' => 'Mengenrechner',
		'Calculate'            => 'Berechnen',
	),
);
