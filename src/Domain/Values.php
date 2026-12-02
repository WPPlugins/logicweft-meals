<?php
/**
 * Small parsers shared by the value objects.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

use InvalidArgumentException;

/**
 * Parsing and checks for the stored shapes of the plugin's rows: ISO weekday lists (`1,2,3`), key lists
 * (`no_nuts,jain`), `H:i` times and decimal strings for money. Pure.
 */
final class Values {

	/**
	 * Sorted, unique ISO weekdays from a CSV string or an array.
	 *
	 * @param string|array<int|string, mixed> $days Days.
	 * @return int[]
	 * @throws InvalidArgumentException When a day is not 1 to 7.
	 */
	public static function weekdays( $days ): array {
		$list = is_array( $days ) ? $days : ( '' === trim( $days ) ? array() : explode( ',', $days ) );
		$out  = array();
		foreach ( $list as $day ) {
			$raw = is_scalar( $day ) ? trim( (string) $day ) : '';
			if ( 1 !== preg_match( '/^[1-7]$/', $raw ) ) {
				throw new InvalidArgumentException( 'Weekdays must be 1 to 7.' );
			}
			$out[] = (int) $raw;
		}
		$out = array_values( array_unique( $out ) );
		sort( $out );
		return $out;
	}

	/**
	 * Unique lowercase keys (`a-z`, `0-9`, `_`) from a CSV string or an array; anything else is dropped.
	 *
	 * @param string|array<int|string, mixed> $keys Keys.
	 * @return string[]
	 */
	public static function keys( $keys ): array {
		$list = is_array( $keys ) ? $keys : explode( ',', $keys );
		$out  = array();
		foreach ( $list as $key ) {
			$raw = is_scalar( $key ) ? strtolower( trim( (string) $key ) ) : '';
			if ( 1 === preg_match( '/^[a-z0-9_]{1,64}$/', $raw ) && ! in_array( $raw, $out, true ) ) {
				$out[] = $raw;
			}
		}
		return $out;
	}

	/**
	 * Whether a string is a local `H:i` time.
	 *
	 * @param string $time Time.
	 */
	public static function is_time( string $time ): bool {
		return 1 === preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time );
	}

	/**
	 * `H:i` from a database TIME (`12:30:00`) or `H:i` value.
	 *
	 * @param mixed $time Raw value.
	 * @throws InvalidArgumentException When it is not a time.
	 */
	public static function time( $time ): string {
		$raw = substr( is_scalar( $time ) ? (string) $time : '', 0, 5 );
		if ( ! self::is_time( $raw ) ) {
			throw new InvalidArgumentException( 'A time must be H:i.' );
		}
		return $raw;
	}

	/**
	 * A non-negative decimal string (`12`, `3.5`, `0.0100`) normalised without trailing zeros; never a float.
	 *
	 * @param mixed $value Raw value (a string from the database or REST).
	 * @throws InvalidArgumentException When it is not a non-negative decimal.
	 */
	public static function decimal( $value ): string {
		$raw = is_int( $value ) ? (string) $value : ( is_string( $value ) ? trim( $value ) : '' );
		if ( 1 !== preg_match( '/^\d{1,15}(\.\d{1,4})?$/', $raw ) ) {
			throw new InvalidArgumentException( 'An amount must be a non-negative decimal string.' );
		}
		[ $int, $frac ] = array_pad( explode( '.', $raw, 2 ), 2, '' );
		$int            = ltrim( $int, '0' );
		$int            = '' === $int ? '0' : $int;
		$frac           = rtrim( $frac, '0' );
		return '' === $frac ? $int : $int . '.' . $frac;
	}

	/**
	 * A decimal string, or null for NULL or "".
	 *
	 * @param mixed $value Raw value.
	 * @throws InvalidArgumentException When it is set but not a decimal.
	 */
	public static function maybe_decimal( $value ): ?string {
		return ( null === $value || '' === $value ) ? null : self::decimal( $value );
	}
}
