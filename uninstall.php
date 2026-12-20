<?php
/**
 * Uninstall: Lifecycle removes what the plugin stored, on every site, unless "Keep data" is on (SPEC §14).
 *
 * @package Performant\QuantityCalculator
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Requirements.php';

// On versions the plugin never ran on, it stored nothing, and its code would not parse.
if ( ! Performant\QuantityCalculator\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\QuantityCalculator\Autoloader::register( __DIR__ . '/src' );

Performant\QuantityCalculator\Lifecycle::uninstall_all();
