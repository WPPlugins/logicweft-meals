<?php
/**
 * Day close: cycle payments.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\DayClose;

use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\LedgerSource;

/**
 * Cycle payments received that day (cycles whose order was paid, or marked paid, during the business day) and what is
 * outstanding now (cycles awaiting payment or overdue). Each cycle is a WooCommerce order, so the amounts match
 * WooCommerce's own reports.
 */
final class PaymentsSource implements LedgerSource {

	public const ID = 'payments';

	/**
	 * The source id.
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * No checks: payments due are the billing jobs' and the Today alerts' business.
	 *
	 * @param int    $scope         Scope.
	 * @param string $business_date Y-m-d.
	 * @return array<int, \LogicWeft\Meals\Vendor\WcOpsCore\DayClose\Check>
	 */
	public function checks( int $scope, string $business_date ): array {
		unset( $scope, $business_date );
		return array();
	}

	/**
	 * The payments section.
	 *
	 * @param int    $scope         Scope.
	 * @param string $business_date Y-m-d.
	 * @return array{received: array{count: int, amount: string}, outstanding: array{count: int, amount: string, overdue: int}, currency: string}
	 */
	public function summary( int $scope, string $business_date ): array {
		unset( $scope );
		return array(
			'received'    => DayCloseRepository::paid( $business_date ),
			'outstanding' => DayCloseRepository::outstanding(),
			'currency'    => get_woocommerce_currency(),
		);
	}

	/**
	 * Nothing to mark.
	 *
	 * @param int                  $scope         Scope.
	 * @param string               $business_date Y-m-d.
	 * @param array<string, mixed> $options       Options.
	 */
	public function close( int $scope, string $business_date, array $options ): void {
		unset( $scope, $business_date, $options );
	}
}
