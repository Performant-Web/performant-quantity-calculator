<?php
/**
 * WooCommerce → Quantity Calculators: the menu entry, the redirect of WordPress's list and the actions (SPEC §8 F6).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Admin;

use Performant\QuantityCalculator\CalculatorType;
use Performant\QuantityCalculator\Core\Jobs as Runner;
use Performant\QuantityCalculator\Jobs;
use Performant\QuantityCalculator\Lifecycle;
use WP_Post;

/**
 * One server-rendered screen with no script: every control is a link or a form with a nonce, handled here on
 * the page's load hook, then redirected back with a result in `done` (post, redirect, get). ScreenView draws it.
 */
final class Screen {

	public const SLUG = 'perfqty-calculators';

	/**
	 * Hook the component up.
	 */
	public static function hook(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'load-edit.php', array( self::class, 'redirect_list' ) );
	}

	/**
	 * The one submenu entry, under WooCommerce.
	 */
	public static function add_menu(): void {
		$title  = __( 'Quantity Calculators', 'performant-quantity-calculator-for-woocommerce' );
		$suffix = add_submenu_page( 'woocommerce', $title, $title, CalculatorType::capability(), self::SLUG, array( ScreenView::class, 'render' ) );
		if ( $suffix ) {
			add_action( 'load-' . $suffix, array( self::class, 'load' ) );
		}
	}

	/**
	 * The address of our screen.
	 *
	 * @param array<string, string|int> $args Extra query arguments.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Send WordPress's own list of calculators to ours, keeping "moved to the trash" as a result.
	 */
	public static function redirect_list(): void {
		global $typenow;
		if ( CalculatorType::POST_TYPE !== $typenow ) {
			return;
		}
		$trashed = isset( $_GET['trashed'] ) ? absint( $_GET['trashed'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only a flag for a fixed message.
		wp_safe_redirect( self::url( $trashed > 0 ? array( 'done' => 'trashed' ) : array() ) );
		exit;
	}

	/**
	 * Before the screen is drawn: the site's version, the permission, then whatever was asked.
	 */
	public static function load(): void {
		Lifecycle::ensure();
		if ( ! current_user_can( CalculatorType::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'performant-quantity-calculator-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		if ( 0 === Runner::next_run( Jobs::JOB ) ) {
			Jobs::sync(); // A site activated with the network may have live calculators and no daily check (§11).
		}
		// phpcs:disable WordPress.Security.NonceVerification -- Each branch verifies its own nonce in guard().
		$action = isset( $_REQUEST['perfqty_action'] ) ? sanitize_key( wp_unslash( $_REQUEST['perfqty_action'] ) ) : '';
		$id     = isset( $_REQUEST['id'] ) ? absint( $_REQUEST['id'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification
		$post = $id > 0 ? get_post( $id ) : null;
		$post = $post instanceof WP_Post && CalculatorType::POST_TYPE === $post->post_type ? $post : null;

		if ( 'check_now' === $action && isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			self::check_now();
		} elseif ( 'keep_data' === $action ) {
			self::keep_data();
		} elseif ( 'copy' === $action && $id > 0 ) {
			self::copy( $id, $post );
		} elseif ( null !== $post && 'trash' === $action ) {
			self::trash( $post );
		} elseif ( null !== $post && 'restore' === $action ) {
			self::restore( $post );
		} elseif ( null !== $post && 'delete_now' === $action ) {
			self::delete( $post );
		} elseif ( null !== $post && 'delete' === $action ) {
			self::guard( 'delete_post', $post->ID, 'perfqty_delete_' . $post->ID ); // The question page.
		}
	}

	/**
	 * Die with 403 unless the nonce is good and the user may do it.
	 *
	 * @param string $capability Meta capability for the calculator, or '' for the screen's own.
	 * @param int    $id         Calculator id, 0 for none.
	 * @param string $nonce      The nonce's action.
	 */
	public static function guard( string $capability, int $id, string $nonce ): void {
		$sent = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- This is the verification.
		$ok   = wp_verify_nonce( $sent, $nonce ) && ( '' === $capability ? current_user_can( CalculatorType::capability() ) : current_user_can( $capability, $id ) );
		if ( ! $ok ) {
			wp_die( esc_html__( 'The link has expired or you are not allowed to do this.', 'performant-quantity-calculator-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Copy a calculator as a draft and open the copy; or say why not.
	 *
	 * @param int          $id   The id asked for.
	 * @param WP_Post|null $post The calculator, when it exists.
	 */
	private static function copy( int $id, ?WP_Post $post ): void {
		check_admin_referer( 'perfqty_copy_' . $id ); // WordPress's own expired-link page.
		$made = Duplicator::copy( $post );
		if ( 'copied' === $made['result'] ) {
			wp_safe_redirect( admin_url( 'post.php?post=' . $made['id'] . '&action=edit' ) );
			exit;
		}
		self::done( $made['result'] );
	}

	/**
	 * Move a calculator to the trash.
	 *
	 * @param WP_Post $post The calculator.
	 */
	private static function trash( WP_Post $post ): void {
		self::guard( 'delete_post', $post->ID, 'perfqty_trash_' . $post->ID );
		wp_trash_post( $post->ID );
		self::done( 'trashed' );
	}

	/**
	 * Bring a trashed calculator back as a draft, unless the cap says no.
	 *
	 * @param WP_Post $post The calculator.
	 */
	private static function restore( WP_Post $post ): void {
		self::guard( 'edit_post', $post->ID, 'perfqty_restore_' . $post->ID );
		if ( 'trash' !== $post->post_status ) {
			self::done( '' );
		}
		if ( CalculatorType::at_cap() ) {
			self::done( 'cap', 'trash' );
		}
		wp_untrash_post( $post->ID );
		self::done( 'restored' );
	}

	/**
	 * Delete a trashed calculator for good, with its meta, after the question was answered.
	 *
	 * @param WP_Post $post The calculator.
	 */
	private static function delete( WP_Post $post ): void {
		self::guard( 'delete_post', $post->ID, 'perfqty_delete_' . $post->ID );
		if ( 'trash' === $post->post_status && isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			wp_delete_post( $post->ID, true );
			self::done( 'deleted', 'trash' );
		}
		self::done( '' );
	}

	/**
	 * Queue a product check, unless one is already in progress.
	 */
	private static function check_now(): void {
		self::guard( '', 0, 'perfqty_check_now' );
		self::done( Jobs::check_now() ? 'check_started' : 'check_running' );
	}

	/**
	 * Save the "Keep data" tick box.
	 */
	private static function keep_data(): void {
		self::guard( '', 0, 'perfqty_keep_data' );
		update_option( Lifecycle::OPTION_KEEP, isset( $_POST['perfqty_keep_data'] ) ? '1' : '0', false ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in guard().
		self::done( 'keep' );
	}

	/**
	 * Go back to our screen with a result, and stop.
	 *
	 * @param string $result The `done` value, or '' for none.
	 * @param string $view   The view to land on: '' for the list or 'trash'.
	 */
	private static function done( string $result, string $view = '' ): void {
		$args = array();
		if ( '' !== $result ) {
			$args['done'] = $result;
		}
		if ( '' !== $view ) {
			$args['view'] = $view;
		}
		wp_safe_redirect( self::url( $args ) );
		exit;
	}
}
