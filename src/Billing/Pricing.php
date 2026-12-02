<?php
/**
 * Cycle prices.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Billing;

use LogicWeft\Meals\Domain\PlanRules;
use LogicWeft\Meals\Domain\Values;
use LogicWeft\Meals\Vendor\WcOpsCore\Money\Money;

/**
 * The money rules of pay each cycle (docs/spec.md "Skips and pauses", docs/decisions.md D-012), in decimal strings
 * through the core's Money, rounded to the store's decimals. Pure: no WordPress calls, unit tested.
 */
final class Pricing {

	/**
	 * Creates the rules.
	 *
	 * @param int $decimals The store's price decimals (0–4).
	 */
	public function __construct( private readonly int $decimals = 2 ) {}

	/**
	 * The value of one delivery: the plan's `delivery_value`, or the cycle price ÷ the planned deliveries of a full
	 * cycle.
	 *
	 * @param PlanRules $plan        Plan.
	 * @param string    $cycle_price Price of one full cycle.
	 * @param int       $planned     Planned deliveries in a full cycle.
	 */
	public function delivery_value( PlanRules $plan, string $cycle_price, int $planned ): string {
		if ( null !== $plan->delivery_value ) {
			return $this->round( Money::of( $plan->delivery_value ) );
		}
		if ( $planned <= 0 ) {
			return '0';
		}
		return $this->round( Money::of( $cycle_price )->scale( 1, $planned ) );
	}

	/**
	 * A cycle's plan line: the full price, or for a short cycle with proration on, price × deliveries ÷ planned
	 * deliveries of a full cycle (D-012). A cycle with as many deliveries as a full one, or more, costs the price.
	 *
	 * @param string $cycle_price Price of one full cycle.
	 * @param int    $deliveries  Deliveries in this cycle (before holds).
	 * @param int    $planned     Planned deliveries in a full cycle.
	 * @param bool   $prorate     Setting `prorate_first_cycle`.
	 */
	public function plan_price( string $cycle_price, int $deliveries, int $planned, bool $prorate ): string {
		if ( ! $prorate || $planned <= 0 || $deliveries >= $planned ) {
			return $this->round( Money::of( $cycle_price ) );
		}
		return $this->round( Money::of( $cycle_price )->scale( max( 0, $deliveries ), $planned ) );
	}

	/**
	 * The value of some skipped deliveries.
	 *
	 * @param string $delivery_value Value of one delivery.
	 * @param int    $count          Skipped deliveries.
	 */
	public function skipped( string $delivery_value, int $count ): string {
		return $this->round( Money::of( $delivery_value )->times( max( 0, $count ) ) );
	}

	/**
	 * How much credit an order total takes: the credit, at most the total.
	 *
	 * @param string $credit Credit balance.
	 * @param string $total  Order total before credit.
	 */
	public function credit_to_apply( string $credit, string $total ): string {
		$credit = Money::of( $credit );
		$total  = Money::of( $total )->max( Money::zero() );
		return $this->round( $credit->compare( $total ) > 0 ? $total : $credit->max( Money::zero() ) );
	}

	/**
	 * A sum of decimal strings (negatives allowed), never below zero.
	 *
	 * @param string ...$amounts Amounts.
	 */
	public function total( string ...$amounts ): string {
		$sum = Money::zero();
		foreach ( $amounts as $amount ) {
			$sum = $sum->plus( Money::of( $amount ) );
		}
		return $this->round( $sum->max( Money::zero() ) );
	}

	/**
	 * Delivery fee × deliveries.
	 *
	 * @param string $fee        Fee per delivery.
	 * @param int    $deliveries Deliveries.
	 */
	public function delivery_fee( string $fee, int $deliveries ): string {
		return $this->round( Money::of( $fee )->times( max( 0, $deliveries ) ) );
	}

	/**
	 * Subtraction, never below zero.
	 *
	 * @param string $from   Amount.
	 * @param string $amount Amount taken off.
	 */
	public function minus( string $from, string $amount ): string {
		return $this->round( Money::of( $from )->minus( Money::of( $amount ) )->max( Money::zero() ) );
	}

	/**
	 * Addition.
	 *
	 * @param string $a Amount.
	 * @param string $b Amount.
	 */
	public function plus( string $a, string $b ): string {
		return $this->round( Money::of( $a )->plus( Money::of( $b ) ) );
	}

	/**
	 * The smaller of two amounts.
	 *
	 * @param string $a Amount.
	 * @param string $b Amount.
	 */
	public function min( string $a, string $b ): string {
		return $this->round( Money::of( $a )->compare( Money::of( $b ) ) <= 0 ? Money::of( $a ) : Money::of( $b ) );
	}

	/**
	 * A normalised, non-negative decimal string at the store's decimals.
	 *
	 * @param Money $money Amount.
	 */
	private function round( Money $money ): string {
		return Values::decimal( $money->max( Money::zero() )->to_decimal( max( 0, min( 4, $this->decimals ) ) ) );
	}
}
