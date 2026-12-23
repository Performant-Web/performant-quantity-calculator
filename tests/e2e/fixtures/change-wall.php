<?php
/**
 * Changes the Wall calculator for calculator.spec.ts. Run with: wp eval-file change-wall.php <depth|formula|zero>
 * `depth` adds a fifth input; `formula` changes the first line's formula and the note, not the inputs.
 *
 * @package Performant\QuantityCalculator
 */

use Performant\QuantityCalculator\CalculatorType;
use Performant\QuantityCalculator\Definition;

$perfqty_posts = get_posts(
	array(
		'post_type'   => CalculatorType::POST_TYPE,
		'title'       => 'Wall',
		'post_status' => 'publish',
		'numberposts' => 1,
	)
);
$perfqty_id    = (int) $perfqty_posts[0]->ID;
$perfqty_def   = Definition::load( $perfqty_id );
if ( 'depth' === ( $args[0] ?? '' ) ) {
	$perfqty_def['inputs'][] = array(
		'key'     => 'depth',
		'label'   => 'Wall depth',
		'unit'    => 'ft',
		'min'     => 1,
		'max'     => 10,
		'whole'   => false,
		'default' => 1,
	);
} elseif ( 'zero' === ( $args[0] ?? '' ) ) {
	foreach ( $perfqty_def['lines'] as $perfqty_k => $perfqty_line ) {
		$perfqty_def['lines'][ $perfqty_k ]['formula'] = '0';
	}
} else {
	$perfqty_def['lines'][0]['formula'] = '(length * height - openings) / 5.33 * 2';
	$perfqty_def['note']                = 'Updated note.';
}
$perfqty_checked = Definition::check( $perfqty_def );
if ( empty( $perfqty_checked['ok'] ) ) {
	WP_CLI::error( wp_json_encode( $perfqty_checked['errors'] ?? array() ) );
}
Definition::store( $perfqty_id, $perfqty_checked['definition'] );
