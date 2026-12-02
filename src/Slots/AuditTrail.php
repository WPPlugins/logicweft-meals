<?php
/**
 * Where catalog, menu, kitchen day, zone, slot and settings changes are recorded.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Slots;

/**
 * Records who changed a row, with the state before and after (the audit log). Copied from Dispatch.
 */
interface AuditTrail {

	/**
	 * Records a change.
	 *
	 * @param string      $action    E.g. "slot.updated" (lowercase letters, digits, "_" and ".").
	 * @param string      $entity    E.g. "slot" (lowercase letters, digits and "_").
	 * @param int|null    $entity_id Row id.
	 * @param mixed       $before    State before, null for none.
	 * @param mixed       $after     State after, null for none.
	 * @param string|null $reason    Staff note.
	 */
	public function record( string $action, string $entity, ?int $entity_id, mixed $before, mixed $after, ?string $reason = null ): void;
}
