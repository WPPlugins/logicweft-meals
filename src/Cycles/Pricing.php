<?php
/**
 * Cycle prices and delivery values.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Cycles;

use LogicWeft\Meals\Domain\PlanRules;
use LogicWeft\Meals\Domain\Values;
use LogicWeft\Meals\Vendor\WcOpsCore\Money\Money;

/**
 * Exact amounts as decimal strings (the core's Money: integer ten-thousandths, no floats): the first cycle's price
 * prorated by planned deliveries (docs/decisions.md D-012) and the value of one delivery, which a skip is worth.
 */
final class Pricing {

	/**
	 * The first cycle's price: the plan price × deliveries in the first cycle ÷ deliveries in a full cycle, rounded
	 * to the store's decimals; the full price when proration is off or the first cycle is a full one.
	 *
	 * @param string $price    Plan price for one cycle, a decimal string.
	 * @param int    $first    Planned deliveries in the first cycle.
	 * @param int    $full     Planned deliveries in a full cycle of the same period.
	 * @param bool   $prorate  The `prorate_first_cycle` setting.
	 * @param int    $decimals Store decimals (0–4).
	 */
	public static function first_cycle_price( string $price, int $first, int $full, bool $prorate, int $decimals ): string {
		$money    = Money::of( Values::decimal( $price ) );
		$decimals = max( 0, min( Money::SCALE, $decimals ) );
		if ( ! $prorate || $full < 1 || $first >= $full ) {
			return $money->to_decimal( $decimals );
		}
		return $money->scale( max( 0, $first ), $full )->to_decimal( $decimals );
	}

	/**
	 * What one delivery is worth: the plan's delivery value, or the cycle price ÷ the cycle's planned deliveries.
	 *
	 * @param PlanRules $plan    Plan.
	 * @param string    $price   Cycle price, a decimal string.
	 * @param int       $planned Planned deliveries in the cycle.
	 */
	public static function delivery_value( PlanRules $plan, string $price, int $planned ): string {
		if ( null !== $plan->delivery_value ) {
			return $plan->delivery_value;
		}
		if ( $planned < 1 ) {
			return '0';
		}
		return Values::decimal( Money::of( Values::decimal( $price ) )->scale( 1, $planned )->to_decimal() );
	}

	/**
	 * An amount × a count, as a normalised decimal string.
	 *
	 * @param string $amount Decimal string.
	 * @param int    $count  Count (≥ 0).
	 */
	public static function times( string $amount, int $count ): string {
		return Values::decimal( Money::of( Values::decimal( $amount ) )->times( max( 0, $count ) )->to_decimal() );
	}
}
