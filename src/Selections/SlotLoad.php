<?php
/**
 * The delivery-slot capacity guard.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Selections;

use LogicWeft\Meals\Domain\DeliverySlot;
use LogicWeft\Meals\Domain\LocalDate;

/**
 * The only code that changes `booked` on `wp_lwmeals_slot_load` (deliveries per slot per date, docs/spec.md "Capacity
 * guard"). A delivery written or moved books its place here, in the same transaction as the delivery row:
 * one conditional `UPDATE … SET booked = booked + 1 WHERE id = %d AND (capacity = 0 OR booked + 1 <= capacity)` on a
 * row locked with `FOR UPDATE`; giving a place back never goes below zero; rows are locked in id order.
 * `lwmeals_slot_capacity` filters the stored capacity inside the transaction.
 *
 * Rows are created on first use (`INSERT IGNORE` on slot + date) and copy the slot's capacity then. book(), release()
 * and lock() must run inside Transaction::run().
 */
final class SlotLoad {

	/**
	 * The row of a slot on a date, created on first use: `{ id, slot_id, date_local, capacity, booked }`.
	 *
	 * @param DeliverySlot $slot Slot.
	 * @param LocalDate    $date Day.
	 * @return array{id: int, slot_id: int, date_local: string, capacity: int, booked: int}
	 * @throws DatabaseError When the row cannot be created or read.
	 */
	public function ensure( DeliverySlot $slot, LocalDate $date ): array {
		$existing = $this->find( $slot->id, $date );
		if ( null !== $existing ) {
			return $existing;
		}
		global $wpdb;
		$now = Clock::sql( Clock::now() );
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state.
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (slot_id, date_local, capacity, booked, version, created_at, updated_at) VALUES (%d, %s, %d, 0, 1, %s, %s)',
				Tables::name( 'slot_load' ),
				$slot->id,
				$date->to_string(),
				max( 0, min( 65535, $slot->capacity ) ),
				$now,
				$now
			)
		);
		$row = $this->find( $slot->id, $date );
		if ( null === $row ) {
			throw DatabaseError::last();
		}
		return $row;
	}

	/**
	 * A slot's row on a date, or null before it is first used.
	 *
	 * @param int       $slot_id Slot.
	 * @param LocalDate $date    Day.
	 * @param bool      $lock    Lock the row (`FOR UPDATE`, inside a transaction).
	 * @return array{id: int, slot_id: int, date_local: string, capacity: int, booked: int}|null
	 */
	public function find( int $slot_id, LocalDate $date, bool $lock = false ): ?array {
		global $wpdb;
		$row = $lock
			? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE slot_id = %d AND date_local = %s FOR UPDATE', Tables::name( 'slot_load' ), $slot_id, $date->to_string() ), ARRAY_A ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Row lock.
			: $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE slot_id = %d AND date_local = %s', Tables::name( 'slot_load' ), $slot_id, $date->to_string() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state, never cached.
		if ( ! is_array( $row ) ) {
			return null;
		}
		return array(
			'id'         => (int) $row['id'],
			'slot_id'    => (int) $row['slot_id'],
			'date_local' => (string) $row['date_local'],
			'capacity'   => (int) $row['capacity'],
			'booked'     => (int) $row['booked'],
		);
	}

	/**
	 * Books one delivery place (inside the transaction). True when booked; false when the slot is full that day
	 * (nothing changed then). `$force` books even when it is full (staff, on purpose; the caller audits).
	 *
	 * @param DeliverySlot $slot  Slot (its row for the date must exist: ensure() first).
	 * @param LocalDate    $date  Day.
	 * @param bool         $force Overbook on purpose.
	 * @throws DatabaseError On a failed query.
	 */
	public function book( DeliverySlot $slot, LocalDate $date, bool $force = false ): bool {
		$row = $this->find( $slot->id, $date, true );
		if ( null === $row ) {
			$error = DatabaseError::of( 'The slot has no row for that day: call ensure() first.' );
			throw $error;
		}
		$capacity = $force ? 0 : self::capacity( $slot, $date, $row['capacity'] );
		global $wpdb;
		$booked = 1 === Transaction::rows(
			$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state, never cached.
				$wpdb->prepare(
					'UPDATE %i SET booked = booked + 1, version = version + 1, updated_at = %s WHERE id = %d AND ( %d = 0 OR booked + 1 <= %d )',
					Tables::name( 'slot_load' ),
					Clock::sql( Clock::now() ),
					$row['id'],
					$capacity,
					$capacity
				)
			)
		);
		if ( $booked ) {
			EventLog::record( 'slot.load', 'slot_load', $row['id'], array( 'date' => $date->to_string() ) );
		}
		return $booked;
	}

	/**
	 * Gives one place back (inside the transaction), never below zero.
	 *
	 * @param int       $slot_id Slot.
	 * @param LocalDate $date    Day.
	 * @throws DatabaseError On a failed query.
	 */
	public function release( int $slot_id, LocalDate $date ): void {
		global $wpdb;
		$rows = Transaction::rows(
			$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state, never cached.
				$wpdb->prepare(
					'UPDATE %i SET booked = IF(booked >= 1, booked - 1, 0), version = version + 1, updated_at = %s WHERE slot_id = %d AND date_local = %s',
					Tables::name( 'slot_load' ),
					Clock::sql( Clock::now() ),
					$slot_id,
					$date->to_string()
				)
			)
		);
		if ( $rows > 0 ) {
			EventLog::record(
				'slot.load',
				'slot_load',
				null,
				array(
					'slot_id' => $slot_id,
					'date'    => $date->to_string(),
				)
			);
		}
	}

	/**
	 * Places left in a slot on a date: null = no limit.
	 *
	 * @param DeliverySlot $slot Slot.
	 * @param LocalDate    $date Day.
	 */
	public function left( DeliverySlot $slot, LocalDate $date ): ?int {
		$row      = $this->find( $slot->id, $date );
		$capacity = self::capacity( $slot, $date, null === $row ? $slot->capacity : $row['capacity'] );
		return 0 === $capacity ? null : max( 0, $capacity - ( null === $row ? 0 : $row['booked'] ) );
	}

	/**
	 * The capacity after `lwmeals_slot_capacity` (0 = no limit).
	 *
	 * @param DeliverySlot $slot     Slot.
	 * @param LocalDate    $date     Day.
	 * @param int          $capacity Stored capacity of the day's row.
	 */
	public static function capacity( DeliverySlot $slot, LocalDate $date, int $capacity ): int {
		/**
		 * Deliveries a slot takes on a date (0 = no limit), applied inside the capacity transaction.
		 *
		 * @since 0.1.0
		 * @param int          $capacity Stored capacity.
		 * @param DeliverySlot $slot     Slot.
		 * @param LocalDate    $date     Day.
		 */
		return max( 0, (int) apply_filters( 'lwmeals_slot_capacity', $capacity, $slot, $date ) ); // Hooks::SLOT_CAPACITY.
	}

	/**
	 * Sets `booked` to a recounted value (the reconcile job, inside a transaction). Returns the old value.
	 *
	 * @param DeliverySlot $slot   Slot.
	 * @param LocalDate    $date   Day.
	 * @param int          $booked Recounted deliveries.
	 * @throws DatabaseError On a failed query.
	 */
	public function set_booked( DeliverySlot $slot, LocalDate $date, int $booked ): int {
		$row = $this->ensure( $slot, $date );
		if ( $row['booked'] !== $booked ) {
			global $wpdb;
			Transaction::rows( $wpdb->query( $wpdb->prepare( 'UPDATE %i SET booked = %d, version = version + 1, updated_at = %s WHERE id = %d', Tables::name( 'slot_load' ), max( 0, $booked ), Clock::sql( Clock::now() ), $row['id'] ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; counter repair.
		}
		return $row['booked'];
	}
}
