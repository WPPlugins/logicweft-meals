<?php
/**
 * The kitchen-day capacity guard.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Selections;

use LogicWeft\Meals\Domain\KitchenDay;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Settings\Settings;

/**
 * The only code that changes `taken` on `wp_lwmeals_kitchen_days` (docs/spec.md "Capacity guard"). Customer picks,
 * defaults at the cut-off, fixed-plan selections, manager changes and deliveries written on payment all take meals
 * here, inside the same transaction as their selection write:
 *
 * - meals are taken with one conditional `UPDATE … SET taken = taken + n WHERE id = %d AND closed = 0 AND
 *   (capacity = 0 OR taken + n <= capacity)` on a row locked with `FOR UPDATE`; one affected row means the meals are
 *   taken, zero means the day is full or closed;
 * - releasing never goes below zero;
 * - rows are locked in date order, so two commands never deadlock on each other (a deadlock still retries);
 * - `lwmeals_kitchen_capacity` filters the stored capacity inside the transaction.
 *
 * Rows are created on first use (`INSERT IGNORE` on the unique date) with the `kitchen_capacity` setting, outside the
 * transaction. take(), release() and lock() must run inside Transaction::run().
 */
final class KitchenDays {

	/**
	 * The day's row, created on first use.
	 *
	 * @param LocalDate $date Day.
	 * @throws DatabaseError When the row cannot be created or read.
	 */
	public function ensure( LocalDate $date ): KitchenDay {
		$existing = $this->find( $date );
		if ( null !== $existing ) {
			return $existing;
		}
		global $wpdb;
		$now = Clock::sql( Clock::now() );
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state.
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (date_local, capacity, taken, closed, reason, version, created_at, updated_at) VALUES (%s, %d, 0, 0, %s, 1, %s, %s)',
				Tables::name( 'kitchen_days' ),
				$date->to_string(),
				max( 0, (int) Settings::get( Settings::KITCHEN_CAPACITY ) ),
				'',
				$now,
				$now
			)
		);
		$row = $this->find( $date );
		if ( null === $row ) {
			throw DatabaseError::last();
		}
		return $row;
	}

	/**
	 * Every day's row in a list, created on first use.
	 *
	 * @param LocalDate[] $dates Days.
	 * @throws DatabaseError When a row cannot be created.
	 */
	public function ensure_all( array $dates ): void {
		$have = $this->days_in( $dates );
		foreach ( $dates as $date ) {
			if ( ! isset( $have[ $date->to_string() ] ) ) {
				$this->ensure( $date );
			}
		}
	}

	/**
	 * A day's row, or null before it is first used.
	 *
	 * @param LocalDate $date Day.
	 * @param bool      $lock Lock the row (`FOR UPDATE`, inside a transaction).
	 */
	public function find( LocalDate $date, bool $lock = false ): ?KitchenDay {
		global $wpdb;
		$row = $lock
			? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE date_local = %s FOR UPDATE', Tables::name( 'kitchen_days' ), $date->to_string() ), ARRAY_A ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Row lock.
			: $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE date_local = %s', Tables::name( 'kitchen_days' ), $date->to_string() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state, never cached.
		return is_array( $row ) ? KitchenDay::from_row( $row ) : null;
	}

	/**
	 * The rows that exist for some days, keyed by Y-m-d.
	 *
	 * @param LocalDate[] $dates Days.
	 * @return array<string, KitchenDay>
	 */
	public function days_in( array $dates ): array {
		if ( array() === $dates ) {
			return array();
		}
		$values = array_values( array_unique( array_map( static fn( LocalDate $d ): string => $d->to_string(), $dates ) ) );
		sort( $values );
		return $this->between( new LocalDate( $values[0] ), new LocalDate( $values[ count( $values ) - 1 ] ) );
	}

	/**
	 * The rows from one day to another, keyed by Y-m-d.
	 *
	 * @param LocalDate $from First day.
	 * @param LocalDate $to   Last day.
	 * @return array<string, KitchenDay>
	 */
	public function between( LocalDate $from, LocalDate $to ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE date_local BETWEEN %s AND %s ORDER BY date_local', Tables::name( 'kitchen_days' ), $from->to_string(), $to->to_string() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state, never cached.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$day                            = KitchenDay::from_row( $row );
			$out[ $day->date->to_string() ] = $day;
		}
		return $out;
	}

	/**
	 * Closed kitchen days (holidays) from one day to another.
	 *
	 * @param LocalDate $from First day.
	 * @param LocalDate $to   Last day.
	 * @return LocalDate[]
	 */
	public function closed( LocalDate $from, LocalDate $to ): array {
		$out = array();
		foreach ( $this->between( $from, $to ) as $day ) {
			if ( $day->closed ) {
				$out[] = $day->date;
			}
		}
		return $out;
	}

	/**
	 * Locks days in date order (inside the transaction), so commands that touch several days never deadlock.
	 *
	 * @param LocalDate[] $dates Days (rows must exist: ensure_all() first).
	 * @throws DatabaseError On a failed query.
	 */
	public function lock( array $dates ): void {
		global $wpdb;
		$values = array_values( array_unique( array_map( static fn( LocalDate $d ): string => $d->to_string(), $dates ) ) );
		sort( $values );
		foreach ( $values as $value ) {
			$found = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE date_local = %s FOR UPDATE', Tables::name( 'kitchen_days' ), $value ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Row lock.
			if ( null === $found && '' !== (string) $wpdb->last_error ) {
				throw DatabaseError::last();
			}
		}
	}

	/**
	 * Takes meals on a day (inside the transaction). True when they are taken; false when the day is full or closed
	 * (nothing changed then). `$force` takes them even when the day is full (staff, on purpose; the caller audits);
	 * a closed day still refuses.
	 *
	 * @param LocalDate $date  Day (its row must exist).
	 * @param int       $meals Meals, 1 or more (0 takes nothing and succeeds).
	 * @param bool      $force Overbook on purpose.
	 * @throws DatabaseError On a failed query.
	 */
	public function take( LocalDate $date, int $meals, bool $force = false ): bool {
		if ( $meals <= 0 ) {
			return true;
		}
		$row = $this->find( $date, true );
		if ( null === $row ) {
			$error = DatabaseError::of( 'The kitchen day has no row: call ensure() first.' );
			throw $error;
		}
		$capacity = $force ? 0 : self::capacity( $row );
		global $wpdb;
		$taken = Transaction::rows(
			$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state, never cached.
				$wpdb->prepare(
					'UPDATE %i SET taken = taken + %d, version = version + 1, updated_at = %s WHERE date_local = %s AND closed = 0 AND ( %d = 0 OR taken + %d <= %d )',
					Tables::name( 'kitchen_days' ),
					$meals,
					Clock::sql( Clock::now() ),
					$date->to_string(),
					$capacity,
					$meals,
					$capacity
				)
			)
		);
		if ( 1 === $taken ) {
			EventLog::record( 'kitchen_day.load', 'kitchen_day', null, array( 'date' => $date->to_string() ) );
		}
		return 1 === $taken;
	}

	/**
	 * Gives meals back on a day (inside the transaction), never below zero. A day without a row has nothing taken.
	 *
	 * @param LocalDate $date  Day.
	 * @param int       $meals Meals.
	 * @throws DatabaseError On a failed query.
	 */
	public function release( LocalDate $date, int $meals ): void {
		if ( $meals <= 0 ) {
			return;
		}
		global $wpdb;
		Transaction::rows(
			$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live capacity state, never cached.
				$wpdb->prepare(
					'UPDATE %i SET taken = IF(taken >= %d, taken - %d, 0), version = version + 1, updated_at = %s WHERE date_local = %s',
					Tables::name( 'kitchen_days' ),
					$meals,
					$meals,
					Clock::sql( Clock::now() ),
					$date->to_string()
				)
			)
		);
		EventLog::record( 'kitchen_day.load', 'kitchen_day', null, array( 'date' => $date->to_string() ) );
	}

	/**
	 * Meals left on a day: null = no limit, 0 when full or closed.
	 *
	 * @param LocalDate $date Day.
	 */
	public function left( LocalDate $date ): ?int {
		$row = $this->find( $date );
		if ( null === $row ) {
			$row = new KitchenDay( $date, max( 0, (int) Settings::get( Settings::KITCHEN_CAPACITY ) ) );
		}
		if ( $row->closed ) {
			return 0;
		}
		$capacity = self::capacity( $row );
		return 0 === $capacity ? null : max( 0, $capacity - $row->taken );
	}

	/**
	 * The capacity after `lwmeals_kitchen_capacity` (0 = no limit).
	 *
	 * @param KitchenDay $day Day as stored.
	 */
	public static function capacity( KitchenDay $day ): int {
		/**
		 * Meals a kitchen day takes (0 = no limit), applied inside the capacity transaction.
		 *
		 * @since 0.1.0
		 * @param int       $capacity Stored capacity.
		 * @param LocalDate $date     Day.
		 */
		return max( 0, (int) apply_filters( 'lwmeals_kitchen_capacity', $day->capacity, $day->date ) ); // Hooks::KITCHEN_CAPACITY.
	}

	/**
	 * Sets `taken` to a recounted value (the reconcile job, inside a transaction). Returns the old value.
	 *
	 * @param LocalDate $date  Day.
	 * @param int       $taken Recounted meals.
	 * @throws DatabaseError On a failed query.
	 */
	public function set_taken( LocalDate $date, int $taken ): int {
		$this->ensure( $date );
		$row = $this->find( $date, true );
		$old = null === $row ? 0 : $row->taken;
		if ( $old !== $taken ) {
			global $wpdb;
			Transaction::rows( $wpdb->query( $wpdb->prepare( 'UPDATE %i SET taken = %d, version = version + 1, updated_at = %s WHERE date_local = %s', Tables::name( 'kitchen_days' ), max( 0, $taken ), Clock::sql( Clock::now() ), $date->to_string() ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; counter repair.
		}
		return $old;
	}
}
