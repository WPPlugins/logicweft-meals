<?php
/**
 * Subscriber cards for the Operator App.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Operator;

use LogicWeft\Meals\DayClose\Days;
use LogicWeft\Meals\Deliveries\Cards;
use LogicWeft\Meals\Deliveries\Cash;
use LogicWeft\Meals\Domain\CycleState;
use LogicWeft\Meals\Domain\Subscription;
use LogicWeft\Meals\Domain\SubscriptionState;
use LogicWeft\Meals\Settings\Settings;

/**
 * `GET ops/subscribers` and `GET ops/subscribers/{id}` (docs/rest.md): the subscription as staff see it, its customer,
 * the actions a manager may take now, its cycles with their orders, holds, upcoming deliveries, history and the
 * panels add-ons register on `lwmeals_subscription_panels`.
 */
final class SubscriberCards {

	/**
	 * Manager actions by subscription state (the subscription services refuse what their rules do not allow).
	 */
	private const ACTIONS = array(
		SubscriptionState::PENDING     => array( 'cancel', 'details', 'note' ),
		SubscriptionState::ACTIVE      => array( 'skip', 'unskip', 'pause', 'plan', 'cancel', 'details', 'picks', 'note' ),
		SubscriptionState::PAUSED      => array( 'resume', 'plan', 'cancel', 'details', 'note' ),
		SubscriptionState::PAYMENT_DUE => array( 'cancel', 'details', 'note' ),
		SubscriptionState::LAPSED      => array( 'cancel', 'note' ),
		SubscriptionState::CANCELLED   => array( 'note' ),
	);

	/**
	 * Cards for rows from SubscriberRepository::search().
	 *
	 * @param array<int, array<string, mixed>> $rows Rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function cards( array $rows ): array {
		$due   = SubscriberRepository::due_cycles( array_map( static fn( array $r ): int => (int) $r['id'], $rows ) );
		$zones = SubscriberRepository::zone_names();
		$slots = \LogicWeft\Meals\Deliveries\DeliveryRepository::slots();
		return array_map( static fn( array $row ): array => self::card( $row, $due[ (int) $row['id'] ] ?? null, $zones, $slots ), $rows );
	}

	/**
	 * One card.
	 *
	 * @param array<string, mixed>             $row   Subscription row with customer_name and customer_email.
	 * @param array<string, mixed>|null        $due   Its cycle waiting for payment.
	 * @param array<int, string>               $zones Zone names.
	 * @param array<int, array<string, mixed>> $slots Slot rows.
	 * @return array<string, mixed>
	 */
	public static function card( array $row, ?array $due, array $zones, array $slots ): array {
		$sub    = Subscription::from_row( $row );
		$labels = Settings::preferences();
		$caps   = current_user_can( \LogicWeft\Meals\Install\Roles::CAP_MANAGE_SUBSCRIPTIONS );
		$slot   = null === $sub->slot_id ? null : ( $slots[ $sub->slot_id ] ?? null );
		return array(
			'id'            => $sub->id,
			'state'         => $sub->state,
			'plan'          => self::plan( $sub->plan_id ),
			'slot'          => null === $slot ? null : Cards::slot( $slot ),
			'zone'          => null === $sub->zone_id ? null : array(
				'id'   => $sub->zone_id,
				'name' => $zones[ $sub->zone_id ] ?? '',
			),
			'address'       => $sub->address->to_array() + array( 'lines' => Cards::lines( $sub->address ) ),
			'preferences'   => array_map(
				static fn( string $key ): array => array(
					'key'   => $key,
					'label' => $labels[ $key ] ?? $key,
				),
				$sub->preferences
			),
			'started_on'    => $sub->started_on->to_string(),
			'next_cycle_on' => $sub->next_cycle_on?->to_string(),
			'paused'        => null === $sub->paused_from || null === $sub->paused_until ? null : array(
				'from'  => $sub->paused_from->to_string(),
				'until' => $sub->paused_until->to_string(),
			),
			'pending_plan'  => null === $sub->pending_plan_id ? null : self::plan( $sub->pending_plan_id ),
			'credit'        => Cash::money( Cash::fixed( $sub->credit ) ),
			'due'           => null === $due ? null : array(
				'cycle_id' => (int) $due['id'],
				'state'    => (string) $due['state'],
				'amount'   => Cash::money( Cash::fixed( (string) $due['amount'] ) ),
				'version'  => (int) $due['version'],
			),
			'actions'       => $caps ? array_merge( self::ACTIONS[ $sub->state ] ?? array( 'note' ), null === $due ? array() : array( 'mark_paid' ) ) : array(),
			'version'       => $sub->version,
			'customer'      => array(
				'id'    => $sub->customer_id,
				'name'  => (string) ( $row['customer_name'] ?? '' ) !== '' ? (string) $row['customer_name'] : trim( $sub->address->first_name . ' ' . $sub->address->last_name ),
				'email' => (string) ( $row['customer_email'] ?? '' ),
				'phone' => $sub->address->phone,
			),
		);
	}

	/**
	 * The detail: the card plus cycles, holds, upcoming deliveries, history, the staff note and add-on panels.
	 *
	 * @param array<string, mixed> $row Subscription row.
	 * @return array<string, mixed>
	 */
	public static function detail( array $row ): array {
		$id     = (int) $row['id'];
		$cycles = SubscriberRepository::cycles( $id );
		$due    = SubscriberRepository::due_cycles( array( $id ) )[ $id ] ?? null;
		$card   = self::card( $row, $due, SubscriberRepository::zone_names(), \LogicWeft\Meals\Deliveries\DeliveryRepository::slots() );
		$today  = Days::today();
		$weeks  = max( 1, min( 12, (int) Settings::get( Settings::WEEKS_SHOWN ) ) );
		$sub    = Subscription::from_row( $row );
		return $card + array(
			'timezone'   => wp_timezone_string(),
			'upcoming'   => Cards::cards( SubscriberRepository::deliveries( $id, $today, Days::shift( $today, 7 * $weeks ) ), false ),
			'cycles'     => array_map( array( self::class, 'cycle' ), $cycles ),
			'holds'      => array_map(
				static fn( array $h ): array => array(
					'kind'      => (string) $h['kind'],
					'starts_on' => (string) $h['starts_on'],
					'ends_on'   => (string) $h['ends_on'],
					'reason'    => (string) $h['reason'],
				),
				SubscriberRepository::holds( $id, $today )
			),
			'history'    => array_map(
				static fn( array $e ): array => array(
					'at'   => \LogicWeft\Meals\Production\ProductionView::iso( (string) $e['created_at'] ),
					'type' => (string) $e['type'],
					'data' => self::payload( (string) $e['payload_json'] ),
				),
				SubscriberRepository::history( $id )
			),
			'staff_note' => (string) ( $row['staff_note'] ?? '' ),
			'panels'     => self::panels( $sub ),
		);
	}

	/**
	 * `CycleCard` (docs/rest.md) with its order's number, status and links.
	 *
	 * @param array<string, mixed> $row Cycle row.
	 * @return array<string, mixed>
	 */
	public static function cycle( array $row ): array {
		$order = (int) $row['order_id'] > 0 ? wc_get_order( (int) $row['order_id'] ) : false;
		$card  = array(
			'id'             => (int) $row['id'],
			'seq'            => (int) $row['seq'],
			'starts_on'      => (string) $row['starts_on'],
			'ends_on'        => (string) $row['ends_on'],
			'state'          => (string) $row['state'],
			'amount'         => Cash::money( Cash::fixed( (string) $row['amount'] ) ),
			'credit_applied' => Cash::money( Cash::fixed( (string) $row['credit_applied'] ) ),
			'skipped_value'  => Cash::money( Cash::fixed( (string) $row['skipped_value'] ) ),
			'order'          => null,
			'extras_order'   => null,
			'cutoff_at'      => null === $row['cutoff_at'] ? null : \LogicWeft\Meals\Production\ProductionView::iso( (string) $row['cutoff_at'] ),
			'payable'        => CycleState::is_payable( (string) $row['state'] ),
			'version'        => (int) $row['version'],
		);
		if ( $order instanceof \WC_Order ) {
			$card['order'] = array(
				'id'       => $order->get_id(),
				'number'   => (string) $order->get_order_number(),
				'status'   => $order->get_status(),
				'pay_url'  => $order->needs_payment() ? $order->get_checkout_payment_url() : null,
				'view_url' => current_user_can( 'manage_woocommerce' ) ? $order->get_edit_order_url() : null,
			);
		}
		return $card;
	}

	/**
	 * An event payload as an array.
	 *
	 * @param string $json Stored JSON.
	 * @return array<mixed>
	 */
	private static function payload( string $json ): array {
		$data = json_decode( $json, true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * A plan's id and name.
	 *
	 * @param int $plan_id Plan product id.
	 * @return array{id: int, name: string}
	 */
	public static function plan( int $plan_id ): array {
		$title = get_the_title( $plan_id );
		return array(
			'id'   => $plan_id,
			/* translators: %d: product id. */
			'name' => '' !== $title ? html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ) : sprintf( __( 'Plan #%d', 'logicweft-meals' ), $plan_id ),
		);
	}

	/**
	 * Add-on panels: `{ id, title, data }` from `lwmeals_subscription_panels` entries `{ id, title, render }`.
	 *
	 * @param Subscription $subscription Subscription.
	 * @return array<int, array{id: string, title: string, data: array<mixed>}>
	 */
	public static function panels( Subscription $subscription ): array {
		/**
		 * Extra panels on the Operator App's subscriber screen: `{ id, title, render: callable( Subscription ): array }`.
		 * The array the callable returns is sent to the app as the panel's `data`; a JavaScript component registered
		 * with `LwmealsOps.registerSubscriberPanel()` under the same id draws it.
		 *
		 * @since 0.1.0
		 * @param array<int, array<string, mixed>> $panels       Panels.
		 * @param Subscription                     $subscription The subscription.
		 */
		$panels = apply_filters( 'lwmeals_subscription_panels', array(), $subscription ); // Hooks::SUBSCRIPTION_PANELS.
		$out    = array();
		foreach ( (array) $panels as $panel ) {
			if ( ! is_array( $panel ) || ! is_string( $panel['id'] ?? null ) || 1 !== preg_match( '/^[a-z][a-z0-9_-]{0,63}$/', $panel['id'] ) || ! is_callable( $panel['render'] ?? null ) ) {
				continue;
			}
			$data  = call_user_func( $panel['render'], $subscription );
			$out[] = array(
				'id'    => $panel['id'],
				'title' => is_string( $panel['title'] ?? null ) ? $panel['title'] : $panel['id'],
				'data'  => is_array( $data ) ? $data : array(),
			);
		}
		return $out;
	}
}
