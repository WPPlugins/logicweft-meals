<?php
/**
 * The Today screen's alerts.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Operator\Alerts;

use LogicWeft\Meals\DayClose\Days;
use LogicWeft\Meals\Domain\Delivery;
use LogicWeft\Meals\Install\Schema;
use LogicWeft\Meals\Vendor\WcOpsCore\Alerts\Alert;
use LogicWeft\Meals\Vendor\WcOpsCore\Alerts\AlertCenter;
use LogicWeft\Meals\Vendor\WcOpsCore\Alerts\AlertRules;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\DayNotClosed;

/**
 * The core's AlertCenter with Meals's rules (docs/spec.md "Operator App", Today): no dish fits, kitchen full, slot
 * full, payments overdue, and the core's "day not closed".
 */
final class AlertList {

	/**
	 * User meta for snoozed alerts.
	 */
	public const SNOOZE_META = 'lwmeals_alert_snooze';

	/**
	 * The alert center.
	 */
	public static function center(): AlertCenter {
		return new AlertCenter(
			static function ( AlertRules $rules ): void {
				$rules->register( new FlaggedDeliveries( Delivery::FLAG_NO_FIT, Alert::DANGER ) );
				$rules->register( new FlaggedDeliveries( Delivery::FLAG_KITCHEN_FULL, Alert::WARN ) );
				$rules->register( new FlaggedDeliveries( Delivery::FLAG_SLOT_FULL, Alert::WARN ) );
				$rules->register( new PaymentsOverdue() );
				$rules->register( new DayNotClosed( Days::business_days(), static fn( string $date ): string => '/day-close?date=' . rawurlencode( $date ) ) );
			},
			self::SNOOZE_META
		);
	}

	/**
	 * The alerts for the current user, most severe first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_user(): array {
		return self::center()->list( Schema::LIBRARY_KEY, get_current_user_id() );
	}
}
