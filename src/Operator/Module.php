<?php
/**
 * Phase 4: the Operator App, production, deliveries, printing and day close.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Operator;

use LogicWeft\Meals\Printing\PrintPage;
use LogicWeft\Meals\Production\Freezer;
use LogicWeft\Meals\Rest\OpsDayCloseController;
use LogicWeft\Meals\Rest\OpsDeliveriesController;
use LogicWeft\Meals\Rest\OpsFeedController;
use LogicWeft\Meals\Rest\OpsSubscribersController;
use LogicWeft\Meals\Rest\OpsTodayController;

/**
 * Registers everything the Operator App owns, so Plugin.php needs one line.
 */
final class Module {

	/**
	 * Hooks the app, the feed, the staff routes, the print views and the production freeze.
	 */
	public static function register(): void {
		App::register();
		NoCache::register();
		Events::register();
		Freezer::register();
		PrintPage::register();
		add_action(
			'rest_api_init',
			static function (): void {
				OpsFeedController::routes();
				OpsTodayController::routes();
				OpsDeliveriesController::routes();
				OpsSubscribersController::routes();
				OpsDayCloseController::routes();
			}
		);
	}
}
