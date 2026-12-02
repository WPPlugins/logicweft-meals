<?php
/**
 * A plan product with its rules.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Subscriptions\Ports;

use LogicWeft\Meals\Domain\PlanRules;

/**
 * What subscriptions need of a plan: its rules, and from its WooCommerce product the name, the price of one cycle
 * (a decimal string), the image, the short description and the diet labels.
 */
final class PlanProduct {

	/**
	 * Creates the plan.
	 *
	 * @param PlanRules $rules       Rules.
	 * @param string    $name        Product name.
	 * @param string    $price       Price of one cycle, a decimal string.
	 * @param int       $image_id    Attachment id, 0 for none.
	 * @param string    $description Short description (HTML).
	 * @param string[]  $diet_labels Diet label keys.
	 */
	public function __construct(
		public readonly PlanRules $rules,
		public readonly string $name,
		public readonly string $price,
		public readonly int $image_id = 0,
		public readonly string $description = '',
		public readonly array $diet_labels = array(),
	) {}

	/**
	 * The plan's product id.
	 */
	public function id(): int {
		return $this->rules->plan_id;
	}
}
