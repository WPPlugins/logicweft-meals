<?php
/**
 * The slots a customer can choose.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Slots;

use LogicWeft\Meals\Domain\DeliverySlot;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\Zone;

/**
 * Active slots (on a date: those that run on its weekday), through `lwmeals_available_slots`. Used by the coverage
 * check and the cart (Phase 3); places per date are the capacity guard's.
 */
final class AvailableSlots {

	/**
	 * The slots on offer.
	 *
	 * @param Zone|null      $zone The customer's zone.
	 * @param LocalDate|null $date A delivery date, or null for any.
	 * @return DeliverySlot[]
	 */
	public static function for( ?Zone $zone, ?LocalDate $date ): array {
		$slots = ( new SlotRepository() )->active();
		if ( null !== $date ) {
			$slots = array_values( array_filter( $slots, static fn( DeliverySlot $s ): bool => $s->runs_on( $date->weekday() ) ) );
		}
		/**
		 * The delivery slots offered to a customer.
		 *
		 * @since 0.1.0
		 * @param DeliverySlot[] $slots Slots.
		 * @param Zone|null      $zone  The customer's zone.
		 * @param LocalDate|null $date  Delivery date, or null for any.
		 */
		$filtered = apply_filters( 'lwmeals_available_slots', $slots, $zone, $date ); // Hooks::AVAILABLE_SLOTS.
		return array_values( array_filter( (array) $filtered, static fn( $s ): bool => $s instanceof DeliverySlot ) );
	}
}
