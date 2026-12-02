<?php
/**
 * The cycle engine on this site.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Cycles;

use DateTimeImmutable;
use DateTimeZone;
use LogicWeft\Meals\Domain\CycleCalendar;
use LogicWeft\Meals\Domain\CyclePeriod;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\PlanRules;
use LogicWeft\Meals\Menus\KitchenDayRepository;
use LogicWeft\Meals\Selections\Clock;
use LogicWeft\Meals\Settings\Settings;

/**
 * The CycleCalendar the rest of the plugin uses: the pure CycleEngine with the site's time zone and `week_starts_on`
 * setting, plus the policy filters `lwmeals_delivery_dates` and `lwmeals_cutoff_at` (applied here, never inside
 * the engine), and the closed kitchen days read from `wp_lwmeals_kitchen_days`.
 */
final class Calendar implements CycleCalendar {

	/**
	 * Creates the calendar.
	 *
	 * @param CycleEngine $engine Engine.
	 */
	public function __construct( private readonly CycleEngine $engine ) {
	}

	/**
	 * The calendar of this site.
	 */
	public static function site(): self {
		return new self( new CycleEngine( wp_timezone(), max( 1, min( 7, (int) Settings::get( Settings::WEEK_STARTS_ON ) ) ) ) );
	}

	/**
	 * The pure engine (holds, week starts, open checks).
	 */
	public function engine(): CycleEngine {
		return $this->engine;
	}

	/**
	 * Today in the site's time zone.
	 *
	 * @param DateTimeImmutable|null $now Now (default: the current time).
	 */
	public function today( ?DateTimeImmutable $now = null ): LocalDate {
		return LocalDate::of( $now ?? Clock::now(), $this->engine->zone() );
	}

	/**
	 * Closed kitchen days between two dates.
	 *
	 * @param LocalDate $from First day.
	 * @param LocalDate $to   Last day.
	 * @return LocalDate[]
	 */
	public function closed( LocalDate $from, LocalDate $to ): array {
		return ( new KitchenDayRepository() )->closed( $from, $to );
	}

	/**
	 * The full period a day falls in.
	 *
	 * @param PlanRules $plan Plan.
	 * @param LocalDate $date Day.
	 */
	public function period( PlanRules $plan, LocalDate $date ): CyclePeriod {
		return $this->engine->period( $plan, $date );
	}

	/**
	 * A new subscription's first cycle.
	 *
	 * @param PlanRules $plan           Plan.
	 * @param LocalDate $first_delivery First delivery.
	 */
	public function first_period( PlanRules $plan, LocalDate $first_delivery ): CyclePeriod {
		return $this->engine->first_period( $plan, $first_delivery );
	}

	/**
	 * The period after another.
	 *
	 * @param PlanRules   $plan    Plan.
	 * @param CyclePeriod $current Current period.
	 */
	public function next_period( PlanRules $plan, CyclePeriod $current ): CyclePeriod {
		return $this->engine->next_period( $plan, $current );
	}

	/**
	 * Delivery dates in a period, through `lwmeals_delivery_dates` (only dates inside the period are kept).
	 *
	 * @param PlanRules   $plan   Plan.
	 * @param CyclePeriod $period Period.
	 * @param LocalDate[] $closed Closed kitchen days.
	 * @return LocalDate[]
	 */
	public function delivery_dates( PlanRules $plan, CyclePeriod $period, array $closed ): array {
		$dates = $this->engine->delivery_dates( $plan, $period, $closed );
		/**
		 * The delivery dates of a plan inside a period, after closed days were removed.
		 *
		 * @since 0.1.0
		 * @param LocalDate[] $dates     Dates.
		 * @param PlanRules   $plan      Plan.
		 * @param LocalDate   $starts_on First day of the period.
		 * @param LocalDate   $ends_on   Last day of the period.
		 */
		$filtered = apply_filters( 'lwmeals_delivery_dates', $dates, $plan, $period->starts_on, $period->ends_on ); // Hooks::DELIVERY_DATES.
		$out      = array();
		foreach ( (array) $filtered as $date ) {
			if ( $date instanceof LocalDate && $period->contains( $date ) ) {
				$out[ $date->value ] = $date;
			}
		}
		ksort( $out );
		return array_values( $out );
	}

	/**
	 * A delivery's cut-off (UTC), through `lwmeals_cutoff_at`.
	 *
	 * @param PlanRules   $plan     Plan.
	 * @param LocalDate   $delivery Delivery date.
	 * @param LocalDate[] $closed   Closed kitchen days.
	 */
	public function cutoff( PlanRules $plan, LocalDate $delivery, array $closed ): DateTimeImmutable {
		$cutoff = $this->engine->cutoff( $plan, $delivery, $closed );
		/**
		 * When picks, skips and pauses for a delivery close.
		 *
		 * @since 0.1.0
		 * @param DateTimeImmutable $cutoff   Cut-off, UTC.
		 * @param PlanRules         $plan     Plan.
		 * @param LocalDate         $delivery Delivery date.
		 */
		$filtered = apply_filters( 'lwmeals_cutoff_at', $cutoff, $plan, $delivery ); // Hooks::CUTOFF_AT.
		return self::utc( $filtered, $cutoff );
	}

	/**
	 * A filtered moment in UTC, or the fallback when a filter returned something else.
	 *
	 * @param mixed             $value    Filtered value.
	 * @param DateTimeImmutable $fallback Unfiltered value.
	 */
	private static function utc( mixed $value, DateTimeImmutable $fallback ): DateTimeImmutable {
		return $value instanceof DateTimeImmutable ? $value->setTimezone( new DateTimeZone( 'UTC' ) ) : $fallback;
	}

	/**
	 * The earliest delivery date whose (filtered) cut-off is ahead of now, within a year.
	 *
	 * @param PlanRules         $plan   Plan.
	 * @param DateTimeImmutable $now    Now.
	 * @param LocalDate[]       $closed Closed kitchen days.
	 */
	public function first_delivery( PlanRules $plan, DateTimeImmutable $now, array $closed ): ?LocalDate {
		$today = $this->today( $now );
		$day   = $today;
		while ( $today->days_until( $day ) <= CycleEngine::LOOKAHEAD_DAYS ) {
			$period = $this->period( $plan, $day );
			foreach ( $this->delivery_dates( $plan, $period, $closed ) as $date ) {
				if ( $date->compare( $today ) >= 0 && $this->cutoff( $plan, $date, $closed ) > $now ) {
					return $date;
				}
			}
			$day = $period->ends_on->add_days( 1 );
		}
		return null;
	}

	/**
	 * The first delivery for a new subscriber now, with the closed days of the next year.
	 *
	 * @param PlanRules              $plan Plan.
	 * @param DateTimeImmutable|null $now  Now (default: the current time).
	 */
	public function first_delivery_now( PlanRules $plan, ?DateTimeImmutable $now = null ): ?LocalDate {
		$now   = $now ?? Clock::now();
		$today = $this->today( $now );
		return $this->first_delivery( $plan, $now, $this->closed( $today, $today->add_days( CycleEngine::LOOKAHEAD_DAYS + 31 ) ) );
	}
}
