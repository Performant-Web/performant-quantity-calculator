<?php
/**
 * The C5 job runner: bounded batches, one run at a time, on Action Scheduler or WP-Cron.
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator\Core;

/**
 * State lives in the option perfqty_jobs (autoload off); nothing is read at load.
 * The daily trigger is always one WP-Cron event; follow-up batches and start() runs use
 * Action Scheduler when it is present, otherwise WP-Cron single events.
 */
final class Jobs {

	public const OPTION = 'perfqty_jobs';
	public const GROUP  = 'perfqty';

	private const CONTINUE_ARGS = array( 'continue' );

	/**
	 * Registered jobs: name => batch, time_limit, callback.
	 *
	 * @var array<string, array{batch: int, time_limit: int, callback: callable}>
	 */
	private static array $jobs = array();

	/**
	 * Register a job and its hook.
	 *
	 * @param string       $name Job name.
	 * @param array<mixed> $args batch (int), time_limit (seconds), callback (callable).
	 */
	public static function register( string $name, array $args ): void {
		self::$jobs[ $name ] = array(
			'batch'      => max( 1, (int) ( $args['batch'] ?? 1 ) ),
			'time_limit' => max( 1, (int) ( $args['time_limit'] ?? 20 ) ),
			'callback'   => $args['callback'],
		);
		add_action(
			self::hook( $name ),
			static function () use ( $name ): void {
				self::run( $name );
			}
		);
	}

	/**
	 * The action hook for a job.
	 *
	 * @param string $name Job name.
	 */
	public static function hook( string $name ): string {
		return 'perfqty_job_' . $name;
	}

	/**
	 * Schedule the daily trigger, once.
	 *
	 * @param string $name Job name.
	 */
	public static function schedule_daily( string $name ): void {
		if ( false === wp_next_scheduled( self::hook( $name ) ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::hook( $name ) );
		}
	}

	/**
	 * Remove the daily trigger only; a run in progress continues.
	 *
	 * @param string $name Job name.
	 */
	public static function unschedule_daily( string $name ): void {
		wp_clear_scheduled_hook( self::hook( $name ) );
	}

	/**
	 * Queue a run, unless one is in progress or already waiting.
	 *
	 * @param string $name  Job name.
	 * @param int    $delay Seconds from now.
	 */
	public static function start( string $name, int $delay = 0 ): bool {
		$state = self::state( $name );
		if ( self::is_running( $state ) || ! empty( $state['waiting'] ) ) {
			return false;
		}
		self::queue( $name, max( 0, $delay ) );
		self::save( $name, array( 'waiting' => true ) + $state );
		return true;
	}

	/**
	 * What the screen shows.
	 *
	 * @param string $name Job name.
	 * @return array{running: bool, waiting: bool, progress: array<mixed>}
	 */
	public static function status( string $name ): array {
		$state = self::state( $name );
		return array(
			'running'  => self::is_running( $state ),
			'waiting'  => ! empty( $state['waiting'] ),
			'progress' => $state['progress'],
		);
	}

	/**
	 * Run one batch, queueing a follow-up when there is more.
	 *
	 * @param string $name Job name.
	 */
	public static function run( string $name ): void {
		self::batch( $name, true );
	}

	/**
	 * Run batches in this process until done (WP-CLI). Returns at once when a run is in progress.
	 *
	 * @param string $name Job name.
	 */
	public static function run_to_end( string $name ): void {
		if ( self::is_running( self::state( $name ) ) ) {
			return;
		}
		while ( self::batch( $name, false ) ) {
			continue;
		}
	}

	/**
	 * Clear the daily event, every follow-up and the job's state (deactivation, uninstall).
	 *
	 * @param string $name Job name.
	 */
	public static function cancel_all( string $name ): void {
		wp_clear_scheduled_hook( self::hook( $name ) );
		wp_clear_scheduled_hook( self::hook( $name ), self::CONTINUE_ARGS );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::hook( $name ), self::CONTINUE_ARGS, self::GROUP );
		}
		$all = self::all();
		unset( $all[ $name ] );
		self::write( $all );
	}

	/**
	 * Which runner takes follow-ups.
	 */
	public static function runner(): string {
		/**
		 * Whether follow-up batches use Action Scheduler (when it is present). Lets tests force WP-Cron.
		 *
		 * @param bool $use Default: Action Scheduler is loaded.
		 */
		$use = (bool) apply_filters( 'perfqty_use_action_scheduler', function_exists( 'as_schedule_single_action' ) );
		return $use && function_exists( 'as_schedule_single_action' ) ? 'action-scheduler' : 'wp-cron';
	}

	/**
	 * The daily event's timestamp, 0 when none.
	 *
	 * @param string $name Job name.
	 */
	public static function next_run( string $name ): int {
		$next = wp_next_scheduled( self::hook( $name ) );
		return false === $next ? 0 : (int) $next;
	}

	/**
	 * One batch. True when more work remains (and, with $queue false, the caller loops).
	 *
	 * @param string $name  Job name.
	 * @param bool   $queue Queue a follow-up when unfinished.
	 */
	private static function batch( string $name, bool $queue ): bool {
		$job = self::$jobs[ $name ] ?? null;
		if ( null === $job ) {
			return false;
		}
		$state = self::state( $name );
		if ( self::is_running( $state ) ) {
			return false;
		}
		$state['lock']    = time();
		$state['waiting'] = false;
		self::save( $name, $state );

		$more = false;
		try {
			$result = (array) call_user_func(
				$job['callback'],
				$state['progress'],
				$job['batch'],
				microtime( true ) + $job['time_limit']
			);
			if ( empty( $result['done'] ) ) {
				$more              = true;
				$state['progress'] = $result;
			} else {
				$state['progress'] = array();
			}
		} catch ( \Throwable $e ) {
			Events::failure( 'job_failed', array( 'job' => $name ) );
			$state['progress'] = array();
		} finally {
			$state['lock'] = 0;
			if ( $more && $queue ) {
				self::queue( $name, 0 );
				$state['waiting'] = true;
			}
			self::save( $name, $state );
		}
		return $more;
	}

	/**
	 * Queue one run on the runner in use.
	 *
	 * @param string $name  Job name.
	 * @param int    $delay Seconds from now.
	 */
	private static function queue( string $name, int $delay ): void {
		if ( 'action-scheduler' === self::runner() ) {
			// @phpstan-ignore-next-line -- Action Scheduler is present when runner() says so.
			as_schedule_single_action( time() + $delay, self::hook( $name ), self::CONTINUE_ARGS, self::GROUP );
			return;
		}
		wp_schedule_single_event( time() + $delay, self::hook( $name ), self::CONTINUE_ARGS );
	}

	/**
	 * Is the lock fresh? A lock older than 3 × time_limit is stale and ignored.
	 *
	 * @param array<mixed> $state The job's state.
	 */
	private static function is_running( array $state ): bool {
		return $state['lock'] > 0 && ( time() - $state['lock'] ) <= $state['limit'] * 3;
	}

	/**
	 * A job's state with defaults.
	 *
	 * @param string $name Job name.
	 * @return array{progress: array<mixed>, lock: int, waiting: bool, limit: int}
	 */
	private static function state( string $name ): array {
		$stored = self::all()[ $name ] ?? array();
		return array(
			'progress' => is_array( $stored['progress'] ?? null ) ? $stored['progress'] : array(),
			'lock'     => (int) ( $stored['lock'] ?? 0 ),
			'waiting'  => ! empty( $stored['waiting'] ),
			'limit'    => self::$jobs[ $name ]['time_limit'] ?? 20,
		);
	}

	/**
	 * Store a job's state.
	 *
	 * @param string       $name  Job name.
	 * @param array<mixed> $state The state.
	 */
	private static function save( string $name, array $state ): void {
		$all          = self::all();
		$all[ $name ] = array(
			'progress' => $state['progress'],
			'lock'     => $state['lock'],
			'waiting'  => $state['waiting'],
		);
		self::write( $all );
	}

	/**
	 * Every job's stored state.
	 *
	 * @return array<mixed>
	 */
	private static function all(): array {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * Write the option, autoload off.
	 *
	 * @param array<mixed> $all Every job's state.
	 */
	private static function write( array $all ): void {
		if ( array() === $all ) {
			delete_option( self::OPTION );
			return;
		}
		update_option( self::OPTION, $all, false );
	}
}
