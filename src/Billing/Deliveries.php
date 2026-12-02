<?php
/**
 * Deliveries for paid cycles.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Billing;

use DateTimeZone;
use LogicWeft\Meals\Domain\Cycle;
use LogicWeft\Meals\Domain\Delivery;
use LogicWeft\Meals\Domain\DeliverySlot;
use LogicWeft\Meals\Domain\DeliveryState;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\MenuItem;
use LogicWeft\Meals\Domain\PlanKind;
use LogicWeft\Meals\Domain\PlanRules;
use LogicWeft\Meals\Domain\Selection;
use LogicWeft\Meals\Domain\SelectionSource;
use LogicWeft\Meals\Domain\Subscription;
use LogicWeft\Meals\Selections\Audit;
use LogicWeft\Meals\Selections\Clock;
use LogicWeft\Meals\Selections\EventLog;
use LogicWeft\Meals\Selections\KitchenDays;
use LogicWeft\Meals\Selections\SelectionRepository;
use LogicWeft\Meals\Selections\SlotLoad;
use LogicWeft\Meals\Selections\Transaction;
use LogicWeft\Meals\Subscriptions\Engine;
use LogicWeft\Meals\Subscriptions\HoldRepository;
use LogicWeft\Meals\Subscriptions\Schedule;
use LogicWeft\Meals\Subscriptions\ServiceError;

/**
 * Writes, skips, restores and cancels delivery rows (docs/spec.md "Rules": only an active subscription with a paid
 * cycle has deliveries). Each delivery books its slot place through SlotLoad and, for fixed plans, writes the day's
 * menu as its selection through KitchenDays, in one transaction; a full slot or kitchen day flags the delivery
 * (`slot_full`, `kitchen_full`) for the manager instead of overbooking, unless the caller asks for a refusal.
 * Hooks fire after the commit.
 */
final class Deliveries {

	/**
	 * Constructor.
	 *
	 * @param DeliveryRepository  $deliveries Deliveries.
	 * @param SelectionRepository $selections Selections.
	 * @param KitchenDays         $kitchen    Kitchen days.
	 * @param SlotLoad            $slots      Slot load.
	 * @param Schedule            $schedule   Dates and cut-offs.
	 */
	public function __construct(
		private readonly DeliveryRepository $deliveries = new DeliveryRepository(),
		private readonly SelectionRepository $selections = new SelectionRepository(),
		private readonly KitchenDays $kitchen = new KitchenDays(),
		private readonly SlotLoad $slots = new SlotLoad(),
		private readonly Schedule $schedule = new Schedule(),
	) {}

	/**
	 * Writes the deliveries of a paid cycle for every date the customer gets whose cut-off is still ahead (a late
	 * payment loses the dates whose cut-off passed). Dates that already have a row are left alone. Returns the new
	 * deliveries. Runs its own transaction; call it after the cycle is paid.
	 *
	 * @param Subscription $subscription Active subscription.
	 * @param Cycle        $cycle        Paid cycle.
	 * @param PlanRules    $plan         The cycle's plan.
	 * @param string|null  $cash_due     Cash the driver collects at the first delivery (cash on delivery), or null.
	 * @return Delivery[]
	 */
	public function write_for_cycle( Subscription $subscription, Cycle $cycle, PlanRules $plan, ?string $cash_due = null ): array {
		if ( ! $subscription->is_live() || ! $cycle->is_paid() ) {
			return array();
		}
		$dates = array_values( array_filter( $this->schedule->customer_dates( $subscription->id, $plan, $cycle->period ), fn( LocalDate $d ): bool => $this->schedule->is_open( $plan, $d ) ) );
		if ( array() === $dates ) {
			return array();
		}
		$this->prepare( $subscription, $dates );
		$written = Transaction::run(
			function () use ( $subscription, $cycle, $plan, $dates, $cash_due ): array {
				$this->kitchen->lock( $dates );
				$out = array();
				foreach ( $dates as $i => $date ) {
					if ( null !== $this->deliveries->on( $subscription->id, $date, true ) ) {
						continue;
					}
					$out[] = $this->write_date( $subscription, $cycle, $plan, $date, false, 0 === $i ? $cash_due : null );
				}
				return $out;
			}
		);
		if ( array() !== $written ) {
			Transaction::after_commit(
				static function () use ( $cycle, $written ): void {
					/**
					 * Deliveries were written for a paid cycle (after the commit).
					 *
					 * @since 0.1.0
					 * @param Cycle      $cycle      Cycle.
					 * @param Delivery[] $deliveries New deliveries.
					 */
					do_action( 'lwmeals_deliveries_created', $cycle, $written ); // Hooks::DELIVERIES_CREATED.
				}
			);
		}
		return $written;
	}

	/**
	 * Creates the kitchen-day and slot rows a list of dates needs, outside the transaction.
	 *
	 * @param Subscription $subscription Subscription.
	 * @param LocalDate[]  $dates        Days.
	 */
	public function prepare( Subscription $subscription, array $dates ): void {
		$this->kitchen->ensure_all( $dates );
		$slot = null === $subscription->slot_id ? null : Engine::catalog()->slot( $subscription->slot_id );
		if ( null !== $slot ) {
			foreach ( $dates as $date ) {
				$this->slots->ensure( $slot, $date );
			}
		}
	}

	/**
	 * Writes one delivery (inside the transaction; kitchen and slot rows prepared and the day locked). With $strict a
	 * full slot or kitchen day refuses (409) instead of flagging.
	 *
	 * @param Subscription $subscription Subscription.
	 * @param Cycle        $cycle        Paid cycle.
	 * @param PlanRules    $plan         Plan.
	 * @param LocalDate    $date         Day.
	 * @param bool         $strict       Refuse when full.
	 * @param string|null  $cash_due     Cash due at this delivery.
	 * @throws ServiceError When $strict and a place is full.
	 */
	public function write_date( Subscription $subscription, Cycle $cycle, PlanRules $plan, LocalDate $date, bool $strict, ?string $cash_due = null ): Delivery {
		$flags = array();
		$slot  = null === $subscription->slot_id ? null : Engine::catalog()->slot( $subscription->slot_id );
		if ( null !== $slot && ! $this->slots->book( $slot, $date ) ) {
			if ( $strict ) {
				$error = ServiceError::make( 'lwmeals_slot_full', __( 'That delivery time is full on that day. Choose another time.', 'logicweft-meals' ), 409, array( 'dates' => array( $date->to_string() ) ) );
				throw $error;
			}
			$flags[] = Delivery::FLAG_SLOT_FULL;
		}
		$meals = 0;
		if ( PlanKind::FIXED === $plan->kind ) {
			$fixed = $this->fixed_selections( $subscription, $cycle, $plan, $date );
			$count = SelectionRepository::meals( $fixed );
			if ( $count > 0 && $this->kitchen->take( $date, $count ) ) {
				$this->selections->replace_day( $subscription->id, $date, $fixed, null );
				$meals = $count;
			} elseif ( $count > 0 ) {
				if ( $strict ) {
					$error = ServiceError::make( 'lwmeals_kitchen_full', __( 'That day is full. Choose another meal or day.', 'logicweft-meals' ), 409, array( 'date' => $date->to_string() ) );
					throw $error;
				}
				$flags[] = Delivery::FLAG_KITCHEN_FULL;
			} else {
				$flags[] = Delivery::FLAG_NO_FIT;
			}
		} else {
			$meals = SelectionRepository::meals( $this->selections->on( $subscription->id, $date, true ), false );
		}
		$delivery = $this->deliveries->insert(
			array(
				'subscription_id' => $subscription->id,
				'cycle_id'        => $cycle->id,
				'delivery_date'   => $date->to_string(),
				'slot_id'         => $subscription->slot_id,
				'slot_start_utc'  => null === $slot ? null : self::utc( $date, $slot->starts ),
				'slot_end_utc'    => null === $slot ? null : self::utc( $date, $slot->ends ),
				'zone_id'         => $subscription->zone_id,
				'address_json'    => $subscription->address->to_json(),
				'preferences'     => implode( ',', $subscription->preferences ),
				'meals'           => $meals,
				'state'           => DeliveryState::SCHEDULED,
				'flags'           => implode( ',', $flags ),
				'cash_due'        => $cash_due,
			)
		);
		EventLog::record(
			'delivery.created',
			'delivery',
			$delivery->id,
			array(
				'subscription_id' => $subscription->id,
				'date'            => $date->to_string(),
			)
		);
		return $delivery;
	}

	/**
	 * Holds a date for a subscription (inside the transaction; the day locked): its delivery, if written, becomes
	 * `skipped` and gives its slot place back, and its selections are deleted with their meals given back.
	 *
	 * @param Subscription $subscription Subscription.
	 * @param LocalDate    $date         Day.
	 * @param int          $user_id      Who.
	 */
	public function hold_date( Subscription $subscription, LocalDate $date, int $user_id ): void {
		$this->drop_selections( $subscription->id, $date );
		$delivery = $this->deliveries->on( $subscription->id, $date, true );
		if ( null !== $delivery && DeliveryState::can( $delivery->state, DeliveryState::SKIPPED ) ) {
			$this->change( $delivery, DeliveryState::SKIPPED, $user_id );
		}
	}

	/**
	 * Gives a held date back (inside the transaction; rows prepared, the day locked): a skipped delivery becomes
	 * `scheduled` again and books its slot; fixed plans take the day's menu again. With $strict a full slot or kitchen
	 * day refuses; otherwise it flags. When the cycle is paid but the date has no row yet, the delivery is written.
	 *
	 * @param Subscription $subscription Subscription.
	 * @param Cycle|null   $cycle        The cycle covering the date.
	 * @param PlanRules    $plan         Plan.
	 * @param LocalDate    $date         Day.
	 * @param bool         $strict       Refuse when full.
	 * @param int          $user_id      Who.
	 * @throws ServiceError When $strict and a place is full.
	 */
	public function restore_date( Subscription $subscription, ?Cycle $cycle, PlanRules $plan, LocalDate $date, bool $strict, int $user_id ): void {
		$delivery = $this->deliveries->on( $subscription->id, $date, true );
		if ( null === $delivery ) {
			if ( null !== $cycle && $cycle->is_paid() && $subscription->is_live() ) {
				$this->write_date( $subscription, $cycle, $plan, $date, $strict );
			} elseif ( null !== $cycle && PlanKind::FIXED !== $plan->kind ) {
				return; // Choose-your-own picks come back with the customer's next picks or the defaults.
			}
			return;
		}
		if ( DeliveryState::SKIPPED !== $delivery->state ) {
			return;
		}
		$flags = array_values( array_diff( $delivery->flags, array( Delivery::FLAG_SLOT_FULL, Delivery::FLAG_KITCHEN_FULL ) ) );
		$slot  = null === $delivery->slot_id ? null : Engine::catalog()->slot( $delivery->slot_id );
		if ( null !== $slot && ! $this->slots->book( $slot, $date ) ) {
			if ( $strict ) {
				$error = ServiceError::make( 'lwmeals_slot_full', __( 'That delivery time is full on that day. Choose another time.', 'logicweft-meals' ), 409, array( 'dates' => array( $date->to_string() ) ) );
				throw $error;
			}
			$flags[] = Delivery::FLAG_SLOT_FULL;
		}
		$meals = $delivery->meals;
		if ( PlanKind::FIXED === $plan->kind && null !== $cycle ) {
			$fixed = $this->fixed_selections( $subscription, $cycle, $plan, $date );
			$count = SelectionRepository::meals( $fixed );
			if ( $count > 0 && $this->kitchen->take( $date, $count ) ) {
				$this->selections->replace_day( $subscription->id, $date, $fixed, null );
				$meals = $count;
			} elseif ( $count > 0 ) {
				if ( $strict ) {
					$error = ServiceError::make( 'lwmeals_kitchen_full', __( 'That day is full. Choose another meal or day.', 'logicweft-meals' ), 409, array( 'date' => $date->to_string() ) );
					throw $error;
				}
				$flags[] = Delivery::FLAG_KITCHEN_FULL;
			}
		} else {
			$meals = 0;
		}
		$this->change(
			$delivery,
			DeliveryState::SCHEDULED,
			$user_id,
			array(
				'flags' => implode( ',', array_unique( $flags ) ),
				'meals' => $meals,
			)
		);
	}

	/**
	 * Cancels a subscription's deliveries from a day on that have not left the kitchen (scheduled or skipped), gives
	 * their places back and deletes their selections. Runs its own transaction. Returns how many were cancelled.
	 *
	 * @param int       $subscription_id Subscription.
	 * @param LocalDate $from            First day.
	 * @param int|null  $cycle_id        Only this cycle's deliveries (null: every cycle).
	 * @param int       $user_id         Who.
	 * @param bool      $open_only       Only dates whose cut-off is still ahead.
	 * @param PlanRules $plan            The plan, for cut-offs.
	 */
	public function cancel_from( int $subscription_id, LocalDate $from, ?int $cycle_id, int $user_id, bool $open_only, PlanRules $plan ): int {
		$until    = $from->add_days( 400 );
		$rows     = array_values(
			array_filter(
				$this->deliveries->between( $subscription_id, $from, $until ),
				fn( Delivery $d ): bool => ( null === $cycle_id || $d->cycle_id === $cycle_id ) && in_array( $d->state, array( DeliveryState::SCHEDULED, DeliveryState::SKIPPED ), true ) && ( ! $open_only || $this->schedule->is_open( $plan, $d->delivery_date ) )
			)
		);
		$selected = array();
		foreach ( $this->selections->between( $subscription_id, $from, $until ) as $selection ) {
			if ( ( null === $cycle_id || $selection->cycle_id === $cycle_id ) && ( ! $open_only || $this->schedule->is_open( $plan, $selection->delivery_date ) ) ) {
				$selected[ $selection->delivery_date->to_string() ] = $selection->delivery_date;
			}
		}
		if ( array() === $rows && array() === $selected ) {
			return 0;
		}
		$dates = array_values( $selected );
		foreach ( $rows as $row ) {
			$dates[] = $row->delivery_date;
		}
		$this->kitchen->ensure_all( $dates );
		return Transaction::run(
			function () use ( $rows, $selected, $subscription_id, $user_id, $dates ): int {
				$this->kitchen->lock( $dates );
				foreach ( $selected as $date ) {
					$this->drop_selections( $subscription_id, $date );
				}
				$count = 0;
				foreach ( $rows as $row ) {
					$current = $this->deliveries->find( $row->id, true );
					if ( null !== $current && DeliveryState::can( $current->state, DeliveryState::CANCELLED ) ) {
						$this->change( $current, DeliveryState::CANCELLED, $user_id );
						++$count;
					}
				}
				return $count;
			}
		);
	}

	/**
	 * Deletes a day's selections and gives their meals back (inside the transaction; the day locked).
	 *
	 * @param int       $subscription_id Subscription.
	 * @param LocalDate $date            Day.
	 */
	public function drop_selections( int $subscription_id, LocalDate $date ): void {
		$old = $this->selections->on( $subscription_id, $date, true );
		if ( array() === $old ) {
			return;
		}
		$this->selections->delete_day( $subscription_id, $date );
		$this->kitchen->release( $date, SelectionRepository::meals( $old ) );
	}

	/**
	 * Changes a delivery's state (inside the transaction): a place-keeping state leaving for skipped or cancelled gives
	 * its slot place back. Fires `lwmeals_delivery_state_changed` after the commit.
	 *
	 * @param Delivery             $delivery As read (locked).
	 * @param string               $to       DeliveryState value.
	 * @param int                  $user_id  Who.
	 * @param array<string, mixed> $fields   Other columns.
	 * @throws ServiceError When the machine refuses.
	 */
	public function change( Delivery $delivery, string $to, int $user_id, array $fields = array() ): Delivery {
		$from = $delivery->state;
		if ( ! DeliveryState::can( $from, $to ) ) {
			throw ServiceError::transition();
		}
		$frees = in_array( $to, array( DeliveryState::SKIPPED, DeliveryState::CANCELLED ), true ) && ! in_array( $from, array( DeliveryState::SKIPPED, DeliveryState::CANCELLED ), true );
		if ( $frees && null !== $delivery->slot_id && ! $delivery->has_flag( Delivery::FLAG_SLOT_FULL ) ) {
			$this->slots->release( $delivery->slot_id, $delivery->delivery_date );
		}
		if ( $frees ) {
			$fields['meals'] = $fields['meals'] ?? 0;
		}
		$saved = $this->deliveries->update( $delivery, array_merge( $fields, array( 'state' => $to ) ) );
		EventLog::record(
			'delivery.state',
			'delivery',
			$saved->id,
			array(
				'from' => $from,
				'to'   => $to,
			)
		);
		Audit::record( 'delivery.state', 'delivery', $saved->id, array( 'state' => $from ), array( 'state' => $to ) );
		Transaction::after_commit(
			static function () use ( $saved, $from, $to, $user_id ): void {
				/**
				 * A delivery changed state (after the commit).
				 *
				 * @since 0.1.0
				 * @param Delivery $delivery Delivery as saved.
				 * @param string   $from     Previous state.
				 * @param string   $to       New state.
				 * @param int      $user_id  Who changed it (0 for the system).
				 */
				do_action( 'lwmeals_delivery_state_changed', $saved, $from, $to, $user_id ); // Hooks::DELIVERY_STATE_CHANGED.
			}
		);
		return $saved;
	}

	/**
	 * Updates the meal count (and flags) of a day's delivery after its selections changed (inside the transaction).
	 *
	 * @param int       $subscription_id Subscription.
	 * @param LocalDate $date            Day.
	 * @param int       $meals           Included meals now.
	 * @param string[]  $add_flags       Flags to add.
	 * @param string[]  $remove_flags    Flags to remove.
	 */
	public function set_meals( int $subscription_id, LocalDate $date, int $meals, array $add_flags = array(), array $remove_flags = array() ): ?Delivery {
		$delivery = $this->deliveries->on( $subscription_id, $date, true );
		if ( null === $delivery || DeliveryState::SCHEDULED !== $delivery->state ) {
			return $delivery;
		}
		$flags = array_values( array_unique( array_merge( array_diff( $delivery->flags, $remove_flags ), $add_flags ) ) );
		if ( $meals === $delivery->meals && $flags === $delivery->flags ) {
			return $delivery;
		}
		return $this->deliveries->update(
			$delivery,
			array(
				'meals' => $meals,
				'flags' => implode( ',', $flags ),
			)
		);
	}

	/**
	 * A fixed plan's selection for a date: the day's published menu items, as many meals as the plan delivers.
	 *
	 * @param Subscription $subscription Subscription.
	 * @param Cycle        $cycle        Cycle.
	 * @param PlanRules    $plan         Plan.
	 * @param LocalDate    $date         Day.
	 * @return Selection[]
	 */
	public function fixed_selections( Subscription $subscription, Cycle $cycle, PlanRules $plan, LocalDate $date ): array {
		$menu = Engine::catalog()->menu( $plan->plan_id, Schedule::week_start( $date ) );
		if ( null === $menu || ! $menu->is_published() ) {
			return array();
		}
		$items = array_values( array_filter( Engine::catalog()->menu_items( $menu ), static fn( MenuItem $i ): bool => ! $i->extra && $i->offered_on( $date ) ) );
		if ( array() === $items ) {
			return array();
		}
		$qty = array();
		for ( $i = 0; $i < $plan->meals_per_delivery; $i++ ) {
			$meal         = $items[ $i % count( $items ) ]->meal_id;
			$qty[ $meal ] = ( $qty[ $meal ] ?? 0 ) + 1;
		}
		$out = array();
		foreach ( $qty as $meal => $n ) {
			$out[] = new Selection( $subscription->id, $cycle->id, $date, $meal, $n, SelectionSource::FIXED );
		}
		return $out;
	}

	/**
	 * A local date and time as UTC SQL.
	 *
	 * @param LocalDate $date Day.
	 * @param string    $time H:i.
	 */
	private static function utc( LocalDate $date, string $time ): string {
		return Clock::sql( $date->at( $time, Schedule::zone() )->setTimezone( new DateTimeZone( 'UTC' ) ) );
	}

	/**
	 * Whether a date is held for a subscription.
	 *
	 * @param int       $subscription_id Subscription.
	 * @param LocalDate $date            Day.
	 */
	public function is_held( int $subscription_id, LocalDate $date ): bool {
		return HoldRepository::held( ( new HoldRepository() )->for_subscription( $subscription_id, $date, $date ), $date );
	}
}
