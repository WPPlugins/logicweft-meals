<?php
/**
 * Kitchen totals from selection rows.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Production;

use LogicWeft\Meals\Domain\Values;

/**
 * Sums the meals to cook (docs/spec.md "Production rules"): per date and dish, the quantity and, for each food
 * preference, how many of those boxes carry it ("Paneer tikka bowl × 84, of which 6 no nuts"). Preferences never
 * change a dish; they label the box. Frozen totals (the `production` table, written at the cut-off) sit beside the
 * live ones and the difference is the visible adjustment. Pure, so it is unit tested.
 */
final class Totals {

	/**
	 * The preference key of a frozen row that counts every box of the dish.
	 */
	public const ALL = '';

	/**
	 * The meal id of a frozen row that marks a plan's date as frozen (its qty is the plan's meals that day).
	 */
	public const MARKER = 0;

	/**
	 * Live totals from grouped selection rows.
	 *
	 * @param array<int, array{delivery_date: string, plan_id: int|string, meal_id: int|string, preferences: string, qty: int|string}> $rows Rows grouped by date, plan, meal and the box's preferences.
	 * @return array<string, array<int, array<int, array{qty: int, prefs: array<string, int>}>>> date => plan => meal => totals.
	 */
	public static function live( array $rows ): array {
		$out = array();
		foreach ( $rows as $row ) {
			$date = (string) $row['delivery_date'];
			$plan = (int) $row['plan_id'];
			$meal = (int) $row['meal_id'];
			$qty  = (int) $row['qty'];
			if ( $qty <= 0 || $meal <= 0 ) {
				continue;
			}
			$out[ $date ][ $plan ][ $meal ]       ??= array(
				'qty'   => 0,
				'prefs' => array(),
			);
			$out[ $date ][ $plan ][ $meal ]['qty'] += $qty;
			foreach ( Values::keys( (string) $row['preferences'] ) as $key ) {
				$out[ $date ][ $plan ][ $meal ]['prefs'][ $key ] = ( $out[ $date ][ $plan ][ $meal ]['prefs'][ $key ] ?? 0 ) + $qty;
			}
		}
		return $out;
	}

	/**
	 * The rows to freeze for one plan's date: one per dish (preference ALL), one per dish and preference, and the
	 * marker row, so a frozen date with no meals still shows later additions as adjustments.
	 *
	 * @param array<int, array{qty: int, prefs: array<string, int>}> $meals meal => totals for the plan and date.
	 * @return array<int, array{meal_id: int, preference: string, qty: int}>
	 */
	public static function frozen_rows( array $meals ): array {
		$rows  = array();
		$total = 0;
		ksort( $meals );
		foreach ( $meals as $meal => $totals ) {
			$total += $totals['qty'];
			$rows[] = array(
				'meal_id'    => (int) $meal,
				'preference' => self::ALL,
				'qty'        => $totals['qty'],
			);
			ksort( $totals['prefs'] );
			foreach ( $totals['prefs'] as $key => $qty ) {
				$rows[] = array(
					'meal_id'    => (int) $meal,
					'preference' => (string) $key,
					'qty'        => $qty,
				);
			}
		}
		$rows[] = array(
			'meal_id'    => self::MARKER,
			'preference' => self::ALL,
			'qty'        => $total,
		);
		return $rows;
	}

	/**
	 * Frozen rows read back: date => plan => meal => totals (only plans with a marker row are frozen).
	 *
	 * @param array<int, array{delivery_date: string, plan_id: int|string, meal_id: int|string, preference: string, qty: int|string}> $rows Rows of the production table.
	 * @return array<string, array<int, array<int, array{qty: int, prefs: array<string, int>}>>>
	 */
	public static function frozen( array $rows ): array {
		$out = array();
		foreach ( $rows as $row ) {
			$date                    = (string) $row['delivery_date'];
			$plan                    = (int) $row['plan_id'];
			$meal                    = (int) $row['meal_id'];
			$out[ $date ][ $plan ] ??= array();
			if ( self::MARKER === $meal ) {
				continue;
			}
			$out[ $date ][ $plan ][ $meal ] ??= array(
				'qty'   => 0,
				'prefs' => array(),
			);
			if ( self::ALL === (string) $row['preference'] ) {
				$out[ $date ][ $plan ][ $meal ]['qty'] = (int) $row['qty'];
			} else {
				$out[ $date ][ $plan ][ $meal ]['prefs'][ (string) $row['preference'] ] = (int) $row['qty'];
			}
		}
		return $out;
	}

	/**
	 * One day's dishes, live beside frozen: plans without frozen totals add their live quantity and no frozen
	 * quantity; frozen plans add both, so `adjustment` (live − frozen) counts only changes since a cut-off.
	 *
	 * @param array<int, array<int, array{qty: int, prefs: array<string, int>}>> $live   plan => meal => totals.
	 * @param array<int, array<int, array{qty: int, prefs: array<string, int>}>> $frozen plan => meal => totals (frozen plans only).
	 * @return array<int, array{meal_id: int, qty: int, frozen_qty: int|null, adjustment: int, by_preference: array<string, int>, frozen_by_preference: array<string, int>}> Dishes by quantity, most first.
	 */
	public static function day( array $live, array $frozen ): array {
		$dishes = array();
		$plans  = array_unique( array_merge( array_keys( $live ), array_keys( $frozen ) ) );
		foreach ( $plans as $plan ) {
			$is_frozen = array_key_exists( $plan, $frozen );
			$meals     = array_unique( array_merge( array_keys( $live[ $plan ] ?? array() ), array_keys( $frozen[ $plan ] ?? array() ) ) );
			foreach ( $meals as $meal ) {
				$now  = $live[ $plan ][ $meal ] ?? array(
					'qty'   => 0,
					'prefs' => array(),
				);
				$then = $frozen[ $plan ][ $meal ] ?? array(
					'qty'   => 0,
					'prefs' => array(),
				);

				$dishes[ $meal ]       ??= array(
					'meal_id'              => (int) $meal,
					'qty'                  => 0,
					'frozen_qty'           => null,
					'adjustment'           => 0,
					'by_preference'        => array(),
					'frozen_by_preference' => array(),
				);
				$dishes[ $meal ]['qty'] += $now['qty'];
				foreach ( $now['prefs'] as $key => $qty ) {
					$dishes[ $meal ]['by_preference'][ $key ] = ( $dishes[ $meal ]['by_preference'][ $key ] ?? 0 ) + $qty;
				}
				if ( $is_frozen ) {
					$dishes[ $meal ]['frozen_qty']  = ( $dishes[ $meal ]['frozen_qty'] ?? 0 ) + $then['qty'];
					$dishes[ $meal ]['adjustment'] += $now['qty'] - $then['qty'];
					foreach ( $then['prefs'] as $key => $qty ) {
						$dishes[ $meal ]['frozen_by_preference'][ $key ] = ( $dishes[ $meal ]['frozen_by_preference'][ $key ] ?? 0 ) + $qty;
					}
				}
			}
		}
		foreach ( $dishes as &$dish ) {
			ksort( $dish['by_preference'] );
			ksort( $dish['frozen_by_preference'] );
		}
		unset( $dish );
		$dishes = array_values( array_filter( $dishes, static fn( array $d ): bool => $d['qty'] > 0 || ( $d['frozen_qty'] ?? 0 ) > 0 ) );
		usort( $dishes, static fn( array $a, array $b ): int => array( $b['qty'], $a['meal_id'] ) <=> array( $a['qty'], $b['meal_id'] ) );
		return $dishes;
	}
}
