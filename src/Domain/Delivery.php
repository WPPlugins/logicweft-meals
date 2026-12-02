<?php
/**
 * One drop to one address on one date.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

use InvalidArgumentException;

/**
 * A row of `wp_lwmeals_deliveries`, written only for a paid cycle of an active subscription. `state` changes only
 * through DeliveryState; `flags` mark what staff must look at; `handled_by` is the user who delivered or failed it;
 * cash amounts are decimal strings, null when the delivery is not paid in cash.
 */
final class Delivery {

	public const FLAG_NO_FIT       = 'no_fit';
	public const FLAG_SLOT_FULL    = 'slot_full';
	public const FLAG_KITCHEN_FULL = 'kitchen_full';
	public const FLAG_ADJUSTED     = 'adjusted';

	public const FLAGS = array( self::FLAG_NO_FIT, self::FLAG_SLOT_FULL, self::FLAG_KITCHEN_FULL, self::FLAG_ADJUSTED );

	/**
	 * Creates the delivery.
	 *
	 * @param int         $id              Row id (0 before it is saved).
	 * @param int         $subscription_id Subscription.
	 * @param int         $cycle_id        Paid cycle.
	 * @param LocalDate   $delivery_date   Date.
	 * @param int|null    $slot_id         Delivery slot.
	 * @param int|null    $zone_id         Delivery zone.
	 * @param Address     $address         Address snapshot.
	 * @param string[]    $preferences     Preference keys snapshot.
	 * @param int         $meals           Meals in the box.
	 * @param string      $state           A DeliveryState value.
	 * @param string[]    $flags           Values from FLAGS.
	 * @param int         $route_seq       Manual route order (0 = not ordered).
	 * @param int|null    $handled_by      User who delivered or failed it.
	 * @param string|null $cash_due        Cash to collect.
	 * @param string|null $cash_collected  Cash collected.
	 * @param int         $version         Row version.
	 * @throws InvalidArgumentException When a value is invalid.
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $subscription_id,
		public readonly int $cycle_id,
		public readonly LocalDate $delivery_date,
		public readonly ?int $slot_id,
		public readonly ?int $zone_id,
		public readonly Address $address,
		public readonly array $preferences,
		public readonly int $meals,
		public readonly string $state = DeliveryState::SCHEDULED,
		public readonly array $flags = array(),
		public readonly int $route_seq = 0,
		public readonly ?int $handled_by = null,
		public readonly ?string $cash_due = null,
		public readonly ?string $cash_collected = null,
		public readonly int $version = 1,
	) {
		if ( ! DeliveryState::exists( $state ) ) {
			throw new InvalidArgumentException( 'Unknown delivery state.' );
		}
		if ( $meals < 0 || $route_seq < 0 ) {
			throw new InvalidArgumentException( 'Meals and route order cannot be negative.' );
		}
		if ( array() !== array_diff( $flags, self::FLAGS ) ) {
			throw new InvalidArgumentException( 'Unknown delivery flag.' );
		}
		foreach ( array( $cash_due, $cash_collected ) as $cash ) {
			if ( null !== $cash && Values::decimal( $cash ) !== $cash ) {
				throw new InvalidArgumentException( 'Cash amounts must be normalised decimal strings.' );
			}
		}
	}

	/**
	 * Builds the delivery from a database row.
	 *
	 * @param array<string, mixed> $row Row.
	 * @throws InvalidArgumentException When the row is invalid.
	 */
	public static function from_row( array $row ): self {
		$date = LocalDate::maybe( $row['delivery_date'] ?? null );
		if ( null === $date ) {
			throw new InvalidArgumentException( 'A delivery needs its date.' );
		}
		return new self(
			(int) ( $row['id'] ?? 0 ),
			(int) ( $row['subscription_id'] ?? 0 ),
			(int) ( $row['cycle_id'] ?? 0 ),
			$date,
			Subscription::maybe_id( $row['slot_id'] ?? null ),
			Subscription::maybe_id( $row['zone_id'] ?? null ),
			Address::from_json( $row['address_json'] ?? null ),
			Values::keys( (string) ( $row['preferences'] ?? '' ) ),
			(int) ( $row['meals'] ?? 0 ),
			(string) ( $row['state'] ?? '' ),
			Values::keys( (string) ( $row['flags'] ?? '' ) ),
			(int) ( $row['route_seq'] ?? 0 ),
			Subscription::maybe_id( $row['handled_by'] ?? null ),
			Values::maybe_decimal( $row['cash_due'] ?? null ),
			Values::maybe_decimal( $row['cash_collected'] ?? null ),
			(int) ( $row['version'] ?? 1 ),
		);
	}

	/**
	 * Whether a flag is set.
	 *
	 * @param string $flag A FLAGS value.
	 */
	public function has_flag( string $flag ): bool {
		return in_array( $flag, $this->flags, true );
	}
}
