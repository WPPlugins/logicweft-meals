<?php
/**
 * The driver's manual route order.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Deliveries;

use LogicWeft\Meals\DayClose\Days;
use LogicWeft\Meals\Domain\DeliveryState;
use LogicWeft\Meals\Operator\Events;

/**
 * Routes are in manual order in Free (docs/spec.md "Routes"): the driver drags the day's stops into order and it is
 * saved for the day as `route_seq` 1, 2, … (D-020: who delivered, not who is assigned; there is no assignment). Stops
 * left out of the list keep their place after the ordered ones. Saving needs a connection (never queued).
 */
final class RouteOrder {

	/**
	 * The day's stops: every delivery that is going or has gone out, in route order, then by slot.
	 *
	 * @param string $date Y-m-d.
	 * @return array<int, array<string, mixed>>
	 */
	public static function stops( string $date ): array {
		$rows = DeliveryRepository::for_date( $date, null, array( DeliveryState::SCHEDULED, DeliveryState::PACKED, DeliveryState::OUT, DeliveryState::DELIVERED, DeliveryState::FAILED ) );
		usort(
			$rows,
			static function ( array $a, array $b ): int {
				$sa = (int) $a['route_seq'];
				$sb = (int) $b['route_seq'];
				if ( ( 0 === $sa ) !== ( 0 === $sb ) ) {
					return 0 === $sa ? 1 : -1;
				}
				return $sa <=> $sb;
			}
		);
		return $rows;
	}

	/**
	 * Saves the order and returns the stops as they are now.
	 *
	 * @param string $date Y-m-d.
	 * @param int[]  $ids  Delivery ids in order.
	 * @return array<int, array<string, mixed>>
	 * @throws DeliveryError When an id is not a stop of that day.
	 */
	public static function save( string $date, array $ids ): array {
		$ids   = array_values( array_unique( array_map( 'intval', $ids ) ) );
		$stops = array_map( static fn( array $row ): int => (int) $row['id'], self::stops( $date ) );
		if ( array() !== array_diff( $ids, $stops ) ) {
			$error = new DeliveryError( DeliveryError::BAD_ROUTE ); // Its message is a fixed literal and never printed.
			throw $error;
		}
		$order   = array_merge( $ids, array_values( array_diff( $stops, $ids ) ) );
		$changed = Transaction::run(
			static function () use ( $date, $order ): int {
				$changed = DeliveryRepository::write_route( $date, $order );
				if ( $changed > 0 ) {
					Days::audit()->record(
						Days::context(),
						'route_order',
						'route',
						null,
						null,
						array(
							'date'  => $date,
							'order' => $order,
						)
					);
				}
				return $changed;
			}
		);
		if ( $changed > 0 ) {
			Events::record( 'delivery.route', 'route', null, array( 'date' => $date ) );
		}
		return self::stops( $date );
	}
}
