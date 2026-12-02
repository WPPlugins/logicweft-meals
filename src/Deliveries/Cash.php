<?php
/**
 * Cash on delivery amounts and money for REST.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Deliveries;

use LogicWeft\Meals\Domain\Values;
use LogicWeft\Meals\Settings\Settings;
use LogicWeft\Meals\Vendor\WcOpsCore\Money\Money;

/**
 * What a driver should collect and what was collected (docs/spec.md "Delivery": cash on delivery). A delivery's
 * `cash_due` is set when its deliveries are written for a cycle paid in cash; drivers record `cash_collected` when
 * they mark it delivered, while the `cash_on_delivery` setting is on. Amounts are decimal strings, never floats.
 */
final class Cash {

	/**
	 * Whether drivers record cash (setting `cash_on_delivery`).
	 */
	public static function enabled(): bool {
		return (bool) Settings::get( Settings::CASH_ON_DELIVERY );
	}

	/**
	 * A cash amount typed by a driver, normalised to a decimal string with the store's decimals, or null when it is
	 * not a non-negative amount.
	 *
	 * @param mixed $value Raw value, e.g. "12.5".
	 */
	public static function parse( mixed $value ): ?string {
		$raw = is_scalar( $value ) ? trim( str_replace( ',', '.', (string) $value ) ) : '';
		if ( 1 !== preg_match( '/^\d{1,12}(\.\d{1,4})?$/', $raw ) ) {
			return null;
		}
		return Money::of( Values::decimal( $raw ) )->to_decimal( self::places() );
	}

	/**
	 * The store's price decimals.
	 */
	public static function places(): int {
		return function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
	}

	/**
	 * A stored decimal with the store's decimals ("12.5" → "12.50").
	 *
	 * @param string $decimal Decimal string.
	 */
	public static function fixed( string $decimal ): string {
		return Money::of( Values::decimal( $decimal ) )->to_decimal( self::places() );
	}

	/**
	 * Money for REST: `{ amount, formatted, currency }` (docs/rest.md conventions).
	 *
	 * @param string      $decimal  Decimal string (may be negative).
	 * @param string|null $currency Currency; the store's by default.
	 * @return array{amount: string, formatted: string, currency: string}
	 */
	public static function money( string $decimal, ?string $currency = null ): array {
		$currency = null === $currency || '' === $currency ? get_woocommerce_currency() : $currency;
		return array(
			'amount'    => $decimal,
			'formatted' => html_entity_decode( wp_strip_all_tags( wc_price( (float) $decimal, array( 'currency' => $currency ) ) ), ENT_QUOTES, 'UTF-8' ),
			'currency'  => $currency,
		);
	}
}
