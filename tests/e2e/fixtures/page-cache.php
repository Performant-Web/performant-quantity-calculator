<?php
/**
 * The lab's page-cache stand-in (SPEC §12), dev only; tests/ never ships.
 *
 * Stores the first logged-out HTML response of a page that holds a calculator and serves that copy to
 * every later logged-out request, never expiring or purging, as a full-page cache would. A
 * `?perfqty_cache=clear` query from an administrator clears it, for test setup only.
 * tests/e2e/utils/debug-log.ts (pageCache) copies this file into the site's mu-plugins and removes it.
 *
 * @package Performant\QuantityCalculator
 */

add_action(
	'template_redirect',
	static function () {
		if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			return;
		}
		if ( isset( $_GET['perfqty_cache'] ) && 'clear' === $_GET['perfqty_cache'] && current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			delete_option( 'perfqty_e2e_page_cache' );
			return;
		}
		if ( is_user_logged_in() ) {
			return;
		}
		$key   = md5( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$store = (array) get_option( 'perfqty_e2e_page_cache', array() );
		if ( isset( $store[ $key ] ) ) {
			header( 'Content-Type: text/html; charset=UTF-8' );
			echo $store[ $key ]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the page as first served.
			exit;
		}
		ob_start(
			static function ( $html ) use ( $key ) {
				if ( false !== strpos( $html, 'data-perfqty-calculator=' ) ) {
					$store         = (array) get_option( 'perfqty_e2e_page_cache', array() );
					$store[ $key ] = $html;
					update_option( 'perfqty_e2e_page_cache', $store, false );
				}
				return $html;
			}
		);
	},
	0
);
