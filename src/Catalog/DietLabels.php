<?php
/**
 * Diet labels on meals.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Catalog;

/**
 * Diet labels (Plattivo's `Domain\Menu\Dietary`, with keto), stored on a meal as keys in `_lwmeals_diet_labels`.
 * Customers filter the menu by them. The list can be changed with `lwmeals_diet_labels`.
 */
final class DietLabels {

	/**
	 * Built-in keys.
	 */
	public const KEYS = array( 'veg', 'nonveg', 'egg', 'vegan', 'jain', 'gluten_free', 'keto' );

	/**
	 * Key => translated label.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		$labels = array(
			'veg'         => __( 'Vegetarian', 'logicweft-meals' ),
			'nonveg'      => __( 'Non-vegetarian', 'logicweft-meals' ),
			'egg'         => __( 'Contains egg', 'logicweft-meals' ),
			'vegan'       => __( 'Vegan', 'logicweft-meals' ),
			'jain'        => __( 'Jain', 'logicweft-meals' ),
			'gluten_free' => __( 'Gluten-free', 'logicweft-meals' ),
			'keto'        => __( 'Keto', 'logicweft-meals' ),
		);
		/**
		 * The diet labels a meal can carry, key => label.
		 *
		 * @since 0.1.0
		 * @param array<string, string> $labels Key => label.
		 */
		return Labels::clean( apply_filters( 'lwmeals_diet_labels', $labels ) ); // Hooks::DIET_LABELS.
	}
}
