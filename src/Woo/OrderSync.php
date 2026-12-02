<?php
/**
 * Orders to subscriptions and cycles.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Woo;

use LogicWeft\Meals\Billing\Billing;
use LogicWeft\Meals\Settings\Settings;
use LogicWeft\Meals\Subscriptions\SubscriptionService;
use WC_Order;

/**
 * Keeps subscriptions and cycles in step with their WooCommerce orders (docs/spec.md "Order to subscription"): the
 * first-cycle order creates the subscription on both checkouts' order-processed hooks (D-011); a paid status
 * (`paid_statuses`, D-018) pays its cycle; failed or cancelled before payment cancels it (and a first order's
 * subscription); a full refund refunds a paid cycle. Other orders are left alone.
 */
final class OrderSync {

	/**
	 * Hooks the order events.
	 */
	public static function register(): void {
		add_action( 'woocommerce_checkout_order_processed', array( self::class, 'classic_processed' ), 20, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( self::class, 'block_processed' ), 20, 1 );
		add_action( 'woocommerce_order_status_changed', array( self::class, 'status_changed' ), 20, 4 );
		add_action( 'woocommerce_order_fully_refunded', array( self::class, 'refunded' ), 20, 1 );
	}

	/**
	 * Classic checkout placed an order.
	 *
	 * @param mixed $order_id Order id.
	 * @param mixed $posted   Posted data.
	 * @param mixed $order    Order.
	 */
	public static function classic_processed( $order_id, $posted = null, $order = null ): void {
		unset( $posted );
		$order = $order instanceof WC_Order ? $order : wc_get_order( (int) $order_id );
		if ( $order instanceof WC_Order ) {
			self::create( $order );
		}
	}

	/**
	 * The Checkout block placed an order.
	 *
	 * @param mixed $order Order.
	 */
	public static function block_processed( $order ): void {
		if ( $order instanceof WC_Order ) {
			self::create( $order );
		}
	}

	/**
	 * Creates the subscription of a first-cycle order.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function create( WC_Order $order ): void {
		if ( PlanCart::is_plan_order( $order ) ) {
			( new SubscriptionService() )->create_from_order( $order );
		}
	}

	/**
	 * An order changed status.
	 *
	 * @param mixed $order_id Order id.
	 * @param mixed $from     Old status.
	 * @param mixed $to       New status.
	 * @param mixed $order    Order.
	 */
	public static function status_changed( $order_id, $from, $to, $order = null ): void {
		unset( $from );
		$order = $order instanceof WC_Order ? $order : wc_get_order( (int) $order_id );
		if ( ! $order instanceof WC_Order || ( '' === (string) $order->get_meta( \LogicWeft\Meals\Domain\OrderMeta::SUBSCRIPTION_ID ) && ! PlanCart::is_plan_order( $order ) ) ) {
			return;
		}
		$to = (string) $to;
		if ( in_array( $to, self::paid_statuses(), true ) ) {
			if ( PlanCart::is_plan_order( $order ) && '' === (string) $order->get_meta( \LogicWeft\Meals\Domain\OrderMeta::SUBSCRIPTION_ID ) ) {
				self::create( $order ); // An order paid before its subscription existed (created by staff or code).
				return;
			}
			( new Billing() )->paid( $order );
			return;
		}
		if ( in_array( $to, array( 'cancelled', 'failed' ), true ) ) {
			( new Billing() )->order_cancelled( $order );
		}
	}

	/**
	 * An order was fully refunded.
	 *
	 * @param mixed $order_id Order id.
	 */
	public static function refunded( $order_id ): void {
		$order = wc_get_order( (int) $order_id );
		if ( $order instanceof WC_Order ) {
			( new Billing() )->refunded( $order );
		}
	}

	/**
	 * Order statuses that count as paid (setting `paid_statuses`, D-018), without the `wc-` prefix.
	 *
	 * @return string[]
	 */
	public static function paid_statuses(): array {
		$statuses = Settings::get( Settings::PAID_STATUSES );
		$statuses = is_array( $statuses ) ? $statuses : array( 'processing', 'completed' );
		return array_values( array_map( static fn( $s ): string => preg_replace( '/^wc-/', '', (string) $s ) ?? '', $statuses ) );
	}
}
