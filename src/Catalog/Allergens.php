<?php
/**
 * Allergens on meals.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Catalog;

/**
 * The 14 allergens of EU food law (as Plattivo's `Domain\Menu\Allergen`), stored on a meal as keys in
 * `_lwmeals_allergens`. Product data, not personal data. The list can be changed with `lwmeals_allergens`.
 */
final class Allergens {

	/**
	 * Built-in keys.
	 */
	public const KEYS = array( 'gluten', 'crustaceans', 'eggs', 'fish', 'peanuts', 'soy', 'milk', 'tree_nuts', 'celery', 'mustard', 'sesame', 'sulphites', 'lupin', 'molluscs' );

	/**
	 * Key => translated label.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		$labels = array(
			'gluten'      => __( 'Gluten', 'logicweft-meals' ),
			'crustaceans' => __( 'Crustaceans', 'logicweft-meals' ),
			'eggs'        => __( 'Eggs', 'logicweft-meals' ),
			'fish'        => __( 'Fish', 'logicweft-meals' ),
			'peanuts'     => __( 'Peanuts', 'logicweft-meals' ),
			'soy'         => __( 'Soy', 'logicweft-meals' ),
			'milk'        => __( 'Milk', 'logicweft-meals' ),
			'tree_nuts'   => __( 'Tree nuts', 'logicweft-meals' ),
			'celery'      => __( 'Celery', 'logicweft-meals' ),
			'mustard'     => __( 'Mustard', 'logicweft-meals' ),
			'sesame'      => __( 'Sesame', 'logicweft-meals' ),
			'sulphites'   => __( 'Sulphites', 'logicweft-meals' ),
			'lupin'       => __( 'Lupin', 'logicweft-meals' ),
			'molluscs'    => __( 'Molluscs', 'logicweft-meals' ),
		);
		/**
		 * The allergens a meal can carry, key => label.
		 *
		 * @since 0.1.0
		 * @param array<string, string> $labels Key => label.
		 */
		return Labels::clean( apply_filters( 'lwmeals_allergens', $labels ) ); // Hooks::ALLERGENS.
	}
}
