<?php
/**
 * Capacity counters checked against what they count.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Selections;

use LogicWeft\Meals\Billing\DeliveryRepository;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Subscriptions\Engine;
use LogicWeft\Meals\Subscriptions\Schedule;

/**
 * The reconcile job (docs/spec.md "Rules"): recomputes `kitchen_days.taken` from the selections and `slot_load.booked`
 * from the deliveries that keep a place, and writes any drift back with an audit entry. Nightly for the next 28 days,
 * hourly for today and tomorrow. Each day is fixed in its own transaction with its row locked.
 */
final class Reconcile {

	/**
	 * Recounts a range of days. Returns how many counters were repaired.
	 *
	 * @param LocalDate $from First day.
	 * @param LocalDate $to   Last day.
	 */
	public function run( LocalDate $from, LocalDate $to ): int {
		$kitchen = new KitchenDays();
		$fixed   = 0;
		$totals  = ( new SelectionRepository() )->totals( $from, $to );
		foreach ( $kitchen->between( $from, $to ) as $key => $day ) {
			$want = $totals[ $key ] ?? 0;
			if ( $day->taken === $want ) {
				continue;
			}
			$old = Transaction::run( fn(): int => $kitchen->set_taken( $day->date, $want ) );
			if ( $old !== $want ) {
				Audit::record(
					'kitchen_day.reconciled',
					'kitchen_day',
					null,
					array(
						'date'  => $key,
						'taken' => $old,
					),
					array(
						'date'  => $key,
						'taken' => $want,
					),
					'drift'
				);
				++$fixed;
			}
		}
		foreach ( $totals as $key => $meals ) {
			if ( null === $kitchen->find( new LocalDate( $key ) ) && $meals > 0 ) {
				$kitchen->ensure( new LocalDate( $key ) );
				Transaction::run( fn(): int => $kitchen->set_taken( new LocalDate( $key ), $meals ) );
				++$fixed;
			}
		}
		$load   = new SlotLoad();
		$booked = ( new DeliveryRepository() )->slot_totals( $from, $to );
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT slot_id, date_local, booked FROM %i WHERE date_local BETWEEN %s AND %s', Tables::name( 'slot_load' ), $from->to_string(), $to->to_string() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; counter check.
		$seen = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$key          = (int) $row['slot_id'] . '|' . (string) $row['date_local'];
			$seen[ $key ] = true;
			$want         = $booked[ $key ] ?? 0;
			$slot         = Engine::catalog()->slot( (int) $row['slot_id'] );
			if ( (int) $row['booked'] === $want || null === $slot ) {
				continue;
			}
			$date = new LocalDate( (string) $row['date_local'] );
			$old  = Transaction::run( fn(): int => $load->set_booked( $slot, $date, $want ) );
			Audit::record(
				'slot.reconciled',
				'slot_load',
				null,
				array(
					'key'    => $key,
					'booked' => $old,
				),
				array(
					'key'    => $key,
					'booked' => $want,
				),
				'drift'
			);
			++$fixed;
		}
		foreach ( $booked as $key => $count ) {
			[ $slot_id, $date ] = explode( '|', $key );
			$slot               = Engine::catalog()->slot( (int) $slot_id );
			if ( ! isset( $seen[ $key ] ) && null !== $slot && $count > 0 ) {
				Transaction::run( fn(): int => $load->set_booked( $slot, new LocalDate( $date ), $count ) );
				++$fixed;
			}
		}
		return $fixed;
	}

	/**
	 * The nightly range: yesterday to 28 days ahead.
	 */
	public function nightly(): int {
		$today = Schedule::today();
		return $this->run( $today->add_days( -1 ), $today->add_days( 28 ) );
	}

	/**
	 * The hourly range: today and tomorrow.
	 */
	public function hourly(): int {
		$today = Schedule::today();
		return $this->run( $today, $today->add_days( 1 ) );
	}
}
