<?php
/**
 * Today alert: deliveries staff must look at.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Operator\Alerts;

use DateTimeImmutable;
use LogicWeft\Meals\DayClose\Days;
use LogicWeft\Meals\Deliveries\DeliveryRepository;
use LogicWeft\Meals\Vendor\WcOpsCore\Alerts\Alert;
use LogicWeft\Meals\Vendor\WcOpsCore\Alerts\AlertRule;

/**
 * Deliveries today or in the next two days with a flag (docs/spec.md "Defaults at the cut-off"): `no_fit` (no dish on
 * the menu suits the subscriber's preferences; the manager picks one), `kitchen_full` or `slot_full` (the guard could
 * not take a place). One rule per flag.
 */
final class FlaggedDeliveries implements AlertRule {

	/**
	 * Creates the rule.
	 *
	 * @param string $flag     A Delivery::FLAGS value.
	 * @param string $severity Alert::WARN or Alert::DANGER.
	 */
	public function __construct( private readonly string $flag, private readonly string $severity ) {
	}

	/**
	 * Rule id, e.g. "no_fit".
	 */
	public function id(): string {
		return $this->flag;
	}

	/**
	 * The alert, or null.
	 *
	 * @param int               $scope Scope (unused).
	 * @param DateTimeImmutable $now   Now.
	 */
	public function evaluate( int $scope, DateTimeImmutable $now ): ?Alert {
		unset( $scope, $now );
		$today = Days::today();
		$ids   = DeliveryRepository::flagged( $today, Days::shift( $today, 2 ), $this->flag );
		return array() === $ids ? null : new Alert( $this->flag, $this->severity, count( $ids ), '/packing', array( 'deliveries' => array_slice( $ids, 0, 20 ) ) );
	}
}
