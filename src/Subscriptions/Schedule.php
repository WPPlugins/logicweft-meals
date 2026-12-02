<?php
/**
 * Delivery dates and cut-offs for subscriptions.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Subscriptions;

use DateTimeImmutable;
use DateTimeZone;
use LogicWeft\Meals\Domain\CyclePeriod;
use LogicWeft\Meals\Domain\Hold;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\PlanRules;
use LogicWeft\Meals\Selections\Clock;
use LogicWeft\Meals\Selections\KitchenDays;
use LogicWeft\Meals\Settings\Settings;

/**
 * The cycle engine (Engine::calendar()) fed with the site's closed kitchen days, plus the customer's holds: which
 * dates a plan delivers in a period, when each date's cut-off is, whether it is still open, and the dates a
 * subscription actually gets. Closed days are read once per range and kept for the request.
 */
final class Schedule {

	/**
	 * Closed days read on this request, by "from|to".
	 *
	 * @var array<string, LocalDate[]>
	 */
	private array $closed = array();

	/**
	 * Constructor.
	 *
	 * @param KitchenDays    $kitchen Kitchen days.
	 * @param HoldRepository $holds   Holds.
	 */
	public function __construct(
		private readonly KitchenDays $kitchen = new KitchenDays(),
		private readonly HoldRepository $holds = new HoldRepository(),
	) {}

	/**
	 * The site's time zone.
	 */
	public static function zone(): DateTimeZone {
		return wp_timezone();
	}

	/**
	 * Today in the site's time zone.
	 */
	public static function today(): LocalDate {
		return LocalDate::of( Clock::now(), self::zone() );
	}

	/**
	 * The first day of the menu week a day is in (setting `week_starts_on`).
	 *
	 * @param LocalDate $date Day.
	 */
	public static function week_start( LocalDate $date ): LocalDate {
		$first = (int) Settings::get( Settings::WEEK_STARTS_ON );
		return $date->week_start( $first >= 1 && $first <= 7 ? $first : 1 );
	}

	/**
	 * Closed kitchen days around a range (a week either side, so week cut-offs see their whole week).
	 *
	 * @param LocalDate $from First day.
	 * @param LocalDate $to   Last day.
	 * @return LocalDate[]
	 */
	public function closed( LocalDate $from, LocalDate $to ): array {
		$from = $from->add_days( -7 );
		$to   = $to->add_days( 7 );
		$key  = $from->to_string() . '|' . $to->to_string();
		if ( ! isset( $this->closed[ $key ] ) ) {
			$this->closed[ $key ] = $this->kitchen->closed( $from, $to );
		}
		return $this->closed[ $key ];
	}

	/**
	 * Whether the kitchen is closed on a day.
	 *
	 * @param LocalDate $date Day.
	 */
	public function is_closed( LocalDate $date ): bool {
		foreach ( $this->closed( $date, $date ) as $day ) {
			if ( $day->equals( $date ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The plan's delivery dates in a period, without closed days.
	 *
	 * @param PlanRules   $plan   Plan.
	 * @param CyclePeriod $period Period.
	 * @return LocalDate[]
	 */
	public function dates( PlanRules $plan, CyclePeriod $period ): array {
		return Engine::calendar()->delivery_dates( $plan, $period, $this->closed( $period->starts_on, $period->ends_on ) );
	}

	/**
	 * Planned deliveries of a full cycle around a day (the divisor for proration and delivery values).
	 *
	 * @param PlanRules $plan Plan.
	 * @param LocalDate $date A day in the cycle.
	 */
	public function planned( PlanRules $plan, LocalDate $date ): int {
		$period = Engine::calendar()->period( $plan, $date );
		// Closed days are a business decision, not the customer's: a full cycle is counted without them.
		return count( Engine::calendar()->delivery_dates( $plan, $period, array() ) );
	}

	/**
	 * When picks, skips and pauses for a delivery close (UTC).
	 *
	 * @param PlanRules $plan Plan.
	 * @param LocalDate $date Delivery date.
	 */
	public function cutoff( PlanRules $plan, LocalDate $date ): DateTimeImmutable {
		return Engine::calendar()->cutoff( $plan, $date, $this->closed( $date, $date ) );
	}

	/**
	 * Whether a delivery's cut-off is still ahead.
	 *
	 * @param PlanRules $plan Plan.
	 * @param LocalDate $date Delivery date.
	 */
	public function is_open( PlanRules $plan, LocalDate $date ): bool {
		return $this->cutoff( $plan, $date ) > Clock::now();
	}

	/**
	 * Whether a day is one of the plan's delivery dates (its weekday, and the kitchen open).
	 *
	 * @param PlanRules $plan Plan.
	 * @param LocalDate $date Day.
	 */
	public function is_delivery_date( PlanRules $plan, LocalDate $date ): bool {
		return $plan->delivers_on( $date->weekday() ) && ! $this->is_closed( $date );
	}

	/**
	 * The first delivery a new subscriber can get: the earliest date whose cut-off is still ahead.
	 *
	 * @param PlanRules $plan Plan.
	 */
	public function first_delivery( PlanRules $plan ): ?LocalDate {
		$today = self::today();
		return Engine::calendar()->first_delivery( $plan, Clock::now(), $this->closed( $today, $today->add_days( 60 ) ) );
	}

	/**
	 * A subscription's holds over a range.
	 *
	 * @param int       $subscription_id Subscription.
	 * @param LocalDate $from            First day.
	 * @param LocalDate $to              Last day.
	 * @return Hold[]
	 */
	public function holds( int $subscription_id, LocalDate $from, LocalDate $to ): array {
		return $this->holds->for_subscription( $subscription_id, $from, $to );
	}

	/**
	 * The dates a subscription gets in a period: the plan's dates without held ones.
	 *
	 * @param int         $subscription_id Subscription.
	 * @param PlanRules   $plan            Plan.
	 * @param CyclePeriod $period          Period.
	 * @return LocalDate[]
	 */
	public function customer_dates( int $subscription_id, PlanRules $plan, CyclePeriod $period ): array {
		$holds = $this->holds( $subscription_id, $period->starts_on, $period->ends_on );
		return array_values( array_filter( $this->dates( $plan, $period ), static fn( LocalDate $d ): bool => ! HoldRepository::held( $holds, $d ) ) );
	}
}
