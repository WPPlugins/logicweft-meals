<?php
/**
 * Subscriptions, checkout and billing, wired.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Woo;

use LogicWeft\Meals\Billing\Jobs;
use LogicWeft\Meals\Rest\OpsCyclesController;
use LogicWeft\Meals\Rest\PublicController;
use LogicWeft\Meals\Rest\PublicMeController;

/**
 * Registers Phase 3's areas (one line in Plugin::boot()): the cart and checkout, order sync, the My meal plan tab, the
 * storefront app and blocks, emails, order display, the jobs and the public, customer and mark-paid routes.
 */
final class Module {

	/**
	 * Hooks everything.
	 */
	public static function register(): void {
		PlanCart::register();
		Shipping::register();
		OrderSync::register();
		AccountTab::register();
		Storefront::register();
		Emails::register();
		OrderDisplay::register();
		Jobs::register();
		PublicController::register();
		PublicMeController::register();
		OpsCyclesController::register();
	}
}
