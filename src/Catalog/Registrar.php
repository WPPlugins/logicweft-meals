<?php
/**
 * Registers the catalog, menus, delivery zones and slots.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Catalog;

use LogicWeft\Meals\Menus\Admin\Screens;
use LogicWeft\Meals\Menus\PlanMenuTab;
use LogicWeft\Meals\Rest\AdminKitchenDaysController;
use LogicWeft\Meals\Rest\AdminMealsController;
use LogicWeft\Meals\Rest\AdminMenusController;
use LogicWeft\Meals\Rest\AdminPlansController;
use LogicWeft\Meals\Rest\AdminSettingsController;
use LogicWeft\Meals\Rest\AdminSlotsController;
use LogicWeft\Meals\Rest\AdminZonesController;

/**
 * One line in Plugin::boot() for the catalog, menus, cycle engine, zones and slots: the product types, the menu on
 * plan pages, the admin screens and the `admin/*` routes.
 */
final class Registrar {

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		ProductTypes::register();
		PlanMenuTab::register();
		AdminPlansController::register();
		AdminMenusController::register();
		AdminKitchenDaysController::register();
		AdminSlotsController::register();
		AdminZonesController::register();
		AdminMealsController::register();
		AdminSettingsController::register();
		if ( is_admin() ) {
			Screens::register();
		}
	}
}
