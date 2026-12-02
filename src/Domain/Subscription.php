<?php
/**
 * One customer on one plan.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

use InvalidArgumentException;

/**
 * A row of `wp_lwmeals_subscriptions`. `state` changes only through SubscriptionState (Phase 3's services);
 * `preferences` are keys from the business's preference list (plain choices, no health data); `credit` is a decimal
 * string. Immutable: a change makes a new object with the next version.
 */
final class Subscription {

	/**
	 * Creates the subscription.
	 *
	 * @param int            $id               Row id (0 before it is saved).
	 * @param int            $customer_id      WordPress user id.
	 * @param int            $plan_id          Plan product id.
	 * @param string         $state            A SubscriptionState value.
	 * @param int|null       $slot_id          Delivery slot.
	 * @param int|null       $zone_id          Delivery zone.
	 * @param Address        $address          Delivery address.
	 * @param string[]       $preferences      Preference keys.
	 * @param LocalDate      $started_on       First delivery.
	 * @param LocalDate|null $next_cycle_on    First day of the next cycle.
	 * @param int|null       $current_cycle_id Current cycle.
	 * @param LocalDate|null $paused_from      First paused day.
	 * @param LocalDate|null $paused_until     Last paused day.
	 * @param int|null       $pending_plan_id  Plan from the next cycle.
	 * @param string         $credit           Credit, a decimal string.
	 * @param string         $cancel_reason    Cancellation reason key, or "".
	 * @param int            $version          Row version.
	 * @throws InvalidArgumentException When a value is invalid.
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $customer_id,
		public readonly int $plan_id,
		public readonly string $state,
		public readonly ?int $slot_id,
		public readonly ?int $zone_id,
		public readonly Address $address,
		public readonly array $preferences,
		public readonly LocalDate $started_on,
		public readonly ?LocalDate $next_cycle_on = null,
		public readonly ?int $current_cycle_id = null,
		public readonly ?LocalDate $paused_from = null,
		public readonly ?LocalDate $paused_until = null,
		public readonly ?int $pending_plan_id = null,
		public readonly string $credit = '0',
		public readonly string $cancel_reason = '',
		public readonly int $version = 1,
	) {
		if ( ! SubscriptionState::exists( $state ) ) {
			throw new InvalidArgumentException( 'Unknown subscription state.' );
		}
		if ( $customer_id < 1 || $plan_id < 1 ) {
			throw new InvalidArgumentException( 'A subscription needs a customer and a plan.' );
		}
		if ( Values::keys( $preferences ) !== $preferences ) {
			throw new InvalidArgumentException( 'Preferences must be unique keys.' );
		}
		if ( Values::decimal( $credit ) !== $credit ) {
			throw new InvalidArgumentException( 'Credit must be a normalised decimal string.' );
		}
		if ( ( null === $paused_from ) !== ( null === $paused_until ) || ( null !== $paused_from && null !== $paused_until && $paused_until->compare( $paused_from ) < 0 ) ) {
			throw new InvalidArgumentException( 'A pause needs a first and a last day, in order.' );
		}
	}

	/**
	 * Builds the subscription from a database row.
	 *
	 * @param array<string, mixed> $row Row.
	 * @throws InvalidArgumentException When the row is invalid.
	 */
	public static function from_row( array $row ): self {
		$started = LocalDate::maybe( $row['started_on'] ?? null );
		if ( null === $started ) {
			throw new InvalidArgumentException( 'A subscription needs its first delivery date.' );
		}
		return new self(
			(int) ( $row['id'] ?? 0 ),
			(int) ( $row['customer_id'] ?? 0 ),
			(int) ( $row['plan_id'] ?? 0 ),
			(string) ( $row['state'] ?? '' ),
			self::maybe_id( $row['slot_id'] ?? null ),
			self::maybe_id( $row['zone_id'] ?? null ),
			Address::from_json( $row['address_json'] ?? null ),
			Values::keys( (string) ( $row['preferences'] ?? '' ) ),
			$started,
			LocalDate::maybe( $row['next_cycle_on'] ?? null ),
			self::maybe_id( $row['current_cycle_id'] ?? null ),
			LocalDate::maybe( $row['paused_from'] ?? null ),
			LocalDate::maybe( $row['paused_until'] ?? null ),
			self::maybe_id( $row['pending_plan_id'] ?? null ),
			Values::decimal( (string) ( $row['credit'] ?? '0' ) ),
			(string) ( $row['cancel_reason'] ?? '' ),
			(int) ( $row['version'] ?? 1 ),
		);
	}

	/**
	 * Whether this subscription may have deliveries (only `active`).
	 */
	public function is_live(): bool {
		return SubscriptionState::ACTIVE === $this->state;
	}

	/**
	 * Whether a day falls inside the subscription's pause.
	 *
	 * @param LocalDate $date Day.
	 */
	public function is_paused_on( LocalDate $date ): bool {
		return null !== $this->paused_from && null !== $this->paused_until && $date->between( $this->paused_from, $this->paused_until );
	}

	/**
	 * A positive id, or null for NULL and 0.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function maybe_id( $value ): ?int {
		$id = is_numeric( $value ) ? (int) $value : 0;
		return $id > 0 ? $id : null;
	}
}
