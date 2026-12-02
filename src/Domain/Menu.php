<?php
/**
 * One plan's menu for one week.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

use InvalidArgumentException;

/**
 * A row of `wp_lwmeals_menus`. Customers see only published menus; `week_start` is the business-local first day of
 * the week (setting `week_starts_on`).
 */
final class Menu {

	/**
	 * Creates the menu.
	 *
	 * @param int        $id         Row id (0 before it is saved).
	 * @param int        $plan_id    Plan product id.
	 * @param LocalDate  $week_start First day of the week.
	 * @param MenuStatus $status     Draft or published.
	 * @param int        $version    Row version.
	 * @throws InvalidArgumentException When the plan is missing.
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $plan_id,
		public readonly LocalDate $week_start,
		public readonly MenuStatus $status = MenuStatus::DRAFT,
		public readonly int $version = 1,
	) {
		if ( $plan_id < 1 ) {
			throw new InvalidArgumentException( 'A menu belongs to a plan.' );
		}
	}

	/**
	 * Builds the menu from a database row.
	 *
	 * @param array<string, mixed> $row Row.
	 * @throws InvalidArgumentException When the row is invalid.
	 */
	public static function from_row( array $row ): self {
		$week = LocalDate::maybe( $row['week_start'] ?? null );
		if ( null === $week ) {
			throw new InvalidArgumentException( 'A menu needs its week.' );
		}
		return new self(
			(int) ( $row['id'] ?? 0 ),
			(int) ( $row['plan_id'] ?? 0 ),
			$week,
			MenuStatus::from( (string) ( $row['status'] ?? '' ) ),
			(int) ( $row['version'] ?? 1 ),
		);
	}

	/**
	 * Whether customers can see it.
	 */
	public function is_published(): bool {
		return MenuStatus::PUBLISHED === $this->status;
	}
}
