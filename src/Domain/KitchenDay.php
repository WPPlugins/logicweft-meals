<?php
/**
 * One day of the kitchen.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

use InvalidArgumentException;

/**
 * A row of `wp_lwmeals_kitchen_days`: how many meals the kitchen cooks on a business-local day (0 = no limit), how
 * many are taken, and whether the day is closed (a holiday: no deliveries, shown to customers in advance).
 */
final class KitchenDay {

	/**
	 * Creates the day.
	 *
	 * @param LocalDate $date     Day.
	 * @param int       $capacity Meals; 0 = no limit.
	 * @param int       $taken    Meals taken.
	 * @param bool      $closed   Closed.
	 * @param string    $reason   Why it is closed.
	 * @param int       $version  Row version.
	 * @throws InvalidArgumentException When a count is negative.
	 */
	public function __construct(
		public readonly LocalDate $date,
		public readonly int $capacity = 0,
		public readonly int $taken = 0,
		public readonly bool $closed = false,
		public readonly string $reason = '',
		public readonly int $version = 1,
	) {
		if ( $capacity < 0 || $taken < 0 ) {
			throw new InvalidArgumentException( 'Kitchen counts cannot be negative.' );
		}
	}

	/**
	 * Builds the day from a database row.
	 *
	 * @param array<string, mixed> $row Row.
	 * @throws InvalidArgumentException When the row is invalid.
	 */
	public static function from_row( array $row ): self {
		$date = LocalDate::maybe( $row['date_local'] ?? null );
		if ( null === $date ) {
			throw new InvalidArgumentException( 'A kitchen day needs its date.' );
		}
		return new self( $date, (int) ( $row['capacity'] ?? 0 ), (int) ( $row['taken'] ?? 0 ), (bool) ( $row['closed'] ?? false ), (string) ( $row['reason'] ?? '' ), (int) ( $row['version'] ?? 1 ) );
	}

	/**
	 * Meals still free: null for no limit, 0 when closed or full (never negative, even when overbooked on purpose).
	 */
	public function left(): ?int {
		if ( $this->closed ) {
			return 0;
		}
		return 0 === $this->capacity ? null : max( 0, $this->capacity - $this->taken );
	}
}
