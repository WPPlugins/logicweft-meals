<?php
/**
 * Skips and pauses.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Subscriptions;

use LogicWeft\Meals\Domain\Hold;
use LogicWeft\Meals\Domain\HoldKind;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Selections\Clock;
use LogicWeft\Meals\Selections\DatabaseError;
use LogicWeft\Meals\Selections\Tables;

/**
 * Reads and writes `wp_lwmeals_holds`: a skip holds one date, a pause a date range (both inclusive, local dates).
 */
final class HoldRepository {

	/**
	 * A subscription's holds that reach into a range, by start.
	 *
	 * @param int            $subscription_id Subscription.
	 * @param LocalDate|null $from            First day (null: any).
	 * @param LocalDate|null $to              Last day (null: any).
	 * @return Hold[]
	 */
	public function for_subscription( int $subscription_id, ?LocalDate $from = null, ?LocalDate $to = null ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE subscription_id = %d AND ends_on >= %s AND starts_on <= %s ORDER BY starts_on, id', Tables::name( 'holds' ), $subscription_id, null === $from ? '1000-01-01' : $from->to_string(), null === $to ? '9999-12-31' : $to->to_string() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; live state.
		return array_map( array( Hold::class, 'from_row' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * The skip on a date, or null.
	 *
	 * @param int       $subscription_id Subscription.
	 * @param LocalDate $date            Day.
	 */
	public function skip_on( int $subscription_id, LocalDate $date ): ?Hold {
		foreach ( $this->for_subscription( $subscription_id, $date, $date ) as $hold ) {
			if ( HoldKind::SKIP === $hold->kind ) {
				return $hold;
			}
		}
		return null;
	}

	/**
	 * Whether a hold covers a date.
	 *
	 * @param Hold[]    $holds Holds.
	 * @param LocalDate $date  Day.
	 */
	public static function held( array $holds, LocalDate $date ): bool {
		foreach ( $holds as $hold ) {
			if ( $hold->covers( $date ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Inserts a hold and returns it with its id.
	 *
	 * @param Hold $hold Hold (id 0).
	 * @throws DatabaseError On a failed insert.
	 */
	public function insert( Hold $hold ): Hold {
		global $wpdb;
		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table.
			Tables::name( 'holds' ),
			array(
				'subscription_id' => $hold->subscription_id,
				'kind'            => $hold->kind->value,
				'starts_on'       => $hold->starts_on->to_string(),
				'ends_on'         => $hold->ends_on->to_string(),
				'reason'          => mb_substr( $hold->reason, 0, 190 ),
				'created_by'      => $hold->created_by,
				'created_at'      => Clock::sql( Clock::now() ),
			)
		);
		if ( false === $ok ) {
			throw DatabaseError::last();
		}
		return new Hold( (int) $wpdb->insert_id, $hold->subscription_id, $hold->kind, $hold->starts_on, $hold->ends_on, $hold->reason, $hold->created_by );
	}

	/**
	 * Deletes a hold.
	 *
	 * @param int $id Hold.
	 * @throws DatabaseError On a failed query.
	 */
	public function delete( int $id ): void {
		global $wpdb;
		if ( false === $wpdb->delete( Tables::name( 'holds' ), array( 'id' => $id ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table.
			throw DatabaseError::last();
		}
	}

	/**
	 * Shortens a pause to end on a day.
	 *
	 * @param int       $id      Hold.
	 * @param LocalDate $ends_on New last day.
	 * @throws DatabaseError On a failed query.
	 */
	public function end_on( int $id, LocalDate $ends_on ): void {
		global $wpdb;
		if ( false === $wpdb->update( Tables::name( 'holds' ), array( 'ends_on' => $ends_on->to_string() ), array( 'id' => $id ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table.
			throw DatabaseError::last();
		}
	}
}
