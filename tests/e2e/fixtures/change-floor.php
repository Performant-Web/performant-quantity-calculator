<?php
/**
 * Adds a third option to the Floor's layout, for calculator.spec.ts. Run with: wp eval-file change-floor.php
 *
 * @package Performant\QuantityCalculator
 */

use Performant\QuantityCalculator\CalculatorType;
use Performant\QuantityCalculator\Definition;

$perfqty_posts = get_posts(
	array(
		'post_type'   => CalculatorType::POST_TYPE,
		'title'       => 'Floor',
		'post_status' => 'publish',
		'numberposts' => 1,
	)
);
$perfqty_id    = (int) $perfqty_posts[0]->ID;
$perfqty_def   = Definition::load( $perfqty_id );
foreach ( $perfqty_def['inputs'] as $perfqty_k => $perfqty_input ) {
	if ( 'layout' === $perfqty_input['key'] ) {
		$perfqty_def['inputs'][ $perfqty_k ]['options'][] = array(
			'key'   => 'herringbone',
			'label' => 'Herringbone',
			'value' => 1.3,
		);
	}
}
$perfqty_checked = Definition::check( $perfqty_def );
if ( empty( $perfqty_checked['ok'] ) ) {
	WP_CLI::error( wp_json_encode( $perfqty_checked['errors'] ?? array() ) );
}
Definition::store( $perfqty_id, $perfqty_checked['definition'] );
