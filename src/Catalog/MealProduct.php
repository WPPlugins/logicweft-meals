<?php
/**
 * The meal product type.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Catalog;

use LogicWeft\Meals\Domain\ProductMeta;
use LogicWeft\Meals\Domain\Values;
use WC_Product_Simple;

/**
 * A dish on the weekly menus (`lwmeals_meal`): a simple product whose price is charged only when it is picked as a
 * paid extra. Its allergens, diet labels and the preferences it does not suit are product meta (keys, CSV).
 */
final class MealProduct extends WC_Product_Simple {

	/**
	 * The product type.
	 */
	public function get_type() {
		return ProductMeta::TYPE_MEAL;
	}

	/**
	 * Allergen keys.
	 *
	 * @return string[]
	 */
	public function allergens(): array {
		return Values::keys( (string) $this->get_meta( ProductMeta::ALLERGENS ) );
	}

	/**
	 * Diet label keys.
	 *
	 * @return string[]
	 */
	public function diet_labels(): array {
		return Values::keys( (string) $this->get_meta( ProductMeta::DIET_LABELS ) );
	}

	/**
	 * Preference keys the dish does not suit (D-016).
	 *
	 * @return string[]
	 */
	public function unsuitable_for(): array {
		return Values::keys( (string) $this->get_meta( ProductMeta::UNSUITABLE_FOR ) );
	}
}
