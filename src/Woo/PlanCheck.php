<?php
/**
 * The checks on a plan in the cart.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Woo;

use LogicWeft\Meals\Area\Coverage;
use LogicWeft\Meals\Slots\AvailableSlots;
use LogicWeft\Meals\Domain\DeliverySlot;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\Values;
use LogicWeft\Meals\Domain\Zone;
use LogicWeft\Meals\Selections\SlotLoad;
use LogicWeft\Meals\Settings\Settings;
use LogicWeft\Meals\Subscriptions\Engine;
use LogicWeft\Meals\Subscriptions\Schedule;
use LogicWeft\Meals\Subscriptions\ServiceError;

/**
 * What `POST public/cart` checks before the plan goes in the cart, and both checkouts check again
 * (`woocommerce_check_cart_items`, D-011): the plan is active, the postcode is in a zone (and
 * `lwmeals_delivery_covers` agrees), the slot is one of the available slots for that zone and runs on the first
 * delivery's weekday with a place left, the first delivery is a delivery date whose cut-off is still ahead, and the
 * preferences are on the business's list.
 */
final class PlanCheck {

	/**
	 * Checks a plan choice and returns it with its zone.
	 *
	 * @param int       $plan_id     Plan.
	 * @param string    $country     Country.
	 * @param string    $postcode    Postcode.
	 * @param int|null  $slot_id     Slot.
	 * @param LocalDate $start_on    First delivery.
	 * @param string[]  $preferences Preference keys.
	 * @throws ServiceError When refused.
	 */
	public static function check( int $plan_id, string $country, string $postcode, ?int $slot_id, LocalDate $start_on, array $preferences ): PlanLine {
		if ( ! Engine::ready() ) {
			$error = ServiceError::make( 'lwmeals_unavailable', __( 'Meal plans are not available yet.', 'logicweft-meals' ), 503 );
			throw $error;
		}
		$plan = Engine::catalog()->plan( $plan_id );
		if ( null === $plan ) {
			$error = ServiceError::make( 'lwmeals_bad_request', __( 'That meal plan is not available.', 'logicweft-meals' ), 400, array( 'fields' => array( 'plan' ) ) );
			throw $error;
		}
		$zone = self::zone( $country, $postcode );
		if ( null === $zone ) {
			$error = ServiceError::make( 'lwmeals_outside_area', __( 'We do not deliver to that postcode yet.', 'logicweft-meals' ), 400, array( 'fields' => array( 'postcode' ) ) );
			throw $error;
		}
		$schedule = new Schedule();
		if ( ! $schedule->is_delivery_date( $plan->rules, $start_on ) ) {
			$error = ServiceError::make( 'lwmeals_not_delivery_day', __( 'That is not one of the plan\'s delivery days.', 'logicweft-meals' ), 400, array( 'fields' => array( 'start_on' ) ) );
			throw $error;
		}
		if ( ! $schedule->is_open( $plan->rules, $start_on ) ) {
			$error = ServiceError::make( 'lwmeals_past_cutoff', __( 'The first delivery date has passed. Choose another start date.', 'logicweft-meals' ), 409, array( 'fields' => array( 'start_on' ) ) );
			throw $error;
		}
		$slot = null;
		if ( null !== $slot_id ) {
			foreach ( self::slots( $zone, $start_on ) as $candidate ) {
				if ( $candidate->id === $slot_id ) {
					$slot = $candidate;
				}
			}
			if ( null === $slot ) {
				$error = ServiceError::make( 'lwmeals_bad_slot', __( 'Choose one of the delivery times.', 'logicweft-meals' ), 400, array( 'fields' => array( 'slot_id' ) ) );
				throw $error;
			}
			if ( 0 === ( new SlotLoad() )->left( $slot, $start_on ) ) {
				$error = ServiceError::make( 'lwmeals_slot_full', __( 'That delivery time is full on your first day. Choose another time or day.', 'logicweft-meals' ), 409, array( 'fields' => array( 'slot_id' ) ) );
				throw $error;
			}
		} elseif ( (bool) Settings::get( Settings::REQUIRE_SLOT ) && array() !== self::slots( $zone, $start_on ) ) {
			$error = ServiceError::make( 'lwmeals_bad_slot', __( 'Choose a delivery time.', 'logicweft-meals' ), 400, array( 'fields' => array( 'slot_id' ) ) );
			throw $error;
		}
		$keys = Values::keys( $preferences );
		if ( count( $keys ) !== count( $preferences ) || array() !== array_diff( $keys, array_keys( Settings::preferences() ) ) ) {
			$error = ServiceError::make( 'lwmeals_bad_request', __( 'Choose preferences from the list.', 'logicweft-meals' ), 400, array( 'fields' => array( 'preferences' ) ) );
			throw $error;
		}
		return new PlanLine( $plan->id(), $start_on, null === $slot ? null : $slot->id, $zone->id, $keys, strtoupper( $country ), wc_format_postcode( $postcode, strtoupper( $country ) ) );
	}

	/**
	 * The zone covering a destination, after `lwmeals_delivery_covers`; null when not covered.
	 *
	 * @param string $country  Country.
	 * @param string $postcode Postcode.
	 */
	public static function zone( string $country, string $postcode ): ?Zone {
		$found = Coverage::check(
			array(
				'country'  => strtoupper( $country ),
				'state'    => '',
				'postcode' => $postcode,
				'city'     => '',
			)
		); // Applies lwmeals_delivery_covers.
		return true === $found['covered'] && null !== $found['zone'] ? $found['zone'] : null;
	}

	/**
	 * The slots on offer for a zone on a date (active, running that weekday), after `lwmeals_available_slots`.
	 *
	 * @param Zone|null      $zone Zone.
	 * @param LocalDate|null $date Day.
	 * @return DeliverySlot[]
	 */
	public static function slots( ?Zone $zone, ?LocalDate $date ): array {
		return AvailableSlots::for( $zone, $date ); // Applies lwmeals_available_slots.
	}
}
