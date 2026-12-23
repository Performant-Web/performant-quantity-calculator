<?php
/**
 * The calculator post type, its meta, its capability and the cap (SPEC §8 F1, §9).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator;

use WP_Post;
use WP_Query;

/**
 * Registers `perfqty_calc` and answers: is it live, which ids are live, is the cap reached.
 */
final class CalculatorType {

	public const POST_TYPE       = 'perfqty_calc';
	public const META_DEFINITION = '_perfqty_definition';
	public const META_VERSION    = '_perfqty_version';
	public const META_DRAFT      = '_perfqty_draft';
	public const META_PROBLEMS   = '_perfqty_problems';
	public const META_CHECKED    = '_perfqty_checked';
	public const META_FAILURE    = '_perfqty_failure';

	/**
	 * Ids the editor has said may be published in this request.
	 *
	 * @var int[]
	 */
	private static array $allowed = array();

	/**
	 * Hook the component up.
	 */
	public static function hook(): void {
		add_action( 'init', array( self::class, 'register' ), 10 );
		add_filter( 'wp_insert_post_data', array( self::class, 'name_untitled' ), 10, 2 );
		add_filter( 'wp_insert_post_data', array( self::class, 'guard_publish' ), 20, 2 );
		add_action( 'wp_insert_post', array( self::class, 'name_untitled_insert' ), 10, 3 );
	}

	/**
	 * The one capability for everything (SPEC §8 intro).
	 */
	public static function capability(): string {
		return (string) apply_filters( 'perfqty_capability', 'manage_woocommerce' );
	}

	/**
	 * Register the post type and its meta.
	 */
	public static function register(): void {
		$cap  = self::capability();
		$caps = array();
		foreach ( array( 'edit_posts', 'edit_others_posts', 'edit_private_posts', 'edit_published_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'create_posts', 'read' ) as $primitive ) {
			$caps[ $primitive ] = $cap;
		}

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Calculators', 'performant-quantity-calculator-for-woocommerce' ),
					'singular_name' => __( 'Calculator', 'performant-quantity-calculator-for-woocommerce' ),
					'add_new'       => __( 'Add calculator', 'performant-quantity-calculator-for-woocommerce' ),
					'add_new_item'  => __( 'Add calculator', 'performant-quantity-calculator-for-woocommerce' ),
					'edit_item'     => __( 'Edit calculator', 'performant-quantity-calculator-for-woocommerce' ),
					'new_item'      => __( 'New calculator', 'performant-quantity-calculator-for-woocommerce' ),
					'not_found'     => __( 'No calculators found.', 'performant-quantity-calculator-for-woocommerce' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'show_ui'             => true,
				'show_in_menu'        => false,
				'show_in_nav_menus'   => false,
				'show_in_admin_bar'   => false,
				'show_in_rest'        => false,
				'supports'            => array( 'title' ),
				'delete_with_user'    => false,
				'capability_type'     => self::POST_TYPE,
				'map_meta_cap'        => true,
				'capabilities'        => $caps,
			)
		);

		foreach ( array( self::META_DEFINITION, self::META_VERSION, self::META_DRAFT, self::META_PROBLEMS, self::META_CHECKED, self::META_FAILURE ) as $key ) {
			register_post_meta(
				self::POST_TYPE,
				$key,
				array(
					'type'          => 'string',
					'single'        => true,
					'show_in_rest'  => false,
					'auth_callback' => array( self::class, 'can_manage' ),
				)
			);
		}
	}

	/**
	 * Meta auth callback.
	 */
	public static function can_manage(): bool {
		return current_user_can( self::capability() );
	}

	/**
	 * Title an untitled calculator on an update (the edit screen's auto-draft already has an id).
	 *
	 * @param array<string, mixed> $data    Slashed post data.
	 * @param array<string, mixed> $postarr Raw post array.
	 * @return array<string, mixed>
	 */
	public static function name_untitled( $data, $postarr = array() ) {
		$id = (int) ( $postarr['ID'] ?? 0 );
		if ( self::POST_TYPE === $data['post_type'] && $id > 0 && 'auto-draft' !== $data['post_status'] && '' === trim( (string) $data['post_title'] ) ) {
			/* translators: %d: the calculator's id. */
			$data['post_title'] = sprintf( __( 'Calculator %d', 'performant-quantity-calculator-for-woocommerce' ), $id );
		}
		return $data;
	}

	/**
	 * Title an untitled calculator on a fresh insert, without a second save.
	 *
	 * @param int     $post_id Post id.
	 * @param WP_Post $post    The post.
	 * @param bool    $update  Whether this is an update.
	 */
	public static function name_untitled_insert( $post_id, $post, $update ): void {
		if ( $update || self::POST_TYPE !== $post->post_type || 'auto-draft' === $post->post_status || '' !== trim( $post->post_title ) ) {
			return;
		}
		global $wpdb;
		/* translators: %d: the calculator's id. */
		$title = sprintf( __( 'Calculator %d', 'performant-quantity-calculator-for-woocommerce' ), $post_id );
		$wpdb->update( $wpdb->posts, array( 'post_title' => $title ), array( 'ID' => $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Cache is cleared next line.
		clean_post_cache( $post_id );
	}

	/**
	 * The editor calls this when the definition it is about to store is valid.
	 *
	 * @param int $id Calculator id.
	 */
	public static function allow_publish( int $id ): void {
		self::$allowed[] = $id;
	}

	/**
	 * Keep a calculator that has never had a valid definition out of any live status.
	 *
	 * @param array<string, mixed> $data    Slashed post data.
	 * @param array<string, mixed> $postarr Raw post array.
	 * @return array<string, mixed>
	 */
	public static function guard_publish( $data, $postarr = array() ) {
		if ( self::POST_TYPE !== $data['post_type'] || in_array( $data['post_status'], array( 'draft', 'auto-draft', 'trash', 'inherit' ), true ) ) {
			return $data;
		}
		$id = (int) ( $postarr['ID'] ?? 0 );
		if ( $id > 0 && ( in_array( $id, self::$allowed, true ) || metadata_exists( 'post', $id, self::META_DEFINITION ) ) ) {
			return $data;
		}
		$data['post_status'] = 'draft';
		return $data;
	}

	/**
	 * Whether the calculator is live: published, with inputs and lines. A password is ignored.
	 *
	 * @param int|WP_Post $post Post or id.
	 */
	public static function is_live( $post ): bool {
		$post = get_post( $post );
		if ( ! $post instanceof WP_Post || self::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return false;
		}
		$definition = json_decode( (string) get_post_meta( $post->ID, self::META_DEFINITION, true ), true );
		return is_array( $definition ) && ! empty( $definition['inputs'] ) && ! empty( $definition['lines'] );
	}

	/**
	 * Live, changes (live with a draft edit) or draft: the Status column's rule.
	 *
	 * @param int $id Calculator id.
	 */
	public static function state( int $id ): string {
		if ( ! self::is_live( $id ) ) {
			return 'draft';
		}
		return '' === (string) get_post_meta( $id, self::META_DRAFT, true ) ? 'live' : 'changes';
	}

	/**
	 * Ids of live calculators, ascending.
	 *
	 * @return int[]
	 */
	public static function live_ids(): array {
		$query = new WP_Query(
			array(
				'post_type'              => self::POST_TYPE,
				'post_status'            => 'publish',
				'posts_per_page'         => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- The hard cap on calculators (§9).
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
			)
		);
		return array_values( array_filter( array_map( fn( $id ) => (int) ( $id instanceof WP_Post ? $id->ID : $id ), (array) $query->posts ), array( self::class, 'is_live' ) ) );
	}

	/**
	 * The most calculators allowed: 50 unless a developer raises it, 1 to 500.
	 */
	public static function max(): int {
		return max( 1, min( 500, (int) apply_filters( 'perfqty_max_calculators', 50 ) ) );
	}

	/**
	 * Calculators in every status except trash and auto-draft.
	 */
	public static function count(): int {
		$total = 0;
		foreach ( (array) wp_count_posts( self::POST_TYPE ) as $status => $number ) {
			if ( ! in_array( $status, array( 'trash', 'auto-draft' ), true ) ) {
				$total += (int) $number;
			}
		}
		return $total;
	}

	/**
	 * Whether the cap is reached.
	 */
	public static function at_cap(): bool {
		return self::count() >= self::max();
	}

	/**
	 * What to tell someone who hits the cap.
	 */
	public static function cap_message(): string {
		/* translators: %d: the calculator limit. */
		return sprintf( __( '%d calculators is the limit. Move one to the trash to add another. A developer can raise the limit, up to 500, with the perfqty_max_calculators filter.', 'performant-quantity-calculator-for-woocommerce' ), self::max() );
	}
}
