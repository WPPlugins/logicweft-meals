<?php
/**
 * Freezes the kitchen totals at each cut-off.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Production;

use LogicWeft\Meals\Selections\Clock;
use LogicWeft\Meals\Deliveries\Transaction;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\Selection;
use LogicWeft\Meals\Domain\Subscription;
use LogicWeft\Meals\Operator\Events;

/**
 * On `lwmeals_week_locked` (the cut-off job, after it filled the defaults) the totals of the subscription's plan for
 * the locked dates are written to `wp_lwmeals_production` (docs/spec.md "Production rules", D-300). The job locks a
 * plan's subscribers one after another in the same run, so each lock in that request rewrites the plan's frozen rows
 * with the totals as they are then; a lock in a later request leaves frozen rows alone, so anything that changes after
 * the cut-off (a manager's change, a late payment) shows as an adjustment, never a silent change.
 */
final class Freezer {

	/**
	 * "date|plan" pairs this request froze.
	 *
	 * @var array<string, true>
	 */
	private static array $frozen_now = array();

	/**
	 * Hooks the freeze.
	 */
	public static function register(): void {
		add_action( 'lwmeals_week_locked', array( self::class, 'on_week_locked' ), 10, 3 ); // Hooks::WEEK_LOCKED.
	}

	/**
	 * `lwmeals_week_locked` handler.
	 *
	 * @param mixed $subscription Subscription.
	 * @param mixed $week_start   LocalDate.
	 * @param mixed $selections   Selection[].
	 */
	public static function on_week_locked( mixed $subscription, mixed $week_start = null, mixed $selections = array() ): void {
		unset( $week_start );
		if ( ! $subscription instanceof Subscription ) {
			return;
		}
		$dates = array();
		foreach ( is_array( $selections ) ? $selections : array() as $selection ) {
			if ( $selection instanceof Selection ) {
				$dates[ $selection->delivery_date->to_string() ] = true;
			}
		}
		foreach ( array_keys( $dates ) as $date ) {
			self::freeze( new LocalDate( (string) $date ), $subscription->plan_id );
		}
	}

	/**
	 * Freezes one plan's totals for a date; returns whether it wrote them.
	 *
	 * @param LocalDate $date    Delivery date.
	 * @param int       $plan_id Plan.
	 * @param bool      $force   Rewrite even when frozen by an earlier request.
	 */
	public static function freeze( LocalDate $date, int $plan_id, bool $force = false ): bool {
		$day = $date->to_string();
		$key = $day . '|' . $plan_id;
		if ( ! $force && ! isset( self::$frozen_now[ $key ] ) && ProductionRepository::is_frozen( $day, $plan_id ) ) {
			return false;
		}
		$live = Totals::live( ProductionRepository::live_rows( $day, $day, $plan_id ) );
		$rows = Totals::frozen_rows( $live[ $day ][ $plan_id ] ?? array() );
		Transaction::run(
			static function () use ( $day, $plan_id, $rows ): void {
				ProductionRepository::replace( $day, $plan_id, $rows, Clock::sql( Clock::now() ) );
			}
		);
		self::$frozen_now[ $key ] = true;
		Events::record(
			'production.frozen',
			'production',
			null,
			array(
				'date'    => $day,
				'plan_id' => $plan_id,
			)
		);
		return true;
	}

	/**
	 * Forgets what this request froze (tests run many "requests" in one process).
	 */
	public static function reset_request(): void {
		self::$frozen_now = array();
	}
}
