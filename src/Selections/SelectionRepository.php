<?php
/**
 * Selection rows.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Selections;

use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\Selection;

/**
 * Reads and writes `wp_lwmeals_selections`: the meals for one delivery date of a subscription. Writes happen only
 * inside the capacity transaction (Picks, the cut-off job, Billing\Deliveries), together with KitchenDays.
 */
final class SelectionRepository {

	/**
	 * A subscription's selections from one day to another, by date.
	 *
	 * @param int       $subscription_id Subscription.
	 * @param LocalDate $from            First day.
	 * @param LocalDate $to              Last day.
	 * @param bool      $lock            Lock the rows (`FOR UPDATE`, inside a transaction).
	 * @return Selection[]
	 */
	public function between( int $subscription_id, LocalDate $from, LocalDate $to, bool $lock = false ): array {
		global $wpdb;
		$rows = $lock
			? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE subscription_id = %d AND delivery_date BETWEEN %s AND %s ORDER BY delivery_date, extra, id FOR UPDATE', Tables::name( 'selections' ), $subscription_id, $from->to_string(), $to->to_string() ), ARRAY_A ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Row lock.
			: $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE subscription_id = %d AND delivery_date BETWEEN %s AND %s ORDER BY delivery_date, extra, id', Tables::name( 'selections' ), $subscription_id, $from->to_string(), $to->to_string() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live state.
		return array_map( array( Selection::class, 'from_row' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * A subscription's selections on one day.
	 *
	 * @param int       $subscription_id Subscription.
	 * @param LocalDate $date            Day.
	 * @param bool      $lock            Lock the rows.
	 * @return Selection[]
	 */
	public function on( int $subscription_id, LocalDate $date, bool $lock = false ): array {
		return $this->between( $subscription_id, $date, $date, $lock );
	}

	/**
	 * A cycle's extras.
	 *
	 * @param int $cycle_id Cycle.
	 * @return Selection[]
	 */
	public function extras_of_cycle( int $cycle_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE cycle_id = %d AND extra = 1 ORDER BY delivery_date, id', Tables::name( 'selections' ), $cycle_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live state.
		return array_map( array( Selection::class, 'from_row' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Replaces a subscription's selections on one day (inside the capacity transaction).
	 *
	 * @param int         $subscription_id Subscription.
	 * @param LocalDate   $date            Day.
	 * @param Selection[] $selections      The day's new selections.
	 * @param int|null    $user_id         Who made them.
	 * @throws DatabaseError On a failed query.
	 */
	public function replace_day( int $subscription_id, LocalDate $date, array $selections, ?int $user_id ): void {
		$this->delete_day( $subscription_id, $date );
		$now = Clock::sql( Clock::now() );
		global $wpdb;
		foreach ( $selections as $selection ) {
			$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; inside the capacity transaction.
				Tables::name( 'selections' ),
				array(
					'subscription_id' => $subscription_id,
					'cycle_id'        => $selection->cycle_id,
					'delivery_date'   => $date->to_string(),
					'meal_id'         => $selection->meal_id,
					'qty'             => $selection->qty,
					'source'          => $selection->source->value,
					'extra'           => $selection->extra ? 1 : 0,
					'price'           => $selection->price,
					'created_by'      => $user_id,
					'created_at'      => $now,
					'updated_at'      => $now,
				)
			);
			if ( false === $ok ) {
				throw DatabaseError::last();
			}
		}
	}

	/**
	 * Deletes a subscription's selections on one day (inside the capacity transaction; the caller releases the meals).
	 *
	 * @param int       $subscription_id Subscription.
	 * @param LocalDate $date            Day.
	 * @throws DatabaseError On a failed query.
	 */
	public function delete_day( int $subscription_id, LocalDate $date ): void {
		global $wpdb;
		if ( false === $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE subscription_id = %d AND delivery_date = %s', Tables::name( 'selections' ), $subscription_id, $date->to_string() ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; inside the capacity transaction.
			throw DatabaseError::last();
		}
	}

	/**
	 * Meals selected per day from one day to another, every subscription (the reconcile job).
	 *
	 * @param LocalDate $from First day.
	 * @param LocalDate $to   Last day.
	 * @return array<string, int> Y-m-d => meals.
	 */
	public function totals( LocalDate $from, LocalDate $to ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT delivery_date AS d, SUM(qty) AS n FROM %i WHERE delivery_date BETWEEN %s AND %s GROUP BY delivery_date', Tables::name( 'selections' ), $from->to_string(), $to->to_string() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; counter check.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (string) $row['d'] ] = (int) $row['n'];
		}
		return $out;
	}

	/**
	 * Total meals (included and extras) in a list of selections.
	 *
	 * @param Selection[] $selections Selections.
	 * @param bool|null   $extra      Only extras (true), only included meals (false), or both (null).
	 */
	public static function meals( array $selections, ?bool $extra = null ): int {
		$sum = 0;
		foreach ( $selections as $selection ) {
			if ( null === $extra || $selection->extra === $extra ) {
				$sum += $selection->qty;
			}
		}
		return $sum;
	}
}
