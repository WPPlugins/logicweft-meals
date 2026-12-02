<?php
/**
 * Defaults for a subscriber on this site.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Cycles;

use LogicWeft\Meals\Domain\DefaultPick;
use LogicWeft\Meals\Domain\DefaultPicker;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\MenuItem;
use LogicWeft\Meals\Domain\PlanRules;
use LogicWeft\Meals\Domain\Selection;
use LogicWeft\Meals\Domain\Subscription;

/**
 * DefaultMeals for one subscription's delivery, through `lwmeals_default_meals` (only included meals on that day's
 * menu are kept, so a filter can reorder or swap dishes but never add one the kitchen does not cook that day).
 * The caller (Phase 3's cut-off job) takes the places through the capacity guard.
 */
final class Defaults {

	/**
	 * The picker.
	 *
	 * @param DefaultPicker|null $picker Picker (DefaultMeals when null).
	 */
	public function __construct( private readonly ?DefaultPicker $picker = null ) {
	}

	/**
	 * The defaults for one delivery.
	 *
	 * @param Subscription $subscription Subscription (its preferences are used).
	 * @param PlanRules    $plan         Plan.
	 * @param LocalDate    $delivery     Delivery date.
	 * @param MenuItem[]   $menu         The week's published menu.
	 * @param Selection[]  $picked       The customer's picks for the delivery.
	 * @param Selection[]  $last_week    The same weekday a week before.
	 */
	public function pick( Subscription $subscription, PlanRules $plan, LocalDate $delivery, array $menu, array $picked, array $last_week ): DefaultPick {
		$pick = ( $this->picker ?? new DefaultMeals() )->pick( $plan, $delivery, $menu, $subscription->preferences, $picked, $last_week );
		/**
		 * The meals chosen for one delivery at the cut-off (one id per meal, repeats allowed).
		 *
		 * @since 0.1.0
		 * @param int[]        $meal_ids     Meal ids.
		 * @param Subscription $subscription Subscription.
		 * @param LocalDate    $delivery     Delivery date.
		 * @param MenuItem[]   $menu         The week's menu.
		 */
		$filtered = apply_filters( 'lwmeals_default_meals', $pick->meal_ids, $subscription, $delivery, $menu ); // Hooks::DEFAULT_MEALS.
		$offered  = array();
		foreach ( $menu as $item ) {
			if ( ! $item->extra && $item->offered_on( $delivery ) ) {
				$offered[ $item->meal_id ] = true;
			}
		}
		$ids = array();
		foreach ( (array) $filtered as $id ) {
			if ( is_int( $id ) && isset( $offered[ $id ] ) ) {
				$ids[] = $id;
			}
		}
		return new DefaultPick( $ids, $pick->no_fit && array() === $ids );
	}
}
