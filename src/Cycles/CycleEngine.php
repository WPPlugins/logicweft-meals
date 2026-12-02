<?php
/**
 * The pure cycle engine.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Cycles;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use LogicWeft\Meals\Domain\CutoffMode;
use LogicWeft\Meals\Domain\CycleCalendar;
use LogicWeft\Meals\Domain\CycleLength;
use LogicWeft\Meals\Domain\CyclePeriod;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\PlanRules;

/**
 * Periods, delivery dates and cut-offs (docs/spec.md "The cycle engine"). No WordPress calls: it takes the site's
 * time zone and the first weekday of a menu week, and the caller passes the closed days and "now". Dates are local
 * calendar dates; a cut-off is computed as a wall-clock time on a local date and only then converted to UTC, so a
 * daylight-saving change never moves it. A cut-off time skipped by a change moves to the first valid minute after
 * it; one that happens twice is its first occurrence. Cycles\Calendar wraps this with the policy filters.
 */
final class CycleEngine implements CycleCalendar {

	/**
	 * How far first_delivery() looks ahead, in days.
	 */
	public const LOOKAHEAD_DAYS = 366;

	/**
	 * Creates the engine.
	 *
	 * @param DateTimeZone $zone           The site's time zone.
	 * @param int          $week_starts_on ISO weekday menu weeks start on, 1 (Monday) to 7.
	 * @throws InvalidArgumentException When $week_starts_on is out of range.
	 */
	public function __construct(
		private readonly DateTimeZone $zone,
		private readonly int $week_starts_on = 1,
	) {
		if ( $week_starts_on < 1 || $week_starts_on > 7 ) {
			throw new InvalidArgumentException( 'A week starts on an ISO weekday, 1 to 7.' );
		}
	}

	/**
	 * The site's time zone.
	 */
	public function zone(): DateTimeZone {
		return $this->zone;
	}

	/**
	 * The first day of the menu week a date is in.
	 *
	 * @param LocalDate $date Any day.
	 */
	public function week_start( LocalDate $date ): LocalDate {
		return $date->week_start( $this->week_starts_on );
	}

	/**
	 * The full cycle period a day falls in.
	 *
	 * @param PlanRules $plan Plan.
	 * @param LocalDate $date Any day.
	 */
	public function period( PlanRules $plan, LocalDate $date ): CyclePeriod {
		if ( CycleLength::MONTH === $plan->cycle_length ) {
			return new CyclePeriod( $date->month_start(), $date->month_end() );
		}
		$start = $this->week_start( $date );
		return new CyclePeriod( $start, $start->add_days( 6 ) );
	}

	/**
	 * A new subscription's first cycle.
	 *
	 * @param PlanRules $plan           Plan.
	 * @param LocalDate $first_delivery First delivery date.
	 */
	public function first_period( PlanRules $plan, LocalDate $first_delivery ): CyclePeriod {
		return new CyclePeriod( $first_delivery, $this->period( $plan, $first_delivery )->ends_on );
	}

	/**
	 * The period after another.
	 *
	 * @param PlanRules   $plan    Plan.
	 * @param CyclePeriod $current Current period.
	 */
	public function next_period( PlanRules $plan, CyclePeriod $current ): CyclePeriod {
		return $this->period( $plan, $current->ends_on->add_days( 1 ) );
	}

	/**
	 * The plan's delivery dates inside a period, without closed days.
	 *
	 * @param PlanRules   $plan   Plan.
	 * @param CyclePeriod $period Period.
	 * @param LocalDate[] $closed Closed kitchen days.
	 * @return LocalDate[]
	 */
	public function delivery_dates( PlanRules $plan, CyclePeriod $period, array $closed ): array {
		$shut = self::set( $closed );
		$out  = array();
		foreach ( $period->days() as $day ) {
			if ( $plan->delivers_on( $day->weekday() ) && ! isset( $shut[ $day->value ] ) ) {
				$out[] = $day;
			}
		}
		return $out;
	}

	/**
	 * Whether a day is one of the plan's delivery days and not closed.
	 *
	 * @param PlanRules   $plan   Plan.
	 * @param LocalDate   $date   Day.
	 * @param LocalDate[] $closed Closed kitchen days.
	 */
	public function is_delivery_date( PlanRules $plan, LocalDate $date, array $closed ): bool {
		return $plan->delivers_on( $date->weekday() ) && ! isset( self::set( $closed )[ $date->value ] );
	}

	/**
	 * When picks, skips and pauses for a delivery close, in UTC.
	 *
	 * @param PlanRules   $plan     Plan.
	 * @param LocalDate   $delivery Delivery date.
	 * @param LocalDate[] $closed   Closed kitchen days.
	 */
	public function cutoff( PlanRules $plan, LocalDate $delivery, array $closed ): DateTimeImmutable {
		$anchor = CutoffMode::WEEK === $plan->cutoff_mode ? $this->first_of_week( $plan, $delivery, $closed ) : $delivery;
		return $this->wall_clock( $anchor->add_days( -$plan->cutoff_days ), $plan->cutoff_time )->setTimezone( new DateTimeZone( 'UTC' ) );
	}

	/**
	 * Whether a delivery's cut-off is still ahead of now.
	 *
	 * @param PlanRules         $plan     Plan.
	 * @param LocalDate         $delivery Delivery date.
	 * @param LocalDate[]       $closed   Closed kitchen days.
	 * @param DateTimeImmutable $now      Now.
	 */
	public function is_open( PlanRules $plan, LocalDate $delivery, array $closed, DateTimeImmutable $now ): bool {
		return $this->cutoff( $plan, $delivery, $closed ) > $now;
	}

	/**
	 * The earliest delivery date whose cut-off is still ahead of now.
	 *
	 * @param PlanRules         $plan   Plan.
	 * @param DateTimeImmutable $now    Now.
	 * @param LocalDate[]       $closed Closed kitchen days.
	 */
	public function first_delivery( PlanRules $plan, DateTimeImmutable $now, array $closed ): ?LocalDate {
		$shut  = self::set( $closed );
		$today = LocalDate::of( $now, $this->zone );
		for ( $i = 0; $i <= self::LOOKAHEAD_DAYS; $i++ ) {
			$day = $today->add_days( $i );
			if ( ! $plan->delivers_on( $day->weekday() ) || isset( $shut[ $day->value ] ) ) {
				continue;
			}
			if ( $this->cutoff( $plan, $day, $closed ) > $now ) {
				return $day;
			}
		}
		return null;
	}

	/**
	 * The first open delivery day of a delivery's menu week, up to the delivery itself (a closed day never is).
	 *
	 * @param PlanRules   $plan     Plan.
	 * @param LocalDate   $delivery Delivery date.
	 * @param LocalDate[] $closed   Closed kitchen days.
	 */
	private function first_of_week( PlanRules $plan, LocalDate $delivery, array $closed ): LocalDate {
		$shut = self::set( $closed );
		$day  = $this->week_start( $delivery );
		while ( $day->compare( $delivery ) < 0 ) {
			if ( $plan->delivers_on( $day->weekday() ) && ! isset( $shut[ $day->value ] ) ) {
				return $day;
			}
			$day = $day->add_days( 1 );
		}
		return $delivery;
	}

	/**
	 * A wall-clock time on a local date: a time skipped by a daylight-saving change becomes the first valid minute
	 * after it (the moment of the change), a repeated time its first occurrence.
	 *
	 * @param LocalDate $date Local date.
	 * @param string    $time `H:i`.
	 */
	private function wall_clock( LocalDate $date, string $time ): DateTimeImmutable {
		$wanted = $date->value . ' ' . $time;
		$moment = $date->at( $time, $this->zone );
		$local  = static fn( DateTimeImmutable $m ): string => $m->format( 'Y-m-d H:i' );
		$back   = static fn( DateTimeImmutable $m, int $seconds ): DateTimeImmutable => $m->setTimestamp( $m->getTimestamp() - $seconds );
		if ( $local( $moment ) !== $wanted ) {
			// In a gap PHP lands after it by the gap's length: walk back to the first minute after the change.
			for ( $i = 0; $i < 360; $i++ ) {
				if ( $local( $back( $moment, 60 ) ) <= $wanted ) {
					break;
				}
				$moment = $back( $moment, 60 );
			}
			return $moment;
		}
		foreach ( array( 7200, 3600, 2700, 1800 ) as $shift ) {
			$earlier = $back( $moment, $shift );
			if ( $local( $earlier ) === $wanted ) {
				return $earlier;
			}
		}
		return $moment;
	}

	/**
	 * Dates as a lookup set.
	 *
	 * @param LocalDate[] $dates Dates.
	 * @return array<string, true>
	 */
	private static function set( array $dates ): array {
		$out = array();
		foreach ( $dates as $date ) {
			$out[ $date->value ] = true;
		}
		return $out;
	}
}
