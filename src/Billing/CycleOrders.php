<?php
/**
 * The WooCommerce orders of cycles.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Billing;

use LogicWeft\Meals\Domain\Cycle;
use LogicWeft\Meals\Domain\OrderMeta;
use LogicWeft\Meals\Domain\Selection;
use LogicWeft\Meals\Domain\Subscription;
use LogicWeft\Meals\Subscriptions\Engine;
use LogicWeft\Meals\Subscriptions\Ports\PlanProduct;
use WC_Customer;
use WC_Order;
use WC_Order_Item_Fee;
use WC_Order_Item_Product;
use WC_Order_Item_Shipping;
use WC_Product;

/**
 * Builds cycle orders through `wc_create_order()` and WC_Order CRUD only (HPOS and legacy storage): the plan line, the
 * delivery fee as a shipping line, extras as product lines, and negative fees for skipped deliveries and credit
 * (docs/spec.md "Pay each cycle"). Lines Meals manages carry the item meta `_lwmeals_line` (`plan`, `extra`,
 * `skipped`, `credit`) so an unpaid order can be brought up to date without touching what the store added. Never call
 * inside Transaction::run(): order storage may open its own transaction.
 */
final class CycleOrders {

	public const LINE_META  = '_lwmeals_line';
	public const EXTRA_META = '_lwmeals_extra';
	public const SHIPPING   = 'lwmeals_delivery';

	/**
	 * The lines of a new cycle order, after `lwmeals_cycle_order_lines`.
	 *
	 * @param Subscription $subscription Subscription.
	 * @param Cycle        $cycle        Cycle.
	 * @param PlanProduct  $plan         The cycle's plan.
	 * @param string       $plan_price   Plan line total.
	 * @param int          $deliveries   Deliveries the order pays for.
	 * @param string       $fee          Delivery fee per delivery.
	 * @param string       $skipped      Value of skipped deliveries to take off.
	 * @param string       $credit       Credit to take off.
	 * @return array<int, array{type: string, name: string, qty: int, total: string, product_id?: int}>
	 */
	public function lines( Subscription $subscription, Cycle $cycle, PlanProduct $plan, string $plan_price, int $deliveries, string $fee, string $skipped, string $credit ): array {
		$pricing = new Pricing( wc_get_price_decimals() );
		$lines   = array(
			array(
				'type'       => 'plan',
				'name'       => $plan->name,
				'qty'        => 1,
				'total'      => $plan_price,
				'product_id' => $plan->id(),
			),
		);
		if ( $deliveries > 0 ) {
			$lines[] = array(
				'type'  => 'shipping',
				/* translators: %d: number of deliveries. */
				'name'  => sprintf( _n( 'Meal delivery (%d delivery)', 'Meal delivery (%d deliveries)', $deliveries, 'logicweft-meals' ), $deliveries ),
				'qty'   => $deliveries,
				'total' => $pricing->delivery_fee( $fee, $deliveries ),
			);
		}
		if ( '0' !== $skipped ) {
			$lines[] = array(
				'type'  => 'skipped',
				'name'  => __( 'Skipped deliveries', 'logicweft-meals' ),
				'qty'   => 1,
				'total' => '-' . $skipped,
			);
		}
		if ( '0' !== $credit ) {
			$lines[] = array(
				'type'  => 'credit',
				'name'  => __( 'Meal plan credit', 'logicweft-meals' ),
				'qty'   => 1,
				'total' => '-' . $credit,
			);
		}
		/**
		 * The lines of a cycle order before it is created.
		 *
		 * @since 0.1.0
		 * @param array        $lines        `{ type: plan|extra|fee|shipping|skipped|credit, name, qty, total, product_id? }`.
		 * @param Cycle        $cycle        Cycle.
		 * @param Subscription $subscription Subscription.
		 */
		$filtered = apply_filters( 'lwmeals_cycle_order_lines', $lines, $cycle, $subscription ); // Hooks::CYCLE_ORDER_LINES.
		return array_values( array_filter( (array) $filtered, 'is_array' ) );
	}

	/**
	 * Creates a pending cycle order from lines.
	 *
	 * @param Subscription                                                                             $subscription Subscription.
	 * @param Cycle                                                                                    $cycle        Cycle (with its id).
	 * @param array<int, array{type: string, name: string, qty: int, total: string, product_id?: int}> $lines        Lines.
	 * @param string                                                                                   $kind         OrderMeta::KIND_CYCLE or KIND_EXTRAS.
	 * @throws \LogicWeft\Meals\Selections\DatabaseError When WooCommerce cannot create the order.
	 */
	public function create( Subscription $subscription, Cycle $cycle, array $lines, string $kind = OrderMeta::KIND_CYCLE ): WC_Order {
		$order = wc_create_order(
			array(
				'customer_id' => $subscription->customer_id,
				'created_via' => 'lwmeals',
				'status'      => 'pending',
			)
		);
		if ( ! $order instanceof WC_Order ) {
			$error = \LogicWeft\Meals\Selections\DatabaseError::of( 'The cycle order could not be created.' );
			throw $error;
		}
		$this->addresses( $order, $subscription );
		foreach ( $lines as $line ) {
			$this->add_line( $order, $line );
		}
		$order->update_meta_data( OrderMeta::SUBSCRIPTION_ID, (string) $subscription->id );
		$order->update_meta_data( OrderMeta::CYCLE_ID, (string) $cycle->id );
		$order->update_meta_data( OrderMeta::ORDER_KIND, $kind );
		$order->update_meta_data( OrderMeta::CYCLE_START, $cycle->period->starts_on->to_string() );
		$order->calculate_totals( true );
		$order->save();
		return $order;
	}

	/**
	 * Brings an unpaid order's Meals lines up to date: the extras of the cycle (or of the extras order), and the
	 * skipped and credit fees. Paid orders are never changed.
	 *
	 * @param WC_Order    $order   Unpaid order.
	 * @param Selection[] $extras  Extras the order pays for.
	 * @param string|null $skipped Skipped value to show (null: leave the line as it is).
	 */
	public function refresh( WC_Order $order, array $extras, ?string $skipped = null ): void {
		if ( $order->is_paid() ) {
			return;
		}
		foreach ( $order->get_items( array( 'line_item', 'fee' ) ) as $item_id => $item ) {
			$type = (string) $item->get_meta( self::LINE_META );
			if ( 'extra' === $type || ( null !== $skipped && 'skipped' === $type ) ) {
				$order->remove_item( $item_id );
			}
		}
		foreach ( self::extra_lines( $extras ) as $line ) {
			$this->add_line( $order, $line );
		}
		if ( null !== $skipped && '0' !== $skipped ) {
			$this->add_line(
				$order,
				array(
					'type'  => 'skipped',
					'name'  => __( 'Skipped deliveries', 'logicweft-meals' ),
					'qty'   => 1,
					'total' => '-' . $skipped,
				)
			);
		}
		$order->calculate_totals( true );
		$order->save();
	}

	/**
	 * Extras as order lines: one per meal and date, at the price picked.
	 *
	 * @param Selection[] $extras Extras.
	 * @return array<int, array{type: string, name: string, qty: int, total: string, product_id: int, extra_key: string}>
	 */
	public static function extra_lines( array $extras ): array {
		$pricing = new Pricing( wc_get_price_decimals() );
		$out     = array();
		foreach ( $extras as $extra ) {
			$meal  = Engine::catalog()->meal( $extra->meal_id );
			$out[] = array(
				'type'       => 'extra',
				/* translators: 1: meal name, 2: delivery date. */
				'name'       => sprintf( __( '%1$s (extra, %2$s)', 'logicweft-meals' ), null === $meal ? '#' . $extra->meal_id : $meal->name, date_i18n( get_option( 'date_format' ), (int) strtotime( $extra->delivery_date->to_string() . ' 12:00' ) ) ),
				'qty'        => $extra->qty,
				'total'      => $pricing->delivery_fee( (string) $extra->price, $extra->qty ),
				'product_id' => $extra->meal_id,
				'extra_key'  => $extra->delivery_date->to_string() . '|' . $extra->meal_id,
			);
		}
		return $out;
	}

	/**
	 * The extras an order carries, "Y-m-d|meal id" => quantity.
	 *
	 * @param WC_Order $order Order.
	 * @return array<string, int>
	 */
	public static function extras_on( WC_Order $order ): array {
		$out = array();
		foreach ( $order->get_items() as $item ) {
			$key = (string) $item->get_meta( self::EXTRA_META );
			if ( '' !== $key && $item instanceof WC_Order_Item_Product ) {
				$out[ $key ] = ( $out[ $key ] ?? 0 ) + (int) $item->get_quantity();
			}
		}
		return $out;
	}

	/**
	 * The order's total as a decimal string.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function total( WC_Order $order ): string {
		$total = wc_format_decimal( (string) $order->get_total(), wc_get_price_decimals() );
		return ( new Pricing( wc_get_price_decimals() ) )->total( '' === $total ? '0' : $total );
	}

	/**
	 * Adds one line.
	 *
	 * @param WC_Order                                                                                         $order Order.
	 * @param array{type: string, name: string, qty: int, total: string, product_id?: int, extra_key?: string} $line  Line.
	 */
	private function add_line( WC_Order $order, array $line ): void {
		$type  = $line['type'];
		$total = wc_format_decimal( $line['total'] );
		if ( 'shipping' === $type ) {
			$item = new WC_Order_Item_Shipping();
			$item->set_method_title( (string) $line['name'] );
			$item->set_method_id( self::SHIPPING );
			$item->set_total( $total );
			$order->add_item( $item );
			return;
		}
		$product = isset( $line['product_id'] ) ? wc_get_product( (int) $line['product_id'] ) : null;
		if ( in_array( $type, array( 'plan', 'extra' ), true ) && $product instanceof WC_Product ) {
			$item = new WC_Order_Item_Product();
			$item->set_product( $product );
			$item->set_name( (string) $line['name'] );
			$item->set_quantity( max( 1, $line['qty'] ) );
			$item->set_subtotal( $total );
			$item->set_total( $total );
			$item->add_meta_data( self::LINE_META, $type, true );
			if ( isset( $line['extra_key'] ) ) {
				$item->add_meta_data( self::EXTRA_META, (string) $line['extra_key'], true );
			}
			$order->add_item( $item );
			return;
		}
		$item = new WC_Order_Item_Fee();
		$item->set_name( (string) $line['name'] );
		$item->set_tax_status( 'none' );
		$item->set_total( $total );
		$item->add_meta_data( self::LINE_META, $type, true );
		$order->add_item( $item );
	}

	/**
	 * Billing from the customer, shipping from the subscription's delivery address.
	 *
	 * @param WC_Order     $order        Order.
	 * @param Subscription $subscription Subscription.
	 */
	private function addresses( WC_Order $order, Subscription $subscription ): void {
		$customer = new WC_Customer( $subscription->customer_id );
		$order->set_billing_first_name( $customer->get_billing_first_name() );
		$order->set_billing_last_name( $customer->get_billing_last_name() );
		$order->set_billing_email( '' !== $customer->get_billing_email() ? $customer->get_billing_email() : $customer->get_email() );
		$order->set_billing_phone( '' !== $customer->get_billing_phone() ? $customer->get_billing_phone() : $subscription->address->phone );
		$order->set_billing_address_1( $customer->get_billing_address_1() );
		$order->set_billing_address_2( $customer->get_billing_address_2() );
		$order->set_billing_city( $customer->get_billing_city() );
		$order->set_billing_state( $customer->get_billing_state() );
		$order->set_billing_postcode( $customer->get_billing_postcode() );
		$order->set_billing_country( $customer->get_billing_country() );
		$address = $subscription->address;
		$order->set_shipping_first_name( $address->first_name );
		$order->set_shipping_last_name( $address->last_name );
		$order->set_shipping_phone( $address->phone );
		$order->set_shipping_address_1( $address->address_1 );
		$order->set_shipping_address_2( $address->address_2 );
		$order->set_shipping_city( $address->city );
		$order->set_shipping_state( $address->state );
		$order->set_shipping_postcode( $address->postcode );
		$order->set_shipping_country( $address->country );
	}
}
