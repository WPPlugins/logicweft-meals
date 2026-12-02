<?php
/**
 * Day close: deliveries.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\DayClose;

use LogicWeft\Meals\Domain\DeliveryState;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\Check;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\LedgerSource;

/**
 * The day's deliveries by state: delivered, failed, still open (scheduled, packed or out), skipped and cancelled.
 * Open and failed deliveries are warnings before closing; neither blocks the close.
 */
final class DeliveriesSource implements LedgerSource {

	public const ID = 'deliveries';

	/**
	 * The source id.
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * Counts by state.
	 *
	 * @param string $business_date Y-m-d.
	 * @return array{total: int, delivered: int, failed: int, open: int, skipped: int, cancelled: int, open_ids: int[], failed_ids: int[]}
	 */
	public static function counts( string $business_date ): array {
		$out = array(
			'total'      => 0,
			'delivered'  => 0,
			'failed'     => 0,
			'open'       => 0,
			'skipped'    => 0,
			'cancelled'  => 0,
			'open_ids'   => array(),
			'failed_ids' => array(),
		);
		foreach ( DayCloseRepository::deliveries( $business_date ) as $row ) {
			switch ( $row['state'] ) {
				case DeliveryState::DELIVERED:
					++$out['delivered'];
					break;
				case DeliveryState::FAILED:
					++$out['failed'];
					$out['failed_ids'][] = $row['id'];
					break;
				case DeliveryState::SKIPPED:
					++$out['skipped'];
					continue 2;
				case DeliveryState::CANCELLED:
					++$out['cancelled'];
					continue 2;
				default:
					++$out['open'];
					$out['open_ids'][] = $row['id'];
			}
			++$out['total'];
		}
		return $out;
	}

	/**
	 * Open and failed deliveries.
	 *
	 * @param int    $scope         Scope.
	 * @param string $business_date Y-m-d.
	 * @return Check[]
	 */
	public function checks( int $scope, string $business_date ): array {
		unset( $scope );
		$counts = self::counts( $business_date );
		return array(
			new Check( 'open_deliveries', Check::WARN, $counts['open'], array_map( static fn( int $id ): array => array( 'id' => $id ), $counts['open_ids'] ) ),
			new Check( 'failed_deliveries', Check::WARN, $counts['failed'], array_map( static fn( int $id ): array => array( 'id' => $id ), $counts['failed_ids'] ) ),
		);
	}

	/**
	 * The deliveries section.
	 *
	 * @param int    $scope         Scope.
	 * @param string $business_date Y-m-d.
	 * @return array<string, mixed>
	 */
	public function summary( int $scope, string $business_date ): array {
		unset( $scope );
		$counts = self::counts( $business_date );
		unset( $counts['open_ids'], $counts['failed_ids'] );
		return $counts;
	}

	/**
	 * Nothing to mark: open deliveries stay as they are for the manager.
	 *
	 * @param int                  $scope         Scope.
	 * @param string               $business_date Y-m-d.
	 * @param array<string, mixed> $options       Options.
	 */
	public function close( int $scope, string $business_date, array $options ): void {
		unset( $scope, $business_date, $options );
	}
}
