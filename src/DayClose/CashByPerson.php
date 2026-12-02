<?php
/**
 * Cash on delivery by the person who delivered.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\DayClose;

use LogicWeft\Meals\Vendor\WcOpsCore\Money\Money;

/**
 * The day close's cash section (docs/spec.md "Day close": cash collected by each person who delivered; D-020). For
 * each person who marked deliveries delivered: what their cash deliveries expected (`cash_due`), what they recorded
 * (`cash_collected`), and, once the manager counts what they hand in, the counted amount and the difference
 * (counted − collected). A delivered cash delivery with nothing recorded is listed as missing; one still out is
 * listed as out. Amounts are decimal strings through the core's Money, never floats. Pure, so it is unit tested.
 */
final class CashByPerson {

	/**
	 * Tallies a day's deliveries.
	 *
	 * @param array<int, array{id: int, state: string, handled_by: int|null, cash_due: string|null, cash_collected: string|null}> $rows    Delivery rows of the day.
	 * @param array<int, string>                                                                                                  $counted user id => cash counted (decimal string).
	 * @param int                                                                                                                 $places  Decimals.
	 * @return array{deliveries: int, expected: string, collected: string, difference: string, balanced: bool, people: array<int, array{user_id: int, deliveries: int, expected: string, collected: string, counted: string|null, difference: string|null}>, missing: int[], out: int[]}
	 */
	public static function tally( array $rows, array $counted, int $places ): array {
		$people    = array();
		$expected  = Money::zero();
		$collected = Money::zero();
		$count     = 0;
		$missing   = array();
		$out       = array();
		foreach ( $rows as $row ) {
			if ( null === $row['cash_due'] ) {
				continue;
			}
			if ( in_array( $row['state'], array( 'out', 'packed', 'scheduled', 'failed' ), true ) ) {
				if ( 'out' === $row['state'] ) {
					$out[] = $row['id'];
				}
				continue;
			}
			if ( 'delivered' !== $row['state'] ) {
				continue;
			}
			$user              = (int) ( $row['handled_by'] ?? 0 );
			$people[ $user ] ??= array(
				'deliveries' => 0,
				'expected'   => Money::zero(),
				'collected'  => Money::zero(),
			);
			++$people[ $user ]['deliveries'];
			++$count;
			$due                         = Money::of( $row['cash_due'] );
			$people[ $user ]['expected'] = $people[ $user ]['expected']->plus( $due );
			$expected                    = $expected->plus( $due );
			if ( null === $row['cash_collected'] ) {
				$missing[] = $row['id'];
				continue;
			}
			$got                          = Money::of( $row['cash_collected'] );
			$people[ $user ]['collected'] = $people[ $user ]['collected']->plus( $got );
			$collected                    = $collected->plus( $got );
		}
		foreach ( array_keys( $counted ) as $user ) {
			$people[ (int) $user ] ??= array(
				'deliveries' => 0,
				'expected'   => Money::zero(),
				'collected'  => Money::zero(),
			);
		}
		ksort( $people );
		$out_people = array();
		$balanced   = true;
		foreach ( $people as $user => $p ) {
			$have = isset( $counted[ $user ] ) ? Money::of( $counted[ $user ] ) : null;
			$diff = null === $have ? null : $have->minus( $p['collected'] );
			if ( null === $diff ? ! $p['collected']->is_zero() : ! $diff->is_zero() ) {
				$balanced = false;
			}
			$out_people[] = array(
				'user_id'    => (int) $user,
				'deliveries' => $p['deliveries'],
				'expected'   => $p['expected']->to_decimal( $places ),
				'collected'  => $p['collected']->to_decimal( $places ),
				'counted'    => null === $have ? null : $have->to_decimal( $places ),
				'difference' => null === $diff ? null : $diff->to_decimal( $places ),
			);
		}
		return array(
			'deliveries' => $count,
			'expected'   => $expected->to_decimal( $places ),
			'collected'  => $collected->to_decimal( $places ),
			'difference' => $collected->minus( $expected )->to_decimal( $places ),
			'balanced'   => $balanced && array() === $missing,
			'people'     => $out_people,
			'missing'    => $missing,
			'out'        => $out,
		);
	}
}
