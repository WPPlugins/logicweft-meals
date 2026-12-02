<?php
/**
 * What subscriptions read from the catalog, menus, zones and slots.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Subscriptions\Ports;

use LogicWeft\Meals\Domain\DeliverySlot;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\Menu;
use LogicWeft\Meals\Domain\MenuItem;
use LogicWeft\Meals\Domain\Zone;

/**
 * The plans, meals, published menus, delivery zones and slots that subscriptions, checkout and billing read. The
 * screens that edit them are elsewhere (plan editor, menu planner, zones and slots); this interface is only what
 * subscriptions need, so its implementation can change without touching them. TableCatalog reads the plugin's
 * tables and WooCommerce products.
 */
interface Catalog {

	/**
	 * An active plan with its rules, or null.
	 *
	 * @param int $plan_id Plan product id.
	 */
	public function plan( int $plan_id ): ?PlanProduct;

	/**
	 * Every active, published plan, in menu order.
	 *
	 * @return PlanProduct[]
	 */
	public function plans(): array;

	/**
	 * A meal product, or null.
	 *
	 * @param int $meal_id Product id.
	 */
	public function meal( int $meal_id ): ?MealProduct;

	/**
	 * A plan's menu for the week that starts on a day, published or not, or null.
	 *
	 * @param int       $plan_id    Plan.
	 * @param LocalDate $week_start First day of the week.
	 */
	public function menu( int $plan_id, LocalDate $week_start ): ?Menu;

	/**
	 * A menu's items, in order, each with the preferences its meal does not suit.
	 *
	 * @param Menu $menu Menu.
	 * @return MenuItem[]
	 */
	public function menu_items( Menu $menu ): array;

	/**
	 * The first active zone (in order) whose postcodes cover a destination, or null.
	 *
	 * @param string $country  Country code.
	 * @param string $postcode Postcode.
	 */
	public function zone_for( string $country, string $postcode ): ?Zone;

	/**
	 * A zone by id (active or not), or null.
	 *
	 * @param int $zone_id Zone.
	 */
	public function zone( int $zone_id ): ?Zone;

	/**
	 * The active delivery slots, in order.
	 *
	 * @return DeliverySlot[]
	 */
	public function slots(): array;

	/**
	 * A slot by id (active or not), or null.
	 *
	 * @param int $slot_id Slot.
	 */
	public function slot( int $slot_id ): ?DeliverySlot;
}
