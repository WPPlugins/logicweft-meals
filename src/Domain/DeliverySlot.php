<?php
/**
 * A named delivery window.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

use InvalidArgumentException;

/**
 * A row of `wp_lwmeals_slots`: a window the customer chooses once for the subscription ("Lunch 12:00–13:30"), on
 * ISO weekdays, taking `capacity` deliveries per date (0 = no limit). Times are business-local `H:i`.
 */
final class DeliverySlot {

	/**
	 * Creates the slot.
	 *
	 * @param int    $id       Row id (0 before it is saved).
	 * @param string $label    Name shown to customers.
	 * @param string $starts   Local start, `H:i`.
	 * @param string $ends     Local end, `H:i`, after the start (a window ends on its own day).
	 * @param int[]  $weekdays ISO weekdays it runs on.
	 * @param int    $capacity Deliveries per date; 0 = no limit.
	 * @param bool   $active   Offered to customers.
	 * @param int    $sort     Display order.
	 * @param int    $version  Row version.
	 * @throws InvalidArgumentException When a value is invalid.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $label,
		public readonly string $starts,
		public readonly string $ends,
		public readonly array $weekdays,
		public readonly int $capacity = 0,
		public readonly bool $active = true,
		public readonly int $sort = 0,
		public readonly int $version = 1,
	) {
		if ( '' === trim( $label ) ) {
			throw new InvalidArgumentException( 'A slot needs a name.' );
		}
		if ( ! Values::is_time( $starts ) || ! Values::is_time( $ends ) || strcmp( $ends, $starts ) <= 0 ) {
			throw new InvalidArgumentException( 'A slot ends after it starts, both H:i.' );
		}
		if ( array() === $weekdays || Values::weekdays( $weekdays ) !== $weekdays ) {
			throw new InvalidArgumentException( 'A slot runs on sorted, unique ISO weekdays.' );
		}
		if ( $capacity < 0 ) {
			throw new InvalidArgumentException( 'Capacity cannot be negative.' );
		}
	}

	/**
	 * Builds the slot from a database row.
	 *
	 * @param array<string, mixed> $row Row.
	 * @throws InvalidArgumentException When the row is invalid.
	 */
	public static function from_row( array $row ): self {
		return new self(
			(int) ( $row['id'] ?? 0 ),
			(string) ( $row['label'] ?? '' ),
			Values::time( $row['starts'] ?? '' ),
			Values::time( $row['ends'] ?? '' ),
			Values::weekdays( (string) ( $row['weekdays'] ?? '' ) ),
			(int) ( $row['capacity'] ?? 0 ),
			(bool) ( $row['active'] ?? true ),
			(int) ( $row['sort'] ?? 0 ),
			(int) ( $row['version'] ?? 1 ),
		);
	}

	/**
	 * Whether the slot runs on an ISO weekday.
	 *
	 * @param int $weekday ISO weekday.
	 */
	public function runs_on( int $weekday ): bool {
		return in_array( $weekday, $this->weekdays, true );
	}
}
