<?php
/**
 * The cycle engine's calendar contract.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

use DateTimeImmutable;

/**
 * Periods, delivery dates and cut-offs for a plan (docs/spec.md "The cycle engine"). Phase 2 implements it in
 * src/Cycles as pure PHP, built with the site's time zone and first weekday (setting `week_starts_on`); Phase 3's
 * subscriptions and billing call it (docs/decisions.md D-019). Implementations make no WordPress calls, so every
 * rule is unit tested; hooks such as `lwmeals_cutoff_at` are applied by their callers.
 */
interface CycleCalendar {

	/**
	 * The full cycle period a day falls in: its week (from the first weekday) or its calendar month.
	 *
	 * @param PlanRules $plan Plan.
	 * @param LocalDate $date Any day.
	 */
	public function period( PlanRules $plan, LocalDate $date ): CyclePeriod;

	/**
	 * A new subscription's first cycle: from its first delivery to the end of that delivery's period.
	 *
	 * @param PlanRules $plan           Plan.
	 * @param LocalDate $first_delivery First delivery date.
	 */
	public function first_period( PlanRules $plan, LocalDate $first_delivery ): CyclePeriod;

	/**
	 * The period right after another.
	 *
	 * @param PlanRules   $plan    Plan.
	 * @param CyclePeriod $current Current period.
	 */
	public function next_period( PlanRules $plan, CyclePeriod $current ): CyclePeriod;

	/**
	 * The plan's delivery dates inside a period, first to last, without closed kitchen days. Holds are not applied:
	 * a skip or pause takes a date from the customer, not from the plan.
	 *
	 * @param PlanRules   $plan   Plan.
	 * @param CyclePeriod $period Period.
	 * @param LocalDate[] $closed Closed kitchen days.
	 * @return LocalDate[]
	 */
	public function delivery_dates( PlanRules $plan, CyclePeriod $period, array $closed ): array;

	/**
	 * When picks, skips and pauses for a delivery close (UTC), by the plan's cut-off mode: before the first delivery
	 * of the delivery's week, or before the delivery itself.
	 *
	 * @param PlanRules   $plan     Plan.
	 * @param LocalDate   $delivery Delivery date.
	 * @param LocalDate[] $closed   Closed kitchen days (a closed day is never a week's first delivery).
	 */
	public function cutoff( PlanRules $plan, LocalDate $delivery, array $closed ): DateTimeImmutable;

	/**
	 * The earliest delivery date whose cut-off is still ahead of $now, or null when none is within a year.
	 *
	 * @param PlanRules         $plan   Plan.
	 * @param DateTimeImmutable $now    Now.
	 * @param LocalDate[]       $closed Closed kitchen days.
	 */
	public function first_delivery( PlanRules $plan, DateTimeImmutable $now, array $closed ): ?LocalDate;
}
