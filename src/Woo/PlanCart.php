<?php
/**
 * The plan in the WooCommerce cart.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Woo;

use LogicWeft\Meals\Billing\Billing;
use LogicWeft\Meals\Subscriptions\Engine;
use LogicWeft\Meals\Subscriptions\ServiceError;
use WC_Cart;
use WC_Order;
use WC_Order_Item_Product;

/**
 * Puts a checked plan (PlanCheck) in the cart and keeps the cart a clean first-cycle order (D-010): a cart with a
 * plan holds only that plan, once; other products are refused while it is there ("Finish your meal plan order
 * first."); a plan cannot be added without its start date and delivery details (only through the plans block). The
 * plan's price in the cart is the first cycle's (D-012), and checkout copies the cart data to the order line.
 */
final class PlanCart {

	/**
	 * Set while Meals adds the plan itself.
	 *
	 * @var bool
	 */
	private static bool $adding = false;

	/**
	 * Hooks the cart.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_add_to_cart_validation', array( self::class, 'validate' ), 20, 2 );
		add_action( 'woocommerce_before_calculate_totals', array( self::class, 'prices' ), 20 );
		add_filter( 'woocommerce_get_item_data', array( self::class, 'item_data' ), 10, 2 );
		add_filter( 'woocommerce_cart_item_quantity', array( self::class, 'quantity_field' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( self::class, 'order_line' ), 10, 3 );
		add_filter( 'woocommerce_checkout_registration_required', array( self::class, 'registration_required' ), 20 );
	}

	/**
	 * A meal plan needs an account (My meal plan, later cycles): both checkouts ask a guest to create one (D-201).
	 *
	 * @param mixed $required Whether WooCommerce requires an account.
	 */
	public static function registration_required( $required ): bool {
		return (bool) $required || ( function_exists( 'WC' ) && null !== WC()->cart && null !== self::plan_item( WC()->cart ) );
	}

	/**
	 * Puts a checked plan in the cart: other items are removed first. Returns the cart item key.
	 *
	 * @param PlanLine $line Checked plan.
	 * @throws ServiceError When WooCommerce refuses.
	 */
	public static function add( PlanLine $line ): string {
		if ( ! function_exists( 'WC' ) || null === WC()->cart ) {
			$error = ServiceError::make( 'lwmeals_unavailable', __( 'The cart is not available.', 'logicweft-meals' ), 503 );
			throw $error;
		}
		$cart = WC()->cart;
		if ( ! $cart->is_empty() ) {
			$cart->empty_cart();
		}
		self::$adding = true;
		try {
			$key = $cart->add_to_cart( $line->plan_id, 1, 0, array(), array( PlanLine::CART_KEY => $line->to_array() ) );
		} finally {
			self::$adding = false;
		}
		if ( ! is_string( $key ) || '' === $key ) {
			$error = ServiceError::make( 'lwmeals_bad_request', __( 'The plan could not be added to the cart.', 'logicweft-meals' ), 400 );
			throw $error;
		}
		$cart->calculate_totals();
		return $key;
	}

	/**
	 * Refuses other products while a plan is in the cart, and a plan added without its details.
	 *
	 * @param mixed $passed     Whether WooCommerce lets it in.
	 * @param mixed $product_id Product.
	 */
	public static function validate( $passed, $product_id ): bool {
		if ( ! $passed || self::$adding ) {
			return (bool) $passed;
		}
		if ( null !== Engine::catalog()->plan( (int) $product_id ) ) {
			wc_add_notice( __( 'Choose your start date and delivery details on the meal plans page first.', 'logicweft-meals' ), 'error' );
			return false;
		}
		if ( null !== self::plan_item( WC()->cart ) ) {
			wc_add_notice( __( 'Finish your meal plan order first.', 'logicweft-meals' ), 'error' );
			return false;
		}
		return true;
	}

	/**
	 * Sets the plan item's price to the first cycle's and its quantity to one.
	 *
	 * @param mixed $cart Cart.
	 */
	public static function prices( $cart ): void {
		if ( ! $cart instanceof WC_Cart || ! Engine::ready() ) {
			return;
		}
		foreach ( $cart->get_cart() as $key => $item ) {
			$line = PlanLine::from_cart_item( $item );
			$plan = null === $line ? null : Engine::catalog()->plan( $line->plan_id );
			if ( null === $line || null === $plan || ! isset( $item['data'] ) || ! is_object( $item['data'] ) ) {
				continue;
			}
			if ( (int) ( $item['quantity'] ?? 1 ) !== 1 ) {
				$cart->set_quantity( (string) $key, 1, false );
			}
			$item['data']->set_price( ( new Billing() )->first_cycle( $plan, $line->start_on )['price'] );
		}
	}

	/**
	 * The plan's first delivery, delivery time and preferences under its name in the cart and checkout.
	 *
	 * @param mixed $data Item data.
	 * @param mixed $item Cart item.
	 * @return array<int, array{key: string, value: string}>
	 */
	public static function item_data( $data, $item ): array {
		$data = is_array( $data ) ? $data : array();
		$line = is_array( $item ) ? PlanLine::from_cart_item( $item ) : null;
		if ( null === $line ) {
			return $data;
		}
		$data[] = array(
			'key'   => __( 'First delivery', 'logicweft-meals' ),
			'value' => Emails::day( $line->start_on ),
		);
		$slot   = null === $line->slot_id ? null : Engine::catalog()->slot( $line->slot_id );
		if ( null !== $slot ) {
			$data[] = array(
				'key'   => __( 'Delivery time', 'logicweft-meals' ),
				'value' => $slot->label,
			);
		}
		$labels = \LogicWeft\Meals\Settings\Settings::preferences();
		$prefs  = array_map( static fn( string $k ): string => (string) ( $labels[ $k ] ?? $k ), $line->preferences );
		if ( array() !== $prefs ) {
			$data[] = array(
				'key'   => __( 'Preferences', 'logicweft-meals' ),
				'value' => implode( ', ', $prefs ),
			);
		}
		return $data;
	}

	/**
	 * The plan line's quantity is fixed at one (no quantity field in the classic cart).
	 *
	 * @param mixed $html Field.
	 * @param mixed $key  Cart item key.
	 */
	public static function quantity_field( $html, $key ): string {
		$item = null === WC()->cart ? null : WC()->cart->get_cart_item( (string) $key );
		return is_array( $item ) && null !== PlanLine::from_cart_item( $item ) ? '1' : (string) $html;
	}

	/**
	 * Copies the plan data to the order line (both checkouts, D-011).
	 *
	 * @param mixed $item   Order line.
	 * @param mixed $key    Cart item key.
	 * @param mixed $values Cart item.
	 */
	public static function order_line( $item, $key, $values ): void {
		unset( $key );
		$line = is_array( $values ) ? PlanLine::from_cart_item( $values ) : null;
		if ( null !== $line && $item instanceof WC_Order_Item_Product ) {
			$item->update_meta_data( PlanLine::ITEM_META, wp_json_encode( $line->to_array() ) );
		}
	}

	/**
	 * The cart's plan item, or null.
	 *
	 * @param WC_Cart|null $cart Cart.
	 * @return array<string, mixed>|null
	 */
	public static function plan_item( ?WC_Cart $cart ): ?array {
		if ( null === $cart ) {
			return null;
		}
		foreach ( $cart->get_cart() as $item ) {
			if ( null !== PlanLine::from_cart_item( $item ) ) {
				return $item;
			}
		}
		return null;
	}

	/**
	 * Whether an order is a meal plan order (it has a plan line).
	 *
	 * @param WC_Order $order Order.
	 */
	public static function is_plan_order( WC_Order $order ): bool {
		return null !== PlanLine::from_order( $order );
	}
}
