<?php
/**
 * The defaults contract.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

/**
 * Chooses the meals that fill a delivery at its cut-off (docs/spec.md "Defaults at the cut-off"). Phase 2
 * implements it in src/Cycles as pure PHP; Phase 3's cut-off job calls it and takes the meals through the capacity
 * guard. Meals that do not suit the subscriber's preferences are never chosen.
 */
interface DefaultPicker {

	/**
	 * The meals to add so the delivery has the plan's meals per delivery.
	 *
	 * @param PlanRules   $plan        Plan.
	 * @param LocalDate   $delivery    Delivery date.
	 * @param MenuItem[]  $menu        The published menu of the delivery's week (items offered on other days are ignored).
	 * @param string[]    $preferences The subscriber's preference keys.
	 * @param Selection[] $picked      What the customer already picked for this delivery (included meals only).
	 * @param Selection[] $last_week   The customer's included meals on the same weekday a week before (for `repeat`).
	 */
	public function pick( PlanRules $plan, LocalDate $delivery, array $menu, array $preferences, array $picked, array $last_week ): DefaultPick;
}
