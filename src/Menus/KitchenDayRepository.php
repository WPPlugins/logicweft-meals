<?php
/**
 * Kitchen days in the database.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Menus;

use InvalidArgumentException;
use LogicWeft\Meals\Domain\DeliveryState;
use LogicWeft\Meals\Domain\KitchenDay;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Install\Schema;
use LogicWeft\Meals\Settings\Settings;
use LogicWeft\Meals\Slots\VersionConflict;
use wpdb;

/**
 * Reads and writes `wp_lwmeals_kitchen_days`: a day's meal capacity (0 = no limit) and whether it is closed. A day
 * without a row has the `kitchen_capacity` setting and is open (version 0). This class never changes `taken`:
 * only the capacity transaction does (Phase 3's guard). Writes check the row version.
 */
final class KitchenDayRepository {

	/**
	 * Most days one read returns.
	 */
	public const MAX_DAYS = 400;

	/**
	 * A day: its row, or the default.
	 *
	 * @param LocalDate $date Day.
	 */
	public function get( LocalDate $date ): KitchenDay {
		return $this->between( $date, $date )[ $date->value ] ?? self::default( $date );
	}

	/**
	 * Days that have rows, keyed by `Y-m-d`.
	 *
	 * @param LocalDate $from First day.
	 * @param LocalDate $to   Last day.
	 * @return array<string, KitchenDay>
	 */
	public function between( LocalDate $from, LocalDate $to ): array {
		$db   = self::db();
		$rows = (array) $db->get_results( $db->prepare( 'SELECT * FROM %i WHERE date_local BETWEEN %s AND %s ORDER BY date_local LIMIT %d', self::table(), $from->value, $to->value, self::MAX_DAYS ), ARRAY_A );
		$out  = array();
		foreach ( $rows as $row ) {
			try {
				$day                      = KitchenDay::from_row( (array) $row );
				$out[ $day->date->value ] = $day;
			} catch ( InvalidArgumentException ) {
				continue;
			}
		}
		return $out;
	}

	/**
	 * Every day from $from to $to, with the default where there is no row.
	 *
	 * @param LocalDate $from First day.
	 * @param LocalDate $to   Last day.
	 * @return KitchenDay[]
	 */
	public function days( LocalDate $from, LocalDate $to ): array {
		$rows  = $this->between( $from, $to );
		$out   = array();
		$count = min( self::MAX_DAYS, $from->days_until( $to ) + 1 );
		for ( $i = 0; $i < $count; $i++ ) {
			$day   = $from->add_days( $i );
			$out[] = $rows[ $day->value ] ?? self::default( $day );
		}
		return $out;
	}

	/**
	 * Closed days between two dates (for the cycle engine).
	 *
	 * @param LocalDate $from First day.
	 * @param LocalDate $to   Last day.
	 * @return LocalDate[]
	 */
	public function closed( LocalDate $from, LocalDate $to ): array {
		$db   = self::db();
		$rows = (array) $db->get_col( $db->prepare( 'SELECT date_local FROM %i WHERE closed = 1 AND date_local BETWEEN %s AND %s ORDER BY date_local', self::table(), $from->value, $to->value ) );
		return array_values( array_filter( array_map( array( LocalDate::class, 'maybe' ), $rows ) ) );
	}

	/**
	 * Saves a day's capacity and closure when its row is still at $version (0 = no row yet).
	 *
	 * @param LocalDate $date     Day.
	 * @param int       $capacity Meals; 0 = no limit.
	 * @param bool      $closed   Closed.
	 * @param string    $reason   Why it is closed.
	 * @param int       $version  Version the change was made from.
	 * @return KitchenDay The saved day.
	 * @throws VersionConflict When someone else changed it.
	 */
	public function save( LocalDate $date, int $capacity, bool $closed, string $reason, int $version ): KitchenDay {
		$db  = self::db();
		$now = current_time( 'mysql', true );
		if ( 0 === $version ) {
			$done = $db->query(
				$db->prepare(
					'INSERT IGNORE INTO %i (date_local, capacity, taken, closed, reason, version, created_at, updated_at) VALUES (%s, %d, 0, %d, %s, 1, %s, %s)',
					self::table(),
					$date->value,
					max( 0, $capacity ),
					$closed ? 1 : 0,
					$reason,
					$now,
					$now
				)
			);
		} else {
			$done = $db->query(
				$db->prepare(
					'UPDATE %i SET capacity = %d, closed = %d, reason = %s, version = version + 1, updated_at = %s WHERE date_local = %s AND version = %d',
					self::table(),
					max( 0, $capacity ),
					$closed ? 1 : 0,
					$reason,
					$now,
					$date->value,
					$version
				)
			);
		}
		$current = $this->get( $date );
		if ( 1 !== $done ) {
			$conflict = new VersionConflict( $current );
			throw $conflict;
		}
		return $current;
	}

	/**
	 * Deliveries still to go out on a day (what closing it affects).
	 *
	 * @param LocalDate $date Day.
	 */
	public function affected( LocalDate $date ): int {
		$db = self::db();
		return (int) $db->get_var(
			$db->prepare(
				'SELECT COUNT(*) FROM %i WHERE delivery_date = %s AND state IN (%s, %s, %s)',
				Schema::table( $db->prefix, 'deliveries' ),
				$date->value,
				DeliveryState::SCHEDULED,
				DeliveryState::PACKED,
				DeliveryState::OUT
			)
		);
	}

	/**
	 * A day with no row: the setting's capacity, open, version 0.
	 *
	 * @param LocalDate $date Day.
	 */
	public static function default( LocalDate $date ): KitchenDay {
		return new KitchenDay( $date, max( 0, (int) Settings::get( Settings::KITCHEN_CAPACITY ) ), 0, false, '', 0 );
	}

	/**
	 * The table name.
	 */
	private static function table(): string {
		return Schema::table( self::db()->prefix, 'kitchen_days' );
	}

	/**
	 * The database.
	 */
	private static function db(): wpdb {
		global $wpdb;
		return $wpdb;
	}
}
