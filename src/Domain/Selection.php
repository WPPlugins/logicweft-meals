<?php
/**
 * Meals chosen for one delivery.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

use InvalidArgumentException;

/**
 * A row of `wp_lwmeals_selections`: `qty` of one meal for one subscription's delivery date, and where it came from.
 * Extras carry the price they were picked at (a decimal string); included meals carry none.
 */
final class Selection {

	public const MAX_QTY = 50;

	/**
	 * Creates the selection.
	 *
	 * @param int             $subscription_id Subscription.
	 * @param int             $cycle_id        Cycle the date belongs to.
	 * @param LocalDate       $delivery_date   Delivery date.
	 * @param int             $meal_id         Meal product id.
	 * @param int             $qty             How many, 1 to MAX_QTY.
	 * @param SelectionSource $source          Where it came from.
	 * @param bool            $extra           Whether it is a paid extra.
	 * @param string|null     $price           Price of one extra, a decimal string; null for included meals.
	 * @throws InvalidArgumentException When a value is invalid.
	 */
	public function __construct(
		public readonly int $subscription_id,
		public readonly int $cycle_id,
		public readonly LocalDate $delivery_date,
		public readonly int $meal_id,
		public readonly int $qty = 1,
		public readonly SelectionSource $source = SelectionSource::PICKED,
		public readonly bool $extra = false,
		public readonly ?string $price = null,
	) {
		if ( $meal_id < 1 || $qty < 1 || $qty > self::MAX_QTY ) {
			throw new InvalidArgumentException( 'A selection needs a meal and a quantity in range.' );
		}
		if ( ( null !== $price ) !== $extra || ( null !== $price && Values::decimal( $price ) !== $price ) ) {
			throw new InvalidArgumentException( 'Extras, and only extras, carry a normalised decimal price.' );
		}
	}

	/**
	 * Builds the selection from a database row.
	 *
	 * @param array<string, mixed> $row Row.
	 * @throws InvalidArgumentException When the row is invalid.
	 */
	public static function from_row( array $row ): self {
		$date = LocalDate::maybe( $row['delivery_date'] ?? null );
		if ( null === $date ) {
			throw new InvalidArgumentException( 'A selection needs its delivery date.' );
		}
		$extra = (bool) ( $row['extra'] ?? false );
		return new self(
			(int) ( $row['subscription_id'] ?? 0 ),
			(int) ( $row['cycle_id'] ?? 0 ),
			$date,
			(int) ( $row['meal_id'] ?? 0 ),
			(int) ( $row['qty'] ?? 1 ),
			SelectionSource::from( (string) ( $row['source'] ?? '' ) ),
			$extra,
			$extra ? Values::maybe_decimal( $row['price'] ?? null ) : null,
		);
	}
}
