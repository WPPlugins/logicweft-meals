<?php
/**
 * The meals filled in at the cut-off.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Cycles;

use LogicWeft\Meals\Domain\DefaultPick;
use LogicWeft\Meals\Domain\DefaultPicker;
use LogicWeft\Meals\Domain\DefaultRule;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\MenuItem;
use LogicWeft\Meals\Domain\PlanRules;
use LogicWeft\Meals\Domain\Selection;

/**
 * Pure (docs/spec.md "Defaults at the cut-off"). Only included meals on the delivery's menu that suit every one of
 * the subscriber's preferences are candidates (D-016). `chef`: the defaults by rank, then the rest of the menu by
 * its order; `repeat`: last week's picks from the same weekday that are still candidates, then `chef`. Dishes the
 * customer has not picked come first; when the menu is shorter than the delivery, dishes repeat in the same order.
 * No candidate at all is `no_fit` (the delivery is left for the manager). Fixed plans fill from the day's menu the
 * same way. Capacity is the caller's: it takes the places through the guard.
 */
final class DefaultMeals implements DefaultPicker {

	/**
	 * The meals to add so the delivery has the plan's meals per delivery.
	 *
	 * @param PlanRules   $plan        Plan.
	 * @param LocalDate   $delivery    Delivery date.
	 * @param MenuItem[]  $menu        The delivery week's menu.
	 * @param string[]    $preferences Preference keys.
	 * @param Selection[] $picked      The customer's picks for this delivery.
	 * @param Selection[] $last_week   The customer's meals on the same weekday a week before.
	 */
	public function pick( PlanRules $plan, LocalDate $delivery, array $menu, array $preferences, array $picked, array $last_week ): DefaultPick {
		$have  = array();
		$count = 0;
		foreach ( $picked as $selection ) {
			if ( ! $selection->extra ) {
				$have[ $selection->meal_id ] = true;
				$count                      += $selection->qty;
			}
		}
		$needed = $plan->meals_per_delivery - $count;
		if ( $needed <= 0 ) {
			return new DefaultPick( array() );
		}
		$order = self::chef_order( $delivery, $menu, $preferences );
		if ( array() === $order ) {
			return new DefaultPick( array(), true );
		}

		$out = array();
		if ( DefaultRule::REPEAT === $plan->default_rule ) {
			foreach ( $last_week as $selection ) {
				if ( ! $selection->extra && in_array( $selection->meal_id, $order, true ) ) {
					$out = array_merge( $out, array_fill( 0, $selection->qty, $selection->meal_id ) );
				}
			}
			$out = array_slice( $out, 0, $needed );
		}
		$chosen = array_fill_keys( $out, true );
		foreach ( $order as $meal ) {
			if ( count( $out ) >= $needed ) {
				break;
			}
			if ( ! isset( $have[ $meal ] ) && ! isset( $chosen[ $meal ] ) ) {
				$out[]           = $meal;
				$chosen[ $meal ] = true;
			}
		}
		$missing = $needed - count( $out );
		$size    = count( $order );
		for ( $i = 0; $i < $missing; $i++ ) {
			$out[] = $order[ $i % $size ];
		}
		return new DefaultPick( $out );
	}

	/**
	 * Candidate meal ids in chef's order: the defaults by rank, then the rest by sort, then by id.
	 *
	 * @param LocalDate  $delivery    Delivery date.
	 * @param MenuItem[] $menu        Menu.
	 * @param string[]   $preferences Preference keys.
	 * @return int[]
	 */
	public static function chef_order( LocalDate $delivery, array $menu, array $preferences ): array {
		$items = array_values(
			array_filter(
				$menu,
				static fn( MenuItem $item ): bool => ! $item->extra && $item->offered_on( $delivery ) && $item->suits( $preferences )
			)
		);
		usort(
			$items,
			static fn( MenuItem $a, MenuItem $b ): int => array( $a->is_default ? 0 : 1, $a->is_default ? $a->default_rank : 0, $a->sort, $a->meal_id )
				<=> array( $b->is_default ? 0 : 1, $b->is_default ? $b->default_rank : 0, $b->sort, $b->meal_id )
		);
		return array_values( array_unique( array_map( static fn( MenuItem $item ): int => $item->meal_id, $items ) ) );
	}
}
