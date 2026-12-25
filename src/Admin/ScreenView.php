<?php
/**
 * Drawing WooCommerce → Quantity Calculators (SPEC §8 F6).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Admin;

use Performant\QuantityCalculator\CalculatorType;
use Performant\QuantityCalculator\Core\Events;
use Performant\QuantityCalculator\Core\Jobs as Runner;
use Performant\QuantityCalculator\Definition;
use Performant\QuantityCalculator\Diagnostics;
use Performant\QuantityCalculator\Jobs;
use Performant\QuantityCalculator\Lifecycle;
use Performant\QuantityCalculator\Problems;
use Performant\QuantityCalculator\Status;
use WP_Post;
use WP_Query;

/**
 * Prints the screen: header, list or trash view or the delete question, and the foot. Reads only; Screen acts.
 */
final class ScreenView {

	/**
	 * The page.
	 */
	public static function render(): void {
		// phpcs:disable WordPress.Security.NonceVerification -- Only chooses what to draw; nothing is changed here.
		$trash  = isset( $_GET['view'] ) && 'trash' === $_GET['view'];
		$ask    = isset( $_GET['perfqty_action'], $_GET['id'] ) && 'delete' === $_GET['perfqty_action'] ? get_post( absint( $_GET['id'] ) ) : null;
		$result = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification
		// Our four options that are not autoloaded, in one query instead of four (§10).
		wp_prime_option_caches( array( Lifecycle::OPTION_STATE, Lifecycle::OPTION_KEEP, Runner::OPTION, Events::OPTION ) );
		echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Quantity Calculators', 'performant-quantity-calculator-for-woocommerce' ) . '</h1> ';
		self::add_button();
		echo '<hr class="wp-header-end">';
		self::message( $result );
		Status::render( Status::header() );
		$progress = Jobs::progress();
		self::progress_line( $progress );
		$known = null;
		if ( $ask instanceof WP_Post && CalculatorType::POST_TYPE === $ask->post_type && 'trash' === $ask->post_status ) {
			self::question( $ask );
		} else {
			self::views( $trash );
			if ( ! $trash ) {
				self::check_form( $progress['running'] || $progress['waiting'] );
			}
			$posts = self::posts( $trash );
			self::table( $posts, $trash );
			// The list holds every calculator in the main view when it holds all of them: Diagnostics reuses it.
			$known = ! $trash && CalculatorType::count() <= count( $posts ) ? array_map( static fn( WP_Post $post ): int => $post->ID, $posts ) : null;
		}
		self::foot( $known );
		echo '</div>';
	}

	/**
	 * "Add calculator": a link, or a disabled button at the cap.
	 */
	private static function add_button(): void {
		$label = __( 'Add calculator', 'performant-quantity-calculator-for-woocommerce' );
		if ( CalculatorType::at_cap() ) {
			echo '<button type="button" class="page-title-action" disabled>' . esc_html( $label ) . '</button>';
			return;
		}
		echo '<a class="page-title-action" href="' . esc_url( admin_url( 'post-new.php?post_type=' . CalculatorType::POST_TYPE ) ) . '">' . esc_html( $label ) . '</a>';
	}

	/**
	 * The result of the last action, from a fixed list.
	 *
	 * @param string $result The `done` value.
	 */
	private static function message( string $result ): void {
		$text = array(
			'trashed'       => __( 'Calculator moved to the trash.', 'performant-quantity-calculator-for-woocommerce' ),
			'restored'      => __( 'Calculator restored as a draft.', 'performant-quantity-calculator-for-woocommerce' ),
			'deleted'       => __( 'Calculator deleted.', 'performant-quantity-calculator-for-woocommerce' ),
			'keep'          => __( 'Saved.', 'performant-quantity-calculator-for-woocommerce' ),
			'cap'           => CalculatorType::cap_message(),
			'check_started' => __( 'Product check started. Reload this page to see the result.', 'performant-quantity-calculator-for-woocommerce' ),
			'check_running' => __( 'A check is already running.', 'performant-quantity-calculator-for-woocommerce' ),
		);
		if ( isset( $text[ $result ] ) ) {
			$class = array(
				'cap'           => 'notice-warning',
				'check_started' => 'notice-info',
				'check_running' => 'notice-info',
			);
			printf( '<div class="notice %s inline"><p>%s</p></div>', esc_attr( $class[ $result ] ?? 'notice-success' ), esc_html( $text[ $result ] ) );
		}
	}

	/**
	 * While a check runs: how far it is.
	 *
	 * @param array{running: bool, waiting: bool, checked: int, total: int} $progress From Jobs::progress().
	 */
	private static function progress_line( array $progress ): void {
		if ( ! $progress['running'] && ! $progress['waiting'] ) {
			return;
		}
		$total = $progress['total'] > 0 ? $progress['total'] : count( CalculatorType::live_ids() );
		$text  = sprintf(
			/* translators: 1: calculators checked so far, 2: calculators to check. */
			__( 'Checking products: %1$s of %2$s calculators done. Reload this page to see the result.', 'performant-quantity-calculator-for-woocommerce' ),
			number_format_i18n( $progress['checked'] ),
			number_format_i18n( $total )
		);
		echo '<div class="notice notice-info inline"><p>' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * The "Check now" button, in the list's top bar; disabled during a run.
	 *
	 * @param bool $busy Whether a run is in progress.
	 */
	private static function check_form( bool $busy ): void {
		echo '<form method="post" action="' . esc_url( Screen::url() ) . '"><div class="tablenav top"><div class="alignleft actions">';
		echo '<input type="hidden" name="perfqty_action" value="check_now">';
		wp_nonce_field( 'perfqty_check_now' );
		echo '<button type="submit" class="button"' . ( $busy ? ' disabled' : '' ) . '>' . esc_html__( 'Check now', 'performant-quantity-calculator-for-woocommerce' ) . '</button>';
		echo '</div></div></form>';
	}

	/**
	 * All and Trash links; Trash only when something is in it.
	 *
	 * @param bool $trash Whether the trash view is open.
	 */
	private static function views( bool $trash ): void {
		$in_trash = self::trash_count();
		if ( 0 === $in_trash && ! $trash ) {
			return;
		}
		/* translators: %d: number of calculators. */
		$all = sprintf( __( 'All (%d)', 'performant-quantity-calculator-for-woocommerce' ), CalculatorType::count() );
		/* translators: %d: number of calculators in the trash. */
		$bin = sprintf( __( 'Trash (%d)', 'performant-quantity-calculator-for-woocommerce' ), $in_trash );
		printf(
			'<ul class="subsubsub"><li><a href="%s"%s>%s</a> | </li><li><a href="%s"%s>%s</a></li></ul><br class="clear">',
			esc_url( Screen::url() ),
			$trash ? '' : ' class="current" aria-current="page"',
			esc_html( $all ),
			esc_url( Screen::url( array( 'view' => 'trash' ) ) ),
			$trash ? ' class="current" aria-current="page"' : '',
			esc_html( $bin )
		);
	}

	/**
	 * How many calculators are in the trash.
	 */
	private static function trash_count(): int {
		return (int) ( (array) wp_count_posts( CalculatorType::POST_TYPE ) )['trash'];
	}

	/**
	 * The calculators to list: one query, newest first, the meta read in one go.
	 *
	 * @param bool $trash Trashed ones instead of the rest.
	 * @return WP_Post[]
	 */
	private static function posts( bool $trash ): array {
		$query = new WP_Query(
			array(
				'post_type'              => CalculatorType::POST_TYPE,
				'post_status'            => $trash ? 'trash' : array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page'         => CalculatorType::max(), // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Bounded by the cap (§9).
				'orderby'                => array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				),
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);
		$ids   = array_map( static fn( $post ): int => (int) ( $post instanceof WP_Post ? $post->ID : $post ), (array) $query->posts );
		// One fetch of the posts and their meta, with the cart and checkout pages that Copy diagnostics reads.
		_prime_post_caches( array_merge( $ids, array_values( array_filter( Diagnostics::pages() ) ) ), false, true );
		return array_values( array_filter( array_map( static fn( int $id ) => get_post( $id ), $ids ), fn( $post ) => $post instanceof WP_Post ) );
	}

	/**
	 * The table, or nothing when there is nothing to list (the header says so).
	 *
	 * @param WP_Post[] $posts The calculators.
	 * @param bool      $trash Whether this is the trash view.
	 */
	private static function table( array $posts, bool $trash ): void {
		if ( array() === $posts ) {
			if ( $trash ) {
				echo '<p>' . esc_html__( 'The trash is empty.', 'performant-quantity-calculator-for-woocommerce' ) . '</p>';
			}
			return;
		}
		$heads = array(
			'name'      => __( 'Name', 'performant-quantity-calculator-for-woocommerce' ),
			'status'    => __( 'Status', 'performant-quantity-calculator-for-woocommerce' ),
			'inputs'    => __( 'Inputs', 'performant-quantity-calculator-for-woocommerce' ),
			'lines'     => __( 'Lines', 'performant-quantity-calculator-for-woocommerce' ),
			'shortcode' => __( 'Shortcode', 'performant-quantity-calculator-for-woocommerce' ),
			'problems'  => __( 'Problems', 'performant-quantity-calculator-for-woocommerce' ),
		);
		echo '<table class="wp-list-table widefat fixed striped"><thead><tr>';
		foreach ( $heads as $key => $head ) {
			$class = 'name' === $key ? 'column-primary column-name' : 'column-' . $key;
			echo '<th scope="col" class="' . esc_attr( $class ) . '">' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $posts as $post ) {
			self::row( $post, $trash );
		}
		echo '</tbody></table>';
	}

	/**
	 * One row.
	 *
	 * @param WP_Post $post  The calculator.
	 * @param bool    $trash Whether this is the trash view.
	 */
	private static function row( WP_Post $post, bool $trash ): void {
		$definition = Definition::load( $post->ID ) ?? array();
		$problems   = count( Problems::get( $post->ID ) );
		$name       = '' === $post->post_title ? (string) $post->ID : $post->post_title;
		// WordPress's narrow-screen pattern: data-colname labels each cell, and the toggle opens the hidden ones.
		echo '<tr><td class="column-primary column-name" data-colname="' . esc_attr__( 'Name', 'performant-quantity-calculator-for-woocommerce' ) . '">';
		if ( $trash ) {
			echo '<strong>' . esc_html( $name ) . '</strong>';
		} else {
			echo '<strong><a href="' . esc_url( (string) get_edit_post_link( $post->ID, 'raw' ) ) . '">' . esc_html( $name ) . '</a></strong>';
		}
		echo '<div class="row-actions">' . self::actions( $post, $trash ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
		echo '<button type="button" class="toggle-row"><span class="screen-reader-text">' . esc_html__( 'Show more details', 'performant-quantity-calculator-for-woocommerce' ) . '</span></button></td>';
		echo '<td class="column-status" data-colname="' . esc_attr__( 'Status', 'performant-quantity-calculator-for-woocommerce' ) . '">' . esc_html( $trash ? __( 'In the trash', 'performant-quantity-calculator-for-woocommerce' ) : self::status_of( $post ) ) . '</td>';
		echo '<td class="column-inputs" data-colname="' . esc_attr__( 'Inputs', 'performant-quantity-calculator-for-woocommerce' ) . '">' . (int) count( (array) ( $definition['inputs'] ?? array() ) ) . '</td>';
		echo '<td class="column-lines" data-colname="' . esc_attr__( 'Lines', 'performant-quantity-calculator-for-woocommerce' ) . '">' . (int) count( (array) ( $definition['lines'] ?? array() ) ) . '</td>';
		echo '<td class="column-shortcode" data-colname="' . esc_attr__( 'Shortcode', 'performant-quantity-calculator-for-woocommerce' ) . '"><code>[performant_quantity_calculator id="' . (int) $post->ID . '"]</code></td>';
		echo '<td class="column-problems" data-colname="' . esc_attr__( 'Problems', 'performant-quantity-calculator-for-woocommerce' ) . '">' . ( $problems > 0 ? (int) $problems : '&mdash;' ) . '</td></tr>';
	}

	/**
	 * Live, Changes not live or Draft.
	 *
	 * @param WP_Post $post The calculator.
	 */
	private static function status_of( WP_Post $post ): string {
		if ( ! CalculatorType::is_live( $post ) ) {
			return __( 'Draft', 'performant-quantity-calculator-for-woocommerce' );
		}
		return '' === (string) get_post_meta( $post->ID, CalculatorType::META_DRAFT, true )
			? __( 'Live', 'performant-quantity-calculator-for-woocommerce' )
			: __( 'Changes not live', 'performant-quantity-calculator-for-woocommerce' );
	}

	/**
	 * The row's links, already escaped.
	 *
	 * @param WP_Post $post  The calculator.
	 * @param bool    $trash Whether this is the trash view.
	 */
	private static function actions( WP_Post $post, bool $trash ): string {
		$extra = $trash ? array( 'view' => 'trash' ) : array();
		$link  = function ( string $action, string $label ) use ( $post, $extra ): string {
			$url = wp_nonce_url( Screen::url( array_merge( array( 'perfqty_action' => $action, 'id' => $post->ID ), $extra ) ), 'perfqty_' . $action . '_' . $post->ID ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			return sprintf( '<span class="%s"><a href="%s">%s</a></span>', esc_attr( $action ), esc_url( $url ), esc_html( $label ) );
		};
		$parts = $trash
			? array( $link( 'restore', __( 'Restore', 'performant-quantity-calculator-for-woocommerce' ) ), $link( 'delete', __( 'Delete permanently', 'performant-quantity-calculator-for-woocommerce' ) ) )
			: array(
				sprintf( '<span class="edit"><a href="%s">%s</a></span>', esc_url( (string) get_edit_post_link( $post->ID, 'raw' ) ), esc_html__( 'Edit', 'performant-quantity-calculator-for-woocommerce' ) ),
				$link( 'trash', __( 'Trash', 'performant-quantity-calculator-for-woocommerce' ) ),
			);
		return implode( ' | ', $parts );
	}

	/**
	 * "Delete for good?": a form that posts to the screen, and a way back.
	 *
	 * @param WP_Post $post The trashed calculator.
	 */
	private static function question( WP_Post $post ): void {
		/* translators: %s: the calculator's name. */
		$text = sprintf( __( 'Delete "%s" for good? This cannot be undone.', 'performant-quantity-calculator-for-woocommerce' ), $post->post_title );
		echo '<form method="post" action="' . esc_url( Screen::url() ) . '"><p>' . esc_html( $text ) . '</p>';
		echo '<input type="hidden" name="perfqty_action" value="delete_now"><input type="hidden" name="id" value="' . (int) $post->ID . '">';
		wp_nonce_field( 'perfqty_delete_' . $post->ID );
		echo '<button type="submit" class="button button-primary">' . esc_html__( 'Delete', 'performant-quantity-calculator-for-woocommerce' ) . '</button> ';
		echo '<a class="button" href="' . esc_url( Screen::url( array( 'view' => 'trash' ) ) ) . '">' . esc_html__( 'Cancel', 'performant-quantity-calculator-for-woocommerce' ) . '</a></form>';
	}

	/**
	 * The foot: "Keep data".
	 *
	 * @param int[]|null $known Ids of every calculator the list already loaded, or null.
	 */
	private static function foot( ?array $known ): void {
		echo '<form method="post" action="' . esc_url( Screen::url() ) . '"><input type="hidden" name="perfqty_action" value="keep_data">';
		wp_nonce_field( 'perfqty_keep_data' );
		echo '<p><label><input type="checkbox" name="perfqty_keep_data" value="1"' . checked( '1', (string) get_option( Lifecycle::OPTION_KEEP, '0' ), false ) . '> ' . esc_html__( 'Keep data when the plugin is deleted', 'performant-quantity-calculator-for-woocommerce' ) . '</label></p>';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Save', 'performant-quantity-calculator-for-woocommerce' ) . '</button></p></form>';
		self::diagnostics( $known );
	}

	/**
	 * "Copy diagnostics": a textarea to select and copy, with no script.
	 *
	 * @param int[]|null $known Ids of every calculator the list already loaded, or null.
	 */
	private static function diagnostics( ?array $known ): void {
		echo '<details><summary>' . esc_html__( 'Copy diagnostics', 'performant-quantity-calculator-for-woocommerce' ) . '</summary>';
		echo '<p><label for="perfqty-diagnostics">' . esc_html__( 'Diagnostics', 'performant-quantity-calculator-for-woocommerce' ) . '</label></p>';
		echo '<textarea id="perfqty-diagnostics" rows="12" class="large-text code" readonly>' . esc_textarea( Status::diagnostics( $known ) ) . '</textarea></details>';
	}
}
