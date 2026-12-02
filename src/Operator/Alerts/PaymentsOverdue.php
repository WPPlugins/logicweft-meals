<?php
/**
 * Today alert: cycle payments overdue.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Operator\Alerts;

use DateTimeImmutable;
use LogicWeft\Meals\DayClose\DayCloseRepository;
use LogicWeft\Meals\Vendor\WcOpsCore\Alerts\Alert;
use LogicWeft\Meals\Vendor\WcOpsCore\Alerts\AlertRule;

/**
 * Cycles not paid by their first cut-off (`overdue`): no deliveries go out for them until they are paid or marked
 * paid. Links to the subscribers whose payment is due.
 */
final class PaymentsOverdue implements AlertRule {

	public const ID = 'payments_overdue';

	/**
	 * Rule id.
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * The alert, or null.
	 *
	 * @param int               $scope Scope (unused).
	 * @param DateTimeImmutable $now   Now.
	 */
	public function evaluate( int $scope, DateTimeImmutable $now ): ?Alert {
		unset( $scope, $now );
		$overdue = DayCloseRepository::outstanding()['overdue'];
		return $overdue > 0 ? new Alert( self::ID, Alert::WARN, $overdue, '/subscribers?state=payment_due' ) : null;
	}
}
