<?php
/**
 * A skip or a pause.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

use InvalidArgumentException;

/**
 * A row of `wp_lwmeals_holds`: delivery dates a subscription is not taking. A skip is one day (first = last); a
 * pause is a range, both ends inclusive, business-local.
 */
final class Hold {

	/**
	 * Creates the hold.
	 *
	 * @param int       $id              Row id (0 before it is saved).
	 * @param int       $subscription_id Subscription.
	 * @param HoldKind  $kind            Skip or pause.
	 * @param LocalDate $starts_on       First day held.
	 * @param LocalDate $ends_on         Last day held.
	 * @param string    $reason          Optional reason.
	 * @param int|null  $created_by      User who set it.
	 * @throws InvalidArgumentException When the range is wrong for its kind.
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $subscription_id,
		public readonly HoldKind $kind,
		public readonly LocalDate $starts_on,
		public readonly LocalDate $ends_on,
		public readonly string $reason = '',
		public readonly ?int $created_by = null,
	) {
		if ( $ends_on->compare( $starts_on ) < 0 ) {
			throw new InvalidArgumentException( 'A hold cannot end before it starts.' );
		}
		if ( HoldKind::SKIP === $kind && ! $ends_on->equals( $starts_on ) ) {
			throw new InvalidArgumentException( 'A skip holds one day.' );
		}
	}

	/**
	 * Builds the hold from a database row.
	 *
	 * @param array<string, mixed> $row Row.
	 * @throws InvalidArgumentException When the row is invalid.
	 */
	public static function from_row( array $row ): self {
		$starts = LocalDate::maybe( $row['starts_on'] ?? null );
		$ends   = LocalDate::maybe( $row['ends_on'] ?? null );
		if ( null === $starts || null === $ends ) {
			throw new InvalidArgumentException( 'A hold needs its first and last day.' );
		}
		return new self(
			(int) ( $row['id'] ?? 0 ),
			(int) ( $row['subscription_id'] ?? 0 ),
			HoldKind::from( (string) ( $row['kind'] ?? '' ) ),
			$starts,
			$ends,
			(string) ( $row['reason'] ?? '' ),
			Subscription::maybe_id( $row['created_by'] ?? null ),
		);
	}

	/**
	 * Whether the hold covers a day.
	 *
	 * @param LocalDate $date Day.
	 */
	public function covers( LocalDate $date ): bool {
		return $date->between( $this->starts_on, $this->ends_on );
	}
}
