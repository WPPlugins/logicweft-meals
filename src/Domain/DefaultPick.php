<?php
/**
 * What the defaults chose for one delivery.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

/**
 * The meal ids to add (one entry per meal, repeats allowed) and whether the delivery is still short because no
 * suitable dish was left (`no_fit`: the delivery is flagged for the manager).
 */
final class DefaultPick {

	/**
	 * Creates the result.
	 *
	 * @param int[] $meal_ids Meals to add.
	 * @param bool  $no_fit   Whether the delivery is still short.
	 */
	public function __construct(
		public readonly array $meal_ids,
		public readonly bool $no_fit = false,
	) {}

	/**
	 * The meals as meal id => quantity.
	 *
	 * @return array<int, int>
	 */
	public function quantities(): array {
		$qty = array();
		foreach ( $this->meal_ids as $id ) {
			$qty[ $id ] = ( $qty[ $id ] ?? 0 ) + 1;
		}
		return $qty;
	}
}
