<?php
/**
 * Day close: cash collected by each person who delivered.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\DayClose;

use LogicWeft\Meals\Deliveries\Cash;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\Check;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\LedgerSource;
use LogicWeft\Meals\Vendor\WcOpsCore\Money\Money;

/**
 * Cash on delivery by the person who delivered (D-020, CashByPerson): expected, recorded and the amount the manager
 * counted from each person at close, kept in the closed day's summary. Warnings: delivered cash deliveries with no
 * amount recorded, cash still out with a driver, and a person whose counted cash differs from what they recorded.
 */
final class CashSource implements LedgerSource {

	public const ID = 'cash';

	/**
	 * Counted cash for the close in progress: user id => decimal string.
	 *
	 * @var array<int, string>
	 */
	private array $counted = array();

	/**
	 * Sets what the manager counted from each person.
	 *
	 * @param array<int|string, mixed> $counted user id => amount.
	 */
	public function use_counted( array $counted ): void {
		$this->counted = array();
		foreach ( $counted as $user => $amount ) {
			$value = Cash::parse( $amount );
			if ( (int) $user > 0 && null !== $value ) {
				$this->counted[ (int) $user ] = $value;
			}
		}
	}

	/**
	 * The source id.
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * The day's tally.
	 *
	 * @param string $business_date Y-m-d.
	 * @return array<string, mixed>
	 */
	private function tally( string $business_date ): array {
		return CashByPerson::tally( DayCloseRepository::deliveries( $business_date ), $this->counted, Cash::places() );
	}

	/**
	 * Missing records, cash still out and counted differences.
	 *
	 * @param int    $scope         Scope.
	 * @param string $business_date Y-m-d.
	 * @return Check[]
	 */
	public function checks( int $scope, string $business_date ): array {
		unset( $scope );
		$tally = $this->tally( $business_date );
		$short = array_values( array_filter( $tally['people'], static fn( array $p ): bool => null !== $p['difference'] && ! Money::of( $p['difference'] )->is_zero() ) );
		return array(
			new Check( 'cash_missing', Check::WARN, count( $tally['missing'] ), array_map( static fn( int $id ): array => array( 'id' => $id ), $tally['missing'] ) ),
			new Check( 'cash_out', Check::WARN, count( $tally['out'] ), array_map( static fn( int $id ): array => array( 'id' => $id ), $tally['out'] ) ),
			new Check(
				'cash_difference',
				Check::WARN,
				count( $short ),
				array_map(
					static fn( array $p ): array => array(
						'user_id'    => $p['user_id'],
						'difference' => $p['difference'],
					),
					$short
				)
			),
		);
	}

	/**
	 * The cash section, with each person's name.
	 *
	 * @param int    $scope         Scope.
	 * @param string $business_date Y-m-d.
	 * @return array<string, mixed>
	 */
	public function summary( int $scope, string $business_date ): array {
		unset( $scope );
		$tally           = $this->tally( $business_date );
		$tally['people'] = array_map(
			static function ( array $p ): array {
				$user = $p['user_id'] > 0 ? get_userdata( $p['user_id'] ) : false;
				return $p + array( 'name' => $user instanceof \WP_User ? $user->display_name : __( 'Unknown', 'logicweft-meals' ) );
			},
			$tally['people']
		);
		return $tally + array( 'currency' => get_woocommerce_currency() );
	}

	/**
	 * Nothing to mark: the counted amounts are kept in the closed day's summary.
	 *
	 * @param int                  $scope         Scope.
	 * @param string               $business_date Y-m-d.
	 * @param array<string, mixed> $options       Options.
	 */
	public function close( int $scope, string $business_date, array $options ): void {
		unset( $scope, $business_date, $options );
	}
}
