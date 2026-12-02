<?php
/**
 * The cycle on order pages, emails and the admin.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Woo;

use LogicWeft\Meals\Billing\DeliveryRepository;
use LogicWeft\Meals\Domain\CycleState;
use LogicWeft\Meals\Domain\DeliveryState;
use LogicWeft\Meals\Domain\OrderMeta;
use LogicWeft\Meals\Domain\SubscriptionState;
use LogicWeft\Meals\Subscriptions\CycleRepository;
use LogicWeft\Meals\Subscriptions\Engine;
use LogicWeft\Meals\Subscriptions\SubscriptionRepository;
use WC_Order;

/**
 * Shows a meal plan order's cycle (plan, dates, deliveries) on the order received page and My Account order view,
 * in the customer and admin emails, in a Meals panel on the admin order screen (HPOS and the posts storage) and in
 * an orders-list column (docs/spec.md "Order display").
 */
final class OrderDisplay {

	public const COLUMN = 'lwmeals_cycle';

	/**
	 * Hooks the displays.
	 */
	public static function register(): void {
		add_action( 'woocommerce_order_details_after_order_table', array( self::class, 'page' ), 20 );
		add_action( 'woocommerce_email_after_order_table', array( self::class, 'email' ), 20, 3 );
		if ( is_admin() ) {
			add_action( 'add_meta_boxes', array( self::class, 'meta_box' ), 30 );
			add_filter( 'manage_woocommerce_page_wc-orders_columns', array( self::class, 'columns' ) );
			add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( self::class, 'cell' ), 10, 2 );
			add_filter( 'manage_edit-shop_order_columns', array( self::class, 'columns' ) );
			add_action( 'manage_shop_order_posts_custom_column', array( self::class, 'cell' ), 10, 2 );
		}
	}

	/**
	 * The cycle of a meal plan order, or null.
	 *
	 * @param WC_Order $order Order.
	 * @return array{plan: string, seq: int, kind: string, starts: string, ends: string, first: string, deliveries: int, state: string, subscription: int, subscription_state: string, dates: array<int, array{date: string, state: string}>}|null
	 */
	public static function summary( WC_Order $order ): ?array {
		$cycle_id = (int) $order->get_meta( OrderMeta::CYCLE_ID );
		$cycle    = $cycle_id > 0 ? ( new CycleRepository() )->find( $cycle_id ) : null;
		if ( null === $cycle ) {
			return null;
		}
		$sub        = ( new SubscriptionRepository() )->find( $cycle->subscription_id );
		$plan       = Engine::catalog()->plan( $cycle->plan_id );
		$deliveries = ( new DeliveryRepository() )->for_cycle( $cycle->id );
		$dates      = array();
		foreach ( $deliveries as $delivery ) {
			$dates[] = array(
				'date'  => Emails::day( $delivery->delivery_date ),
				'state' => DeliveryState::labels()[ $delivery->state ] ?? $delivery->state,
			);
		}
		return array(
			'plan'               => null === $plan ? '' : $plan->name,
			'seq'                => $cycle->seq,
			'kind'               => (string) $order->get_meta( OrderMeta::ORDER_KIND ),
			'starts'             => Emails::day( $cycle->period->starts_on ),
			'ends'               => Emails::day( $cycle->period->ends_on ),
			'first'              => Emails::day( $cycle->first_delivery_on ),
			'deliveries'         => count( array_filter( $deliveries, static fn( $d ): bool => ! in_array( $d->state, array( DeliveryState::SKIPPED, DeliveryState::CANCELLED ), true ) ) ),
			'state'              => CycleState::labels()[ $cycle->state ] ?? $cycle->state,
			'subscription'       => null === $sub ? 0 : $sub->id,
			'subscription_state' => null === $sub ? '' : ( SubscriptionState::labels()[ $sub->state ] ?? $sub->state ),
			'dates'              => $dates,
		);
	}

	/**
	 * Order received and My Account order view.
	 *
	 * @param mixed $order Order.
	 */
	public static function page( $order ): void {
		$data = $order instanceof WC_Order ? self::summary( $order ) : null;
		if ( null === $data ) {
			return;
		}
		echo '<section class="lwmeals-order-cycle"><h2>' . esc_html__( 'Your meal plan', 'logicweft-meals' ) . '</h2><p>';
		echo esc_html( self::line( $data ) );
		echo '</p><p><a class="button" href="' . esc_url( AccountTab::url() ) . '">' . esc_html__( 'Open My meal plan', 'logicweft-meals' ) . '</a></p></section>';
	}

	/**
	 * Customer and admin emails.
	 *
	 * @param mixed $order         Order.
	 * @param mixed $sent_to_admin Whether it goes to staff.
	 * @param mixed $plain_text    Plain text.
	 */
	public static function email( $order, $sent_to_admin = false, $plain_text = false ): void {
		unset( $sent_to_admin );
		$data = $order instanceof WC_Order ? self::summary( $order ) : null;
		if ( null === $data ) {
			return;
		}
		if ( $plain_text ) {
			echo "\n" . esc_html( wp_strip_all_tags( __( 'Your meal plan', 'logicweft-meals' ) ) ) . "\n" . esc_html( self::line( $data ) ) . "\n\n";
			return;
		}
		echo '<h2>' . esc_html__( 'Your meal plan', 'logicweft-meals' ) . '</h2><p>' . esc_html( self::line( $data ) ) . '</p>';
	}

	/**
	 * One sentence about the cycle.
	 *
	 * @param array<string, mixed> $data Summary.
	 */
	private static function line( array $data ): string {
		if ( OrderMeta::KIND_EXTRAS === $data['kind'] ) {
			/* translators: 1: plan name, 2: first day, 3: last day. */
			return sprintf( __( 'Extras for your %1$s, %2$s to %3$s.', 'logicweft-meals' ), (string) $data['plan'], (string) $data['starts'], (string) $data['ends'] );
		}
		/* translators: 1: plan name, 2: cycle number, 3: first day, 4: last day, 5: first delivery. */
		return sprintf( __( '%1$s, cycle %2$d: %3$s to %4$s. First delivery %5$s.', 'logicweft-meals' ), (string) $data['plan'], (int) $data['seq'], (string) $data['starts'], (string) $data['ends'], (string) $data['first'] );
	}

	/**
	 * The Meals panel on both order screens.
	 */
	public static function meta_box(): void {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box( 'lwmeals-order-panel', __( 'Meal plan', 'logicweft-meals' ), array( self::class, 'panel' ), $screen, 'side', 'default' );
		}
	}

	/**
	 * The panel.
	 *
	 * @param mixed $post_or_order Post (legacy) or order (HPOS).
	 */
	public static function panel( $post_or_order ): void {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( is_object( $post_or_order ) && isset( $post_or_order->ID ) ? (int) $post_or_order->ID : 0 );
		$data  = $order instanceof WC_Order ? self::summary( $order ) : null;
		if ( null === $data ) {
			echo '<p>' . esc_html__( 'Not a meal plan order.', 'logicweft-meals' ) . '</p>';
			return;
		}
		echo '<p>' . esc_html( self::line( $data ) ) . '</p>';
		/* translators: 1: subscription number, 2: its state. */
		echo '<p>' . esc_html( sprintf( __( 'Subscription #%1$d: %2$s', 'logicweft-meals' ), (int) $data['subscription'], (string) $data['subscription_state'] ) ) . '<br>';
		/* translators: %s: cycle state. */
		echo esc_html( sprintf( __( 'Cycle: %s', 'logicweft-meals' ), (string) $data['state'] ) ) . '</p>';
		if ( array() !== $data['dates'] ) {
			echo '<ul>';
			foreach ( $data['dates'] as $row ) {
				echo '<li>' . esc_html( $row['date'] . ' · ' . $row['state'] ) . '</li>';
			}
			echo '</ul>';
		} else {
			echo '<p>' . esc_html__( 'No deliveries yet: they are written when the cycle is paid.', 'logicweft-meals' ) . '</p>';
		}
	}

	/**
	 * Adds the column after the order status.
	 *
	 * @param mixed $columns Columns.
	 * @return array<string, string>
	 */
	public static function columns( $columns ): array {
		$columns = is_array( $columns ) ? $columns : array();
		$out     = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'order_status' === $key ) {
				$out[ self::COLUMN ] = __( 'Meal plan', 'logicweft-meals' );
			}
		}
		if ( ! isset( $out[ self::COLUMN ] ) ) {
			$out[ self::COLUMN ] = __( 'Meal plan', 'logicweft-meals' );
		}
		return $out;
	}

	/**
	 * The column's cell.
	 *
	 * @param mixed $column Column.
	 * @param mixed $order  Order (HPOS) or post id (legacy).
	 */
	public static function cell( $column, $order ): void {
		if ( self::COLUMN !== $column ) {
			return;
		}
		$order = $order instanceof WC_Order ? $order : wc_get_order( (int) $order );
		$data  = $order instanceof WC_Order ? self::summary( $order ) : null;
		if ( null === $data ) {
			echo '&ndash;';
			return;
		}
		/* translators: 1: cycle number, 2: first day, 3: last day. */
		echo esc_html( sprintf( __( 'Cycle %1$d · %2$s – %3$s', 'logicweft-meals' ), (int) $data['seq'], (string) $data['starts'], (string) $data['ends'] ) );
	}
}
