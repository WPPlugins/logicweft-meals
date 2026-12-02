<?php
/**
 * Reads selections for the kitchen and stores frozen totals.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Production;

use LogicWeft\Meals\Domain\DeliveryState;
use LogicWeft\Meals\Install\Schema;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The plugin's own tables; the kitchen needs the totals as they are now. IN lists and optional filters add their placeholders with the values they spread.

/**
 * The live totals come from one grouped query over a date range (docs/spec.md "Performance": one query per day or
 * fewer): the selections of every delivery that is going out (not skipped or cancelled), by date, the cycle's plan,
 * the dish and the box's preference snapshot. Only paid cycles have deliveries, so only paid boxes are counted.
 */
final class ProductionRepository {

	/**
	 * Full table name.
	 *
	 * @param string $table Short name.
	 */
	private static function table( string $table ): string {
		global $wpdb;
		return Schema::table( $wpdb->prefix, $table );
	}

	/**
	 * Selection rows grouped for Totals::live().
	 *
	 * @param string   $from    First date, Y-m-d.
	 * @param string   $to      Last date, Y-m-d.
	 * @param int|null $plan_id Only this plan (the cycle's), or every plan.
	 * @return array<int, array{delivery_date: string, plan_id: string, meal_id: string, preferences: string, qty: string}>
	 */
	public static function live_rows( string $from, string $to, ?int $plan_id = null ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT s.delivery_date, c.plan_id, s.meal_id, d.preferences, SUM(s.qty) AS qty FROM %i s INNER JOIN %i d ON d.subscription_id = s.subscription_id AND d.delivery_date = s.delivery_date INNER JOIN %i c ON c.id = d.cycle_id WHERE s.delivery_date BETWEEN %s AND %s AND d.state NOT IN (%s, %s) AND (%d = 0 OR c.plan_id = %d) GROUP BY s.delivery_date, c.plan_id, s.meal_id, d.preferences',
				self::table( 'selections' ),
				self::table( 'deliveries' ),
				self::table( 'cycles' ),
				$from,
				$to,
				DeliveryState::SKIPPED,
				DeliveryState::CANCELLED,
				(int) $plan_id,
				(int) $plan_id
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Frozen rows of a date range.
	 *
	 * @param string $from First date.
	 * @param string $to   Last date.
	 * @return array<int, array{delivery_date: string, plan_id: string, meal_id: string, preference: string, qty: string, frozen_at: string}>
	 */
	public static function frozen_rows( string $from, string $to ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT delivery_date, plan_id, meal_id, preference, qty, frozen_at FROM %i WHERE delivery_date BETWEEN %s AND %s', self::table( 'production' ), $from, $to ),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Whether a plan's date has frozen totals.
	 *
	 * @param string $date    Y-m-d.
	 * @param int    $plan_id Plan.
	 */
	public static function is_frozen( string $date, int $plan_id ): bool {
		global $wpdb;
		return null !== $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE delivery_date = %s AND plan_id = %d AND meal_id = %d LIMIT 1', self::table( 'production' ), $date, $plan_id, Totals::MARKER ) );
	}

	/**
	 * Replaces a plan's frozen totals for a date (call inside a transaction).
	 *
	 * @param string                                                        $date      Y-m-d.
	 * @param int                                                           $plan_id   Plan.
	 * @param array<int, array{meal_id: int, preference: string, qty: int}> $rows      Rows from Totals::frozen_rows().
	 * @param string                                                        $frozen_at UTC `Y-m-d H:i:s`.
	 */
	public static function replace( string $date, int $plan_id, array $rows, string $frozen_at ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE delivery_date = %s AND plan_id = %d', self::table( 'production' ), $date, $plan_id ) );
		foreach ( $rows as $row ) {
			$wpdb->insert(
				self::table( 'production' ),
				array(
					'delivery_date' => $date,
					'plan_id'       => $plan_id,
					'meal_id'       => $row['meal_id'],
					'preference'    => $row['preference'],
					'qty'           => $row['qty'],
					'frozen_at'     => $frozen_at,
				),
				array( '%s', '%d', '%d', '%s', '%d', '%s' )
			);
		}
	}
}
