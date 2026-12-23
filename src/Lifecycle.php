<?php
/**
 * Activation, the schema version, uninstall and the privacy text (SPEC §9, §11, §13, §14; CORE C12, C13).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator;

/**
 * Sets up and tears down what the plugin stores. Products, carts and orders are never read or touched.
 */
final class Lifecycle {

	public const DB_VERSION     = 1;
	public const OPTION_VERSION = 'perfqty_db_version';
	public const OPTION_STATE   = 'perfqty_state';
	public const OPTION_KEEP    = 'perfqty_keep_data';

	/** Rows handled per pass, so no step is unbounded (§6.9). */
	private const BATCH = 100;

	/**
	 * Hook the component up.
	 */
	public static function hook(): void {
		add_action( 'admin_init', array( self::class, 'add_privacy_text' ) );
	}

	/**
	 * Activation, single site or network: the current site only. Other sites get the version from
	 * ensure() the first time our screen or WP-CLI runs there (§11).
	 *
	 * @param bool $network_wide Whether the plugin is being network-activated.
	 */
	public static function activate( $network_wide = false ): void {
		self::install();
		if ( ! $network_wide ) {
			Jobs::sync();
		}
	}

	/**
	 * Deactivation unschedules the check and keeps everything else (§14). Network-wide: every site.
	 *
	 * @param bool $network_wide Whether the plugin is being network-deactivated.
	 */
	public static function deactivate( $network_wide = false ): void {
		if ( ! $network_wide || ! is_multisite() ) {
			Jobs::stop_all();
			return;
		}
		self::each_site( array( Jobs::class, 'stop_all' ) );
	}

	/**
	 * Register the post type, run any migration the stored version needs, then record the version.
	 */
	public static function install(): void {
		CalculatorType::register();
		// v0.1 is the first schema: no migration step yet. Future steps go here, keyed on the stored version.
		update_option( self::OPTION_VERSION, self::DB_VERSION, true );
	}

	/**
	 * Install when the stored version is missing or older. A current site costs no query: the option is autoloaded.
	 */
	public static function ensure(): void {
		if ( (int) get_option( self::OPTION_VERSION, 0 ) < self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Uninstall every site: 100 at a time on a network (§11).
	 */
	public static function uninstall_all(): void {
		if ( ! is_multisite() ) {
			self::uninstall_site();
			return;
		}
		self::each_site( array( self::class, 'uninstall_site' ) );
	}

	/**
	 * Call a function on every site, 100 sites at a time.
	 *
	 * @param callable $callback Called with the site switched to.
	 */
	private static function each_site( callable $callback ): void {
		$offset = 0;
		$more   = true;
		while ( $more ) {
			$sites = get_sites(
				array(
					'fields' => 'ids',
					'number' => self::BATCH,
					'offset' => $offset,
				)
			);
			foreach ( $sites as $site ) {
				switch_to_blog( (int) $site );
				call_user_func( $callback );
				restore_current_blog();
			}
			$offset += self::BATCH;
			$more    = self::BATCH === count( $sites );
		}
	}

	/**
	 * Uninstall the current site. With "Keep data" on, the calculators and the schema version stay (§14).
	 */
	public static function uninstall_site(): void {
		if ( ! get_option( self::OPTION_KEEP ) ) {
			self::delete_calculators();
			delete_option( self::OPTION_VERSION );
			delete_option( Core\Events::OPTION );
		}
		Jobs::stop_all();
		delete_option( self::OPTION_STATE );
		delete_option( self::OPTION_KEEP );
	}

	/**
	 * Delete every calculator in every status, with its meta, 100 at a time.
	 */
	private static function delete_calculators(): void {
		$more = true;
		while ( $more ) {
			$ids     = get_posts(
				array(
					'post_type'   => CalculatorType::POST_TYPE,
					'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash', 'auto-draft' ),
					'fields'      => 'ids',
					'numberposts' => self::BATCH,
					'orderby'     => 'ID',
					'order'       => 'ASC',
				)
			);
			$deleted = 0;
			foreach ( $ids as $id ) {
				if ( wp_delete_post( (int) $id, true ) ) {
					++$deleted;
				}
			}
			// A post that could not be deleted would come back in the next page: stop rather than loop.
			$more = self::BATCH === count( $ids ) && $deleted > 0;
		}
	}

	/**
	 * Suggest a paragraph for the site's privacy policy (CORE C13). Runs on admin_init.
	 */
	public static function add_privacy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			'Performant Quantity Calculator for WooCommerce',
			'<p>' . esc_html__( 'This plugin stores nothing about the people who use its calculators: no IP address, account, cookie or record of the measurements they type. The one exception is the latest calculation that failed for each calculator, kept as the numbers typed and the time, with nothing that identifies who typed them. Adding a list to the cart uses WooCommerce\'s own cart and its cookies.', 'performant-quantity-calculator-for-woocommerce' ) . '</p>'
		);
	}
}
