<?php
/**
 * Pay each cycle.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Billing;

use InvalidArgumentException;
use LogicWeft\Meals\Domain\Cycle;
use LogicWeft\Meals\Domain\CyclePeriod;
use LogicWeft\Meals\Domain\CycleState;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\OrderMeta;
use LogicWeft\Meals\Domain\SkipPolicy;
use LogicWeft\Meals\Domain\Values;
use LogicWeft\Meals\Domain\Zone;
use LogicWeft\Meals\Domain\Subscription;
use LogicWeft\Meals\Domain\SubscriptionState;
use LogicWeft\Meals\Selections\Audit;
use LogicWeft\Meals\Selections\Clock;
use LogicWeft\Meals\Selections\DatabaseError;
use LogicWeft\Meals\Selections\SelectionRepository;
use LogicWeft\Meals\Selections\Transaction;
use LogicWeft\Meals\Settings\Settings;
use LogicWeft\Meals\Subscriptions\Conflict;
use LogicWeft\Meals\Subscriptions\CycleRepository;
use LogicWeft\Meals\Subscriptions\Engine;
use LogicWeft\Meals\Subscriptions\Ports\PlanProduct;
use LogicWeft\Meals\Subscriptions\Schedule;
use LogicWeft\Meals\Subscriptions\ServiceError;
use LogicWeft\Meals\Subscriptions\States;
use LogicWeft\Meals\Subscriptions\SubscriptionRepository;
use LogicWeft\Meals\Woo\Emails;
use WC_Order;

/**
 * Pay each cycle (docs/spec.md "Pay each cycle", D-004): every cycle is a WooCommerce order paid through any gateway.
 *
 * - invoice(): `invoice_days_before` days before a cycle starts its pending order is created (plan line, delivery fee
 *   × deliveries, skipped deliveries and credit taken off), then `lwmeals_cycle_payment_due` fires and "Payment due"
 *   goes out unless `lwmeals_send_payment_due_email` says not to;
 * - paid(): the order reached a paid status (or staff marked it paid): the cycle is `paid`, the subscription
 *   `active`, `lwmeals_cycle_paid` fires and the deliveries are written (from the next open cut-off when late);
 * - overdue(): unpaid at the cycle's first cut-off: the cycle is `overdue`, the subscription `payment_due`, no
 *   deliveries;
 * - lapse(): `grace_days` after that still unpaid: the cycle is `void` (its order cancelled), the subscription
 *   `lapsed`.
 *
 * Meals stores no card data: every cycle is paid on its own WooCommerce order, and code that takes the payment
 * itself does so on `lwmeals_cycle_payment_due`. Orders are saved outside the transactions.
 */
final class Billing {

	/**
	 * Constructor.
	 *
	 * @param SubscriptionRepository $subscriptions Subscriptions.
	 * @param CycleRepository        $cycles        Cycles.
	 * @param States                 $states        State changes.
	 * @param Schedule               $schedule      Dates.
	 * @param Deliveries             $deliveries    Delivery writer.
	 * @param CycleOrders            $orders        Orders.
	 * @param SelectionRepository    $selections    Selections.
	 */
	public function __construct(
		private readonly SubscriptionRepository $subscriptions = new SubscriptionRepository(),
		private readonly CycleRepository $cycles = new CycleRepository(),
		private readonly States $states = new States(),
		private readonly Schedule $schedule = new Schedule(),
		private readonly Deliveries $deliveries = new Deliveries(),
		private readonly CycleOrders $orders = new CycleOrders(),
		private readonly SelectionRepository $selections = new SelectionRepository(),
	) {}

	/**
	 * The store's price rules.
	 */
	public static function pricing(): Pricing {
		return new Pricing( wc_get_price_decimals() );
	}

	/**
	 * The first cycle's price for a plan starting on a day (D-012) and its deliveries.
	 *
	 * @param PlanProduct $plan  Plan.
	 * @param LocalDate   $first First delivery.
	 * @return array{price: string, deliveries: int, period: CyclePeriod}
	 */
	public function first_cycle( PlanProduct $plan, LocalDate $first ): array {
		$period     = Engine::calendar()->first_period( $plan->rules, $first );
		$deliveries = count( $this->schedule->dates( $plan->rules, $period ) );
		$price      = self::pricing()->plan_price( $plan->price, $deliveries, $this->schedule->planned( $plan->rules, $first ), (bool) Settings::get( Settings::PRORATE_FIRST_CYCLE ) );
		return array(
			'price'      => $price,
			'deliveries' => $deliveries,
			'period'     => $period,
		);
	}

	/**
	 * The value of one delivery of a plan in the cycle around a day.
	 *
	 * @param PlanProduct $plan Plan.
	 * @param LocalDate   $date A day of the cycle.
	 */
	public function delivery_value( PlanProduct $plan, LocalDate $date ): string {
		return self::pricing()->delivery_value( $plan->rules, $plan->price, $this->schedule->planned( $plan->rules, $date ) );
	}

	/**
	 * The scheduled cycles of a subscription up to the one covering a day (created as needed, `scheduled`), and that
	 * cycle. Null when the day is before the subscription starts. Runs outside a transaction; safe to repeat (the
	 * unique subscription + start key keeps one row per period).
	 *
	 * @param Subscription $subscription Subscription.
	 * @param LocalDate    $date         Day.
	 */
	public function ensure_cycle( Subscription $subscription, LocalDate $date ): ?Cycle {
		$existing = $this->cycles->covering( $subscription->id, $date );
		if ( null !== $existing ) {
			return $existing;
		}
		if ( $date->compare( $subscription->started_on ) < 0 ) {
			return null;
		}
		$latest = $this->cycles->for_subscription( $subscription->id, 1 )[0] ?? null;
		if ( null === $latest ) {
			return null;
		}
		$guard = 0;
		while ( $latest->period->ends_on->compare( $date ) < 0 && $guard++ < 60 ) {
			$plan = Engine::catalog()->plan( $subscription->pending_plan_id ?? $subscription->plan_id ) ?? Engine::catalog()->plan( $subscription->plan_id );
			if ( null === $plan ) {
				return null;
			}
			$period = Engine::calendar()->next_period( $plan->rules, $latest->period );
			$found  = $this->cycles->covering( $subscription->id, $period->starts_on );
			if ( null === $found ) {
				$dates = $this->schedule->dates( $plan->rules, $period );
				try {
					$id    = $this->cycles->insert(
						array(
							'subscription_id'   => $subscription->id,
							'seq'               => $latest->seq + 1,
							'plan_id'           => $plan->id(),
							'starts_on'         => $period->starts_on->to_string(),
							'ends_on'           => $period->ends_on->to_string(),
							'first_delivery_on' => isset( $dates[0] ) ? $dates[0]->to_string() : null,
							'cutoff_at'         => isset( $dates[0] ) ? Clock::sql( $this->schedule->cutoff( $plan->rules, $dates[0] ) ) : null,
							'state'             => CycleState::SCHEDULED,
						)
					);
					$found = $this->cycles->find( $id );
					if ( null !== $found ) {
						$created = $found;
						/**
						 * A cycle row was created (after the commit).
						 *
						 * @since 0.1.0
						 * @param Cycle        $cycle        Cycle.
						 * @param Subscription $subscription Subscription.
						 */
						do_action( 'lwmeals_cycle_created', $created, $subscription ); // Hooks::CYCLE_CREATED.
					}
				} catch ( DatabaseError $e ) {
					$found = $this->cycles->covering( $subscription->id, $period->starts_on ); // Another request created it.
				}
			}
			if ( null === $found ) {
				return null;
			}
			$latest = $found;
		}
		return $this->cycles->covering( $subscription->id, $date );
	}

	/**
	 * Creates the pending order of a scheduled cycle (the billing job, or a restart). Returns the cycle as saved: a
	 * cycle with every delivery held or closed is `skipped` and gets no order.
	 *
	 * @param int $cycle_id Cycle.
	 * @throws ServiceError When the cycle is not scheduled or the plan is gone.
	 */
	public function invoice( int $cycle_id ): Cycle {
		$cycle        = $this->cycles->find( $cycle_id );
		$subscription = null === $cycle ? null : $this->subscriptions->find( $cycle->subscription_id );
		if ( null === $cycle || null === $subscription || CycleState::SCHEDULED !== $cycle->state ) {
			throw ServiceError::transition();
		}
		$plan_id = $subscription->pending_plan_id ?? $cycle->plan_id;
		$plan    = Engine::catalog()->plan( $plan_id ) ?? Engine::catalog()->plan( $cycle->plan_id );
		if ( null === $plan ) {
			$error = ServiceError::make( 'lwmeals_plan_unavailable', __( 'This meal plan is no longer available.', 'logicweft-meals' ), 409 );
			throw $error;
		}
		$all     = $this->schedule->dates( $plan->rules, $cycle->period );
		$dates   = $this->schedule->customer_dates( $subscription->id, $plan->rules, $cycle->period );
		$pricing = self::pricing();
		if ( array() === $dates ) {
			return Transaction::run(
				function () use ( $cycle ): Cycle {
					$locked = $this->cycles->find( $cycle->id, true );
					if ( null === $locked ) {
						$error = Conflict::of( 'cycle', $cycle->id );
						throw $error;
					}
					return $this->states->cycle( $locked, CycleState::SKIPPED, array(), 'all_held' );
				}
			);
		}
		$value   = $this->delivery_value( $plan, $cycle->period->starts_on );
		$carry   = $this->carry( $subscription->id );
		$skipped = $pricing->plus( $pricing->skipped( $value, count( $all ) - count( $dates ) ), $carry );
		$zone    = null === $subscription->zone_id ? null : Engine::catalog()->zone( $subscription->zone_id );
		$fee     = null === $zone ? '0' : self::fee( $zone, $subscription );
		// A short period (a restart starts mid-period) is priced like a first cycle (D-012).
		$full     = Engine::calendar()->period( $plan->rules, $cycle->period->starts_on );
		$partial  = ! $full->starts_on->equals( $cycle->period->starts_on ) || ! $full->ends_on->equals( $cycle->period->ends_on );
		$price    = $pricing->plan_price( $plan->price, count( $all ), $this->schedule->planned( $plan->rules, $cycle->period->starts_on ), $partial && (bool) Settings::get( Settings::PRORATE_FIRST_CYCLE ) );
		$extras   = $this->selections->extras_of_cycle( $cycle->id );
		$subtotal = $pricing->total( $price, $pricing->delivery_fee( $fee, count( $dates ) ), ...array_map( static fn( array $l ): string => $l['total'], CycleOrders::extra_lines( $extras ) ) );
		$skipped  = $pricing->min( $skipped, $subtotal );
		$credit   = $pricing->credit_to_apply( $subscription->credit, $pricing->minus( $subtotal, $skipped ) );
		$lines    = array_merge( $this->orders->lines( $subscription, $cycle, $plan, $price, count( $dates ), $fee, $skipped, $credit ), CycleOrders::extra_lines( $extras ) );

		// Claim the cycle first (scheduled → awaiting_payment, plan and amounts) so two jobs never bill it twice.
		$claimed               = Transaction::run(
			function () use ( $cycle, $subscription, $plan, $dates, $skipped, $credit, $carry ): array {
				$locked_sub = $this->subscriptions->find( $subscription->id, true );
				$locked     = $this->cycles->find( $cycle->id, true );
				if ( null === $locked || null === $locked_sub || CycleState::SCHEDULED !== $locked->state ) {
					throw ServiceError::transition();
				}
				$fields = array(
					'credit'     => self::pricing()->minus( $locked_sub->credit, $credit ),
					'skip_carry' => self::pricing()->minus( $this->carry( $locked_sub->id ), $carry ),
				);
				if ( null !== $locked_sub->pending_plan_id && $locked_sub->pending_plan_id === $plan->id() ) {
					$fields['plan_id']         = $plan->id();
					$fields['pending_plan_id'] = null;
				}
				$fields['next_cycle_on'] = Engine::calendar()->next_period( $plan->rules, $locked->period )->starts_on->to_string();
				$saved_sub               = $this->subscriptions->update( $locked_sub, $fields );
				$saved                   = $this->states->cycle(
					$locked,
					CycleState::AWAITING_PAYMENT,
					array(
						'plan_id'           => $plan->id(),
						'first_delivery_on' => $dates[0]->to_string(),
						'cutoff_at'         => Clock::sql( $this->schedule->cutoff( $plan->rules, $dates[0] ) ),
						'credit_applied'    => $credit,
						'skipped_value'     => $skipped,
						'invoiced_at'       => Clock::sql( Clock::now() ),
					),
					'invoiced'
				);
				return array( $saved_sub, $saved );
			}
		);
		[ $saved_sub, $saved ] = $claimed;
		$order                 = $this->orders->create( $saved_sub, $saved, $lines );
		$saved                 = Transaction::run(
			function () use ( $saved, $order ): Cycle {
				$locked = $this->cycles->find( $saved->id, true );
				if ( null === $locked ) {
					$error = Conflict::of( 'cycle', $saved->id );
					throw $error;
				}
				return $this->cycles->update(
					$locked,
					array(
						'order_id' => $order->get_id(),
						'amount'   => CycleOrders::total( $order ),
					)
				);
			}
		);
		$this->payment_due( $saved, $order, $saved_sub );
		return $saved;
	}

	/**
	 * Fires `lwmeals_cycle_payment_due` and sends "Payment due" (unless the filter says not to).
	 *
	 * @param Cycle        $cycle        Cycle.
	 * @param WC_Order     $order        Its pending order.
	 * @param Subscription $subscription Subscription.
	 */
	public function payment_due( Cycle $cycle, WC_Order $order, Subscription $subscription ): void {
		/**
		 * A cycle's pending order was created (or became overdue). Code that takes the payment itself can
		 * do it on this order.
		 *
		 * @since 0.1.0
		 * @param Cycle        $cycle        Cycle.
		 * @param WC_Order     $order        Pending order.
		 * @param Subscription $subscription Subscription.
		 */
		do_action( 'lwmeals_cycle_payment_due', $cycle, $order, $subscription ); // Hooks::CYCLE_PAYMENT_DUE.
		$fresh = wc_get_order( $order->get_id() );
		if ( ! $fresh instanceof WC_Order || $fresh->is_paid() ) {
			return;
		}
		/**
		 * Whether Meals sends "Payment due" for a cycle order.
		 *
		 * @since 0.1.0
		 * @param bool     $send  Send it.
		 * @param Cycle    $cycle Cycle.
		 * @param WC_Order $order Order.
		 */
		if ( (bool) apply_filters( 'lwmeals_send_payment_due_email', true, $cycle, $fresh ) ) { // Hooks::SEND_PAYMENT_DUE_EMAIL.
			Emails::queue( Emails::PAYMENT_DUE, 'cycle', $cycle->id, $cycle->subscription_id );
		}
	}

	/**
	 * A cycle's order (or extras order) reached a paid status. Idempotent. Returns the cycle, or null when the order is
	 * not a cycle order.
	 *
	 * @param WC_Order $order Order.
	 */
	public function paid( WC_Order $order ): ?Cycle {
		$cycle = $this->cycles->by_order( $order->get_id() );
		if ( null === $cycle ) {
			return null;
		}
		if ( $cycle->extras_order_id === $order->get_id() && $cycle->order_id !== $order->get_id() ) {
			Audit::record( 'cycle.extras_paid', 'cycle', $cycle->id, null, array( 'order_id' => $order->get_id() ) );
			return $cycle;
		}
		if ( ! CycleState::is_payable( $cycle->state ) ) {
			return $cycle;
		}
		$late   = CycleState::OVERDUE === $cycle->state || ( null !== $cycle->cutoff_at && $cycle->cutoff_at <= Clock::now() );
		$result = Transaction::run(
			function () use ( $cycle, $order ): ?array {
				$locked = $this->cycles->find( $cycle->id, true );
				$sub    = $this->subscriptions->find( $cycle->subscription_id, true );
				if ( null === $locked || null === $sub || ! CycleState::is_payable( $locked->state ) ) {
					return null;
				}
				$saved = $this->states->cycle(
					$locked,
					CycleState::PAID,
					array(
						'paid_at' => Clock::sql( Clock::now() ),
						'amount'  => CycleOrders::total( $order ),
					),
					'paid'
				);
				if ( in_array( $sub->state, array( SubscriptionState::PENDING, SubscriptionState::PAYMENT_DUE ), true ) ) {
					$sub = $this->states->subscription( $sub, SubscriptionState::ACTIVE, 'paid', array( 'current_cycle_id' => $saved->id ) );
				}
				return array( $saved, $sub );
			}
		);
		if ( null === $result ) {
			return $this->cycles->find( $cycle->id );
		}
		[ $saved, $sub ] = $result;
		/**
		 * A cycle's order reached a paid status, or staff marked it paid; deliveries are written right after.
		 *
		 * @since 0.1.0
		 * @param Cycle    $cycle Cycle.
		 * @param WC_Order $order Order.
		 * @param bool     $late  Paid after its first cut-off.
		 */
		do_action( 'lwmeals_cycle_paid', $saved, $order, $late ); // Hooks::CYCLE_PAID.
		$plan = Engine::catalog()->plan( $saved->plan_id );
		if ( null !== $plan ) {
			// Cash on delivery: the driver collects the cycle's total at its first delivery (D-018).
			$cash = 'cod' === $order->get_payment_method() && (bool) Settings::get( Settings::CASH_ON_DELIVERY ) ? CycleOrders::total( $order ) : null;
			$this->deliveries->write_for_cycle( $sub, $saved, $plan->rules, $cash );
		}
		if ( 1 === $saved->seq ) {
			Emails::queue( Emails::WELCOME, 'cycle', $saved->id, $saved->subscription_id );
		}
		return $saved;
	}

	/**
	 * Staff "Mark paid" (cash collected or a transfer arrived): completes the payment on the order with a note, audited.
	 *
	 * @param int    $cycle_id Cycle.
	 * @param int    $version  Cycle version as the staff member saw it.
	 * @param string $note     Note.
	 * @param int    $user_id  Staff user.
	 * @throws ServiceError When the cycle is not waiting for its money, or changed.
	 */
	public function mark_paid( int $cycle_id, int $version, string $note, int $user_id ): Cycle {
		$cycle = $this->cycles->find( $cycle_id );
		if ( null === $cycle ) {
			throw ServiceError::not_found();
		}
		if ( $cycle->version !== $version ) {
			throw ServiceError::conflict();
		}
		if ( ! CycleState::is_payable( $cycle->state ) || null === $cycle->order_id ) {
			throw ServiceError::transition();
		}
		$order = wc_get_order( $cycle->order_id );
		if ( ! $order instanceof WC_Order ) {
			throw ServiceError::transition();
		}
		$user = get_userdata( $user_id );
		/* translators: 1: staff member's name, 2: their note (may be empty). */
		$order->add_order_note( trim( sprintf( __( 'Marked paid in LogicWeft Meals by %1$s. %2$s', 'logicweft-meals' ), false === $user ? '#' . $user_id : $user->display_name, $note ) ) );
		Audit::record( 'cycle.mark_paid', 'cycle', $cycle->id, array( 'state' => $cycle->state ), array( 'state' => CycleState::PAID ), 'mark_paid', '' === $note ? null : $note );
		$order->payment_complete();
		$fresh = wc_get_order( $cycle->order_id );
		$saved = $fresh instanceof WC_Order ? $this->paid( $fresh ) : null;
		return $saved ?? $this->cycles->find( $cycle_id ) ?? $cycle;
	}

	/**
	 * The billing job: unpaid at the first cut-off → overdue (and "Payment due" again).
	 *
	 * @param int $cycle_id Cycle.
	 */
	public function overdue( int $cycle_id ): void {
		$result = Transaction::run(
			function () use ( $cycle_id ): ?array {
				$cycle = $this->cycles->find( $cycle_id, true );
				$sub   = null === $cycle ? null : $this->subscriptions->find( $cycle->subscription_id, true );
				if ( null === $cycle || null === $sub || CycleState::AWAITING_PAYMENT !== $cycle->state ) {
					return null;
				}
				$cycle = $this->states->cycle( $cycle, CycleState::OVERDUE, array(), 'unpaid_at_cutoff' );
				if ( SubscriptionState::ACTIVE === $sub->state ) {
					$sub = $this->states->subscription( $sub, SubscriptionState::PAYMENT_DUE, 'unpaid_at_cutoff' );
				}
				return array( $cycle, $sub );
			}
		);
		if ( null === $result ) {
			return;
		}
		[ $cycle, $sub ] = $result;
		$order           = null === $cycle->order_id ? null : wc_get_order( $cycle->order_id );
		if ( $order instanceof WC_Order ) {
			$this->payment_due( $cycle, $order, $sub );
		}
	}

	/**
	 * The billing job: `grace_days` after the cut-off still unpaid → void (order cancelled), subscription lapsed.
	 *
	 * @param int $cycle_id Cycle.
	 */
	public function lapse( int $cycle_id ): void {
		$result = Transaction::run(
			function () use ( $cycle_id ): ?array {
				$cycle = $this->cycles->find( $cycle_id, true );
				$sub   = null === $cycle ? null : $this->subscriptions->find( $cycle->subscription_id, true );
				if ( null === $cycle || null === $sub || CycleState::OVERDUE !== $cycle->state ) {
					return null;
				}
				$cycle  = $this->states->cycle( $cycle, CycleState::VOID, array(), 'grace_passed' );
				$fields = array( 'credit' => self::pricing()->plus( $sub->credit, $cycle->credit_applied ) );
				if ( SubscriptionState::can( $sub->state, SubscriptionState::LAPSED ) ) {
					$sub = $this->states->subscription( $sub, SubscriptionState::LAPSED, 'grace_passed', $fields );
				} else {
					$sub = $this->subscriptions->update( $sub, $fields );
				}
				return array( $cycle, $sub );
			}
		);
		if ( null === $result ) {
			return;
		}
		[ $cycle, $sub ] = $result;
		$plan            = Engine::catalog()->plan( $cycle->plan_id );
		if ( null !== $plan ) {
			$this->deliveries->cancel_from( $sub->id, $cycle->period->starts_on, $cycle->id, 0, false, $plan->rules );
		}
		$order = null === $cycle->order_id ? null : wc_get_order( $cycle->order_id );
		if ( $order instanceof WC_Order && ! $order->is_paid() ) {
			$order->update_status( 'cancelled', __( 'Not paid within the grace period: the meal plan cycle was closed.', 'logicweft-meals' ) );
		}
		/**
		 * The grace period passed unpaid: the cycle is void, the subscription lapsed.
		 *
		 * @since 0.1.0
		 * @param Cycle        $cycle        Cycle.
		 * @param Subscription $subscription Subscription.
		 */
		do_action( 'lwmeals_cycle_lapsed', $cycle, $sub ); // Hooks::CYCLE_LAPSED.
	}

	/**
	 * An unpaid cycle order failed or was cancelled (by the customer, staff or the gateway). The first cycle's
	 * subscription is cancelled; a later cycle is cancelled and its credit given back.
	 *
	 * @param WC_Order $order Order.
	 */
	public function order_cancelled( WC_Order $order ): void {
		$cycle = $this->cycles->by_order( $order->get_id() );
		if ( null === $cycle || $cycle->order_id !== $order->get_id() || ! CycleState::is_payable( $cycle->state ) ) {
			return;
		}
		$result = Transaction::run(
			function () use ( $cycle ): ?array {
				$locked = $this->cycles->find( $cycle->id, true );
				$sub    = $this->subscriptions->find( $cycle->subscription_id, true );
				if ( null === $locked || null === $sub || ! CycleState::is_payable( $locked->state ) ) {
					return null;
				}
				$locked = $this->states->cycle( $locked, CycleState::CANCELLED, array(), 'order_cancelled' );
				$fields = array( 'credit' => self::pricing()->plus( $sub->credit, $locked->credit_applied ) );
				if ( 1 === $locked->seq && SubscriptionState::PENDING === $sub->state ) {
					$sub = $this->states->subscription( $sub, SubscriptionState::CANCELLED, 'first_order_cancelled', array_merge( $fields, array( 'cancelled_at' => Clock::sql( Clock::now() ) ) ) );
				} else {
					$sub = $this->subscriptions->update( $sub, $fields );
				}
				return array( $locked, $sub );
			}
		);
		if ( null !== $result ) {
			$plan = Engine::catalog()->plan( $result[0]->plan_id );
			if ( null !== $plan ) {
				$this->deliveries->cancel_from( $result[1]->id, $result[0]->period->starts_on, $result[0]->id, 0, false, $plan->rules );
			}
		}
	}

	/**
	 * A paid cycle's order was fully refunded: the cycle is `refunded` and its future deliveries cancelled.
	 *
	 * @param WC_Order $order Order.
	 */
	public function refunded( WC_Order $order ): void {
		$cycle = $this->cycles->by_order( $order->get_id() );
		if ( null === $cycle || $cycle->order_id !== $order->get_id() || CycleState::PAID !== $cycle->state ) {
			return;
		}
		$saved = Transaction::run(
			function () use ( $cycle ): ?Cycle {
				$locked = $this->cycles->find( $cycle->id, true );
				if ( null === $locked || CycleState::PAID !== $locked->state ) {
					return null;
				}
				return $this->states->cycle( $locked, CycleState::REFUNDED, array(), 'refunded' );
			}
		);
		$plan  = null === $saved ? null : Engine::catalog()->plan( $saved->plan_id );
		if ( null !== $saved && null !== $plan ) {
			$this->deliveries->cancel_from( $saved->subscription_id, Schedule::today(), $saved->id, get_current_user_id(), false, $plan->rules );
		}
	}

	/**
	 * Money for a delivery skipped (or paused) after its cycle's order existed: an unpaid order is reduced at once; a
	 * paid cycle's value goes to the next order (`reduce`) or the customer's credit (`credit`). Runs after the hold
	 * committed.
	 *
	 * @param Subscription $subscription Subscription.
	 * @param LocalDate[]  $dates        Dates newly held.
	 */
	public function held( Subscription $subscription, array $dates ): void {
		$by_cycle = array();
		foreach ( $dates as $date ) {
			$cycle = $this->cycles->covering( $subscription->id, $date );
			if ( null !== $cycle ) {
				$by_cycle[ $cycle->id ][] = $date;
			}
		}
		foreach ( $by_cycle as $cycle_id => $held ) {
			$cycle = $this->cycles->find( (int) $cycle_id );
			$plan  = null === $cycle ? null : Engine::catalog()->plan( $cycle->plan_id );
			if ( null === $cycle || null === $plan ) {
				continue;
			}
			$value = self::pricing()->skipped( $this->delivery_value( $plan, $cycle->period->starts_on ), count( $held ) );
			if ( CycleState::is_payable( $cycle->state ) && null !== $cycle->order_id ) {
				$this->reduce_unpaid( $cycle, $value );
			} elseif ( CycleState::PAID === $cycle->state ) {
				$this->carry_forward( $subscription->id, $plan, $value, $cycle );
			}
		}
	}

	/**
	 * Undo of a hold: the opposite of held() (an unpaid order goes back up; a paid cycle's carry or credit goes down).
	 *
	 * @param Subscription $subscription Subscription.
	 * @param LocalDate[]  $dates        Dates given back.
	 */
	public function unheld( Subscription $subscription, array $dates ): void {
		foreach ( $dates as $date ) {
			$cycle = $this->cycles->covering( $subscription->id, $date );
			$plan  = null === $cycle ? null : Engine::catalog()->plan( $cycle->plan_id );
			if ( null === $cycle || null === $plan ) {
				continue;
			}
			$value = $this->delivery_value( $plan, $cycle->period->starts_on );
			if ( CycleState::is_payable( $cycle->state ) && null !== $cycle->order_id ) {
				$this->reduce_unpaid( $cycle, '-' . $value );
			} elseif ( CycleState::PAID === $cycle->state ) {
				$this->carry_forward( $subscription->id, $plan, '-' . $value, $cycle );
			}
		}
	}

	/**
	 * Extras changed for a cycle (D-009): an unpaid cycle order is updated; after payment they go on the cycle's one
	 * pending extras order (created when needed). Runs after the picks committed.
	 *
	 * @param int $cycle_id Cycle.
	 */
	public function extras_changed( int $cycle_id ): void {
		$cycle = $this->cycles->find( $cycle_id );
		if ( null === $cycle ) {
			return;
		}
		$extras = $this->selections->extras_of_cycle( $cycle->id );
		if ( CycleState::is_payable( $cycle->state ) && null !== $cycle->order_id ) {
			$order = wc_get_order( $cycle->order_id );
			if ( $order instanceof WC_Order && ! $order->is_paid() ) {
				$this->orders->refresh( $order, $extras );
				$this->set_amount( $cycle, CycleOrders::total( $order ) );
			}
			return;
		}
		if ( CycleState::PAID !== $cycle->state ) {
			return; // Scheduled cycles take their extras when invoiced.
		}
		$extras       = $this->unpaid_extras( $cycle, $extras );
		$extras_order = null === $cycle->extras_order_id ? null : wc_get_order( $cycle->extras_order_id );
		$paid_extras  = $extras_order instanceof WC_Order && $extras_order->is_paid();
		if ( $paid_extras ) {
			return; // Paid extras stay as they are; Picks refuses to change them.
		}
		if ( $extras_order instanceof WC_Order ) {
			if ( array() === $extras ) {
				$extras_order->update_status( 'cancelled', __( 'No extras left on this order.', 'logicweft-meals' ) );
				$this->set_extras_order( $cycle, null );
				return;
			}
			$this->orders->refresh( $extras_order, $extras );
			return;
		}
		if ( array() === $extras ) {
			return;
		}
		$sub = $this->subscriptions->find( $cycle->subscription_id );
		if ( null === $sub ) {
			return;
		}
		$order = $this->orders->create( $sub, $cycle, CycleOrders::extra_lines( $extras ), OrderMeta::KIND_EXTRAS );
		$this->set_extras_order( $cycle, $order->get_id() );
	}

	/**
	 * The extras of a paid cycle that its paid cycle order does not already cover.
	 *
	 * @param Cycle                               $cycle  Cycle.
	 * @param \LogicWeft\Meals\Domain\Selection[] $extras The cycle's extras.
	 * @return \LogicWeft\Meals\Domain\Selection[]
	 */
	public function unpaid_extras( Cycle $cycle, array $extras ): array {
		$paid = self::paid_extras( $cycle );
		$out  = array();
		foreach ( $extras as $extra ) {
			$key  = $extra->delivery_date->to_string() . '|' . $extra->meal_id;
			$left = $extra->qty - ( $paid[ $key ] ?? 0 );
			if ( $left > 0 ) {
				$out[] = new \LogicWeft\Meals\Domain\Selection( $extra->subscription_id, $extra->cycle_id, $extra->delivery_date, $extra->meal_id, $left, $extra->source, true, $extra->price );
			}
		}
		return $out;
	}

	/**
	 * Extras already paid for on a cycle's paid orders, "Y-m-d|meal id" => quantity.
	 *
	 * @param Cycle $cycle Cycle.
	 * @return array<string, int>
	 */
	public static function paid_extras( Cycle $cycle ): array {
		$paid = array();
		foreach ( array( $cycle->order_id, $cycle->extras_order_id ) as $id ) {
			$order = null === $id ? null : wc_get_order( $id );
			if ( $order instanceof WC_Order && $order->is_paid() ) {
				foreach ( CycleOrders::extras_on( $order ) as $key => $qty ) {
					$paid[ $key ] = ( $paid[ $key ] ?? 0 ) + $qty;
				}
			}
		}
		return $paid;
	}

	/**
	 * Whether a cycle's extras order is paid (extras then cannot change).
	 *
	 * @param Cycle $cycle Cycle.
	 */
	public static function extras_locked( Cycle $cycle ): bool {
		if ( null === $cycle->extras_order_id ) {
			return false;
		}
		$order = wc_get_order( $cycle->extras_order_id );
		return $order instanceof WC_Order && $order->is_paid();
	}

	/**
	 * The fee per delivery for a subscription's zone, after `lwmeals_delivery_fee`.
	 *
	 * @param Zone              $zone         Zone.
	 * @param Subscription|null $subscription Subscription (null at checkout, before it exists).
	 */
	public static function fee( Zone $zone, ?Subscription $subscription ): string {
		/**
		 * The delivery fee per delivery for a zone and subscription.
		 *
		 * @since 0.1.0
		 * @param string            $fee          Fee per delivery, a decimal string.
		 * @param Zone              $zone         Zone.
		 * @param Subscription|null $subscription Subscription (null while the first cycle is in the cart).
		 */
		$fee = apply_filters( 'lwmeals_delivery_fee', $zone->fee, $zone, $subscription ); // Hooks::DELIVERY_FEE.
		try {
			return Values::decimal( (string) $fee );
		} catch ( InvalidArgumentException $e ) {
			return $zone->fee;
		}
	}

	/**
	 * The skips value waiting for the next order (`skip_carry`).
	 *
	 * @param int $subscription_id Subscription.
	 */
	public function carry( int $subscription_id ): string {
		$row = $this->subscriptions->row( $subscription_id );
		return Values::maybe_decimal( (string) ( $row['skip_carry'] ?? '0' ) ) ?? '0';
	}

	/**
	 * Takes a value off (or, negative, puts it back on) an unpaid cycle order's "Skipped deliveries" line.
	 *
	 * @param Cycle  $cycle Cycle with an unpaid order.
	 * @param string $value Value (negative to undo).
	 */
	private function reduce_unpaid( Cycle $cycle, string $value ): void {
		$order = null === $cycle->order_id ? null : wc_get_order( $cycle->order_id );
		if ( ! $order instanceof WC_Order || $order->is_paid() ) {
			return;
		}
		$pricing = self::pricing();
		$now     = str_starts_with( $value, '-' ) ? $pricing->minus( $cycle->skipped_value, substr( $value, 1 ) ) : $pricing->plus( $cycle->skipped_value, $value );
		$this->orders->refresh( $order, $this->selections->extras_of_cycle( $cycle->id ), $now );
		Transaction::run(
			function () use ( $cycle, $now, $order ): void {
				$locked = $this->cycles->find( $cycle->id, true );
				if ( null !== $locked ) {
					$this->cycles->update(
						$locked,
						array(
							'skipped_value' => $now,
							'amount'        => CycleOrders::total( $order ),
						)
					);
				}
			}
		);
	}

	/**
	 * Adds a paid cycle's skipped value to the next order (`reduce`) or to the credit (`credit`).
	 *
	 * @param int         $subscription_id Subscription.
	 * @param PlanProduct $plan            Plan.
	 * @param string      $value           Value (negative to undo).
	 * @param Cycle       $cycle           The paid cycle.
	 */
	private function carry_forward( int $subscription_id, PlanProduct $plan, string $value, Cycle $cycle ): void {
		Transaction::run(
			function () use ( $subscription_id, $plan, $value, $cycle ): void {
				$sub = $this->subscriptions->find( $subscription_id, true );
				if ( null === $sub ) {
					return;
				}
				$pricing  = self::pricing();
				$negative = str_starts_with( $value, '-' );
				$amount   = $negative ? substr( $value, 1 ) : $value;
				if ( SkipPolicy::CREDIT === $plan->rules->skip_policy ) {
					$this->subscriptions->update( $sub, array( 'credit' => $negative ? $pricing->minus( $sub->credit, $amount ) : $pricing->plus( $sub->credit, $amount ) ) );
				} else {
					$carry = $this->carry( $sub->id );
					$this->subscriptions->update( $sub, array( 'skip_carry' => $negative ? $pricing->minus( $carry, $amount ) : $pricing->plus( $carry, $amount ) ) );
				}
				$locked = $this->cycles->find( $cycle->id, true );
				if ( null !== $locked ) {
					$this->cycles->update( $locked, array( 'skipped_value' => $negative ? $pricing->minus( $locked->skipped_value, $amount ) : $pricing->plus( $locked->skipped_value, $amount ) ) );
				}
			}
		);
	}

	/**
	 * Saves a cycle's amount.
	 *
	 * @param Cycle  $cycle  Cycle.
	 * @param string $amount Amount.
	 */
	private function set_amount( Cycle $cycle, string $amount ): void {
		Transaction::run(
			function () use ( $cycle, $amount ): void {
				$locked = $this->cycles->find( $cycle->id, true );
				if ( null !== $locked && $locked->amount !== $amount ) {
					$this->cycles->update( $locked, array( 'amount' => $amount ) );
				}
			}
		);
	}

	/**
	 * Saves a cycle's extras order.
	 *
	 * @param Cycle    $cycle    Cycle.
	 * @param int|null $order_id Order.
	 */
	private function set_extras_order( Cycle $cycle, ?int $order_id ): void {
		Transaction::run(
			function () use ( $cycle, $order_id ): void {
				$locked = $this->cycles->find( $cycle->id, true );
				if ( null !== $locked ) {
					$this->cycles->update( $locked, array( 'extras_order_id' => $order_id ) );
				}
			}
		);
	}
}
