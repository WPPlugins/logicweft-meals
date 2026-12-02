<?php
/**
 * The Production screen's data.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Production;

use LogicWeft\Meals\DayClose\Days;
use LogicWeft\Meals\Deliveries\Cards;
use LogicWeft\Meals\Settings\Settings;

/**
 * `GET ops/production?date` or `?week` (docs/rest.md): per day, the dishes with the live quantity, the frozen one,
 * the adjustment since the cut-off and the split by preference; the prep sheet prints the same data.
 */
final class ProductionView {

	/**
	 * The days a request covers: one date, or the week (from `week_starts_on`) a date is in.
	 *
	 * @param string $date Y-m-d.
	 * @param bool   $week The whole week.
	 * @return array{0: string, 1: string}
	 */
	public static function range( string $date, bool $week ): array {
		if ( ! $week ) {
			return array( $date, $date );
		}
		$starts = max( 1, min( 7, (int) Settings::get( Settings::WEEK_STARTS_ON ) ) );
		$from   = ( new \LogicWeft\Meals\Domain\LocalDate( $date ) )->week_start( $starts )->to_string();
		return array( $from, Days::shift( $from, 6 ) );
	}

	/**
	 * The response.
	 *
	 * @param string $from First date.
	 * @param string $to   Last date.
	 * @return array<string, mixed>
	 */
	public static function build( string $from, string $to ): array {
		$live_rows   = ProductionRepository::live_rows( $from, $to );
		$frozen_rows = ProductionRepository::frozen_rows( $from, $to );
		$live        = Totals::live( $live_rows );
		$frozen      = Totals::frozen( $frozen_rows );
		$labels      = Settings::preferences();
		$frozen_at   = null;
		foreach ( $frozen_rows as $row ) {
			$frozen_at = null === $frozen_at || (string) $row['frozen_at'] > $frozen_at ? (string) $row['frozen_at'] : $frozen_at;
		}
		$days = array();
		for ( $date = $from; $date <= $to; $date = Days::shift( $date, 1 ) ) {
			$dishes = Totals::day( $live[ $date ] ?? array(), $frozen[ $date ] ?? array() );
			$days[] = array(
				'date'   => $date,
				'frozen' => array() !== ( $frozen[ $date ] ?? array() ),
				'total'  => array_sum( array_map( static fn( array $d ): int => $d['qty'], $dishes ) ),
				'dishes' => array_map( static fn( array $dish ): array => self::dish( $dish, $labels ), $dishes ),
			);
		}
		return array(
			'from'      => $from,
			'to'        => $to,
			'timezone'  => wp_timezone_string(),
			'frozen_at' => null === $frozen_at ? null : self::iso( $frozen_at ),
			'days'      => $days,
			'totals'    => self::week_totals( $days ),
		);
	}

	/**
	 * One dish for the response.
	 *
	 * @param array{meal_id: int, qty: int, frozen_qty: int|null, adjustment: int, by_preference: array<string, int>, frozen_by_preference: array<string, int>} $dish   Dish.
	 * @param array<string, string>                                                                                                                             $labels Preference labels.
	 * @return array<string, mixed>
	 */
	private static function dish( array $dish, array $labels ): array {
		$prefs = array();
		foreach ( $dish['by_preference'] as $key => $qty ) {
			$prefs[] = array(
				'key'        => (string) $key,
				'label'      => $labels[ $key ] ?? (string) $key,
				'qty'        => $qty,
				'frozen_qty' => null === $dish['frozen_qty'] ? null : (int) ( $dish['frozen_by_preference'][ $key ] ?? 0 ),
			);
		}
		return array(
			'meal_id'       => $dish['meal_id'],
			'name'          => Cards::meal_name( $dish['meal_id'] ),
			'qty'           => $dish['qty'],
			'frozen_qty'    => $dish['frozen_qty'],
			'adjustment'    => $dish['adjustment'],
			'by_preference' => $prefs,
		);
	}

	/**
	 * Dishes summed over the range (the week view's first table).
	 *
	 * @param array<int, array<string, mixed>> $days Days.
	 * @return array<int, array{meal_id: int, name: string, qty: int, adjustment: int}>
	 */
	private static function week_totals( array $days ): array {
		$sum = array();
		foreach ( $days as $day ) {
			foreach ( $day['dishes'] as $dish ) {
				$id                        = (int) $dish['meal_id'];
				$sum[ $id ]              ??= array(
					'meal_id'    => $id,
					'name'       => (string) $dish['name'],
					'qty'        => 0,
					'adjustment' => 0,
				);
				$sum[ $id ]['qty']        += (int) $dish['qty'];
				$sum[ $id ]['adjustment'] += (int) $dish['adjustment'];
			}
		}
		$sum = array_values( $sum );
		usort( $sum, static fn( array $a, array $b ): int => array( $b['qty'], $a['meal_id'] ) <=> array( $a['qty'], $b['meal_id'] ) );
		return $sum;
	}

	/**
	 * A stored UTC time as ISO 8601 in the site's offset.
	 *
	 * @param string $utc `Y-m-d H:i:s`.
	 */
	public static function iso( string $utc ): string {
		return ( new \DateTimeImmutable( $utc, new \DateTimeZone( 'UTC' ) ) )->setTimezone( wp_timezone() )->format( DATE_ATOM );
	}
}
