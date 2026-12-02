<?php
/**
 * The result of a delivery change.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Deliveries;

use LogicWeft\Meals\Domain\Delivery;

/**
 * The delivery after the change, where it came from and whether anything changed: a replayed offline change that the
 * server already has (the delivery is at the asked state) is answered with `changed` false and no second audit row.
 */
final class Outcome {

	/**
	 * Creates the outcome.
	 *
	 * @param Delivery $delivery The delivery as it is now.
	 * @param string   $from     State before.
	 * @param string   $to       State now.
	 * @param bool     $changed  Whether this call changed it.
	 */
	public function __construct(
		public readonly Delivery $delivery,
		public readonly string $from,
		public readonly string $to,
		public readonly bool $changed,
	) {
	}
}
