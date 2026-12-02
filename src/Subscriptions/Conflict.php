<?php
/**
 * A stale write.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Subscriptions;

use RuntimeException;

/**
 * Thrown inside a transaction when a row's version changed since it was read, so the change rolls back. Services
 * turn it into ServiceError::conflict() with the current object.
 */
final class Conflict extends RuntimeException {

	/**
	 * Creates the conflict.
	 *
	 * @param string $entity Entity, e.g. "subscription".
	 * @param int    $id     Row id.
	 */
	public function __construct( public readonly string $entity, public readonly int $id ) {
		parent::__construct( "The {$entity} changed since it was read." );
	}

	/**
	 * A conflict on a row.
	 *
	 * @param string $entity Entity.
	 * @param int    $id     Row id.
	 */
	public static function of( string $entity, int $id ): self {
		return new self( $entity, $id );
	}
}
