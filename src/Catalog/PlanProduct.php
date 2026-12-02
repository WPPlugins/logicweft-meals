<?php
/**
 * The meal plan product type.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Catalog;

use LogicWeft\Meals\Domain\ProductMeta;
use WC_Product_Simple;

/**
 * A meal plan (`lwmeals_plan`): a simple product whose price is the price of one cycle. Its rules (kind, cycle,
 * delivery days, cut-off, defaults, skips) are a row in `wp_lwmeals_plan_rules` (PlanRulesRepository). One plan is
 * sold at a time per cart, through the plans block (docs/decisions.md D-010).
 */
final class PlanProduct extends WC_Product_Simple {

	/**
	 * The product type.
	 */
	public function get_type() {
		return ProductMeta::TYPE_PLAN;
	}

	/**
	 * Sold one at a time.
	 */
	public function is_sold_individually() {
		return true;
	}
}
