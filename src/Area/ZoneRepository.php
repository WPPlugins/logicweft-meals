<?php
/**
 * Delivery zones in the database.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Area;

use InvalidArgumentException;
use LogicWeft\Meals\Domain\Zone;
use LogicWeft\Meals\Install\Schema;
use LogicWeft\Meals\Slots\VersionConflict;
use wpdb;

/**
 * Reads and writes `wp_lwmeals_zones` (docs/decisions.md D-015): every column is edited on the Delivery zones
 * screen. Postcode patterns are stored one per line, cleaned by Postcodes::pattern(). Writes check the row version.
 */
final class ZoneRepository {

	/**
	 * Every zone, by sort then id.
	 *
	 * @return Zone[]
	 */
	public function all(): array {
		$db = self::db();
		return self::zones( (array) $db->get_results( $db->prepare( 'SELECT * FROM %i ORDER BY sort, id', self::table() ), ARRAY_A ) );
	}

	/**
	 * Active zones in matching order.
	 *
	 * @return Zone[]
	 */
	public function active(): array {
		$db = self::db();
		return self::zones( (array) $db->get_results( $db->prepare( 'SELECT * FROM %i WHERE active = 1 ORDER BY sort, id', self::table() ), ARRAY_A ) );
	}

	/**
	 * One zone.
	 *
	 * @param int $id Id.
	 */
	public function find( int $id ): ?Zone {
		$db  = self::db();
		$row = $db->get_row( $db->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ), ARRAY_A );
		return is_array( $row ) ? ( self::zones( array( $row ) )[0] ?? null ) : null;
	}

	/**
	 * Saves a new zone.
	 *
	 * @param Zone $zone Zone (id ignored).
	 */
	public function create( Zone $zone ): Zone {
		$db  = self::db();
		$now = current_time( 'mysql', true );
		$db->query(
			$db->prepare(
				'INSERT INTO %i (name, postcodes, fee, min_order, active, sort, version, created_at, updated_at) VALUES (%s, %s, %s, %s, %d, %d, 1, %s, %s)',
				self::table(),
				$zone->name,
				implode( "\n", $zone->postcodes ),
				$zone->fee,
				$zone->min_order,
				$zone->active ? 1 : 0,
				$zone->sort,
				$now,
				$now
			)
		);
		return $this->find( (int) $db->insert_id ) ?? $zone;
	}

	/**
	 * Saves a changed zone when its row is still at $version.
	 *
	 * @param Zone $zone    Zone with the new values.
	 * @param int  $version Version the change was made from.
	 * @throws VersionConflict When someone else changed or deleted it.
	 */
	public function update( Zone $zone, int $version ): Zone {
		$db      = self::db();
		$changed = $db->query(
			$db->prepare(
				'UPDATE %i SET name = %s, postcodes = %s, fee = %s, min_order = %s, active = %d, sort = %d, version = version + 1, updated_at = %s WHERE id = %d AND version = %d',
				self::table(),
				$zone->name,
				implode( "\n", $zone->postcodes ),
				$zone->fee,
				$zone->min_order,
				$zone->active ? 1 : 0,
				$zone->sort,
				current_time( 'mysql', true ),
				$zone->id,
				$version
			)
		);
		$current = $this->find( $zone->id );
		if ( 1 !== $changed || null === $current ) {
			$conflict = new VersionConflict( $current );
			throw $conflict;
		}
		return $current;
	}

	/**
	 * Deletes a zone when its row is still at $version.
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
	 * Subscriptions that still use a zone (not cancelled).
	 *
	 * @param int $id Zone id.
	 */
	public function in_use( int $id ): int {
		$db = self::db();
		return (int) $db->get_var( $db->prepare( 'SELECT COUNT(*) FROM %i WHERE zone_id = %d AND state <> %s', Schema::table( $db->prefix, 'subscriptions' ), $id, 'cancelled' ) );
	}

	/**
	 * Zones from rows; invalid rows are skipped.
	 *
	 * @param array<int, mixed> $rows Rows.
	 * @return Zone[]
	 */
	private static function zones( array $rows ): array {
		$out = array();
		foreach ( $rows as $row ) {
			try {
				$out[] = Zone::from_row( (array) $row );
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
		return Schema::table( self::db()->prefix, 'zones' );
	}

	/**
	 * The database.
	 */
	private static function db(): wpdb {
		global $wpdb;
		return $wpdb;
	}
}
