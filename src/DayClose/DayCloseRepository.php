<?php
/**
 * The rows a day close reads.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\DayClose;

use LogicWeft\Meals\Domain\CycleState;
use LogicWeft\Meals\Domain\Values;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables; a day close reads them as they are now.

/**
 * Deliveries of a day and cycle payments, for the day close sources (controllers and sources never touch $wpdb).
 */
final class DayCloseRepository {

	/**
	 * A day's deliveries with the columns the close needs.
	 *
	 * @param string $date Y-m-d.
	 * @return array<int, array{id: int, state: string, handled_by: int|null, cash_due: string|null, cash_collected: string|null, slot_id: int|null}>
	 */
	public static function deliveries( string $date ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT id, state, handled_by, cash_due, cash_collected, slot_id FROM %i WHERE delivery_date = %s ORDER BY id', Days::table( 'deliveries' ), $date ),
			ARRAY_A
		);
		return array_map(
			static fn( array $row ): array => array(
				'id'             => (int) $row['id'],
				'state'          => (string) $row['state'],
				'handled_by'     => null === $row['handled_by'] ? null : (int) $row['handled_by'],
				'cash_due'       => Values::maybe_decimal( $row['cash_due'] ),
				'cash_collected' => Values::maybe_decimal( $row['cash_collected'] ),
				'slot_id'        => null === $row['slot_id'] ? null : (int) $row['slot_id'],
			),
			is_array( $rows ) ? $rows : array()
		);
	}

	/**
	 * Cycles paid during a day (by `paid_at`, UTC bounds of the business day).
	 *
	 * @param string $date Y-m-d.
	 * @return array{count: int, amount: string}
	 */
	public static function paid( string $date ): array {
		global $wpdb;
		[ $from, $to ] = Days::bounds( $date );
		$row           = $wpdb->get_row(
			$wpdb->prepare( 'SELECT COUNT(*) AS n, COALESCE(SUM(amount), 0) AS amount FROM %i WHERE paid_at >= %s AND paid_at < %s', Days::table( 'cycles' ), $from, $to ),
			ARRAY_A
		);
		return array(
			'count'  => (int) ( $row['n'] ?? 0 ),
			'amount' => (string) ( $row['amount'] ?? '0' ),
		);
	}

	/**
	 * Cycles waiting for payment now, and how many of them are overdue.
	 *
	 * @return array{count: int, amount: string, overdue: int}
	 */
	public static function outstanding(): array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT COUNT(*) AS n, COALESCE(SUM(amount), 0) AS amount, SUM(state = %s) AS overdue FROM %i WHERE state IN (%s, %s)', CycleState::OVERDUE, Days::table( 'cycles' ), CycleState::AWAITING_PAYMENT, CycleState::OVERDUE ),
			ARRAY_A
		);
		return array(
			'count'   => (int) ( $row['n'] ?? 0 ),
			'amount'  => (string) ( $row['amount'] ?? '0' ),
			'overdue' => (int) ( $row['overdue'] ?? 0 ),
		);
	}
}
