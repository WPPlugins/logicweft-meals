<?php
/**
 * A plan's rules.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

use InvalidArgumentException;

/**
 * A row of `wp_lwmeals_plan_rules`: what a subscriber to the plan product `plan_id` gets each cycle. Immutable and
 * validated, so the cycle engine never sees a plan with no delivery days or no meals.
 */
final class PlanRules {

	public const MAX_MEALS_PER_DELIVERY = 50;
	public const MAX_CUTOFF_DAYS        = 14;

	/**
	 * Creates the rules.
	 *
	 * @param int         $plan_id            Plan product id.
	 * @param PlanKind    $kind               Choose your own, or fixed.
	 * @param CycleLength $cycle_length       Weekly or monthly cycles.
	 * @param int         $meals_per_delivery Meals in each delivery, 1 to MAX_MEALS_PER_DELIVERY.
	 * @param int[]       $delivery_days      ISO weekdays, at least one.
	 * @param CutoffMode  $cutoff_mode        Once a week or before each delivery.
	 * @param int         $cutoff_days        Days before the delivery (or the week's first delivery).
	 * @param string      $cutoff_time        Business-local `H:i` on that day.
	 * @param DefaultRule $default_rule       How gaps are filled at the cut-off.
	 * @param SkipPolicy  $skip_policy        What a skipped delivery is worth.
	 * @param string|null $delivery_value     Value of one delivery as a decimal string; null = cycle price ÷ planned deliveries.
	 * @param bool        $extras             Whether extras are on offer.
	 * @param bool        $active             Whether new customers can subscribe.
	 * @param int         $version            Row version.
	 * @throws InvalidArgumentException When a value is out of range.
	 */
	public function __construct(
		public readonly int $plan_id,
		public readonly PlanKind $kind,
		public readonly CycleLength $cycle_length,
		public readonly int $meals_per_delivery,
		public readonly array $delivery_days,
		public readonly CutoffMode $cutoff_mode = CutoffMode::WEEK,
		public readonly int $cutoff_days = 2,
		public readonly string $cutoff_time = '23:59',
		public readonly DefaultRule $default_rule = DefaultRule::CHEF,
		public readonly SkipPolicy $skip_policy = SkipPolicy::REDUCE,
		public readonly ?string $delivery_value = null,
		public readonly bool $extras = false,
		public readonly bool $active = true,
		public readonly int $version = 1,
	) {
		if ( $plan_id < 1 ) {
			throw new InvalidArgumentException( 'A plan needs its product id.' );
		}
		if ( $meals_per_delivery < 1 || $meals_per_delivery > self::MAX_MEALS_PER_DELIVERY ) {
			throw new InvalidArgumentException( 'Meals per delivery is out of range.' );
		}
		if ( array() === $delivery_days || Values::weekdays( $delivery_days ) !== $delivery_days ) {
			throw new InvalidArgumentException( 'Delivery days must be sorted, unique ISO weekdays, at least one.' );
		}
		if ( $cutoff_days < 0 || $cutoff_days > self::MAX_CUTOFF_DAYS ) {
			throw new InvalidArgumentException( 'Cut-off days are out of range.' );
		}
		if ( ! Values::is_time( $cutoff_time ) ) {
			throw new InvalidArgumentException( 'The cut-off time must be H:i.' );
		}
		if ( null !== $delivery_value && Values::decimal( $delivery_value ) !== $delivery_value ) {
			throw new InvalidArgumentException( 'The delivery value must be a normalised decimal string.' );
		}
	}

	/**
	 * Builds the rules from a database row.
	 *
	 * @param array<string, mixed> $row Row.
	 * @throws InvalidArgumentException When the row is invalid.
	 */
	public static function from_row( array $row ): self {
		return new self(
			(int) ( $row['plan_id'] ?? 0 ),
			PlanKind::from( (string) ( $row['kind'] ?? '' ) ),
			CycleLength::from( (string) ( $row['cycle_length'] ?? '' ) ),
			(int) ( $row['meals_per_delivery'] ?? 0 ),
			Values::weekdays( (string) ( $row['delivery_days'] ?? '' ) ),
			CutoffMode::from( (string) ( $row['cutoff_mode'] ?? '' ) ),
			(int) ( $row['cutoff_days'] ?? 0 ),
			Values::time( $row['cutoff_time'] ?? '' ),
			DefaultRule::from( (string) ( $row['default_rule'] ?? '' ) ),
			SkipPolicy::from( (string) ( $row['skip_policy'] ?? '' ) ),
			Values::maybe_decimal( $row['delivery_value'] ?? null ),
			(bool) ( $row['extras'] ?? false ),
			(bool) ( $row['active'] ?? true ),
			(int) ( $row['version'] ?? 1 ),
		);
	}

	/**
	 * Whether the plan delivers on an ISO weekday.
	 *
	 * @param int $weekday ISO weekday.
	 */
	public function delivers_on( int $weekday ): bool {
		return in_array( $weekday, $this->delivery_days, true );
	}
}
