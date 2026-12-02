<?php
/**
 * Reads and writes `wp_lwmeals_deliveries` for the Operator App.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Deliveries;

use LogicWeft\Meals\Selections\Clock;
use LogicWeft\Meals\Domain\DeliveryState;
use LogicWeft\Meals\Install\Schema;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The plugin's own tables; packing, routes and day close must see the rows as they are now. IN lists and optional filters add their placeholders with the values they spread.

/**
 * The deliveries, their meals and slots as the kitchen, packers and drivers see them. Controllers never touch $wpdb;
 * this class does. State and version change only through StatusChange (in its transaction, with a conditional
 * UPDATE on the version); the route order through RouteOrder.
 */
final class DeliveryRepository {

	/**
	 * Columns StatusChange may write.
	 */
	private const STATE_COLUMNS = array( 'state', 'packed_at', 'out_at', 'done_at', 'handled_by', 'fail_reason', 'cash_collected' );

	/**
	 * Full table name.
	 *
	 * @param string $table Short name.
	 */
	public static function table( string $table ): string {
		global $wpdb;
		return Schema::table( $wpdb->prefix, $table );
	}

	/**
	 * One delivery row, or null.
	 *
	 * @param int  $id   Delivery id.
	 * @param bool $lock Lock the row until the transaction ends (SELECT … FOR UPDATE).
	 * @return array<string, mixed>|null
	 */
	public static function get( int $id, bool $lock = false ): ?array {
		global $wpdb;
		$row = $lock
			? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', self::table( 'deliveries' ), $id ), ARRAY_A )
			: $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table( 'deliveries' ), $id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Deliveries of a date (optionally of one slot and in some states), by slot time, route order and id.
	 *
	 * @param string   $date    Y-m-d.
	 * @param int|null $slot_id Slot, or null for every slot (0 = deliveries without a slot).
	 * @param string[] $states  Only these states; [] for all.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_date( string $date, ?int $slot_id = null, array $states = array() ): array {
		global $wpdb;
		$states = implode( ',', array_values( array_filter( $states, array( DeliveryState::class, 'exists' ) ) ) );
		$slot   = null === $slot_id ? -1 : max( 0, $slot_id );
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT d.* FROM %i d LEFT JOIN %i s ON s.id = d.slot_id WHERE d.delivery_date = %s AND (%d = -1 OR (%d = 0 AND d.slot_id IS NULL) OR d.slot_id = %d) AND (%s = '' OR FIND_IN_SET(d.state, %s) > 0) ORDER BY s.starts IS NULL, s.starts, s.sort, d.slot_id, d.route_seq = 0, d.route_seq, d.id",
				self::table( 'deliveries' ),
				self::table( 'slots' ),
				$date,
				$slot,
				$slot,
				$slot,
				$states,
				$states
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Deliveries by id, in the given order (missing ids left out).
	 *
	 * @param int[] $ids Delivery ids.
	 * @return array<int, array<string, mixed>>
	 */
	public static function many( array $ids ): array {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ), static fn( int $id ): bool => $id > 0 ) ) );
		if ( array() === $ids ) {
			return array();
		}
		$rows  = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', self::table( 'deliveries' ), ...$ids ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Placeholders only.
			ARRAY_A
		);
		$by_id = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$by_id[ (int) $row['id'] ] = $row;
		}
		return array_values( array_filter( array_map( static fn( int $id ): ?array => $by_id[ $id ] ?? null, $ids ) ) );
	}

	/**
	 * Writes a state change if the row is still at $version; returns whether it did.
	 *
	 * @param int                  $id      Delivery id.
	 * @param int                  $version Version the change was made against.
	 * @param array<string, mixed> $fields  Columns from STATE_COLUMNS.
	 */
	public static function write_state( int $id, int $version, array $fields ): bool {
		global $wpdb;
		$fields = array_intersect_key( $fields, array_flip( self::STATE_COLUMNS ) );
		$set    = array();
		$params = array( self::table( 'deliveries' ) );
		foreach ( $fields as $column => $value ) {
			if ( null === $value ) {
				$set[] = $column . ' = NULL';
				continue;
			}
			$set[]    = $column . ( is_int( $value ) ? ' = %d' : ' = %s' );
			$params[] = $value;
		}
		$params[] = Clock::sql( Clock::now() );
		$params[] = $id;
		$params[] = $version;
		$sql      = 'UPDATE %i SET ' . implode( ', ', $set ) . ( array() === $set ? '' : ', ' ) . 'version = version + 1, updated_at = %s WHERE id = %d AND version = %d';
		return 1 === (int) $wpdb->query( $wpdb->prepare( $sql, ...$params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Column names are literals from STATE_COLUMNS; values are placeholders.
	}

	/**
	 * Sets the manual route order of a day's deliveries (route_seq 1, 2, …); not a versioned edit, so a queued
	 * "delivered" made against the version before a reorder still applies.
	 *
	 * @param string $date Y-m-d.
	 * @param int[]  $ids  Delivery ids in route order.
	 * @return int Rows changed.
	 */
	public static function write_route( string $date, array $ids ): int {
		global $wpdb;
		$changed = 0;
		$seq     = 0;
		foreach ( $ids as $id ) {
			++$seq;
			$changed += (int) $wpdb->query( $wpdb->prepare( 'UPDATE %i SET route_seq = %d WHERE id = %d AND delivery_date = %s AND route_seq <> %d', self::table( 'deliveries' ), $seq, $id, $date, $seq ) );
		}
		return $changed;
	}

	/**
	 * Stores the hash of a delivery's bag slip token when it has none.
	 *
	 * @param int    $id   Delivery id.
	 * @param string $hash sha256 hex.
	 */
	public static function write_token_hash( int $id, string $hash ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET token_hash = %s WHERE id = %d AND (token_hash IS NULL OR token_hash <> %s)', self::table( 'deliveries' ), $hash, $id, $hash ) );
	}

	/**
	 * The delivery whose bag slip token hashes to $hash, or null.
	 *
	 * @param string $hash sha256 hex.
	 * @return array<string, mixed>|null
	 */
	public static function by_token_hash( string $hash ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE token_hash = %s LIMIT 1', self::table( 'deliveries' ), $hash ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * The states of every delivery of a cycle.
	 *
	 * @param int $cycle_id Cycle id.
	 * @return string[]
	 */
	public static function cycle_states( int $cycle_id ): array {
		global $wpdb;
		return array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT state FROM %i WHERE cycle_id = %d', self::table( 'deliveries' ), $cycle_id ) ) );
	}

	/**
	 * A cycle's order ids.
	 *
	 * @param int $cycle_id Cycle id.
	 * @return array{order_id: int, extras_order_id: int}|null
	 */
	public static function cycle_orders( int $cycle_id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT order_id, extras_order_id FROM %i WHERE id = %d', self::table( 'cycles' ), $cycle_id ), ARRAY_A );
		if ( ! is_array( $row ) ) {
			return null;
		}
		return array(
			'order_id'        => (int) $row['order_id'],
			'extras_order_id' => (int) $row['extras_order_id'],
		);
	}

	/**
	 * The meals of deliveries: "subscription_id|date" => meal lines, extras last.
	 *
	 * @param array<int, array<string, mixed>> $rows Delivery rows.
	 * @return array<string, array<int, array{meal_id: int, qty: int, source: string, extra: bool}>>
	 */
	public static function meals_for( array $rows ): array {
		global $wpdb;
		if ( array() === $rows ) {
			return array();
		}
		$subs  = array_values( array_unique( array_map( static fn( array $r ): int => (int) $r['subscription_id'], $rows ) ) );
		$dates = array_values( array_unique( array_map( static fn( array $r ): string => (string) $r['delivery_date'], $rows ) ) );
		$found = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT subscription_id, delivery_date, meal_id, qty, source, extra FROM %i WHERE subscription_id IN (' . implode( ',', array_fill( 0, count( $subs ), '%d' ) ) . ') AND delivery_date IN (' . implode( ',', array_fill( 0, count( $dates ), '%s' ) ) . ') ORDER BY extra, id', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Placeholders only.
				self::table( 'selections' ),
				...array_merge( $subs, $dates )
			),
			ARRAY_A
		);
		$meals = array();
		foreach ( is_array( $found ) ? $found : array() as $row ) {
			$meals[ $row['subscription_id'] . '|' . $row['delivery_date'] ][] = array(
				'meal_id' => (int) $row['meal_id'],
				'qty'     => (int) $row['qty'],
				'source'  => (string) $row['source'],
				'extra'   => (bool) (int) $row['extra'],
			);
		}
		return $meals;
	}

	/**
	 * Every delivery slot by id (active or not, so old deliveries keep their label).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function slots(): array {
		global $wpdb;
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY sort, starts, id', self::table( 'slots' ) ), ARRAY_A );
		$slots = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$slots[ (int) $row['id'] ] = $row;
		}
		return $slots;
	}

	/**
	 * Staff notes of subscriptions: id => note.
	 *
	 * @param int[] $ids Subscription ids.
	 * @return array<int, string>
	 */
	public static function staff_notes( array $ids ): array {
		global $wpdb;
		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		if ( array() === $ids ) {
			return array();
		}
		$rows  = $wpdb->get_results(
			$wpdb->prepare( 'SELECT id, staff_note FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', self::table( 'subscriptions' ), ...$ids ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Placeholders only.
			ARRAY_A
		);
		$notes = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$notes[ (int) $row['id'] ] = (string) $row['staff_note'];
		}
		return $notes;
	}

	/**
	 * Ids of deliveries between two dates that carry a flag and are not skipped or cancelled.
	 *
	 * @param string $from First date.
	 * @param string $to   Last date.
	 * @param string $flag A Delivery::FLAGS value.
	 * @return int[]
	 */
	public static function flagged( string $from, string $to, string $flag ): array {
		global $wpdb;
		return array_map(
			'intval',
			(array) $wpdb->get_col(
				$wpdb->prepare( 'SELECT id FROM %i WHERE delivery_date BETWEEN %s AND %s AND FIND_IN_SET(%s, flags) > 0 AND state NOT IN (%s, %s) ORDER BY delivery_date, id LIMIT 200', self::table( 'deliveries' ), $from, $to, $flag, DeliveryState::SKIPPED, DeliveryState::CANCELLED )
			)
		);
	}
}
