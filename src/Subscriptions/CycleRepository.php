<?php
/**
 * Cycle rows.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Subscriptions;

use DateTimeImmutable;
use LogicWeft\Meals\Domain\Cycle;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Selections\Clock;
use LogicWeft\Meals\Selections\DatabaseError;
use LogicWeft\Meals\Selections\Tables;

/**
 * Reads and writes `wp_lwmeals_cycles`, versioned like SubscriptionRepository. State changes go through States.
 */
final class CycleRepository {

	/**
	 * A cycle, or null.
	 *
	 * @param int  $id   Id.
	 * @param bool $lock Lock the row (`FOR UPDATE`, inside a transaction).
	 */
	public function find( int $id, bool $lock = false ): ?Cycle {
		$row = $this->row( $id, $lock );
		return null === $row ? null : Cycle::from_row( $row );
	}

	/**
	 * The raw row (with invoiced_at and paid_at), or null.
	 *
	 * @param int  $id   Id.
	 * @param bool $lock Lock the row.
	 * @return array<string, mixed>|null
	 */
	public function row( int $id, bool $lock = false ): ?array {
		global $wpdb;
		$row = $lock
			? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', Tables::name( 'cycles' ), $id ), ARRAY_A ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Row lock.
			: $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Tables::name( 'cycles' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live state.
		return is_array( $row ) ? $row : null;
	}

	/**
	 * A subscription's cycles, latest first.
	 *
	 * @param int $subscription_id Subscription.
	 * @param int $limit           Most rows.
	 * @return Cycle[]
	 */
	public function for_subscription( int $subscription_id, int $limit = 100 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE subscription_id = %d ORDER BY seq DESC LIMIT %d', Tables::name( 'cycles' ), $subscription_id, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live state.
		return array_map( array( Cycle::class, 'from_row' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * The cycle of a subscription that covers a day, or null.
	 *
	 * @param int       $subscription_id Subscription.
	 * @param LocalDate $date            Day.
	 */
	public function covering( int $subscription_id, LocalDate $date ): ?Cycle {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE subscription_id = %d AND starts_on <= %s AND ends_on >= %s ORDER BY seq DESC LIMIT 1', Tables::name( 'cycles' ), $subscription_id, $date->to_string(), $date->to_string() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live state.
		return is_array( $row ) ? Cycle::from_row( $row ) : null;
	}

	/**
	 * The cycle whose order (or extras order) is this order, or null.
	 *
	 * @param int $order_id Order.
	 */
	public function by_order( int $order_id ): ?Cycle {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE order_id = %d OR extras_order_id = %d ORDER BY id DESC LIMIT 1', Tables::name( 'cycles' ), $order_id, $order_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live state.
		return is_array( $row ) ? Cycle::from_row( $row ) : null;
	}

	/**
	 * Cycles in a state whose payment deadline passed before a moment, oldest first.
	 *
	 * @param string            $state  State.
	 * @param DateTimeImmutable $before Moment (UTC).
	 * @param int               $limit  Most rows.
	 * @return Cycle[]
	 */
	public function due_before( string $state, DateTimeImmutable $before, int $limit = 50 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE state = %s AND cutoff_at IS NOT NULL AND cutoff_at <= %s ORDER BY cutoff_at, id LIMIT %d', Tables::name( 'cycles' ), $state, Clock::sql( $before ), $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live state.
		return array_map( array( Cycle::class, 'from_row' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Cycles with an extras order that are paid, for the extras check at the cut-off.
	 *
	 * @param int $limit Most rows.
	 * @return Cycle[]
	 */
	public function with_extras_orders( int $limit = 200 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE extras_order_id IS NOT NULL AND state = %s ORDER BY id LIMIT %d', Tables::name( 'cycles' ), 'paid', $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live state.
		return array_map( array( Cycle::class, 'from_row' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Inserts a cycle and returns its id.
	 *
	 * @param array<string, mixed> $fields Columns.
	 * @throws DatabaseError On a failed insert.
	 */
	public function insert( array $fields ): int {
		global $wpdb;
		$now = Clock::sql( Clock::now() );
		$ok  = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; versioned or new row.
			Tables::name( 'cycles' ),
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
	 * Updates a cycle read at some version, bumping the version. Returns the cycle as saved.
	 *
	 * @param Cycle                $current The cycle as read.
	 * @param array<string, mixed> $fields  Columns to change.
	 * @throws Conflict When the row changed since it was read.
	 * @throws DatabaseError On a failed query.
	 */
	public function update( Cycle $current, array $fields ): Cycle {
		global $wpdb;
		unset( $fields['id'], $fields['version'] );
		$fields['version']    = $current->version + 1;
		$fields['updated_at'] = Clock::sql( Clock::now() );
		$rows                 = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; versioned or new row.
			Tables::name( 'cycles' ),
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
			$error = Conflict::of( 'cycle', $current->id );
			throw $error;
		}
		$saved = $this->find( $current->id );
		if ( null === $saved ) {
			$error = Conflict::of( 'cycle', $current->id );
			throw $error;
		}
		return $saved;
	}
}
