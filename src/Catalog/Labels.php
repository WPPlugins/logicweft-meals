<?php
/**
 * Key => label lists.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Catalog;

use LogicWeft\Meals\Domain\Values;
use LogicWeft\Meals\Settings\Settings;

/**
 * Cleans filtered label lists and keeps stored keys to those a list knows.
 */
final class Labels {

	/**
	 * A filtered list as key => label: keys that are not `a-z0-9_` and empty labels are dropped.
	 *
	 * @param mixed $labels Filtered value.
	 * @return array<string, string>
	 */
	public static function clean( $labels ): array {
		$out = array();
		foreach ( is_array( $labels ) ? $labels : array() as $key => $label ) {
			$keys = Values::keys( array( (string) $key ) );
			if ( array() !== $keys && is_scalar( $label ) && '' !== trim( (string) $label ) ) {
				$out[ $keys[0] ] = (string) $label;
			}
		}
		return $out;
	}

	/**
	 * Keys from input that a list knows, in the list's order.
	 *
	 * @param mixed                 $keys  Keys (CSV or array).
	 * @param array<string, string> $known Key => label.
	 * @return string[]
	 */
	public static function known( $keys, array $known ): array {
		$given = Values::keys( is_array( $keys ) ? $keys : ( is_string( $keys ) ? $keys : '' ) );
		return array_values( array_filter( array_keys( $known ), static fn( string $k ): bool => in_array( $k, $given, true ) ) );
	}

	/**
	 * The business's food preferences, key => label (setting `preference_options`, D-016).
	 *
	 * @return array<string, string>
	 */
	public static function preferences(): array {
		return Settings::preferences();
	}
}
