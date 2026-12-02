<?php
/**
 * Delivery slots in the database.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Slots;

use InvalidArgumentException;
use LogicWeft\Meals\Domain\DeliverySlot;
use LogicWeft\Meals\Install\Schema;
use wpdb;

/**
 * Reads and writes `wp_lwmeals_slots` (named delivery windows, business-local `H:i` stored as TIME), adapted from
 * Dispatch's SlotRuleRepository. Writes check the row version; a slot a subscription or delivery uses cannot be
 * deleted (deactivate it instead).
 */
final class SlotRepository {

	/**
	 * Every slot, by sort, start and id.
	 *
	 * @return DeliverySlot[]
	 */
	public function all(): array {
		$db = self::db();
		return self::slots( (array) $db->get_results( $db->prepare( 'SELECT * FROM %i ORDER BY sort, starts, id', self::table() ), ARRAY_A ) );
	}

	/**
	 * Active slots.
	 *
	 * @return DeliverySlot[]
	 */
	public function active(): array {
		$db = self::db();
		return self::slots( (array) $db->get_results( $db->prepare( 'SELECT * FROM %i WHERE active = 1 ORDER BY sort, starts, id', self::table() ), ARRAY_A ) );
	}

	/**
	 * One slot.
	 *
	 * @param int $id Id.
	 */
	public function find( int $id ): ?DeliverySlot {
		$db  = self::db();
		$row = $db->get_row( $db->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ), ARRAY_A );
		return is_array( $row ) ? ( self::slots( array( $row ) )[0] ?? null ) : null;
	}

	/**
	 * Saves a new slot.
	 *
	 * @param DeliverySlot $slot Slot (id ignored).
	 */
	public function create( DeliverySlot $slot ): DeliverySlot {
		$db  = self::db();
		$now = current_time( 'mysql', true );
		$db->query(
			$db->prepare(
				'INSERT INTO %i (label, starts, ends, weekdays, capacity, active, sort, version, created_at, updated_at) VALUES (%s, %s, %s, %s, %d, %d, %d, 1, %s, %s)',
				self::table(),
				$slot->label,
				$slot->starts . ':00',
				$slot->ends . ':00',
				implode( ',', $slot->weekdays ),
				$slot->capacity,
				$slot->active ? 1 : 0,
				$slot->sort,
				$now,
				$now
			)
		);
		return $this->find( (int) $db->insert_id ) ?? $slot;
	}

	/**
	 * Saves a changed slot when its row is still at $version.
	 *
	 * @param DeliverySlot $slot    Slot with the new values.
	 * @param int          $version Version the change was made from.
	 * @throws VersionConflict When someone else changed or deleted it.
	 */
	public function update( DeliverySlot $slot, int $version ): DeliverySlot {
		$db      = self::db();
		$changed = $db->query(
			$db->prepare(
				'UPDATE %i SET label = %s, starts = %s, ends = %s, weekdays = %s, capacity = %d, active = %d, sort = %d, version = version + 1, updated_at = %s WHERE id = %d AND version = %d',
				self::table(),
				$slot->label,
				$slot->starts . ':00',
				$slot->ends . ':00',
				implode( ',', $slot->weekdays ),
				$slot->capacity,
				$slot->active ? 1 : 0,
				$slot->sort,
				current_time( 'mysql', true ),
				$slot->id,
				$version
			)
		);
		$current = $this->find( $slot->id );
		if ( 1 !== $changed || null === $current ) {
			$conflict = new VersionConflict( $current );
			throw $conflict;
		}
		return $current;
	}

	/**
	 * Deletes a slot when its row is still at $version.
	 *
	 * @param int $id      Id.
	 * @param int $version Version.
	 * @throws VersionConflict When someone else changed or deleted it.
	 */
	public function delete( int $id, int $version ): void {
		$db = self::db();
		if ( 1 !== $db->query( $db->prepare( 'DELETE FROM %i WHERE id = %d AND version = %d', self::table(), $id, $version ) ) ) {
			$conflict = new VersionConflict( $this->find( $id ) );
			throw $conflict;
		}
	}

	/**
	 * Subscriptions and deliveries that use a slot.
	 *
	 * @param int $id Slot id.
	 */
	public function in_use( int $id ): int {
		$db = self::db();
		$s  = (int) $db->get_var( $db->prepare( 'SELECT COUNT(*) FROM %i WHERE slot_id = %d', Schema::table( $db->prefix, 'subscriptions' ), $id ) );
		$d  = (int) $db->get_var( $db->prepare( 'SELECT COUNT(*) FROM %i WHERE slot_id = %d', Schema::table( $db->prefix, 'deliveries' ), $id ) );
		return $s + $d;
	}

	/**
	 * Slots from rows; invalid rows are skipped.
	 *
	 * @param array<int, mixed> $rows Rows.
	 * @return DeliverySlot[]
	 */
	private static function slots( array $rows ): array {
		$out = array();
		foreach ( $rows as $row ) {
			try {
				$out[] = DeliverySlot::from_row( (array) $row );
			} catch ( InvalidArgumentException ) {
				continue;
			}
		}
		return $out;
	}

	/**
	 * The table name.
	 */
	private static function table(): string {
		return Schema::table( self::db()->prefix, 'slots' );
	}

	/**
	 * The database.
	 */
	private static function db(): wpdb {
		global $wpdb;
		return $wpdb;
	}
}
