<?php
/**
 * Subscription rows.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Subscriptions;

use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\Subscription;
use LogicWeft\Meals\Selections\Clock;
use LogicWeft\Meals\Selections\DatabaseError;
use LogicWeft\Meals\Selections\Tables;

/**
 * Reads and writes `wp_lwmeals_subscriptions`. Writes are versioned: update() changes a row only when its version is
 * still the one read, and throws Conflict otherwise (inside the caller's transaction). State changes go through
 * States, never update() directly.
 */
final class SubscriptionRepository {

	/**
	 * A subscription, or null.
	 *
	 * @param int  $id   Id.
	 * @param bool $lock Lock the row (`FOR UPDATE`, inside a transaction).
	 */
	public function find( int $id, bool $lock = false ): ?Subscription {
		$row = $this->row( $id, $lock );
		return null === $row ? null : Subscription::from_row( $row );
	}

	/**
	 * The raw row (with the staff note, first order and timestamps), or null.
	 *
	 * @param int  $id   Id.
	 * @param bool $lock Lock the row.
	 * @return array<string, mixed>|null
	 */
	public function row( int $id, bool $lock = false ): ?array {
		global $wpdb;
		$row = $lock
			? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', Tables::name( 'subscriptions' ), $id ), ARRAY_A ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Row lock.
			: $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Tables::name( 'subscriptions' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live state.
		return is_array( $row ) ? $row : null;
	}

	/**
	 * A customer's subscriptions, newest first.
	 *
	 * @param int $customer_id User id.
	 * @return Subscription[]
	 */
	public function for_customer( int $customer_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE customer_id = %d ORDER BY id DESC', Tables::name( 'subscriptions' ), $customer_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live state.
		return array_map( array( Subscription::class, 'from_row' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * The subscription a first order created, or null.
	 *
	 * @param int $order_id Order.
	 */
	public function by_first_order( int $order_id ): ?Subscription {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE first_order_id = %d', Tables::name( 'subscriptions' ), $order_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live state.
		return is_array( $row ) ? Subscription::from_row( $row ) : null;
	}

	/**
	 * Subscriptions in some states, oldest first, at most $limit.
	 *
	 * @param string[] $states States.
	 * @param int      $limit  Most rows.
	 * @param int      $after  Only ids above this (batches).
	 * @return Subscription[]
	 */
	public function in_states( array $states, int $limit = 50, int $after = 0 ): array {
		global $wpdb;
		if ( array() === $states ) {
			return array();
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE FIND_IN_SET(state, %s) > 0 AND id > %d ORDER BY id LIMIT %d', Tables::name( 'subscriptions' ), implode( ',', $states ), $after, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live state.
		return array_map( array( Subscription::class, 'from_row' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Subscriptions whose next cycle starts on or before a day (the billing job's invoices), oldest first.
	 *
	 * @param string[]  $states States.
	 * @param LocalDate $by     Day.
	 * @param int       $limit  Most rows.
	 * @return Subscription[]
	 */
	public function next_cycle_by( array $states, LocalDate $by, int $limit = 50 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE FIND_IN_SET(state, %s) > 0 AND next_cycle_on IS NOT NULL AND next_cycle_on <= %s ORDER BY next_cycle_on, id LIMIT %d', Tables::name( 'subscriptions' ), implode( ',', $states ), $by->to_string(), $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live state.
		return array_map( array( Subscription::class, 'from_row' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Inserts a subscription and returns its id.
	 *
	 * @param array<string, mixed> $fields Columns.
	 * @throws DatabaseError On a failed insert.
	 */
	public function insert( array $fields ): int {
		global $wpdb;
		$now = Clock::sql( Clock::now() );
		$ok  = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; versioned or new row.
			Tables::name( 'subscriptions' ),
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
		return (int) $wpdb->insert_id;
	}

	/**
	 * Updates a subscription read at some version, bumping the version. Returns the row as saved.
	 *
	 * @param Subscription         $current The subscription as read.
	 * @param array<string, mixed> $fields  Columns to change.
	 * @throws Conflict When the row changed since it was read.
	 * @throws DatabaseError On a failed query.
	 */
	public function update( Subscription $current, array $fields ): Subscription {
		global $wpdb;
		unset( $fields['id'], $fields['version'] );
		$fields['version']    = $current->version + 1;
		$fields['updated_at'] = Clock::sql( Clock::now() );
		$rows                 = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; versioned or new row.
			Tables::name( 'subscriptions' ),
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
			$error = Conflict::of( 'subscription', $current->id );
			throw $error;
		}
		$saved = $this->find( $current->id );
		if ( null === $saved ) {
			$error = Conflict::of( 'subscription', $current->id );
			throw $error;
		}
		return $saved;
	}
}
