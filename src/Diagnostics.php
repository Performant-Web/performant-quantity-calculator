<?php
/**
 * The diagnostics text: what support needs, and no formula, product name, typed value or price (SPEC §8 F7, CORE C8).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator;

use Performant\QuantityCalculator\Core\Events;
use Performant\QuantityCalculator\Core\Jobs as Runner;

/**
 * Builds the text one `Label: value` per line, and the Site Health section. Built only when asked for.
 */
final class Diagnostics {

	private const EVENTS_SHOWN = 20;

	/**
	 * The whole text.
	 *
	 * @param int[]|null $known Ids of every calculator the caller already loaded with its meta (no second query), or null to look them up.
	 */
	public static function text( ?array $known = null ): string {
		return implode( "\n", array_merge( self::environment(), self::site(), self::software(), self::calculators( $known ), self::check(), self::events() ) );
	}

	/**
	 * The Site Health → Info section.
	 *
	 * @param array<string, mixed> $info The sections so far.
	 * @return array<string, mixed>
	 */
	public static function site_health( array $info ): array {
		$fields = array();
		foreach ( array_merge( self::calculators(), self::check() ) as $n => $line ) {
			$fields[ 'line_' . $n ] = array(
				'label'   => (string) strstr( $line, ':', true ),
				'value'   => trim( (string) substr( (string) strstr( $line, ':' ), 1 ) ),
				'private' => false,
			);
		}
		$info['performant-quantity-calculator'] = array(
			'label'  => __( 'Performant Quantity Calculator for WooCommerce', 'performant-quantity-calculator-for-woocommerce' ),
			'fields' => $fields + array(
				'diagnostics' => array(
					'label'   => __( 'Diagnostics', 'performant-quantity-calculator-for-woocommerce' ),
					'value'   => self::text(),
					'private' => false,
				),
			),
		);
		return $info;
	}

	/**
	 * Plugin, WordPress, PHP, database and web server; the home URL's scheme and host.
	 *
	 * @return string[]
	 */
	private static function environment(): array {
		global $wpdb;
		$home   = (array) wp_parse_url( home_url() );
		$server = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';
		return array(
			self::line( __( 'Plugin version', 'performant-quantity-calculator-for-woocommerce' ), defined( 'PERFQTY_VERSION' ) ? (string) PERFQTY_VERSION : '' ),
			self::line( __( 'WordPress', 'performant-quantity-calculator-for-woocommerce' ), get_bloginfo( 'version' ) . ( is_multisite() ? ' (' . __( 'multisite', 'performant-quantity-calculator-for-woocommerce' ) . ')' : '' ) ),
			self::line( __( 'PHP', 'performant-quantity-calculator-for-woocommerce' ), PHP_VERSION ),
			self::line( __( 'Database', 'performant-quantity-calculator-for-woocommerce' ), (string) $wpdb->db_server_info() ),
			self::line( __( 'Web server', 'performant-quantity-calculator-for-woocommerce' ), $server ),
			self::line( __( 'Home URL', 'performant-quantity-calculator-for-woocommerce' ), ( $home['scheme'] ?? '' ) . '://' . ( $home['host'] ?? '' ) ),
		);
	}

	/**
	 * WooCommerce's version, HPOS, and what the cart and checkout pages use.
	 *
	 * @return string[]
	 */
	private static function site(): array {
		$hpos  = class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		$pages = self::pages();
		// One query for both pages, which also fills the post cache for has_block().
		$found = array_filter( $pages, static fn( int $id ): bool => $id > 0 );
		if ( array() !== $found ) {
			_prime_post_caches( array_values( $found ), false, false );
		}
		return array(
			self::line( __( 'WooCommerce', 'performant-quantity-calculator-for-woocommerce' ), defined( 'WC_VERSION' ) ? (string) WC_VERSION : '' ),
			self::line( __( 'HPOS', 'performant-quantity-calculator-for-woocommerce' ), $hpos ? __( 'on', 'performant-quantity-calculator-for-woocommerce' ) : __( 'off', 'performant-quantity-calculator-for-woocommerce' ) ),
			self::line( __( 'Cart page', 'performant-quantity-calculator-for-woocommerce' ), self::page_kind( $pages['cart'], 'cart' ) ),
			self::line( __( 'Checkout page', 'performant-quantity-calculator-for-woocommerce' ), self::page_kind( $pages['checkout'], 'checkout' ) ),
		);
	}

	/**
	 * The cart and checkout page ids, 0 when none. The screen primes them with its list.
	 *
	 * @return array<string, int>
	 */
	public static function pages(): array {
		return array(
			'cart'     => function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'cart' ) : 0,
			'checkout' => function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'checkout' ) : 0,
		);
	}

	/**
	 * "blocks", "shortcode" or "none".
	 *
	 * @param int    $id   The page's id, 0 when none.
	 * @param string $page cart or checkout.
	 */
	private static function page_kind( int $id, string $page ): string {
		if ( $id <= 0 || ! get_post( $id ) ) {
			return 'none';
		}
		return has_block( 'woocommerce/' . $page, $id ) ? 'blocks' : 'shortcode';
	}

	/**
	 * Theme and active plugins, by name and version.
	 *
	 * @return string[]
	 */
	private static function software(): array {
		// The slug only: wp_get_theme() reads the theme's files and options, which costs queries on our screen (§10).
		$lines = array( self::line( __( 'Theme', 'performant-quantity-calculator-for-woocommerce' ), get_stylesheet() ) );
		$all   = function_exists( 'get_plugins' ) ? get_plugins() : array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			if ( isset( $all[ $file ] ) ) {
				$lines[] = self::line( __( 'Active plugin', 'performant-quantity-calculator-for-woocommerce' ), $all[ $file ]['Name'] . ' ' . $all[ $file ]['Version'] );
			}
		}
		return $lines;
	}

	/**
	 * Counts by state and one line per calculator not in the trash. No titles.
	 *
	 * @param int[]|null $known Ids already loaded with their meta, or null.
	 * @return string[]
	 */
	private static function calculators( ?array $known = null ): array {
		$posts   = null !== $known ? $known : get_posts(
			array(
				'post_type'              => CalculatorType::POST_TYPE,
				'post_status'            => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page'         => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- The hard cap on calculators (§9).
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
			)
		);
		$count   = array(
			'live'    => 0,
			'changes' => 0,
			'draft'   => 0,
		);
		$detail  = array();
		$posts   = array_map( 'intval', $posts );
		$samples = 0;
		sort( $posts );
		foreach ( $posts as $id ) {
			$state = CalculatorType::state( $id );
			++$count[ $state ];
			$detail[] = self::calculator_line( $id, $state );
			$samples += self::sample_lines( $id );
		}
		$trash   = (int) ( (array) wp_count_posts( CalculatorType::POST_TYPE ) )['trash'];
		$lines   = array( self::line( __( 'Calculators', 'performant-quantity-calculator-for-woocommerce' ), sprintf( 'live: %d, changes: %d, draft: %d, trash: %d', $count['live'], $count['changes'], $count['draft'], $trash ) ) );
		$lines[] = self::line( __( 'Lines offering a sample', 'performant-quantity-calculator-for-woocommerce' ), (string) $samples );
		return array_merge( $lines, $detail );
	}

	/**
	 * How many lines of a calculator offer a sample (F12).
	 *
	 * @param int $id Calculator id.
	 */
	private static function sample_lines( int $id ): int {
		$definition = Definition::load( $id ) ?? array();
		return count( array_filter( (array) ( $definition['lines'] ?? array() ), static fn( $l ): bool => is_array( $l ) && ! empty( $l['sample'] ) ) );
	}

	/**
	 * One calculator: ids, numbers and slugs only.
	 *
	 * @param int    $id    Calculator id.
	 * @param string $state live, changes or draft.
	 */
	private static function calculator_line( int $id, string $state ): string {
		$definition = Definition::load( $id ) ?? array();
		$codes      = array_unique( array_map( static fn( $p ) => (string) $p['code'], Problems::get( $id ) ) );
		$failure    = Problems::failure( $id );
		$failed     = null === $failure ? 'none' : sanitize_key( (string) ( $failure['code'] ?? '' ) ) . ' ' . sanitize_text_field( (string) $failure['time'] ) . ' UTC';
		return sprintf(
			'#%d %s, %d inputs, %d lines, problems: %s, failure: %s',
			$id,
			$state,
			count( (array) ( $definition['inputs'] ?? array() ) ),
			count( (array) ( $definition['lines'] ?? array() ) ),
			array() === $codes ? 'none' : implode( ' ', $codes ),
			$failed
		);
	}

	/**
	 * The last product check and the runner.
	 *
	 * @return string[]
	 */
	private static function check(): array {
		$run  = Jobs::last_run();
		$last = null === $run ? __( 'never', 'performant-quantity-calculator-for-woocommerce' ) : $run['time'] . ' UTC, ' . $run['result'];
		$next = Runner::next_run( Jobs::JOB );
		$busy = Jobs::progress();
		return array(
			self::line( __( 'Last product check', 'performant-quantity-calculator-for-woocommerce' ), $last ),
			self::line( __( 'Next product check', 'performant-quantity-calculator-for-woocommerce' ), 0 === $next ? 'none' : gmdate( 'Y-m-d H:i:s', $next ) . ' UTC' ),
			self::line( __( 'Runner', 'performant-quantity-calculator-for-woocommerce' ), Runner::runner() ),
			self::line( __( 'Check in progress', 'performant-quantity-calculator-for-woocommerce' ), $busy['running'] || $busy['waiting'] ? 'yes' : 'no' ),
		);
	}

	/**
	 * The newest 20 entries of the event log.
	 *
	 * @return string[]
	 */
	private static function events(): array {
		$lines = array( self::line( __( 'Event log (newest first)', 'performant-quantity-calculator-for-woocommerce' ), '' ) );
		foreach ( Events::recent( self::EVENTS_SHOWN ) as $event ) {
			$context = array();
			foreach ( $event['context'] as $key => $value ) {
				$context[] = sanitize_key( (string) $key ) . '=' . str_replace( array( "\r", "\n" ), ' ', (string) $value );
			}
			$lines[] = trim( sprintf( '%s UTC %s %s %s', $event['time'], $event['level'], $event['type'], implode( ' ', $context ) ) );
		}
		return $lines;
	}

	/**
	 * A `Label: value` line.
	 *
	 * @param string $label Translated label.
	 * @param string $value The value.
	 */
	private static function line( string $label, string $value ): string {
		return $label . ': ' . $value;
	}
}
