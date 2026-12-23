<?php
/**
 * The product check job and its scheduling rules (SPEC §8 F6, §9, §10, §11, §14).
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator;

use Performant\QuantityCalculator\Core\Events;
use Performant\QuantityCalculator\Core\Jobs as Runner;

/**
 * Checks every live calculator's products in bounded batches, on the C5 runner.
 */
final class Jobs {

	public const JOB = 'check';

	private const ERROR_MAX = 200;

	/**
	 * Register the job and the hooks that keep its schedule right.
	 */
	public static function hook(): void {
		Runner::register(
			self::JOB,
			array(
				'batch'      => 10,
				'time_limit' => 20,
				'callback'   => array( self::class, 'batch' ),
			)
		);
		add_action( 'wp_after_insert_post', array( self::class, 'on_saved' ), 10, 2 );
		add_action( 'trashed_post', array( self::class, 'on_trashed' ) );
		add_action( 'untrashed_post', array( self::class, 'on_changed' ) );
		add_action( 'deleted_post', array( self::class, 'on_deleted' ), 10, 2 );
	}

	/**
	 * One batch of the check.
	 *
	 * @param array<mixed> $progress The run so far; empty for a new run.
	 * @param int          $batch    Most calculators to check.
	 * @param float        $deadline microtime() after which to stop.
	 * @return array<mixed> The progress; done is true at the end.
	 */
	public static function batch( array $progress, int $batch, float $deadline ): array {
		global $wpdb;
		if ( ! isset( $progress['ids'] ) || ! is_array( $progress['ids'] ) ) {
			$ids      = CalculatorType::live_ids();
			$progress = array(
				'ids'      => $ids,
				'checked'  => 0,
				'total'    => count( $ids ),
				'problems' => 0,
				'done'     => false,
			);
		}
		$ids   = array_map( 'intval', $progress['ids'] );
		$total = count( $ids );
		$n     = 0;
		while ( $progress['checked'] < $total && ( 0 === $n || ( $n < $batch && microtime( true ) < $deadline ) ) ) {
			$id = $ids[ $progress['checked'] ];
			++$progress['checked'];
			++$n;
			if ( ! CalculatorType::is_live( $id ) ) {
				continue;
			}
			$wpdb->last_error = '';
			$found            = Problems::check( $id );
			$error            = (string) $wpdb->last_error;
			// @phpstan-ignore-next-line -- A query in Problems::check() may set last_error; PHPStan sees the '' above.
			if ( '' !== $error ) {
				return self::stop( $progress, $error );
			}
			if ( array() !== $found ) {
				++$progress['problems'];
			}
		}
		if ( $progress['checked'] < $total ) {
			return $progress;
		}
		Events::record(
			'check_finished',
			array(
				'checked'  => $progress['checked'],
				'problems' => $progress['problems'],
			)
		);
		self::store( 'finished', $progress, '' );
		$progress['done'] = true;
		return $progress;
	}

	/**
	 * End a run on a database error.
	 *
	 * @param array<mixed> $progress The run so far.
	 * @param string       $error    The database error.
	 * @return array<mixed>
	 */
	private static function stop( array $progress, string $error ): array {
		Events::failure(
			'check_stopped',
			array(
				'error'   => $error,
				'checked' => $progress['checked'],
			)
		);
		self::store( 'stopped', $progress, $error );
		$progress['done'] = true;
		return $progress;
	}

	/**
	 * Write the last run to perfqty_state, once per run.
	 *
	 * @param string       $result   finished or stopped.
	 * @param array<mixed> $progress The run.
	 * @param string       $error    The error text, or ''.
	 */
	private static function store( string $result, array $progress, string $error ): void {
		update_option(
			Lifecycle::OPTION_STATE,
			array(
				'time'     => gmdate( 'Y-m-d H:i:s' ),
				'result'   => $result,
				'checked'  => (int) $progress['checked'],
				'problems' => (int) $progress['problems'],
				'error'    => mb_substr( $error, 0, self::ERROR_MAX ),
			),
			false
		);
	}

	/**
	 * The last run, or null.
	 *
	 * @return array{time: string, result: string, checked: int, problems: int, error: string}|null
	 */
	public static function last_run(): ?array {
		$state = get_option( Lifecycle::OPTION_STATE );
		if ( ! is_array( $state ) || ! isset( $state['result'] ) ) {
			return null;
		}
		return array(
			'time'     => (string) ( $state['time'] ?? '' ),
			'result'   => (string) $state['result'],
			'checked'  => (int) ( $state['checked'] ?? 0 ),
			'problems' => (int) ( $state['problems'] ?? 0 ),
			'error'    => (string) ( $state['error'] ?? '' ),
		);
	}

	/**
	 * Queue a run ("Check now"). False when one is running or waiting.
	 */
	public static function check_now(): bool {
		return Runner::start( self::JOB );
	}

	/**
	 * Run to the end in this process (WP-CLI). False, and nothing run, when a run is in progress.
	 */
	public static function run_now(): bool {
		if ( Runner::status( self::JOB )['running'] ) {
			return false;
		}
		Runner::run_to_end( self::JOB );
		return true;
	}

	/**
	 * Where the run is.
	 *
	 * @return array{running: bool, waiting: bool, checked: int, total: int}
	 */
	public static function progress(): array {
		$status = Runner::status( self::JOB );
		return array(
			'running' => $status['running'],
			'waiting' => $status['waiting'],
			'checked' => (int) ( $status['progress']['checked'] ?? 0 ),
			'total'   => (int) ( $status['progress']['total'] ?? 0 ),
		);
	}

	/**
	 * The daily check exists while a calculator is live.
	 */
	public static function sync(): void {
		if ( array() !== CalculatorType::live_ids() ) {
			Runner::schedule_daily( self::JOB );
		} else {
			Runner::unschedule_daily( self::JOB );
		}
	}

	/**
	 * Remove every event and the job's state (deactivation, uninstall).
	 */
	public static function stop_all(): void {
		Runner::cancel_all( self::JOB );
	}

	/**
	 * A post was saved.
	 *
	 * @param int      $post_id Post id.
	 * @param \WP_Post $post    The post.
	 */
	public static function on_saved( $post_id, $post ): void {
		unset( $post_id );
		if ( CalculatorType::POST_TYPE === $post->post_type ) {
			self::sync();
		}
	}

	/**
	 * A post was trashed.
	 *
	 * @param int $post_id Post id.
	 */
	public static function on_trashed( $post_id ): void {
		self::react( (int) $post_id, get_post_type( (int) $post_id ) );
	}

	/**
	 * A post was restored.
	 *
	 * @param int $post_id Post id.
	 */
	public static function on_changed( $post_id ): void {
		self::react( (int) $post_id, get_post_type( (int) $post_id ) );
	}

	/**
	 * A post was deleted.
	 *
	 * @param int      $post_id Post id.
	 * @param \WP_Post $post    The post.
	 */
	public static function on_deleted( $post_id, $post = null ): void {
		$type = $post instanceof \WP_Post ? $post->post_type : false;
		self::react( (int) $post_id, $type, true );
	}

	/**
	 * Sync for a calculator; queue a check in 60 seconds for a product or variation that went.
	 *
	 * @param int          $post_id Post id.
	 * @param string|false $type    Post type.
	 * @param bool         $gone    Deleted rather than trashed or restored.
	 */
	private static function react( int $post_id, $type, bool $gone = false ): void {
		unset( $post_id, $gone );
		if ( CalculatorType::POST_TYPE === $type ) {
			self::sync();
			return;
		}
		$went = doing_action( 'trashed_post' ) || doing_action( 'deleted_post' );
		if ( ! $went || ! in_array( $type, array( 'product', 'product_variation' ), true ) ) {
			return;
		}
		$status = Runner::status( self::JOB );
		if ( $status['running'] || $status['waiting'] || array() === CalculatorType::live_ids() ) {
			return;
		}
		Runner::start( self::JOB, 60 );
	}
}
