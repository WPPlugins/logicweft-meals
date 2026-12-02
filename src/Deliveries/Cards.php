<?php
/**
 * Delivery cards for the Operator App.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Deliveries;

use LogicWeft\Meals\Domain\Address;
use LogicWeft\Meals\Domain\Delivery;
use LogicWeft\Meals\Domain\Values;
use LogicWeft\Meals\Settings\Settings;

/**
 * Builds docs/rest.md's `DeliveryCard` and its packing and route extras from delivery rows, with the meals, slot,
 * customer, address and preference labels in one pass (one query for the meals of all the rows, titles primed).
 */
final class Cards {

	/**
	 * Cards for delivery rows.
	 *
	 * @param array<int, array<string, mixed>> $rows  Delivery rows.
	 * @param bool                             $staff Add the packing and route fields (customer, address, preferences, note, cash).
	 * @return array<int, array<string, mixed>>
	 */
	public static function cards( array $rows, bool $staff = true ): array {
		$meals = DeliveryRepository::meals_for( $rows );
		$slots = DeliveryRepository::slots();
		$notes = $staff ? DeliveryRepository::staff_notes( array_map( static fn( array $r ): int => (int) $r['subscription_id'], $rows ) ) : array();
		$ids   = array();
		foreach ( $meals as $lines ) {
			foreach ( $lines as $line ) {
				$ids[] = $line['meal_id'];
			}
		}
		if ( array() !== $ids && function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( array_values( array_unique( $ids ) ), false, false );
		}
		$labels = $staff ? Settings::preferences() : array();
		return array_map(
			static fn( array $row ): array => self::card( $row, $meals[ $row['subscription_id'] . '|' . $row['delivery_date'] ] ?? array(), $slots, $labels, $notes, $staff ),
			$rows
		);
	}

	/**
	 * One card.
	 *
	 * @param array<string, mixed>                                                   $row    Delivery row.
	 * @param array<int, array{meal_id: int, qty: int, source: string, extra: bool}> $meals  Its meal lines.
	 * @param array<int, array<string, mixed>>                                       $slots  Slots by id.
	 * @param array<string, string>                                                  $labels Preference labels.
	 * @param array<int, string>                                                     $notes  Staff notes by subscription.
	 * @param bool                                                                   $staff  Add the staff fields.
	 * @return array<string, mixed>
	 */
	public static function card( array $row, array $meals, array $slots, array $labels, array $notes, bool $staff ): array {
		$delivery = Delivery::from_row( $row );
		$slot     = null === $delivery->slot_id ? null : ( $slots[ $delivery->slot_id ] ?? null );
		$card     = array(
			'id'          => $delivery->id,
			'date'        => $delivery->delivery_date->to_string(),
			'state'       => $delivery->state,
			'slot'        => null === $slot ? null : self::slot( $slot ),
			'meals'       => array_map(
				static fn( array $line ): array => $line + array( 'name' => self::meal_name( $line['meal_id'] ) ),
				$meals
			),
			'meal_count'  => array_sum( array_map( static fn( array $line ): int => $line['qty'], $meals ) ),
			'cutoff_at'   => null,
			'locked'      => true,
			'skipped'     => 'skipped' === $delivery->state,
			'closed'      => false,
			'flags'       => $delivery->flags,
			'version'     => $delivery->version,
			'route_seq'   => $delivery->route_seq,
			'handled_by'  => $delivery->handled_by,
			'fail_reason' => (string) ( $row['fail_reason'] ?? '' ),
		);
		if ( ! $staff ) {
			return $card;
		}
		$address = $delivery->address;
		return $card + array(
			'subscription_id' => $delivery->subscription_id,
			'customer'        => array(
				'name'  => trim( $address->first_name . ' ' . $address->last_name ),
				'phone' => $address->phone,
			),
			'address'         => $address->to_array() + array( 'lines' => self::lines( $address ) ),
			'maps_query'      => implode( ', ', self::lines( $address ) ),
			'maps_url'        => 'geo:0,0?q=' . rawurlencode( implode( ', ', self::lines( $address ) ) ),
			'phone'           => $address->phone,
			'preferences'     => array_map(
				static fn( string $key ): array => array(
					'key'   => $key,
					'label' => $labels[ $key ] ?? $key,
				),
				$delivery->preferences
			),
			'note'            => (string) ( $notes[ $delivery->subscription_id ] ?? '' ),
			'cash_due'        => null === $delivery->cash_due ? null : Cash::money( Cash::fixed( $delivery->cash_due ) ),
			'cash_collected'  => null === $delivery->cash_collected ? null : Cash::money( Cash::fixed( $delivery->cash_collected ) ),
		);
	}

	/**
	 * The `SlotCard` of docs/rest.md for a slot row (`left` is null: the Operator App shows load, not places left).
	 *
	 * @param array<string, mixed> $slot Slot row.
	 * @return array<string, mixed>
	 */
	public static function slot( array $slot ): array {
		return array(
			'id'       => (int) $slot['id'],
			'label'    => (string) $slot['label'],
			'starts'   => substr( (string) $slot['starts'], 0, 5 ),
			'ends'     => substr( (string) $slot['ends'], 0, 5 ),
			'weekdays' => Values::weekdays( (string) $slot['weekdays'] ),
			'capacity' => (int) $slot['capacity'],
			'left'     => null,
		);
	}

	/**
	 * A meal's name (its product title).
	 *
	 * @param int $meal_id Product id.
	 */
	public static function meal_name( int $meal_id ): string {
		$title = $meal_id > 0 ? get_the_title( $meal_id ) : '';
		/* translators: %d: product id. */
		return '' !== $title ? html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ) : sprintf( __( 'Meal #%d', 'logicweft-meals' ), $meal_id );
	}

	/**
	 * The address as printable lines, without the name and phone.
	 *
	 * @param Address $address Address.
	 * @return string[]
	 */
	public static function lines( Address $address ): array {
		$city = trim( $address->postcode . ' ' . $address->city );
		return array_values( array_filter( array( $address->address_1, $address->address_2, $city, $address->state ), static fn( string $line ): bool => '' !== trim( $line ) ) );
	}
}
