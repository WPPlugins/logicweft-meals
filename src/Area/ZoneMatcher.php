<?php
/**
 * Which zone a postcode is in.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Area;

use LogicWeft\Meals\Domain\Zone;

/**
 * Pure: the first active zone, in sort order, with a postcode pattern that matches (WooCommerce shipping-zone
 * syntax, Postcodes). Unit tested.
 */
final class ZoneMatcher {

	/**
	 * The matching zone, or null.
	 *
	 * @param string $postcode Postcode as typed.
	 * @param Zone[] $zones    Zones (any order).
	 */
	public static function match( string $postcode, array $zones ): ?Zone {
		usort( $zones, static fn( Zone $a, Zone $b ): int => array( $a->sort, $a->id ) <=> array( $b->sort, $b->id ) );
		foreach ( $zones as $zone ) {
			if ( $zone->active && Postcodes::matches( $postcode, $zone->postcodes ) ) {
				return $zone;
			}
		}
		return null;
	}

	/**
	 * Cleaned postcode patterns from lines, or the lines that are not patterns.
	 *
	 * @param string[] $lines Lines as typed.
	 * @return array{patterns: string[], invalid: string[]}
	 */
	public static function patterns( array $lines ): array {
		$patterns = array();
		$invalid  = array();
		foreach ( $lines as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line ) {
				continue;
			}
			$pattern = Postcodes::pattern( $line );
			if ( null === $pattern ) {
				$invalid[] = $line;
			} elseif ( ! in_array( $pattern, $patterns, true ) ) {
				$patterns[] = $pattern;
			}
		}
		return array(
			'patterns' => array_slice( $patterns, 0, Postcodes::MAX_PATTERNS ),
			'invalid'  => $invalid,
		);
	}
}
