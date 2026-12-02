<?php
/**
 * What customers and staff do to a subscription.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Subscriptions;

use InvalidArgumentException;
use LogicWeft\Meals\Billing\Billing;
use LogicWeft\Meals\Billing\Deliveries;
use LogicWeft\Meals\Billing\DeliveryRepository;
use LogicWeft\Meals\Domain\Address;
use LogicWeft\Meals\Domain\Cycle;
use LogicWeft\Meals\Domain\CycleState;
use LogicWeft\Meals\Domain\DeliveryState;
use LogicWeft\Meals\Domain\Hold;
use LogicWeft\Meals\Domain\HoldKind;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\OrderMeta;
use LogicWeft\Meals\Domain\PlanRules;
use LogicWeft\Meals\Domain\Subscription;
use LogicWeft\Meals\Domain\SubscriptionState;
use LogicWeft\Meals\Domain\Values;
use LogicWeft\Meals\Selections\Audit;
use LogicWeft\Meals\Selections\Clock;
use LogicWeft\Meals\Selections\EventLog;
use LogicWeft\Meals\Selections\KitchenDays;
use LogicWeft\Meals\Selections\SlotLoad;
use LogicWeft\Meals\Selections\Transaction;
use LogicWeft\Meals\Settings\Settings;
use LogicWeft\Meals\Subscriptions\Ports\PlanProduct;
use LogicWeft\Meals\Woo\Emails;
use LogicWeft\Meals\Woo\PlanLine;
use WC_Order;

/**
 * Subscription changes over the state machine (docs/spec.md "Skips and pauses", "Changes"): every write checks the
 * version the caller saw (409 with the current card otherwise), the cut-off of the dates it touches (staff may act
 * after it), and the plan's and settings' rules; deliveries, selections and capacity change in the same transaction;
 * hooks, emails and order changes follow the commit. `$staff` is a manager acting for the customer (audited).
 */
final class SubscriptionService {

	/**
	 * The last event written by end_pause() (for its email).
	 *
	 * @var int
	 */
	private int $last_seq = 0;

	/**
	 * Constructor.
	 *
	 * @param SubscriptionRepository $subscriptions Subscriptions.
	 * @param CycleRepository        $cycles        Cycles.
	 * @param HoldRepository         $holds         Holds.
	 * @param States                 $states        State changes.
	 * @param Schedule               $schedule      Dates.
	 * @param Deliveries             $deliveries    Delivery writer.
	 * @param Billing                $billing       Billing.
	 * @param KitchenDays            $kitchen       Kitchen days.
	 * @param SlotLoad               $slots         Slot load.
	 * @param DeliveryRepository     $delivery_rows Delivery rows.
	 */
	public function __construct(
		private readonly SubscriptionRepository $subscriptions = new SubscriptionRepository(),
		private readonly CycleRepository $cycles = new CycleRepository(),
		private readonly HoldRepository $holds = new HoldRepository(),
		private readonly States $states = new States(),
		private readonly Schedule $schedule = new Schedule(),
		private readonly Deliveries $deliveries = new Deliveries(),
		private readonly Billing $billing = new Billing(),
		private readonly KitchenDays $kitchen = new KitchenDays(),
		private readonly SlotLoad $slots = new SlotLoad(),
		private readonly DeliveryRepository $delivery_rows = new DeliveryRepository(),
	) {}

	/**
	 * Creates the subscription (`pending`) and its first cycle (`awaiting_payment`) from a first-cycle order placed on
	 * either checkout (D-011). Once per order; returns the existing subscription on a repeat. Null when the order holds
	 * no plan.
	 *
	 * @param WC_Order $order Order.
	 */
	public function create_from_order( WC_Order $order ): ?Subscription {
		$existing = $this->subscriptions->by_first_order( $order->get_id() );
		if ( null !== $existing ) {
			return $existing;
		}
		$line = PlanLine::from_order( $order );
		$plan = null === $line ? null : Engine::catalog()->plan( $line->plan_id );
		if ( null === $line || null === $plan || $order->get_customer_id() < 1 ) {
			return null;
		}
		$first           = $this->billing->first_cycle( $plan, $line->start_on );
		$period          = $first['period'];
		$address         = self::order_address( $order );
		$created         = Transaction::run(
			function () use ( $order, $line, $plan, $period, $address ): array {
				$id       = $this->subscriptions->insert(
					array(
						'customer_id'    => $order->get_customer_id(),
						'plan_id'        => $plan->id(),
						'state'          => SubscriptionState::PENDING,
						'slot_id'        => $line->slot_id,
						'zone_id'        => $line->zone_id,
						'address_json'   => $address->to_json(),
						'preferences'    => implode( ',', $line->preferences ),
						'started_on'     => $line->start_on->to_string(),
						'next_cycle_on'  => Engine::calendar()->next_period( $plan->rules, $period )->starts_on->to_string(),
						'first_order_id' => $order->get_id(),
					)
				);
				$cycle_id = $this->cycles->insert(
					array(
						'subscription_id'   => $id,
						'seq'               => 1,
						'plan_id'           => $plan->id(),
						'starts_on'         => $period->starts_on->to_string(),
						'ends_on'           => $period->ends_on->to_string(),
						'first_delivery_on' => $line->start_on->to_string(),
						'cutoff_at'         => Clock::sql( $this->schedule->cutoff( $plan->rules, $line->start_on ) ),
						'state'             => CycleState::AWAITING_PAYMENT,
						'order_id'          => $order->get_id(),
						'amount'            => \LogicWeft\Meals\Billing\CycleOrders::total( $order ),
						'invoiced_at'       => Clock::sql( Clock::now() ),
					)
				);
				$sub      = $this->subscriptions->find( $id, true );
				if ( null === $sub ) {
					$error = Conflict::of( 'subscription', $id );
					throw $error;
				}
				$sub   = $this->subscriptions->update( $sub, array( 'current_cycle_id' => $cycle_id ) );
				$cycle = $this->cycles->find( $cycle_id );
				EventLog::record( 'subscription.created', 'subscription', $id, array( 'order_id' => $order->get_id() ) );
				Audit::record(
					'subscription.created',
					'subscription',
					$id,
					null,
					array(
						'state'   => SubscriptionState::PENDING,
						'plan_id' => $plan->id(),
					)
				);
				return array( $sub, $cycle );
			}
		);
		[ $sub, $cycle ] = $created;
		$order->update_meta_data( OrderMeta::SUBSCRIPTION_ID, (string) $sub->id );
		$order->update_meta_data( OrderMeta::CYCLE_ID, (string) ( null === $cycle ? 0 : $cycle->id ) );
		$order->update_meta_data( OrderMeta::ORDER_KIND, OrderMeta::KIND_FIRST );
		$order->update_meta_data( OrderMeta::CYCLE_START, $period->starts_on->to_string() );
		$order->save();
		/**
		 * The first order was created; the subscription is `pending`.
		 *
		 * @since 0.1.0
		 * @param Subscription $subscription Subscription.
		 * @param WC_Order     $order        First order.
		 */
		do_action( 'lwmeals_subscription_created', $sub, $order ); // Hooks::SUBSCRIPTION_CREATED.
		if ( null !== $cycle ) {
			/**
			 * A cycle row was created (after the commit).
			 *
			 * @since 0.1.0
			 * @param Cycle        $cycle        Cycle.
			 * @param Subscription $subscription Subscription.
			 */
			do_action( 'lwmeals_cycle_created', $cycle, $sub ); // Hooks::CYCLE_CREATED.
		}
		if ( $order->is_paid() ) {
			$this->billing->paid( $order );
		}
		return $this->subscriptions->find( $sub->id );
	}

	/**
	 * Skips one delivery date.
	 *
	 * @param int       $id      Subscription.
	 * @param LocalDate $date    Day.
	 * @param int       $version Version the caller saw.
	 * @param int       $user_id Who.
	 * @param bool      $staff   A manager acting for the customer.
	 * @throws ServiceError When refused.
	 */
	public function skip( int $id, LocalDate $date, int $version, int $user_id, bool $staff = false ): Subscription {
		$sub  = $this->open( $id, $version, array( SubscriptionState::PENDING, SubscriptionState::ACTIVE, SubscriptionState::PAUSED, SubscriptionState::PAYMENT_DUE ) );
		$plan = $this->plan_for( $sub, $date );
		$this->delivery_date( $sub, $plan, $date );
		if ( ! $staff && ! $this->schedule->is_open( $plan, $date ) ) {
			$error = ServiceError::past_cutoff( array( 'dates' => array( $date->to_string() ) ) );
			throw $error;
		}
		if ( HoldRepository::held( $this->holds->for_subscription( $sub->id, $date, $date ), $date ) ) {
			return $sub;
		}
		$this->kitchen->ensure_all( array( $date ) );
		$saved = $this->write(
			$sub,
			function ( Subscription $locked ) use ( $date, $user_id, $staff ): Subscription {
				$this->kitchen->lock( array( $date ) );
				$this->holds->insert( new Hold( 0, $locked->id, HoldKind::SKIP, $date, $date, '', $user_id > 0 ? $user_id : null ) );
				$this->deliveries->hold_date( $locked, $date, $user_id );
				EventLog::record( 'delivery.skipped', 'subscription', $locked->id, array( 'date' => $date->to_string() ) );
				if ( $staff ) {
					Audit::record( 'subscription.skip', 'subscription', $locked->id, null, array( 'date' => $date->to_string() ), 'staff' );
				}
				return $this->subscriptions->update( $locked, array() );
			}
		);
		/**
		 * One delivery date was skipped.
		 *
		 * @since 0.1.0
		 * @param Subscription $subscription Subscription.
		 * @param LocalDate    $date         Day.
		 * @param int          $user_id      Who.
		 */
		do_action( 'lwmeals_delivery_skipped', $saved, $date, $user_id ); // Hooks::DELIVERY_SKIPPED.
		$this->billing->held( $saved, array( $date ) );
		return $this->subscriptions->find( $saved->id ) ?? $saved;
	}

	/**
	 * Undoes a skip before its cut-off; the guard takes the places again (409 when full).
	 *
	 * @param int       $id      Subscription.
	 * @param LocalDate $date    Day.
	 * @param int       $version Version the caller saw.
	 * @param int       $user_id Who.
	 * @param bool      $staff   A manager acting for the customer.
	 * @throws ServiceError When refused.
	 */
	public function unskip( int $id, LocalDate $date, int $version, int $user_id, bool $staff = false ): Subscription {
		$sub  = $this->open( $id, $version, array( SubscriptionState::PENDING, SubscriptionState::ACTIVE, SubscriptionState::PAUSED, SubscriptionState::PAYMENT_DUE ) );
		$plan = $this->plan_for( $sub, $date );
		$skip = $this->holds->skip_on( $sub->id, $date );
		if ( null === $skip ) {
			return $sub;
		}
		if ( ! $staff && ! $this->schedule->is_open( $plan, $date ) ) {
			$error = ServiceError::past_cutoff( array( 'dates' => array( $date->to_string() ) ) );
			throw $error;
		}
		$cycle = $this->cycles->covering( $sub->id, $date );
		$this->deliveries->prepare( $sub, array( $date ) );
		$saved = $this->write(
			$sub,
			function ( Subscription $locked ) use ( $date, $skip, $cycle, $plan, $user_id ): Subscription {
				$this->kitchen->lock( array( $date ) );
				$this->holds->delete( $skip->id );
				if ( ! $locked->is_paused_on( $date ) ) {
					$this->deliveries->restore_date( $locked, $cycle, $plan, $date, true, $user_id );
				}
				EventLog::record( 'delivery.unskipped', 'subscription', $locked->id, array( 'date' => $date->to_string() ) );
				return $this->subscriptions->update( $locked, array() );
			}
		);
		/**
		 * A skip was undone before its cut-off.
		 *
		 * @since 0.1.0
		 * @param Subscription $subscription Subscription.
		 * @param LocalDate    $date         Day.
		 * @param int          $user_id      Who.
		 */
		do_action( 'lwmeals_delivery_unskipped', $saved, $date, $user_id ); // Hooks::DELIVERY_UNSKIPPED.
		$this->billing->unheld( $saved, array( $date ) );
		return $this->subscriptions->find( $saved->id ) ?? $saved;
	}

	/**
	 * Pauses deliveries from one day to another (inclusive).
	 *
	 * @param int       $id      Subscription.
	 * @param LocalDate $from    First paused day.
	 * @param LocalDate $until   Last paused day.
	 * @param int       $version Version the caller saw.
	 * @param int       $user_id Who.
	 * @param bool      $staff   A manager acting for the customer.
	 * @throws ServiceError When refused.
	 */
	public function pause( int $id, LocalDate $from, LocalDate $until, int $version, int $user_id, bool $staff = false ): Subscription {
		if ( ! $staff && ! (bool) Settings::get( Settings::ALLOW_PAUSE ) ) {
			throw ServiceError::forbidden();
		}
		if ( $until->compare( $from ) < 0 || $from->days_until( $until ) > 366 ) {
			$error = ServiceError::make( 'lwmeals_bad_request', __( 'Choose a pause that ends after it starts, within a year.', 'logicweft-meals' ), 400, array( 'fields' => array( 'until' ) ) );
			throw $error;
		}
		$sub = $this->open( $id, $version, array( SubscriptionState::PENDING, SubscriptionState::ACTIVE, SubscriptionState::PAYMENT_DUE ) );
		if ( null !== $sub->paused_until && $sub->paused_until->compare( Schedule::today() ) >= 0 ) {
			$error = ServiceError::make( 'lwmeals_transition', __( 'This meal plan is already paused. Resume it first.', 'logicweft-meals' ), 422 );
			throw $error;
		}
		$plan  = $this->plan_for( $sub, $from );
		$dates = $this->plan_dates( $sub, $plan, $from, $until );
		$first = $dates[0] ?? null;
		if ( ! $staff && null !== $first && ! $this->schedule->is_open( $plan, $first ) ) {
			$error = ServiceError::past_cutoff( array( 'dates' => array( $first->to_string() ) ) );
			throw $error;
		}
		$existing = $this->holds->for_subscription( $sub->id, $from, $until );
		$dates    = array_values( array_filter( $dates, fn( LocalDate $d ): bool => ! HoldRepository::held( $existing, $d ) && ( $staff || $this->schedule->is_open( $plan, $d ) ) ) );
		$this->kitchen->ensure_all( $dates );
		$hold  = null;
		$seq   = 0;
		$saved = $this->write(
			$sub,
			function ( Subscription $locked ) use ( $from, $until, $dates, $user_id, &$hold, &$seq ): Subscription {
				$this->kitchen->lock( $dates );
				$hold = $this->holds->insert( new Hold( 0, $locked->id, HoldKind::PAUSE, $from, $until, '', $user_id > 0 ? $user_id : null ) );
				foreach ( $dates as $date ) {
					$this->deliveries->hold_date( $locked, $date, $user_id );
				}
				$seq = EventLog::record(
					'subscription.paused',
					'subscription',
					$locked->id,
					array(
						'from'  => $from->to_string(),
						'until' => $until->to_string(),
					)
				);
				Audit::record(
					'subscription.pause',
					'subscription',
					$locked->id,
					null,
					array(
						'from'  => $from->to_string(),
						'until' => $until->to_string(),
					)
				);
				$fields = array(
					'paused_from'  => $from->to_string(),
					'paused_until' => $until->to_string(),
				);
				if ( SubscriptionState::ACTIVE === $locked->state && $from->compare( Schedule::today() ) <= 0 ) {
					return $this->states->subscription( $locked, SubscriptionState::PAUSED, 'paused', $fields );
				}
				return $this->subscriptions->update( $locked, $fields );
			}
		);
		if ( $hold instanceof Hold ) {
			/**
			 * A pause was set (by the customer or staff).
			 *
			 * @since 0.1.0
			 * @param Subscription $subscription Subscription.
			 * @param Hold         $pause        The pause.
			 * @param int          $user_id      Who.
			 */
			do_action( 'lwmeals_subscription_paused', $saved, $hold, $user_id ); // Hooks::SUBSCRIPTION_PAUSED.
		}
		$this->billing->held( $saved, $dates );
		Emails::queue( Emails::PAUSED, 'event', $seq, $saved->id );
		return $this->subscriptions->find( $saved->id ) ?? $saved;
	}

	/**
	 * Ends a pause early: from the next date whose cut-off is ahead, deliveries come back (flagged when a slot or the
	 * kitchen is full).
	 *
	 * @param int  $id      Subscription.
	 * @param int  $version Version the caller saw.
	 * @param int  $user_id Who.
	 * @param bool $staff   A manager acting for the customer.
	 * @throws ServiceError When refused.
	 */
	public function resume( int $id, int $version, int $user_id, bool $staff = false ): Subscription {
		$sub = $this->open( $id, $version, array( SubscriptionState::PENDING, SubscriptionState::ACTIVE, SubscriptionState::PAUSED, SubscriptionState::PAYMENT_DUE ) );
		if ( null === $sub->paused_from || null === $sub->paused_until ) {
			$error = ServiceError::make( 'lwmeals_transition', __( 'This meal plan is not paused.', 'logicweft-meals' ), 422 );
			throw $error;
		}
		$saved = $this->end_pause( $sub, $user_id, $staff ? 'staff' : 'customer' );
		Emails::queue( Emails::RESUMED, 'event', $this->last_seq, $saved->id );
		return $saved;
	}

	/**
	 * Ends a subscription's pause now (resume(), or the job when the pause ran out). Returns it as saved.
	 *
	 * @param Subscription $sub     Subscription with a pause.
	 * @param int          $user_id Who.
	 * @param string       $reason  Reason code.
	 */
	public function end_pause( Subscription $sub, int $user_id, string $reason ): Subscription {
		$from  = $sub->paused_from ?? Schedule::today();
		$until = $sub->paused_until ?? Schedule::today();
		$plan  = $this->plan_for( $sub, $from );
		$back  = array();
		$start = null;
		$skips = array_filter( $this->holds->for_subscription( $sub->id, $from, $until ), static fn( Hold $h ): bool => HoldKind::SKIP === $h->kind );
		foreach ( $this->plan_dates( $sub, $plan, Schedule::today()->compare( $from ) > 0 ? Schedule::today() : $from, $until ) as $date ) {
			if ( $this->schedule->is_open( $plan, $date ) ) {
				$start = $start ?? $date;
				if ( ! HoldRepository::held( $skips, $date ) ) {
					$back[] = $date;
				}
			}
		}
		$this->deliveries->prepare( $sub, $back );
		$pause = null;
		foreach ( $this->holds->for_subscription( $sub->id, $from, $until ) as $hold ) {
			if ( HoldKind::PAUSE === $hold->kind && $hold->starts_on->equals( $from ) ) {
				$pause = $hold;
			}
		}
		$saved = $this->write(
			$sub,
			function ( Subscription $locked ) use ( $pause, $start, $back, $plan, $user_id, $reason ): Subscription {
				$this->kitchen->lock( $back );
				if ( null !== $pause ) {
					if ( null === $start || $start->compare( $pause->starts_on ) <= 0 ) {
						if ( null === $start ) {
							// Nothing left to give back: the pause ran its course.
							$this->holds->end_on( $pause->id, $pause->ends_on );
						} else {
							$this->holds->delete( $pause->id );
						}
					} else {
						$this->holds->end_on( $pause->id, $start->add_days( -1 ) );
					}
				}
				$fields = array(
					'paused_from'  => null,
					'paused_until' => null,
				);
				if ( SubscriptionState::PAUSED === $locked->state ) {
					$locked = $this->states->subscription( $locked, SubscriptionState::ACTIVE, $reason, $fields );
				} else {
					$locked = $this->subscriptions->update( $locked, $fields );
				}
				foreach ( $back as $date ) {
					$this->deliveries->restore_date( $locked, $this->cycles->covering( $locked->id, $date ), $plan, $date, false, $user_id );
				}
				$this->last_seq = EventLog::record( 'subscription.resumed', 'subscription', $locked->id, array( 'from' => null === $start ? null : $start->to_string() ) );
				return $locked;
			}
		);
		/**
		 * A pause ended early or on time.
		 *
		 * @since 0.1.0
		 * @param Subscription $subscription Subscription.
		 * @param int          $user_id      Who (0 for the job).
		 */
		do_action( 'lwmeals_subscription_resumed', $saved, $user_id ); // Hooks::SUBSCRIPTION_RESUMED.
		$this->billing->unheld( $saved, $back );
		return $this->subscriptions->find( $saved->id ) ?? $saved;
	}

	/**
	 * Changes the plan from the next cycle.
	 *
	 * @param int  $id      Subscription.
	 * @param int  $plan_id New plan.
	 * @param int  $version Version the caller saw.
	 * @param int  $user_id Who.
	 * @param bool $staff   A manager acting for the customer.
	 * @throws ServiceError When refused.
	 */
	public function change_plan( int $id, int $plan_id, int $version, int $user_id, bool $staff = false ): Subscription {
		if ( ! $staff && ! (bool) Settings::get( Settings::ALLOW_PLAN_CHANGE ) ) {
			throw ServiceError::forbidden();
		}
		$sub = $this->open( $id, $version, array( SubscriptionState::PENDING, SubscriptionState::ACTIVE, SubscriptionState::PAUSED, SubscriptionState::PAYMENT_DUE ) );
		if ( null === Engine::catalog()->plan( $plan_id ) ) {
			$error = ServiceError::make( 'lwmeals_bad_request', __( 'That plan is not available.', 'logicweft-meals' ), 400, array( 'fields' => array( 'plan_id' ) ) );
			throw $error;
		}
		$from  = $sub->plan_id;
		$saved = $this->write(
			$sub,
			function ( Subscription $locked ) use ( $plan_id, $user_id ): Subscription {
				Audit::record(
					'subscription.plan',
					'subscription',
					$locked->id,
					array(
						'plan_id'         => $locked->plan_id,
						'pending_plan_id' => $locked->pending_plan_id,
					),
					array( 'pending_plan_id' => $plan_id ),
					$user_id === $locked->customer_id ? 'customer' : 'staff'
				);
				return $this->subscriptions->update( $locked, array( 'pending_plan_id' => $plan_id === $locked->plan_id ? null : $plan_id ) );
			}
		);
		/**
		 * A change of plan was scheduled for the next cycle.
		 *
		 * @since 0.1.0
		 * @param Subscription $subscription Subscription.
		 * @param int          $from_plan    Current plan.
		 * @param int          $to_plan      Plan from the next cycle.
		 */
		do_action( 'lwmeals_plan_changed', $saved, $from, $plan_id ); // Hooks::PLAN_CHANGED.
		return $saved;
	}

	/**
	 * Cancels: future cycles stop, unpaid cycle orders are cancelled; deliveries already paid for still go out.
	 *
	 * @param int    $id      Subscription.
	 * @param string $reason  A key from `cancel_reasons`, or "".
	 * @param int    $version Version the caller saw.
	 * @param int    $user_id Who.
	 * @param bool   $staff   A manager acting for the customer.
	 * @throws ServiceError When refused.
	 */
	public function cancel( int $id, string $reason, int $version, int $user_id, bool $staff = false ): Subscription {
		if ( ! $staff && ! (bool) Settings::get( Settings::ALLOW_CANCEL ) ) {
			throw ServiceError::forbidden();
		}
		if ( '' !== $reason && ! array_key_exists( $reason, Settings::cancel_reasons() ) ) {
			$error = ServiceError::make( 'lwmeals_bad_request', __( 'Choose a reason from the list.', 'logicweft-meals' ), 400, array( 'fields' => array( 'reason' ) ) );
			throw $error;
		}
		$sub    = $this->open( $id, $version, array( SubscriptionState::PENDING, SubscriptionState::ACTIVE, SubscriptionState::PAUSED, SubscriptionState::PAYMENT_DUE, SubscriptionState::LAPSED ) );
		$unpaid = array();
		$saved  = $this->write(
			$sub,
			function ( Subscription $locked ) use ( $reason, &$unpaid ): Subscription {
				foreach ( $this->cycles->for_subscription( $locked->id ) as $cycle ) {
					if ( in_array( $cycle->state, array( CycleState::SCHEDULED, CycleState::AWAITING_PAYMENT, CycleState::OVERDUE ), true ) ) {
						$cycle    = $this->cycles->find( $cycle->id, true ) ?? $cycle;
						$unpaid[] = $this->states->cycle( $cycle, CycleState::CANCELLED, array(), 'subscription_cancelled' );
					}
				}
				return $this->states->subscription(
					$locked,
					SubscriptionState::CANCELLED,
					'' === $reason ? 'cancelled' : $reason,
					array(
						'cancel_reason' => $reason,
						'cancelled_at'  => Clock::sql( Clock::now() ),
						'next_cycle_on' => null,
					)
				);
			}
		);
		foreach ( $unpaid as $cycle ) {
			$plan = Engine::catalog()->plan( $cycle->plan_id );
			if ( null !== $plan ) {
				$this->deliveries->cancel_from( $saved->id, $cycle->period->starts_on, $cycle->id, $user_id, false, $plan->rules );
			}
			$order = null === $cycle->order_id ? null : wc_get_order( $cycle->order_id );
			if ( $order instanceof WC_Order && ! $order->is_paid() && ! $order->has_status( array( 'cancelled', 'failed', 'refunded' ) ) ) {
				$order->update_status( 'cancelled', __( 'The meal plan was cancelled.', 'logicweft-meals' ) );
			}
		}
		/**
		 * Cancelled.
		 *
		 * @since 0.1.0
		 * @param Subscription $subscription Subscription.
		 * @param string       $reason       A key from `cancel_reasons`, or "".
		 * @param int          $user_id      Who.
		 */
		do_action( 'lwmeals_subscription_cancelled', $saved, $reason, $user_id ); // Hooks::SUBSCRIPTION_CANCELLED.
		Emails::queue( Emails::CANCELLED, 'event', EventLog::record( 'subscription.cancelled', 'subscription', $saved->id, array( 'reason' => $reason ) ), $saved->id );
		return $saved;
	}

	/**
	 * Restarts a lapsed subscription: a new cycle from the first delivery a new subscriber could get, and its order.
	 *
	 * @param int $id      Subscription.
	 * @param int $version Version the caller saw.
	 * @param int $user_id Who.
	 * @throws ServiceError When refused.
	 */
	public function restart( int $id, int $version, int $user_id ): Subscription {
		if ( ! (bool) Settings::get( Settings::ALLOW_RESTART ) ) {
			throw ServiceError::forbidden();
		}
		$sub  = $this->open( $id, $version, array( SubscriptionState::LAPSED ) );
		$plan = Engine::catalog()->plan( $sub->pending_plan_id ?? $sub->plan_id ) ?? Engine::catalog()->plan( $sub->plan_id );
		if ( null === $plan ) {
			$error = ServiceError::make( 'lwmeals_plan_unavailable', __( 'This meal plan is no longer available.', 'logicweft-meals' ), 409 );
			throw $error;
		}
		$first = $this->schedule->first_delivery( $plan->rules );
		if ( null === $first ) {
			$error = ServiceError::make( 'lwmeals_no_dates', __( 'There are no delivery dates open right now.', 'logicweft-meals' ), 409 );
			throw $error;
		}
		$period   = Engine::calendar()->first_period( $plan->rules, $first );
		$cycle_id = 0;
		$this->write(
			$sub,
			function ( Subscription $locked ) use ( $plan, $period, $first, &$cycle_id, $user_id ): Subscription {
				$latest   = $this->cycles->for_subscription( $locked->id, 1 )[0] ?? null;
				$cycle_id = $this->cycles->insert(
					array(
						'subscription_id'   => $locked->id,
						'seq'               => null === $latest ? 1 : $latest->seq + 1,
						'plan_id'           => $plan->id(),
						'starts_on'         => $period->starts_on->to_string(),
						'ends_on'           => $period->ends_on->to_string(),
						'first_delivery_on' => $first->to_string(),
						'cutoff_at'         => Clock::sql( $this->schedule->cutoff( $plan->rules, $first ) ),
						'state'             => CycleState::SCHEDULED,
					)
				);
				Audit::record( 'subscription.restart', 'subscription', $locked->id, null, array( 'cycle_id' => $cycle_id ), $user_id === $locked->customer_id ? 'customer' : 'staff' );
				return $this->states->subscription( $locked, SubscriptionState::PENDING, 'restarted', array( 'current_cycle_id' => $cycle_id ) );
			}
		);
		$this->billing->invoice( $cycle_id );
		return $this->subscriptions->find( $sub->id ) ?? $sub;
	}

	/**
	 * Changes the delivery address, slot or preferences; deliveries whose cut-off is ahead follow (staff: every
	 * delivery not yet out). A postcode outside every zone is refused; a full slot on an affected date refuses all.
	 *
	 * @param int                                                                                $id      Subscription.
	 * @param array{address?: array<string, string>, slot_id?: int|null, preferences?: string[]} $changes Changes.
	 * @param int                                                                                $version Version the caller saw.
	 * @param int                                                                                $user_id Who.
	 * @param bool                                                                               $staff   A manager acting for the customer.
	 * @throws ServiceError When refused.
	 */
	public function update_details( int $id, array $changes, int $version, int $user_id, bool $staff = false ): Subscription {
		$sub    = $this->open( $id, $version, array( SubscriptionState::PENDING, SubscriptionState::ACTIVE, SubscriptionState::PAUSED, SubscriptionState::PAYMENT_DUE, SubscriptionState::LAPSED ) );
		$fields = array();
		$zone   = null;
		if ( isset( $changes['address'] ) ) {
			$address = Address::from_array( array_merge( $sub->address->to_array(), $changes['address'] ) );
			$zone    = Engine::catalog()->zone_for( $address->country, $address->postcode );
			if ( null === $zone ) {
				$error = ServiceError::make( 'lwmeals_outside_area', __( 'We do not deliver to that postcode yet.', 'logicweft-meals' ), 400, array( 'fields' => array( 'address.postcode' ) ) );
				throw $error;
			}
			$fields['address_json'] = $address->to_json();
			$fields['zone_id']      = $zone->id;
		}
		$slot = null;
		if ( array_key_exists( 'slot_id', $changes ) && (int) $changes['slot_id'] !== (int) $sub->slot_id ) {
			$slot = null === $changes['slot_id'] ? null : Engine::catalog()->slot( (int) $changes['slot_id'] );
			if ( ( null !== $changes['slot_id'] && ( null === $slot || ! $slot->active ) ) || ( null === $slot && (bool) Settings::get( Settings::REQUIRE_SLOT ) ) ) {
				$error = ServiceError::make( 'lwmeals_bad_slot', __( 'Choose one of the delivery times.', 'logicweft-meals' ), 400, array( 'fields' => array( 'slot_id' ) ) );
				throw $error;
			}
			$fields['slot_id'] = null === $slot ? null : $slot->id;
		}
		if ( isset( $changes['preferences'] ) ) {
			$keys = Values::keys( $changes['preferences'] );
			if ( array() !== array_diff( $keys, array_keys( Settings::preferences() ) ) ) {
				$error = ServiceError::make( 'lwmeals_bad_request', __( 'Choose preferences from the list.', 'logicweft-meals' ), 400, array( 'fields' => array( 'preferences' ) ) );
				throw $error;
			}
			$fields['preferences'] = implode( ',', $keys );
		}
		if ( array() === $fields ) {
			return $sub;
		}
		$plan     = Engine::catalog()->plan( $sub->plan_id );
		$affected = array();
		foreach ( $this->delivery_rows->between( $sub->id, Schedule::today(), Schedule::today()->add_days( 400 ) ) as $delivery ) {
			if ( in_array( $delivery->state, array( DeliveryState::SCHEDULED, DeliveryState::SKIPPED ), true ) && ( $staff || ( null !== $plan && $this->schedule->is_open( $plan->rules, $delivery->delivery_date ) ) ) ) {
				$affected[] = $delivery;
				if ( null !== $slot ) {
					$this->slots->ensure( $slot, $delivery->delivery_date );
				}
			}
		}
		return $this->write(
			$sub,
			function ( Subscription $locked ) use ( $fields, $affected, $slot, $user_id ): Subscription {
				$saved = $this->subscriptions->update( $locked, $fields );
				$full  = array();
				foreach ( $affected as $delivery ) {
					$row = $this->delivery_rows->find( $delivery->id, true );
					if ( null === $row ) {
						continue;
					}
					$update = array(
						'address_json' => $saved->address->to_json(),
						'zone_id'      => $saved->zone_id,
						'preferences'  => implode( ',', $saved->preferences ),
					);
					if ( array_key_exists( 'slot_id', $fields ) ) {
						$keeps = DeliveryState::SCHEDULED === $row->state && ! $row->has_flag( \LogicWeft\Meals\Domain\Delivery::FLAG_SLOT_FULL );
						if ( null !== $slot && DeliveryState::SCHEDULED === $row->state && ! $this->slots->book( $slot, $row->delivery_date ) ) {
							$full[] = $row->delivery_date->to_string();
							continue;
						}
						if ( $keeps && null !== $row->slot_id ) {
							$this->slots->release( $row->slot_id, $row->delivery_date );
						}
						$update['slot_id']        = null === $slot ? null : $slot->id;
						$update['slot_start_utc'] = null === $slot ? null : Clock::sql( $row->delivery_date->at( $slot->starts, Schedule::zone() ) );
						$update['slot_end_utc']   = null === $slot ? null : Clock::sql( $row->delivery_date->at( $slot->ends, Schedule::zone() ) );
						$update['flags']          = implode( ',', array_diff( $row->flags, array( \LogicWeft\Meals\Domain\Delivery::FLAG_SLOT_FULL ) ) );
					}
					$this->delivery_rows->update( $row, $update );
				}
				if ( array() !== $full ) {
					$error = ServiceError::make( 'lwmeals_slot_full', __( 'That delivery time is full on some days. Choose another time.', 'logicweft-meals' ), 409, array( 'dates' => $full ) );
					throw $error;
				}
				EventLog::record( 'subscription.details', 'subscription', $saved->id, array( 'fields' => array_keys( $fields ) ) );
				Audit::record( 'subscription.details', 'subscription', $saved->id, null, array( 'fields' => array_keys( $fields ) ), $user_id === $saved->customer_id ? 'customer' : 'staff' );
				return $saved;
			}
		);
	}

	/**
	 * A subscription to change: it exists, the caller saw its current version and it is in one of the states.
	 *
	 * @param int      $id      Subscription.
	 * @param int      $version Version the caller saw.
	 * @param string[] $states  Allowed states.
	 * @throws ServiceError When not.
	 */
	private function open( int $id, int $version, array $states ): Subscription {
		$sub = $this->subscriptions->find( $id );
		if ( null === $sub ) {
			throw ServiceError::not_found();
		}
		if ( $sub->version !== $version ) {
			throw ServiceError::conflict();
		}
		if ( ! in_array( $sub->state, $states, true ) ) {
			throw ServiceError::transition();
		}
		if ( ! Engine::ready() ) {
			$error = ServiceError::make( 'lwmeals_unavailable', __( 'Meal plans are not available yet.', 'logicweft-meals' ), 503 );
			throw $error;
		}
		return $sub;
	}

	/**
	 * Runs a change on the subscription's locked row in one transaction; a stale version is a 409.
	 *
	 * @param Subscription                         $sub     As read.
	 * @param callable(Subscription): Subscription $command Change.
	 * @throws ServiceError On a conflict.
	 */
	private function write( Subscription $sub, callable $command ): Subscription {
		try {
			return Transaction::run(
				function () use ( $sub, $command ): Subscription {
					$locked = $this->subscriptions->find( $sub->id, true );
					if ( null === $locked || $locked->version !== $sub->version ) {
						$error = Conflict::of( 'subscription', $sub->id );
						throw $error;
					}
					return $command( $locked );
				}
			);
		} catch ( Conflict $e ) {
			throw ServiceError::conflict();
		}
	}

	/**
	 * The plan that applies on a day: its cycle's plan, or the subscription's.
	 *
	 * @param Subscription $sub  Subscription.
	 * @param LocalDate    $date Day.
	 * @throws ServiceError When the plan is gone.
	 */
	public function plan_for( Subscription $sub, LocalDate $date ): PlanRules {
		$cycle = $this->cycles->covering( $sub->id, $date );
		$plan  = Engine::catalog()->plan( null === $cycle ? $sub->plan_id : $cycle->plan_id ) ?? Engine::catalog()->plan( $sub->plan_id );
		if ( ! $plan instanceof PlanProduct ) {
			$error = ServiceError::make( 'lwmeals_plan_unavailable', __( 'This meal plan is no longer available.', 'logicweft-meals' ), 409 );
			throw $error;
		}
		return $plan->rules;
	}

	/**
	 * Refuses a day that is not one of the subscription's delivery dates.
	 *
	 * @param Subscription $sub  Subscription.
	 * @param PlanRules    $plan Plan.
	 * @param LocalDate    $date Day.
	 * @throws ServiceError When it is not.
	 */
	private function delivery_date( Subscription $sub, PlanRules $plan, LocalDate $date ): void {
		if ( $date->compare( $sub->started_on ) < 0 || ! $this->schedule->is_delivery_date( $plan, $date ) || $date->compare( Schedule::today()->add_days( 7 * 12 + 7 ) ) > 0 ) {
			$error = ServiceError::make( 'lwmeals_not_delivery_day', __( 'That is not one of your delivery days.', 'logicweft-meals' ), 400, array( 'fields' => array( 'date' ) ) );
			throw $error;
		}
	}

	/**
	 * The plan's delivery dates for a subscription from one day to another (from its start).
	 *
	 * @param Subscription $sub   Subscription.
	 * @param PlanRules    $plan  Plan.
	 * @param LocalDate    $from  First day.
	 * @param LocalDate    $until Last day.
	 * @return LocalDate[]
	 */
	private function plan_dates( Subscription $sub, PlanRules $plan, LocalDate $from, LocalDate $until ): array {
		if ( $from->compare( $sub->started_on ) < 0 ) {
			$from = $sub->started_on;
		}
		if ( $until->compare( $from ) < 0 ) {
			return array();
		}
		try {
			return $this->schedule->dates( $plan, new \LogicWeft\Meals\Domain\CyclePeriod( $from, $until ) );
		} catch ( InvalidArgumentException $e ) {
			return array();
		}
	}

	/**
	 * The delivery address of an order (shipping, falling back to billing; the phone from either).
	 *
	 * @param WC_Order $order Order.
	 */
	public static function order_address( WC_Order $order ): Address {
		$ship = '' !== $order->get_shipping_address_1() || '' !== $order->get_shipping_postcode();
		return Address::from_array(
			array(
				'first_name' => $ship ? $order->get_shipping_first_name() : $order->get_billing_first_name(),
				'last_name'  => $ship ? $order->get_shipping_last_name() : $order->get_billing_last_name(),
				'phone'      => '' !== $order->get_shipping_phone() ? $order->get_shipping_phone() : $order->get_billing_phone(),
				'address_1'  => $ship ? $order->get_shipping_address_1() : $order->get_billing_address_1(),
				'address_2'  => $ship ? $order->get_shipping_address_2() : $order->get_billing_address_2(),
				'city'       => $ship ? $order->get_shipping_city() : $order->get_billing_city(),
				'state'      => $ship ? $order->get_shipping_state() : $order->get_billing_state(),
				'postcode'   => $ship ? $order->get_shipping_postcode() : $order->get_billing_postcode(),
				'country'    => $ship ? $order->get_shipping_country() : $order->get_billing_country(),
			)
		);
	}
}
