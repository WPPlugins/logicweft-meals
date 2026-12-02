<?php
/**
 * A meal on a week's menu.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

use InvalidArgumentException;

/**
 * A row of `wp_lwmeals_menu_items`, plus the meal's own `unsuitable_for` preference keys (product data, read with
 * it so the cycle engine can choose defaults without WordPress). `delivery_date` null means any delivery day of the
 * menu's week.
 */
final class MenuItem {

	/**
	 * Creates the item.
	 *
	 * @param int            $menu_id        Menu.
	 * @param int            $meal_id        Meal product id.
	 * @param LocalDate|null $delivery_date  The one day it is offered, or null for every delivery day of the week.
	 * @param bool           $is_default     One of the chef's defaults.
	 * @param int            $default_rank   Order among the defaults (lower first).
	 * @param bool           $extra          Offered as a paid extra.
	 * @param int            $sort           Display order.
	 * @param string[]       $unsuitable_for Preference keys the meal does not suit.
	 * @throws InvalidArgumentException When the meal is missing.
	 */
	public function __construct(
		public readonly int $menu_id,
		public readonly int $meal_id,
		public readonly ?LocalDate $delivery_date = null,
		public readonly bool $is_default = false,
		public readonly int $default_rank = 0,
		public readonly bool $extra = false,
		public readonly int $sort = 0,
		public readonly array $unsuitable_for = array(),
	) {
		if ( $meal_id < 1 ) {
			throw new InvalidArgumentException( 'A menu item needs a meal.' );
		}
	}

	/**
	 * Builds the item from a database row (with `unsuitable_for` as a CSV of keys when joined in).
	 *
	 * @param array<string, mixed> $row Row.
	 * @throws InvalidArgumentException When the row is invalid.
	 */
	public static function from_row( array $row ): self {
		return new self(
			(int) ( $row['menu_id'] ?? 0 ),
			(int) ( $row['meal_id'] ?? 0 ),
			LocalDate::maybe( $row['delivery_date'] ?? null ),
			(bool) ( $row['is_default'] ?? false ),
			(int) ( $row['default_rank'] ?? 0 ),
			(bool) ( $row['extra'] ?? false ),
			(int) ( $row['sort'] ?? 0 ),
			Values::keys( (string) ( $row['unsuitable_for'] ?? '' ) ),
		);
	}

	/**
	 * Whether the item is offered on a delivery date of its week.
	 *
	 * @param LocalDate $date Delivery date.
	 */
	public function offered_on( LocalDate $date ): bool {
		return null === $this->delivery_date || $this->delivery_date->equals( $date );
	}

	/**
	 * Whether the meal suits every one of a subscriber's preferences.
	 *
	 * @param string[] $preferences Preference keys.
	 */
	public function suits( array $preferences ): bool {
		return array() === array_intersect( $this->unsuitable_for, $preferences );
	}
}
