<?php
/**
 * Menus and menu items in the database.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Menus;

use InvalidArgumentException;
use LogicWeft\Meals\Catalog\MealCards;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\Menu;
use LogicWeft\Meals\Domain\MenuItem;
use LogicWeft\Meals\Domain\MenuStatus;
use LogicWeft\Meals\Install\Schema;
use LogicWeft\Meals\Slots\VersionConflict;
use RuntimeException;
use Throwable;
use ValueError;
use wpdb;

/**
 * Reads and writes `wp_lwmeals_menus` (one per plan per week) and `wp_lwmeals_menu_items`. Replacing a week's items
 * bumps the menu's version and swaps the rows in one transaction, so a reader never sees half a menu. Items carry
 * their meal's `unsuitable_for` keys from product meta (D-016).
 */
final class MenuRepository {

	/**
	 * Most items on one week's menu.
	 */
	public const MAX_ITEMS = 200;

	/**
	 * A menu row by id: the Menu and its publishing details.
	 *
	 * @param int $id Menu id.
	 * @return array{menu: Menu, published_at: ?string, published_by: ?int}|null
	 */
	public function find( int $id ): ?array {
		$db  = self::db();
		$row = $db->get_row( $db->prepare( 'SELECT * FROM %i WHERE id = %d', self::table( 'menus' ), $id ), ARRAY_A );
		return is_array( $row ) ? self::row( $row ) : null;
	}

	/**
	 * A plan's menu for a week.
	 *
	 * @param int       $plan_id    Plan.
	 * @param LocalDate $week_start First day of the week.
	 * @return array{menu: Menu, published_at: ?string, published_by: ?int}|null
	 */
	public function for_week( int $plan_id, LocalDate $week_start ): ?array {
		return $this->weeks( $plan_id, $week_start, $week_start )[ $week_start->value ] ?? null;
	}

	/**
	 * A plan's menus whose week starts between two dates, keyed by week start.
	 *
	 * @param int       $plan_id        Plan.
	 * @param LocalDate $from           First week start.
	 * @param LocalDate $to             Last week start.
	 * @param bool      $published_only Only published menus.
	 * @return array<string, array{menu: Menu, published_at: ?string, published_by: ?int}>
	 */
	public function weeks( int $plan_id, LocalDate $from, LocalDate $to, bool $published_only = false ): array {
		$db   = self::db();
		$rows = (array) $db->get_results(
			$published_only
				? $db->prepare( 'SELECT * FROM %i WHERE plan_id = %d AND week_start BETWEEN %s AND %s AND status = %s ORDER BY week_start', self::table( 'menus' ), $plan_id, $from->value, $to->value, MenuStatus::PUBLISHED->value )
				: $db->prepare( 'SELECT * FROM %i WHERE plan_id = %d AND week_start BETWEEN %s AND %s ORDER BY week_start', self::table( 'menus' ), $plan_id, $from->value, $to->value ),
			ARRAY_A
		);
		$out  = array();
		foreach ( $rows as $row ) {
			$menu = self::row( (array) $row );
			if ( null !== $menu ) {
				$out[ $menu['menu']->week_start->value ] = $menu;
			}
		}
		return $out;
	}

	/**
	 * Creates a draft menu; null when the plan already has one for that week.
	 *
	 * @param int       $plan_id    Plan.
	 * @param LocalDate $week_start First day of the week.
	 * @return array{menu: Menu, published_at: ?string, published_by: ?int}|null
	 */
	public function create( int $plan_id, LocalDate $week_start ): ?array {
		$db       = self::db();
		$now      = current_time( 'mysql', true );
		$inserted = $db->query(
			$db->prepare(
				'INSERT IGNORE INTO %i (plan_id, week_start, status, version, created_at, updated_at) VALUES (%d, %s, %s, 1, %s, %s)',
				self::table( 'menus' ),
				$plan_id,
				$week_start->value,
				MenuStatus::DRAFT->value,
				$now,
				$now
			)
		);
		return 1 === $inserted ? $this->for_week( $plan_id, $week_start ) : null;
	}

	/**
	 * The items of a menu, in display order.
	 *
	 * @param int $menu_id Menu.
	 * @return MenuItem[]
	 */
	public function items( int $menu_id ): array {
		return $this->items_of( array( $menu_id ) )[ $menu_id ] ?? array();
	}

	/**
	 * The items of several menus, keyed by menu id.
	 *
	 * @param int[] $menu_ids Menus.
	 * @return array<int, MenuItem[]>
	 */
	public function items_of( array $menu_ids ): array {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $menu_ids ), static fn( int $id ): bool => $id > 0 ) ) );
		if ( array() === $ids ) {
			return array();
		}
		$db      = self::db();
		$rows    = (array) $db->get_results(
			$db->prepare( 'SELECT * FROM %i WHERE menu_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') ORDER BY menu_id, sort, id', self::table( 'menu_items' ), ...$ids ),
			ARRAY_A
		);
		$out     = array();
		$unsuits = array();
		foreach ( $rows as $row ) {
			$row  = (array) $row;
			$meal = (int) ( $row['meal_id'] ?? 0 );
			if ( ! isset( $unsuits[ $meal ] ) ) {
				$unsuits[ $meal ] = implode( ',', MealCards::unsuitable_for( $meal ) );
			}
			$row['unsuitable_for'] = $unsuits[ $meal ];
			try {
				$item                    = MenuItem::from_row( $row );
				$out[ $item->menu_id ][] = $item;
			} catch ( InvalidArgumentException ) {
				continue;
			}
		}
		return $out;
	}

	/**
	 * Replaces a menu's items when it is still at $version.
	 *
	 * @param int        $menu_id Menu.
	 * @param int        $version Version the change was made from.
	 * @param MenuItem[] $items   New items (their menu_id is ignored).
	 * @return Menu The menu at its new version.
	 * @throws VersionConflict When someone else changed it.
	 * @throws RuntimeException When the database refuses a write.
	 * @throws Throwable What a write threw, after the rollback.
	 */
	public function replace_items( int $menu_id, int $version, array $items ): Menu {
		$db = self::db();
		$db->query( 'START TRANSACTION' );
		try {
			$bumped = $db->query( $db->prepare( 'UPDATE %i SET version = version + 1, updated_at = %s WHERE id = %d AND version = %d', self::table( 'menus' ), current_time( 'mysql', true ), $menu_id, $version ) );
			if ( 1 !== $bumped ) {
				throw new VersionConflict( null );
			}
			if ( false === $db->query( $db->prepare( 'DELETE FROM %i WHERE menu_id = %d', self::table( 'menu_items' ), $menu_id ) ) ) {
				throw new RuntimeException( 'Menu items not deleted.' );
			}
			$now = current_time( 'mysql', true );
			foreach ( array_slice( $items, 0, self::MAX_ITEMS ) as $item ) {
				$ok = $db->query(
					$db->prepare(
						'INSERT INTO %i (menu_id, meal_id, delivery_date, is_default, default_rank, extra, sort, created_at) VALUES (%d, %d, NULLIF(%s, \'\'), %d, %d, %d, %d, %s)',
						self::table( 'menu_items' ),
						$menu_id,
						$item->meal_id,
						null === $item->delivery_date ? '' : $item->delivery_date->value,
						$item->is_default ? 1 : 0,
						max( 0, $item->default_rank ),
						$item->extra ? 1 : 0,
						max( 0, $item->sort ),
						$now
					)
				);
				if ( 1 !== $ok ) {
					throw new RuntimeException( 'Menu item not saved.' );
				}
			}
			$db->query( 'COMMIT' );
		} catch ( Throwable $e ) {
			$db->query( 'ROLLBACK' );
			wp_cache_flush();
			if ( $e instanceof VersionConflict ) {
				$conflict = new VersionConflict( $this->find( $menu_id )['menu'] ?? null );
				throw $conflict;
			}
			throw $e;
		}
		$menu = $this->find( $menu_id );
		if ( null === $menu ) {
			$gone = new VersionConflict( null );
			throw $gone;
		}
		return $menu['menu'];
	}

	/**
	 * Publishes a menu (again) when it is still at $version.
	 *
	 * @param int $menu_id Menu.
	 * @param int $version Version the change was made from.
	 * @param int $user_id Who published it.
	 * @return array{menu: Menu, published_at: ?string, published_by: ?int}
	 * @throws VersionConflict When someone else changed it.
	 */
	public function publish( int $menu_id, int $version, int $user_id ): array {
		$db      = self::db();
		$done    = $db->query(
			$db->prepare(
				'UPDATE %i SET status = %s, published_at = %s, published_by = NULLIF(%d, 0), version = version + 1, updated_at = %s WHERE id = %d AND version = %d',
				self::table( 'menus' ),
				MenuStatus::PUBLISHED->value,
				current_time( 'mysql', true ),
				$user_id,
				current_time( 'mysql', true ),
				$menu_id,
				$version
			)
		);
		$current = $this->find( $menu_id );
		if ( 1 !== $done || null === $current ) {
			$conflict = new VersionConflict( $current['menu'] ?? null );
			throw $conflict;
		}
		return $current;
	}

	/**
	 * A menu row as a Menu with its publishing details; null when invalid.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array{menu: Menu, published_at: ?string, published_by: ?int}|null
	 */
	private static function row( array $row ): ?array {
		try {
			$menu = Menu::from_row( $row );
		} catch ( InvalidArgumentException | ValueError ) {
			return null;
		}
		$at = isset( $row['published_at'] ) && is_string( $row['published_at'] ) && ! str_starts_with( $row['published_at'], '0000' ) ? $row['published_at'] : null;
		$by = isset( $row['published_by'] ) && (int) $row['published_by'] > 0 ? (int) $row['published_by'] : null;
		return array(
			'menu'         => $menu,
			'published_at' => $at,
			'published_by' => $by,
		);
	}

	/**
	 * A table name.
	 *
	 * @param string $name Short name.
	 */
	private static function table( string $name ): string {
		return Schema::table( self::db()->prefix, $name );
	}

	/**
	 * The database.
	 */
	private static function db(): wpdb {
		global $wpdb;
		return $wpdb;
	}
}
