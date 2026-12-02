<?php
/**
 * Skips and pauses over delivery dates.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Cycles;

use DateTimeImmutable;
use LogicWeft\Meals\Domain\CyclePeriod;
use LogicWeft\Meals\Domain\Hold;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\PlanRules;

/**
 * Pure rules for holds (docs/spec.md "Skips and pauses"): a hold takes dates from the customer, never from the
 * plan; it closes at the cut-off of the first delivery date it holds; resuming early keeps only the days whose
 * cut-off has passed; a cycle with every date held or closed is skipped.
 */
final class Holds {

	/**
	 * The dates no hold covers.
	 *
	 * @param LocalDate[] $dates Planned delivery dates.
	 * @param Hold[]      $holds The subscription's holds.
	 * @return LocalDate[]
	 */
	public static function remove( array $dates, array $holds ): array {
		return array_values( array_filter( $dates, static fn( LocalDate $d ): bool => ! self::covered( $d, $holds ) ) );
	}

	/**
	 * The dates a hold covers.
	 *
	 * @param LocalDate[] $dates Planned delivery dates.
	 * @param Hold[]      $holds The subscription's holds.
	 * @return LocalDate[]
	 */
	public static function held( array $dates, array $holds ): array {
		return array_values( array_filter( $dates, static fn( LocalDate $d ): bool => self::covered( $d, $holds ) ) );
	}

	/**
	 * Whether nothing would go out: every planned date is held (or there are none, every day being closed).
	 *
	 * @param LocalDate[] $dates Planned delivery dates.
	 * @param Hold[]      $holds The subscription's holds.
	 */
	public static function all_held( array $dates, array $holds ): bool {
		return array() === self::remove( $dates, $holds );
	}

	/**
	 * Whether a hold covers a date.
	 *
	 * @param LocalDate $date  Date.
	 * @param Hold[]    $holds Holds.
	 */
	public static function covered( LocalDate $date, array $holds ): bool {
		foreach ( $holds as $hold ) {
			if ( $hold->covers( $date ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * When a hold stops being changeable: the cut-off of the first delivery date it holds; null when it holds none.
	 *
	 * @param CycleEngine $engine Engine.
	 * @param PlanRules   $plan   Plan.
	 * @param Hold        $hold   Hold.
	 * @param LocalDate[] $closed Closed kitchen days.
	 */
	public static function closes_at( CycleEngine $engine, PlanRules $plan, Hold $hold, array $closed ): ?DateTimeImmutable {
		$dates = $engine->delivery_dates( $plan, new CyclePeriod( $hold->starts_on, $hold->ends_on ), $closed );
		return array() === $dates ? null : $engine->cutoff( $plan, $dates[0], $closed );
	}

	/**
	 * Whether a new hold may be set now: it holds a delivery date whose cut-off is ahead.
	 *
	 * @param CycleEngine       $engine Engine.
	 * @param PlanRules         $plan   Plan.
	 * @param Hold              $hold   Hold.
	 * @param LocalDate[]       $closed Closed kitchen days.
	 * @param DateTimeImmutable $now    Now.
	 */
	public static function can_set( CycleEngine $engine, PlanRules $plan, Hold $hold, array $closed, DateTimeImmutable $now ): bool {
		$closes = self::closes_at( $engine, $plan, $hold, $closed );
		return null !== $closes && $closes > $now;
	}

	/**
	 * A pause resumed now: it ends the day before the next open delivery date. Null when it holds nothing locked yet
	 * (remove it); unchanged when it is already over or no date is open within a year.
	 *
	 * @param CycleEngine       $engine Engine.
	 * @param PlanRules         $plan   Plan.
	 * @param Hold              $pause  Pause.
	 * @param LocalDate[]       $closed Closed kitchen days.
	 * @param DateTimeImmutable $now    Now.
	 */
	public static function resume( CycleEngine $engine, PlanRules $plan, Hold $pause, array $closed, DateTimeImmutable $now ): ?Hold {
		$next = $engine->first_delivery( $plan, $now, $closed );
		if ( null === $next || $next->compare( $pause->ends_on ) > 0 ) {
			return $pause;
		}
		if ( $next->compare( $pause->starts_on ) <= 0 ) {
			return null;
		}
		return new Hold( $pause->id, $pause->subscription_id, $pause->kind, $pause->starts_on, $next->add_days( -1 ), $pause->reason, $pause->created_by );
	}
}
