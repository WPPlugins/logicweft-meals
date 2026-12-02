<?php
/**
 * The delivery fee of the first cycle.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Woo;

use LogicWeft\Meals\Billing\Billing;
use LogicWeft\Meals\Billing\CycleOrders;
use LogicWeft\Meals\Subscriptions\Engine;
use LogicWeft\Meals\Subscriptions\ServiceError;
use WC_Shipping_Rate;
use WC_Tax;

/**
 * The first cycle's delivery fee as the order's shipping line, on both checkouts (D-011): a package holding a plan
 * gets exactly one rate, `lwmeals_delivery`, "Meal delivery (N deliveries)" = the zone's fee per delivery
 * (`lwmeals_delivery_fee`) × the first cycle's deliveries, taxed as shipping. The zone is matched from the package's
 * destination (the cart's postcode until the customer enters one); outside every zone there is no rate, and the
 * checks refuse the checkout. Meals adds no method to the store's shipping zones and leaves other packages alone.
 */
final class Shipping {

	/**
	 * Hooks the packages and rates.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_cart_shipping_packages', array( self::class, 'packages' ), 20 );
		add_filter( 'woocommerce_package_rates', array( self::class, 'rates' ), 100, 2 );
		add_action( 'woocommerce_check_cart_items', array( self::class, 'check_cart' ) );
		add_filter( 'woocommerce_shipping_methods', array( self::class, 'methods' ) );
		add_filter( 'woocommerce_cart_needs_shipping', array( self::class, 'needs_shipping' ), 20 );
		add_action( 'init', array( self::class, 'refresh_count' ), 20 );
	}

	/**
	 * Registers the meal plan delivery method.
	 *
	 * @param mixed $methods Method classes by id.
	 * @return array<string, mixed>
	 */
	public static function methods( $methods ): array {
		$methods                          = is_array( $methods ) ? $methods : array();
		$methods[ CycleOrders::SHIPPING ] = DeliveryMethod::class;
		return $methods;
	}

	/**
	 * Carts without a plan need shipping exactly when WooCommerce would decide so without the meal plan method: in a
	 * store with no shipping method of its own, they need none, as before.
	 *
	 * @param mixed $needs Whether the cart needs shipping.
	 */
	public static function needs_shipping( $needs ): bool {
		if ( ! $needs || ! function_exists( 'WC' ) || null === WC()->cart || null !== PlanCart::plan_item( WC()->cart ) ) {
			return (bool) $needs;
		}
		return wc_get_shipping_method_count( false ) > 0 || self::other_legacy_methods();
	}

	/**
	 * Whether the store has another enabled method that does not use zones.
	 */
	private static function other_legacy_methods(): bool {
		foreach ( WC()->shipping()->get_shipping_methods() as $method ) {
			if ( CycleOrders::SHIPPING !== $method->id && 'yes' === $method->enabled && ! $method->supports( 'shipping-zones' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Refreshes WooCommerce's cached method count once, so the new method counts.
	 */
	public static function refresh_count(): void {
		if ( CycleOrders::SHIPPING !== get_option( 'lwmeals_shipping_method' ) && class_exists( 'WC_Cache_Helper' ) ) {
			\WC_Cache_Helper::get_transient_version( 'shipping', true );
			update_option( 'lwmeals_shipping_method', CycleOrders::SHIPPING, false );
		}
	}

	/**
	 * Adds the plan's data to its package, so WooCommerce's rate cache changes with it.
	 *
	 * @param mixed $packages Packages.
	 * @return array<int|string, mixed>
	 */
	public static function packages( $packages ): array {
		$packages = is_array( $packages ) ? $packages : array();
		foreach ( $packages as $i => $package ) {
			$line = self::line( $package );
			if ( null !== $line && is_array( $package ) ) {
				$packages[ $i ][ PlanLine::CART_KEY ] = $line->to_array();
			}
		}
		return $packages;
	}

	/**
	 * One Meals rate for a plan package.
	 *
	 * @param mixed $rates   Rates.
	 * @param mixed $package Package.
	 * @return array<string, mixed>
	 */
	public static function rates( $rates, $package ): array {
		$rates = is_array( $rates ) ? $rates : array();
		$line  = self::line( $package );
		if ( null === $line || ! Engine::ready() ) {
			return $rates;
		}
		$rate = self::rate( $line, is_array( $package ) ? (array) ( $package['destination'] ?? array() ) : array() );
		return null === $rate ? array() : array( $rate->get_id() => $rate );
	}

	/**
	 * The rate for a plan line and destination, or null when the destination is outside every zone.
	 *
	 * @param PlanLine             $line        Plan line.
	 * @param array<string, mixed> $destination Package destination.
	 */
	public static function rate( PlanLine $line, array $destination ): ?WC_Shipping_Rate {
		$postcode = trim( (string) ( $destination['postcode'] ?? '' ) );
		$country  = (string) ( $destination['country'] ?? '' );
		$zone     = '' === $postcode ? ( null === $line->zone_id ? null : Engine::catalog()->zone( $line->zone_id ) ) : PlanCheck::zone( '' === $country ? $line->country : $country, $postcode );
		$plan     = Engine::catalog()->plan( $line->plan_id );
		if ( null === $zone || null === $plan ) {
			return null;
		}
		$first = ( new Billing() )->first_cycle( $plan, $line->start_on );
		$cost  = Billing::pricing()->delivery_fee( Billing::fee( $zone, null ), $first['deliveries'] );
		$taxes = wc_tax_enabled() ? WC_Tax::calc_shipping_tax( (float) $cost, WC_Tax::get_shipping_tax_rates() ) : array();
		$rate  = new WC_Shipping_Rate(
			CycleOrders::SHIPPING,
			/* translators: %d: number of deliveries. */
			sprintf( _n( 'Meal delivery (%d delivery)', 'Meal delivery (%d deliveries)', $first['deliveries'], 'logicweft-meals' ), $first['deliveries'] ),
			0,
			$taxes,
			CycleOrders::SHIPPING,
			0
		);
		$rate->set_cost( $cost ); // A decimal string, as WooCommerce keeps rate costs.
		return $rate;
	}

	/**
	 * The plan line of a package, or null.
	 *
	 * @param mixed $package Package.
	 */
	private static function line( $package ): ?PlanLine {
		if ( ! is_array( $package ) ) {
			return null;
		}
		foreach ( (array) ( $package['contents'] ?? array() ) as $item ) {
			$line = is_array( $item ) ? PlanLine::from_cart_item( $item ) : null;
			if ( null !== $line ) {
				return $line;
			}
		}
		return null;
	}

	/**
	 * Re-checks the plan in the cart before both checkouts place the order (D-011), against the customer's shipping
	 * destination once they entered one.
	 */
	public static function check_cart(): void {
		$item = PlanCart::plan_item( null === WC()->cart ? null : WC()->cart );
		$line = null === $item ? null : PlanLine::from_cart_item( $item );
		if ( null === $line ) {
			return;
		}
		$customer = WC()->customer;
		$postcode = (string) $customer->get_shipping_postcode();
		$country  = (string) $customer->get_shipping_country();
		try {
			PlanCheck::check( $line->plan_id, '' === $postcode ? $line->country : $country, '' === $postcode ? $line->postcode : $postcode, $line->slot_id, $line->start_on, $line->preferences );
		} catch ( ServiceError $e ) {
			wc_add_notice( $e->getMessage(), 'error' );
		}
	}
}
