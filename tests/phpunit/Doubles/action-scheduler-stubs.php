<?php
/**
 * Recording stand-ins for Action Scheduler's functions.
 *
 * @package Performant\QuantityCalculator
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound, Generic.CodeAnalysis.UnusedFunctionParameter

function as_schedule_single_action( $timestamp, $hook, $args = array(), $group = '' ) {
	$GLOBALS['perfqty_as_calls'][] = compact( 'timestamp', 'hook', 'args', 'group' );
	return 1;
}

function as_unschedule_all_actions( $hook = '', $args = array(), $group = '' ) {
	return null;
}
