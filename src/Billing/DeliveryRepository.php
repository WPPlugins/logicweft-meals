<?php
/**
 * Delivery rows.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Billing;

use LogicWeft\Meals\Domain\Delivery;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Selections\Clock;
use LogicWeft\Meals\Selections\DatabaseError;
use LogicWeft\Meals\Selections\Tables;
use LogicWeft\Meals\Subscriptions\Conflict;

/**
 * Reads and writes `wp_lwmeals_deliveries`. A row is written only for a paid cycle of an active subscription
 * (Billing\Deliveries), inside the capacity transaction.
 */
final class DeliveryRepository {

	/**
	 * A delivery, or null.
	 *
	 * @param int  $id   Id.
	 * @param bool $lock Lock the row.
	 */
	public function find( int $id, bool $lock = false ): ?Delivery {
		global $wpdb;
		$row = $lock
			? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', Tables::name( 'deliveries' ), $id ), ARRAY_A ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Row lock.
			: $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Tables::name( 'deliveries' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live state.
		return is_array( $row ) ? Delivery::from_row( $row ) : null;
	}

	/**
	 * A subscription's delivery on a day, or null.
	 *
	 * @param int       $subscription_id Subscription.
	 * @param LocalDate $date            Day.
	 * @param bool      $lock            Lock the row.
	 */
	public function on( int $subscription_id, LocalDate $date, bool $lock = false ): ?Delivery {
		global $wpdb;
		$row = $lock
			? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE subscription_id = %d AND delivery_date = %s FOR UPDATE', Tables::name( 'deliveries' ), $subscription_id, $date->to_string() ), ARRAY_A ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Row lock.
			: $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE subscription_id = %d AND delivery_date = %s', Tables::name( 'deliveries' ), $subscription_id, $date->to_string() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live state.
		return is_array( $row ) ? Delivery::from_row( $row ) : null;
	}

	/**
	 * A subscription's deliveries from one day to another.
	 *
	 * @param int       $subscription_id Subscription.
	 * @param LocalDate $from            First day.
	 * @param LocalDate $to              Last day.
	 * @return Delivery[]
	 */
	public function between( int $subscription_id, LocalDate $from, LocalDate $to ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE subscription_id = %d AND delivery_date BETWEEN %s AND %s ORDER BY delivery_date', Tables::name( 'deliveries' ), $subscription_id, $from->to_string(), $to->to_string() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live state.
		return array_map( array( Delivery::class, 'from_row' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * A cycle's deliveries.
	 *
	 * @param int $cycle_id Cycle.
	 * @return Delivery[]
	 */
	public function for_cycle( int $cycle_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE cycle_id = %d ORDER BY delivery_date', Tables::name( 'deliveries' ), $cycle_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live state.
		return array_map( array( Delivery::class, 'from_row' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Scheduled deliveries on or after one day and before another, every subscription, oldest first (the cut-off job).
	 *
	 * @param LocalDate $from  First day.
	 * @param LocalDate $to    Last day.
	 * @param int       $limit Most rows.
	 * @return Delivery[]
	 */
	public function scheduled_between( LocalDate $from, LocalDate $to, int $limit = 500 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE state = %s AND delivery_date BETWEEN %s AND %s ORDER BY delivery_date, subscription_id LIMIT %d', Tables::name( 'deliveries' ), 'scheduled', $from->to_string(), $to->to_string(), $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live state.
		return array_map( array( Delivery::class, 'from_row' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Booked deliveries per slot and day (every state that keeps its place), for the reconcile job.
	 *
	 * @param LocalDate $from First day.
	 * @param LocalDate $to   Last day.
	 * @return array<string, int> "slot_id|Y-m-d" => deliveries.
	 */
	public function slot_totals( LocalDate $from, LocalDate $to ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT slot_id, delivery_date AS d, COUNT(*) AS n FROM %i WHERE slot_id IS NOT NULL AND delivery_date BETWEEN %s AND %s AND state NOT IN ('skipped','cancelled') AND FIND_IN_SET('slot_full', flags) = 0 GROUP BY slot_id, delivery_date", Tables::name( 'deliveries' ), $from->to_string(), $to->to_string() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live state.
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (int) $row['slot_id'] . '|' . (string) $row['d'] ] = (int) $row['n'];
		}
		return $out;
	}

	/**
	 * Inserts a delivery and returns it with its id.
	 *
	 * @param array<string, mixed> $fields Columns.
	 * @throws DatabaseError On a failed insert.
	 */
	public function insert( array $fields ): Delivery {
		global $wpdb;
		$now = Clock::sql( Clock::now() );
		$ok  = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; versioned or new row.
			Tables::name( 'deliveries' ),
			array_merge(
				$fields,
				array(
					'version'    => 1,
					'created_at' => $now,
					'updated_at' => $now,
				)
			)
		);
		if ( false === $ok ) {
			throw DatabaseError::last();
		}
		$saved = $this->find( (int) $wpdb->insert_id );
		if ( null === $saved ) {
			throw DatabaseError::last();
		}
		return $saved;
	}

	/**
	 * Updates a delivery read at some version, bumping the version.
	 *
	 * @param Delivery             $current As read.
	 * @param array<string, mixed> $fields  Columns.
	 * @throws Conflict When the row changed since it was read.
	 * @throws DatabaseError On a failed query.
	 */
	public function update( Delivery $current, array $fields ): Delivery {
		global $wpdb;
		unset( $fields['id'], $fields['version'] );
		$fields['version']    = $current->version + 1;
		$fields['updated_at'] = Clock::sql( Clock::now() );
		$rows                 = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; versioned or new row.
			Tables::name( 'deliveries' ),
			$fields,
			array(
				'id'      => $current->id,
				'version' => $current->version,
			)
		);
		if ( false === $rows ) {
			$error = DatabaseError::last();
			throw $error;
		}
		if ( 1 !== $rows ) {
			$error = Conflict::of( 'delivery', $current->id );
			throw $error;
		}
		$saved = $this->find( $current->id );
		if ( null === $saved ) {
			$error = Conflict::of( 'delivery', $current->id );
			throw $error;
		}
		return $saved;
	}
}
