<?php
/**
 * The day close response.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\DayClose;

use LogicWeft\Meals\Deliveries\Cash;

/**
 * The core's preview or close result with the date in words and money as `{ amount, formatted, currency }`
 * (docs/rest.md `ops/day-close`).
 */
final class DayCloseView {

	/**
	 * Builds the response.
	 *
	 * @param array<string, mixed> $result Core result.
	 * @return array<string, mixed>
	 */
	public static function build( array $result ): array {
		$date     = (string) ( $result['business_date'] ?? '' );
		$summary  = is_array( $result['summary'] ?? null ) ? $result['summary'] : array();
		$cash     = is_array( $summary[ CashSource::ID ] ?? null ) ? $summary[ CashSource::ID ] : array();
		$payments = is_array( $summary[ PaymentsSource::ID ] ?? null ) ? $summary[ PaymentsSource::ID ] : array();
		$currency = is_string( $cash['currency'] ?? null ) ? $cash['currency'] : null;
		$money    = static fn( mixed $amount ): array => Cash::money( is_string( $amount ) && '' !== $amount ? $amount : '0', $currency );
		$out      = array(
			'business_date' => $date,
			'date_text'     => self::date_text( $date ),
			'state'         => (string) ( $result['state'] ?? 'open' ),
			'today'         => Days::today(),
			'checks'        => $result['checks'] ?? array(),
			'summary'       => $summary,
			'deliveries'    => is_array( $summary[ DeliveriesSource::ID ] ?? null ) ? $summary[ DeliveriesSource::ID ] : null,
		);
		if ( array() !== $cash ) {
			$out['cash'] = array(
				'deliveries' => (int) ( $cash['deliveries'] ?? 0 ),
				'expected'   => $money( $cash['expected'] ?? '0' ),
				'collected'  => $money( $cash['collected'] ?? '0' ),
				'difference' => $money( $cash['difference'] ?? '0' ),
				'balanced'   => (bool) ( $cash['balanced'] ?? false ),
				'missing'    => array_values( (array) ( $cash['missing'] ?? array() ) ),
				'out'        => array_values( (array) ( $cash['out'] ?? array() ) ),
				'people'     => array_values(
					array_map(
						static fn( array $p ): array => array(
							'user_id'    => (int) $p['user_id'],
							'name'       => (string) ( $p['name'] ?? '' ),
							'deliveries' => (int) $p['deliveries'],
							'expected'   => $money( $p['expected'] ),
							'collected'  => $money( $p['collected'] ),
							'counted'    => null === $p['counted'] ? null : $money( $p['counted'] ),
							'difference' => null === $p['difference'] ? null : $money( $p['difference'] ),
						),
						is_array( $cash['people'] ?? null ) ? $cash['people'] : array()
					)
				),
			);
		}
		if ( array() !== $payments ) {
			$out['payments'] = array(
				'received'    => array(
					'count'  => (int) ( $payments['received']['count'] ?? 0 ),
					'amount' => $money( Cash::fixed( (string) ( $payments['received']['amount'] ?? '0' ) ) ),
				),
				'outstanding' => array(
					'count'   => (int) ( $payments['outstanding']['count'] ?? 0 ),
					'overdue' => (int) ( $payments['outstanding']['overdue'] ?? 0 ),
					'amount'  => $money( Cash::fixed( (string) ( $payments['outstanding']['amount'] ?? '0' ) ) ),
				),
			);
		}
		return $out;
	}

	/**
	 * A date in the site's date format.
	 *
	 * @param string $date Y-m-d.
	 */
	public static function date_text( string $date ): string {
		$at = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date, Days::timezone() );
		return false === $at ? $date : wp_date( (string) get_option( 'date_format' ), $at->getTimestamp(), Days::timezone() );
	}
}
