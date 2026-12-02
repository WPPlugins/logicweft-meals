<?php
/**
 * Product types and meta keys.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

/**
 * Meals and plans are WooCommerce products of their own types (Phase 2 registers them). A meal's allergens, diet
 * labels and the preferences it does not suit are product data, stored as arrays of keys through `WC_Product`
 * CRUD. A plan's rules are a row of `wp_lwmeals_plan_rules`, not meta.
 */
final class ProductMeta {

	public const TYPE_MEAL = 'lwmeals_meal';
	public const TYPE_PLAN = 'lwmeals_plan';

	public const ALLERGENS      = '_lwmeals_allergens';
	public const DIET_LABELS    = '_lwmeals_diet_labels';
	public const UNSUITABLE_FOR = '_lwmeals_unsuitable_for';

	/**
	 * Every meal meta key.
	 *
	 * @return string[]
	 */
	public static function keys(): array {
		return array( self::ALLERGENS, self::DIET_LABELS, self::UNSUITABLE_FOR );
	}
}
