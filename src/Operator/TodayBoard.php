<?php
/**
 * The Today screen's data.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Operator;

use LogicWeft\Meals\DayClose\DayCloseRepository;
use LogicWeft\Meals\DayClose\Days;
use LogicWeft\Meals\Deliveries\Cards;
use LogicWeft\Meals\Deliveries\Cash;
use LogicWeft\Meals\Deliveries\DeliveryRepository;
use LogicWeft\Meals\Domain\DeliveryState;
use LogicWeft\Meals\Install\Schema;
use LogicWeft\Meals\Operator\Alerts\AlertList;
use LogicWeft\Meals\Production\ProductionRepository;
use LogicWeft\Meals\Production\Totals;

/**
 * `GET ops/today?date` (docs/rest.md): the day's deliveries by slot and state, the meals to cook, payments due, new
 * and cancelled subscribers, alerts, and whether the day is closed.
 */
final class TodayBoard {

	/**
	 * The response.
	 *
	 * @param string $date Y-m-d.
	 * @return array<string, mixed>
	 */
	public static function build( string $date ): array {
		$slots  = DeliveryRepository::slots();
		$groups = array();
		foreach ( DeliveryRepository::for_date( $date ) as $row ) {
			$state = (string) $row['state'];
			if ( in_array( $state, array( DeliveryState::SKIPPED, DeliveryState::CANCELLED ), true ) ) {
				continue;
			}
			$key              = (int) $row['slot_id'];
			$groups[ $key ] ??= array(
				'slot'       => isset( $slots[ $key ] ) ? Cards::slot( $slots[ $key ] ) : null,
				'deliveries' => array(
					'total'     => 0,
					'scheduled' => 0,
					'packed'    => 0,
					'out'       => 0,
					'delivered' => 0,
					'failed'    => 0,
				),
				'meals'      => 0,
			);
			++$groups[ $key ]['deliveries']['total'];
			if ( isset( $groups[ $key ]['deliveries'][ $state ] ) ) {
				++$groups[ $key ]['deliveries'][ $state ];
			}
			$groups[ $key ]['meals'] += (int) $row['meals'];
		}

		$live          = Totals::live( ProductionRepository::live_rows( $date, $date ) );
		$dishes        = Totals::day( $live[ $date ] ?? array(), array() );
		$due           = DayCloseRepository::outstanding();
		[ $from, $to ] = Days::bounds( $date );

		return array(
			'date'        => $date,
			'timezone'    => wp_timezone_string(),
			'slots'       => array_values( $groups ),
			'meals'       => array(
				'total'  => array_sum( array_map( static fn( array $d ): int => $d['qty'], $dishes ) ),
				'dishes' => array_map(
					static fn( array $d ): array => array(
						'meal_id' => $d['meal_id'],
						'name'    => Cards::meal_name( $d['meal_id'] ),
						'qty'     => $d['qty'],
					),
					$dishes
				),
			),
			'payments'    => array(
				'due'        => $due['count'] - $due['overdue'],
				'overdue'    => $due['overdue'],
				'amount_due' => Cash::money( Cash::fixed( $due['amount'] ) ),
			),
			'subscribers' => SubscriberRepository::counts_between( $from, $to ),
			'alerts'      => AlertList::for_user(),
			'closed'      => Days::business_days()->is_closed( Schema::LIBRARY_KEY, $date ),
		);
	}
}
