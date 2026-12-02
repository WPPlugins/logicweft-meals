<?php
/**
 * Postcode lists in WooCommerce's shipping-zone syntax.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Area;

/**
 * Postcodes are normalised the way `wc_normalize_postcode()` does (upper case, no spaces or hyphens) and a list
 * matches the way WooCommerce's shipping zones do (`wc_postcode_location_matcher()`): an exact postcode, a prefix
 * ending in `*` (`SW1*`) or a range `90210...90299` (letters compared as `wc_make_numeric_postcode()` numbers them),
 * so UK, US, Canadian, Dutch, Indian and other formats work alike (as in LogicWeft Dispatch; docs/decisions.md D-015). Pure; an integration
 * test checks it against WooCommerce's own matcher.
 */
final class Postcodes {

	/**
	 * Longest postcode or range end, after normalising.
	 */
	public const MAX_LENGTH = 20;

	/**
	 * Most postcodes in one list (one zone's limit).
	 */
	public const MAX_PATTERNS = 1000;

	/**
	 * A postcode as WooCommerce normalises it.
	 *
	 * @param string $postcode Postcode as typed.
	 */
	public static function normalise( string $postcode ): string {
		return (string) preg_replace( '/[\s\-]/u', '', trim( function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $postcode ) : strtoupper( $postcode ) ) );
	}

	/**
	 * A list entry cleaned for storage (`SW1*`, `E145AB`, `90210...90299`), or null when it is not a postcode,
	 * prefix or range.
	 *
	 * @param string $entry Entry as typed.
	 */
	public static function pattern( string $entry ): ?string {
		$entry = self::normalise( $entry );
		$part  = '[A-Z0-9]{1,' . self::MAX_LENGTH . '}';
		if ( 1 === preg_match( '/^(' . $part . ')\.\.\.(' . $part . ')$/', $entry ) || 1 === preg_match( '/^' . $part . '\*?$/', $entry ) ) {
			return $entry;
		}
		return null;
	}

	/**
	 * Whether a postcode matches any entry of a list.
	 *
	 * @param string   $postcode Postcode (any formatting).
	 * @param string[] $patterns Entries (cleaned or as typed).
	 */
	public static function matches( string $postcode, array $patterns ): bool {
		$postcode = self::normalise( $postcode );
		if ( '' === $postcode ) {
			return false;
		}
		foreach ( $patterns as $raw ) {
			$pattern = self::pattern( (string) $raw );
			if ( null === $pattern ) {
				continue;
			}
			if ( str_contains( $pattern, '...' ) ) {
				[ $min, $max ] = explode( '...', $pattern, 2 );
				if ( self::in_range( $postcode, $min, $max ) ) {
					return true;
				}
			} elseif ( str_ends_with( $pattern, '*' ) ) {
				if ( str_starts_with( $postcode, substr( $pattern, 0, -1 ) ) ) {
					return true;
				}
			} elseif ( $pattern === $postcode ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a postcode lies in a range: as numbers when all three are digits, otherwise as WooCommerce numbers
	 * letters (A = 01 … Z = 26, digits as 00–09), with the ends padded to the postcode's length.
	 *
	 * @param string $postcode Normalised postcode.
	 * @param string $min      Range start.
	 * @param string $max      Range end.
	 */
	private static function in_range( string $postcode, string $min, string $max ): bool {
		if ( ctype_digit( $min ) && ctype_digit( $max ) ) {
			if ( ! ctype_digit( $postcode ) ) {
				return false;
			}
			$compare = $postcode;
		} else {
			$compare = self::numeric( $postcode );
			$min     = str_pad( self::numeric( $min ), strlen( $compare ), '0' );
			$max     = str_pad( self::numeric( $max ), strlen( $compare ), '0' );
		}
		return self::compare( $compare, $min ) >= 0 && self::compare( $compare, $max ) <= 0;
	}

	/**
	 * `wc_make_numeric_postcode()`: each character as two digits.
	 *
	 * @param string $postcode Normalised postcode.
	 */
	private static function numeric( string $postcode ): string {
		$out = '';
		foreach ( str_split( $postcode ) as $char ) {
			$out .= ctype_digit( $char ) ? '0' . $char : sprintf( '%02d', ctype_upper( $char ) ? ord( $char ) - 64 : 0 );
		}
		return $out;
	}

	/**
	 * Compares two digit strings as numbers, however long.
	 *
	 * @param string $a Digits.
	 * @param string $b Digits.
	 */
	private static function compare( string $a, string $b ): int {
		$a = ltrim( $a, '0' );
		$b = ltrim( $b, '0' );
		return array( strlen( $a ), $a ) <=> array( strlen( $b ), $b );
	}
}
