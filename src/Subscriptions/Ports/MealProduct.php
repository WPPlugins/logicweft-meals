<?php
/**
 * A meal product.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Subscriptions\Ports;

/**
 * What the picker and orders need of a meal: name, price (charged only as an extra, a decimal string), image, short
 * description, allergen and diet label keys, and the preference keys it does not suit.
 */
final class MealProduct {

	/**
	 * Creates the meal.
	 *
	 * @param int      $id             Product id.
	 * @param string   $name           Name.
	 * @param string   $price          Price as an extra, a decimal string.
	 * @param int      $image_id       Attachment id, 0 for none.
	 * @param string   $description    Short description (HTML).
	 * @param string[] $allergens      Allergen keys.
	 * @param string[] $diet_labels    Diet label keys.
	 * @param string[] $unsuitable_for Preference keys.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $name,
		public readonly string $price = '0',
		public readonly int $image_id = 0,
		public readonly string $description = '',
		public readonly array $allergens = array(),
		public readonly array $diet_labels = array(),
		public readonly array $unsuitable_for = array(),
	) {}
}
