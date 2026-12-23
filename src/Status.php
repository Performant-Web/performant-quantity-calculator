<?php
/**
 * The status header: the first matching line of SPEC §8 F6.
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator;

/**
 * Works out the header line and prints it. Lines are tried in F6's table order: red, the four amber lines, green, grey.
 */
final class Status {

	/**
	 * WordPress's notice class for each colour.
	 */
	private const NOTICE_CLASS = array(
		'red'   => 'notice-error',
		'amber' => 'notice-warning',
		'green' => 'notice-success',
		'grey'  => 'notice-info',
	);

	private const NOT_RUN_SECONDS = 172800;
	private const NAMES_SHOWN     = 3;

	/**
	 * The header line to show now: the first that applies in F6's table order.
	 *
	 * `html` (already escaped) replaces `text` when the line holds links; `form` is `check_now` when the
	 * line carries the "Check now" form.
	 *
	 * @param int|null $now Unix time for the time-based lines; defaults to now.
	 * @return array<string, mixed>
	 */
	public static function header( ?int $now = null ): array {
		$now  = $now ?? time();
		$live = CalculatorType::live_ids();
		$line = self::red_line( $live ) ?? self::stopped_line() ?? self::not_run_line( $live, $now ) ?? self::failure_line( $live, $now );
		if ( null !== $line ) {
			return $line;
		}
		if ( CalculatorType::at_cap() ) {
			return self::line( 'amber', CalculatorType::cap_message() );
		}
		if ( array() !== $live ) {
			return self::line( 'green', self::live_text( $live ) );
		}
		if ( CalculatorType::count() > 0 ) {
			return self::line( 'grey', __( 'No calculator is live yet. Publish one to use it on your site.', 'performant-quantity-calculator-for-woocommerce' ) );
		}
		return array(
			'level'  => 'grey',
			'text'   => __( 'No calculators yet. Add one to turn measurements into a materials list.', 'performant-quantity-calculator-for-woocommerce' ),
			'action' => array(
				'label' => __( 'Add calculator', 'performant-quantity-calculator-for-woocommerce' ),
				'url'   => admin_url( 'post-new.php?post_type=' . CalculatorType::POST_TYPE ),
			),
		);
	}

	/**
	 * Print the header line as WordPress's own inline notice (design-guidance 12, STANDARDS §8.2).
	 *
	 * @param array<string, mixed> $header The line from header().
	 */
	public static function render( array $header ): void {
		$class  = self::NOTICE_CLASS[ $header['level'] ] ?? 'notice-info';
		$action = $header['action'] ?? null;
		// `html` is built here from escaped parts only.
		$body = $header['html'] ?? esc_html( $header['text'] );
		printf( '<div class="notice %s inline" data-perfqty-notice><p>%s', esc_attr( $class ), wp_kses_post( $body ) );
		if ( is_array( $action ) ) {
			printf( ' <a class="button" href="%s">%s</a>', esc_url( $action['url'] ), esc_html( $action['label'] ) );
		}
		echo '</p>';
		if ( 'check_now' === ( $header['form'] ?? '' ) ) {
			self::check_now_form();
		}
		echo '</div>';
	}

	/**
	 * The "Check now" form (the handler is Admin\Screen's); disabled during a run.
	 */
	private static function check_now_form(): void {
		$progress = Jobs::progress();
		$busy     = $progress['running'] || $progress['waiting'];
		echo '<form method="post" action="' . esc_url( Admin\Screen::url() ) . '"><p>';
		echo '<input type="hidden" name="perfqty_action" value="check_now">';
		wp_nonce_field( 'perfqty_check_now' );
		echo '<button type="submit" class="button"' . ( $busy ? ' disabled' : '' ) . '>' . esc_html__( 'Check now', 'performant-quantity-calculator-for-woocommerce' ) . '</button>';
		echo '</p></form>';
	}

	/**
	 * Red: live calculators with an item that can't be bought.
	 *
	 * @param int[] $live Live calculator ids.
	 * @return array<string, mixed>|null
	 */
	private static function red_line( array $live ): ?array {
		$bad = array();
		foreach ( $live as $id ) {
			foreach ( Problems::get( $id ) as $problem ) {
				if ( 'unavailable' === $problem['code'] ) {
					$bad[] = $id;
					break;
				}
			}
		}
		if ( array() === $bad ) {
			return null;
		}
		$count = count( $bad );
		$links = array_map( array( self::class, 'edit_link' ), array_slice( $bad, 0, self::NAMES_SHOWN ) );
		$names = implode( ', ', $links ) . ( $count > self::NAMES_SHOWN ? ', …' : '' );
		/* translators: 1: number of calculators, 2: their names. */
		$format = _n( '%1$s calculator has an item that can\'t be bought: %2$s. Choose another product for that line, or publish the product.', '%1$s calculators have an item that can\'t be bought: %2$s. Choose another product for that line, or publish the product.', $count, 'performant-quantity-calculator-for-woocommerce' );
		return self::html_line( 'red', $format, array( number_format_i18n( $count ) ), $names );
	}

	/**
	 * Amber: the last product check stopped.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function stopped_line(): ?array {
		$run = Jobs::last_run();
		if ( null === $run || 'stopped' !== $run['result'] ) {
			return null;
		}
		/* translators: 1: date and time, 2: the database error. */
		$text = sprintf( __( 'The last product check stopped on %1$s: %2$s. Press Check now to try again.', 'performant-quantity-calculator-for-woocommerce' ), self::local_time( $run['time'] ), $run['error'] );
		return self::line( 'amber', $text, 'check_now' );
	}

	/**
	 * Amber: the oldest check among checked live calculators is more than 2 days old.
	 *
	 * @param int[] $live Live calculator ids.
	 * @param int   $now  Unix time.
	 * @return array<string, mixed>|null
	 */
	private static function not_run_line( array $live, int $now ): ?array {
		$oldest = null;
		foreach ( $live as $id ) {
			$checked = Problems::checked( $id );
			if ( null !== $checked && ( null === $oldest || $checked < $oldest ) ) {
				$oldest = $checked;
			}
		}
		$then = null === $oldest ? false : strtotime( $oldest . ' UTC' );
		if ( false === $then || $now - $then <= self::NOT_RUN_SECONDS ) {
			return null;
		}
		/* translators: %s: date and time of the oldest check. */
		$text = sprintf( __( 'The daily product check has not run since %s.', 'performant-quantity-calculator-for-woocommerce' ), self::local_time( $oldest ) );
		return self::line( 'amber', $text, 'check_now' );
	}

	/**
	 * Amber: the latest recent formula failure among live calculators.
	 *
	 * @param int[] $live Live calculator ids.
	 * @param int   $now  Unix time.
	 * @return array<string, mixed>|null
	 */
	private static function failure_line( array $live, int $now ): ?array {
		$best    = null;
		$best_id = 0;
		foreach ( $live as $id ) {
			$failure = Problems::recent_failure( $id, $now );
			if ( null !== $failure && ( null === $best || (string) $failure['time'] > (string) $best['time'] ) ) {
				$best    = $failure;
				$best_id = $id;
			}
		}
		if ( null === $best ) {
			return null;
		}
		$definition = Definition::load( $best_id );
		$pairs      = array();
		foreach ( (array) ( $definition['inputs'] ?? array() ) as $input ) {
			$key    = is_array( $input ) ? (string) ( $input['key'] ?? '' ) : '';
			$inputs = (array) ( $best['inputs'] ?? array() );
			if ( '' !== $key && isset( $inputs[ $key ] ) && ( is_int( $inputs[ $key ] ) || is_float( $inputs[ $key ] ) ) ) {
				$pairs[] = $key . ' = ' . $inputs[ $key ];
			}
		}
		$reason = rtrim( Rest::formula_text( (string) ( $best['code'] ?? '' ) ), '.' );
		/* translators: 1: calculator name (a link), 2: date and time, 3: what went wrong, 4: line number, 5: the numbers tried. */
		$format = __( '%1$s could not work out a list on %2$s: %3$s, in line %4$s. Open it and try these numbers in the test panel: %5$s', 'performant-quantity-calculator-for-woocommerce' );
		$html   = sprintf(
			$format,
			self::edit_link( $best_id ),
			esc_html( self::local_time( (string) $best['time'] ) ),
			esc_html( $reason ),
			esc_html( (string) (int) ( $best['line'] ?? 0 ) ),
			esc_html( implode( ', ', $pairs ) )
		);
		return array(
			'level'  => 'amber',
			'text'   => wp_strip_all_tags( $html ),
			'action' => null,
			'html'   => $html,
		);
	}

	/**
	 * A red line with links: $format's %1$s.. take $args (escaped here), the last placeholder takes $html.
	 *
	 * @param string   $level  Colour.
	 * @param string   $format Translated format.
	 * @param string[] $args   Plain values, escaped here.
	 * @param string   $html   Already-escaped markup for the next placeholder.
	 * @return array<string, mixed>
	 */
	private static function html_line( string $level, string $format, array $args, string $html ): array {
		$markup = sprintf( $format, ...array_merge( array_map( 'esc_html', $args ), array( $html ) ) );
		return array(
			'level'  => $level,
			'text'   => wp_strip_all_tags( $markup ),
			'action' => null,
			'html'   => $markup,
		);
	}

	/**
	 * A calculator's name as a link to its editor.
	 *
	 * @param int $id Calculator id.
	 */
	private static function edit_link( int $id ): string {
		return '<a href="' . esc_url( admin_url( 'post.php?post=' . $id . '&action=edit' ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a>';
	}

	/**
	 * The green line's text: the count, then the oldest product check.
	 *
	 * @param int[] $live Live calculator ids.
	 */
	private static function live_text( array $live ): string {
		$count = count( $live );
		/* translators: %d: the number of live calculators. */
		$first = sprintf( _n( '%d calculator live.', '%d calculators live.', $count, 'performant-quantity-calculator-for-woocommerce' ), $count );
		return $first . ' ' . self::checked_text( $live );
	}

	/**
	 * When the products were last checked: the oldest check among the live calculators, or "not yet".
	 *
	 * @param int[] $live Live calculator ids.
	 */
	private static function checked_text( array $live ): string {
		$oldest = null;
		foreach ( $live as $id ) {
			$checked = Problems::checked( $id );
			if ( null === $checked ) {
				return __( 'Products not checked yet.', 'performant-quantity-calculator-for-woocommerce' );
			}
			// Both are 'Y-m-d H:i:s' in UTC, so they compare correctly as strings.
			if ( null === $oldest || $checked < $oldest ) {
				$oldest = $checked;
			}
		}
		/* translators: %s: the date and time of the oldest product check, in the site's time zone. */
		return sprintf( __( 'Products last checked %s.', 'performant-quantity-calculator-for-woocommerce' ), self::local_time( (string) $oldest ) );
	}

	/**
	 * A stored UTC time shown in the site's time zone and date and time formats.
	 *
	 * @param string $utc 'Y-m-d H:i:s' in UTC.
	 */
	private static function local_time( string $utc ): string {
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $utc . ' UTC' ) );
	}

	/**
	 * A header line with no action.
	 *
	 * @param string $level grey, green or amber.
	 * @param string $text  The line's text.
	 * @param string $form  `check_now` to carry the Check now form.
	 * @return array<string, mixed>
	 */
	private static function line( string $level, string $text, string $form = '' ): array {
		$line = array(
			'level'  => $level,
			'text'   => $text,
			'action' => null,
		);
		if ( '' !== $form ) {
			$line['form'] = $form;
		}
		return $line;
	}

	/**
	 * The diagnostics text (see Diagnostics).
	 *
	 * @param int[]|null $known Ids of every calculator already loaded with its meta, or null.
	 */
	public static function diagnostics( ?array $known = null ): string {
		return Diagnostics::text( $known );
	}

	/**
	 * Our section of Site Health → Info.
	 *
	 * @param array<string, mixed> $info The sections so far.
	 * @return array<string, mixed>
	 */
	public static function site_health( array $info ): array {
		return Diagnostics::site_health( $info );
	}
}
