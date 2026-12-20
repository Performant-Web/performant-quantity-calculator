<?php
/**
 * The status header: the first matching line of SPEC §8 F6.
 *
 * @package Performant\QuantityCalculator
 */

namespace Performant\QuantityCalculator;

/**
 * Works out the header line and prints it. Lines are tried in F6's table order; the red line and the
 * three other amber lines (milestone 5) slot in between these.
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

	/**
	 * The header line to show now.
	 *
	 * @param int|null $now Unix time for the time-based lines of milestone 5; defaults to now.
	 * @return array{level: string, text: string, action: ?array{label: string, url: string}}
	 */
	public static function header( ?int $now = null ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Milestone 5 time-based lines read it; the API is fixed by the issue.
		if ( CalculatorType::at_cap() ) {
			return self::line( 'amber', CalculatorType::cap_message() );
		}
		$live = CalculatorType::live_ids();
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
	 * @param array{level: string, text: string, action: ?array{label: string, url: string}} $header The line from header().
	 */
	public static function render( array $header ): void {
		$class  = self::NOTICE_CLASS[ $header['level'] ] ?? 'notice-info';
		$action = $header['action'] ?? null;
		printf( '<div class="notice %s inline" data-perfqty-notice><p>%s', esc_attr( $class ), esc_html( $header['text'] ) );
		if ( is_array( $action ) ) {
			printf( ' <a class="button" href="%s">%s</a>', esc_url( $action['url'] ), esc_html( $action['label'] ) );
		}
		echo '</p></div>';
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
	 * @return array{level: string, text: string, action: null}
	 */
	private static function line( string $level, string $text ): array {
		return array(
			'level'  => $level,
			'text'   => $text,
			'action' => null,
		);
	}
}
