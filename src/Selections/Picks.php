<?php
/**
 * Meal picks.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Selections;

use LogicWeft\Meals\Billing\Billing;
use LogicWeft\Meals\Billing\Deliveries;
use LogicWeft\Meals\Domain\Cycle;
use LogicWeft\Meals\Domain\CycleState;
use LogicWeft\Meals\Domain\Delivery;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\MenuItem;
use LogicWeft\Meals\Domain\PlanKind;
use LogicWeft\Meals\Domain\Selection;
use LogicWeft\Meals\Domain\SelectionSource;
use LogicWeft\Meals\Domain\Subscription;
use LogicWeft\Meals\Domain\SubscriptionState;
use LogicWeft\Meals\Subscriptions\Conflict;
use LogicWeft\Meals\Subscriptions\Engine;
use LogicWeft\Meals\Subscriptions\HoldRepository;
use LogicWeft\Meals\Subscriptions\Schedule;
use LogicWeft\Meals\Subscriptions\ServiceError;
use LogicWeft\Meals\Subscriptions\SubscriptionRepository;

/**
 * Saves a week's picks for a choose-your-own plan (docs/rest.md `PUT me/subscriptions/{id}/picks`): every day must be
 * one of the customer's delivery dates with its cut-off ahead (staff may change a day after it, which marks the
 * delivery `adjusted`), every meal on that day's published menu, each day's included meals exactly the plan's meals
 * per delivery (fewer with `draft`: defaults fill the rest at the cut-off), extras only from the day's extras.
 * Kitchen places change through the guard in the same transaction as the selection rows: per day the difference
 * between old and new meals is taken or given back, so a swap on a full day never loses both. Hooks fire and extras
 * reach their order (D-009) after the commit.
 */
final class Picks {

	/**
	 * Constructor.
	 *
	 * @param SubscriptionRepository $subscriptions Subscriptions.
	 * @param SelectionRepository    $selections    Selections.
	 * @param KitchenDays            $kitchen       Kitchen days.
	 * @param Schedule               $schedule      Dates.
	 * @param Billing                $billing       Billing.
	 * @param Deliveries             $deliveries    Deliveries.
	 */
	public function __construct(
		private readonly SubscriptionRepository $subscriptions = new SubscriptionRepository(),
		private readonly SelectionRepository $selections = new SelectionRepository(),
		private readonly KitchenDays $kitchen = new KitchenDays(),
		private readonly Schedule $schedule = new Schedule(),
		private readonly Billing $billing = new Billing(),
		private readonly Deliveries $deliveries = new Deliveries(),
	) {}

	/**
	 * Saves the picks of some days of one week. Returns the subscription as saved.
	 *
	 * @param int                                                                                 $id      Subscription.
	 * @param LocalDate                                                                           $week    Any day of the week.
	 * @param int                                                                                 $version Subscription version the caller saw.
	 * @param array<int, array{date: LocalDate, picks: array<int, int>, extras: array<int, int>}> $days    Days: meal id => qty.
	 * @param bool                                                                                $draft   Allow fewer meals than the plan's.
	 * @param int                                                                                 $user_id Who.
	 * @param bool                                                                                $staff   A manager acting for the customer (source `manager`, after the cut-off allowed).
	 * @param bool                                                                                $force   Staff: take a full kitchen day on purpose (audited).
	 * @throws ServiceError When refused.
	 */
	public function save_week( int $id, LocalDate $week, int $version, array $days, bool $draft, int $user_id, bool $staff = false, bool $force = false ): Subscription {
		$sub = $this->subscriptions->find( $id );
		if ( null === $sub ) {
			throw ServiceError::not_found();
		}
		if ( $sub->version !== $version ) {
			throw ServiceError::conflict();
		}
		if ( ! in_array( $sub->state, array( SubscriptionState::PENDING, SubscriptionState::ACTIVE, SubscriptionState::PAUSED, SubscriptionState::PAYMENT_DUE ), true ) || ! Engine::ready() ) {
			throw ServiceError::transition();
		}
		$week_start = Schedule::week_start( $week );
		$week_end   = $week_start->add_days( 6 );
		$plan       = Engine::catalog()->plan( $sub->plan_id );
		if ( null === $plan || PlanKind::FIXED === $plan->rules->kind ) {
			$error = ServiceError::make( 'lwmeals_transition', __( 'This plan has a fixed menu: there is nothing to pick.', 'logicweft-meals' ), 422 );
			throw $error;
		}
		$menu = Engine::catalog()->menu( $plan->id(), $week_start );
		if ( null === $menu || ! $menu->is_published() ) {
			$error = ServiceError::make( 'lwmeals_menu_not_published', __( 'This week\'s menu is not out yet.', 'logicweft-meals' ), 409 );
			throw $error;
		}
		$items  = Engine::catalog()->menu_items( $menu );
		$holds  = $this->schedule->holds( $sub->id, $week_start, $week_end );
		$past   = array();
		$plan_r = $plan->rules;
		$wanted = array();
		$cycles = array();
		foreach ( $days as $day ) {
			$date = $day['date'];
			if ( ! $date->between( $week_start, $week_end ) || $date->compare( $sub->started_on ) < 0 || ! $this->schedule->is_delivery_date( $plan_r, $date ) || HoldRepository::held( $holds, $date ) ) {
				$error = ServiceError::make( 'lwmeals_not_delivery_day', __( 'That is not one of your delivery days.', 'logicweft-meals' ), 400, array( 'date' => $date->to_string() ) );
				throw $error;
			}
			if ( ! $this->schedule->is_open( $plan_r, $date ) ) {
				$past[] = $date->to_string();
			}
			$included = self::index( $items, $date, false );
			$extras   = self::index( $items, $date, true );
			$count    = 0;
			foreach ( $day['picks'] as $meal => $qty ) {
				if ( ! isset( $included[ $meal ] ) || $qty < 1 || $qty > Selection::MAX_QTY ) {
					$error = ServiceError::make(
						'lwmeals_not_on_menu',
						__( 'That meal is not on the menu for that day.', 'logicweft-meals' ),
						400,
						array(
							'date'    => $date->to_string(),
							'meal_id' => $meal,
						)
					);
					throw $error;
				}
				$count += $qty;
			}
			if ( $count > $plan_r->meals_per_delivery || ( ! $draft && $count !== $plan_r->meals_per_delivery ) ) {
				$error = ServiceError::make(
					'lwmeals_pick_count',
					/* translators: 1: number of meals, 2: weekday and date. */
					sprintf( _n( 'Pick %1$d meal for %2$s.', 'Pick %1$d meals for %2$s.', $plan_r->meals_per_delivery, 'logicweft-meals' ), $plan_r->meals_per_delivery, wp_date( 'l j F', $date->at( '12:00', Schedule::zone() )->getTimestamp(), Schedule::zone() ) ),
					400,
					array( 'date' => $date->to_string() )
				);
				throw $error;
			}
			foreach ( $day['extras'] as $meal => $qty ) {
				if ( ! $plan_r->extras || ! isset( $extras[ $meal ] ) || $qty < 1 || $qty > Selection::MAX_QTY ) {
					$error = ServiceError::make(
						'lwmeals_not_on_menu',
						__( 'That extra is not on the menu for that day.', 'logicweft-meals' ),
						400,
						array(
							'date'    => $date->to_string(),
							'meal_id' => $meal,
						)
					);
					throw $error;
				}
			}
			$cycle = $this->billing->ensure_cycle( $sub, $date );
			if ( null === $cycle || in_array( $cycle->state, array( CycleState::CANCELLED, CycleState::VOID, CycleState::REFUNDED, CycleState::SKIPPED ), true ) ) {
				$error = ServiceError::make( 'lwmeals_transition', __( 'That day is not part of an open billing period.', 'logicweft-meals' ), 422, array( 'date' => $date->to_string() ) );
				throw $error;
			}
			$cycles[ $date->to_string() ] = $cycle;
			$wanted[ $date->to_string() ] = array( $date, $day['picks'], $day['extras'] );
		}
		if ( array() !== $past && ! $staff ) {
			$error = ServiceError::past_cutoff( array( 'dates' => $past ) );
			throw $error;
		}
		$dates = array_map( static fn( array $w ): LocalDate => $w[0], array_values( $wanted ) );
		$this->kitchen->ensure_all( $dates );
		$source         = $staff ? SelectionSource::MANAGER : SelectionSource::PICKED;
		$extras_changed = array();
		try {
			$saved = Transaction::run(
				function () use ( $sub, $wanted, $cycles, $source, $past, $staff, $force, $user_id, &$extras_changed ): Subscription {
					$locked = $this->subscriptions->find( $sub->id, true );
					if ( null === $locked || $locked->version !== $sub->version ) {
						$error = Conflict::of( 'subscription', $sub->id );
						throw $error;
					}
					$this->kitchen->lock( array_map( static fn( array $w ): LocalDate => $w[0], array_values( $wanted ) ) );
					foreach ( $wanted as $key => [ $date, $picks, $extras ] ) {
						$cycle = $cycles[ $key ];
						$old   = $this->selections->on( $locked->id, $date, true );
						$new   = $this->build( $locked->id, $cycle, $date, $picks, $extras, $source );
						if ( self::extras_key( $old ) !== self::extras_key( $new ) ) {
							$paid = Billing::paid_extras( $cycle );
							foreach ( $paid as $paid_key => $paid_qty ) {
								[ $paid_date, $paid_meal ] = explode( '|', $paid_key );
								if ( $paid_date === $key && $paid_qty > (int) ( $extras[ (int) $paid_meal ] ?? 0 ) ) {
									$error = ServiceError::make( 'lwmeals_extras_paid', __( 'Paid extras can no longer be taken off.', 'logicweft-meals' ), 409, array( 'date' => $key ) );
									throw $error;
								}
							}
							if ( Billing::extras_locked( $cycle ) ) {
								$error = ServiceError::make( 'lwmeals_extras_paid', __( 'The extras for this week are paid and can no longer change.', 'logicweft-meals' ), 409, array( 'date' => $key ) );
								throw $error;
							}
							$extras_changed[ $cycle->id ] = true;
						}
						$delta = SelectionRepository::meals( $new ) - SelectionRepository::meals( $old );
						if ( $delta > 0 && ! $this->kitchen->take( $date, $delta, $staff && $force ) ) {
							$error = ServiceError::make(
								'lwmeals_kitchen_full',
								__( 'That day is full. Choose another meal or day.', 'logicweft-meals' ),
								409,
								array(
									'date'    => $key,
									'meal_id' => self::first_added( $old, $new ),
								)
							);
							throw $error;
						}
						if ( $delta < 0 ) {
							$this->kitchen->release( $date, -$delta );
						}
						if ( $staff && $force && $delta > 0 ) {
							Audit::record(
								'kitchen_day.overbooked',
								'subscription',
								$locked->id,
								null,
								array(
									'date'  => $key,
									'meals' => $delta,
								),
								'staff_force'
							);
						}
						$this->selections->replace_day( $locked->id, $date, $new, $user_id > 0 ? $user_id : null );
						$late = in_array( $key, $past, true );
						$this->deliveries->set_meals( $locked->id, $date, SelectionRepository::meals( $new, false ), $late ? array( Delivery::FLAG_ADJUSTED ) : array(), array( Delivery::FLAG_NO_FIT, Delivery::FLAG_KITCHEN_FULL ) );
						if ( $late ) {
							Audit::record( 'selection.after_cutoff', 'subscription', $locked->id, null, array( 'date' => $key ), 'staff' );
						}
					}
					EventLog::record( 'selection.saved', 'subscription', $locked->id, array( 'dates' => array_keys( $wanted ) ) );
					return $this->subscriptions->update( $locked, array() );
				}
			);
		} catch ( Conflict $e ) {
			throw ServiceError::conflict();
		}
		$week_selections = $this->selections->between( $saved->id, $week_start, $week_end );
		/**
		 * A week's picks were saved (customer or manager), after the capacity transaction.
		 *
		 * @since 0.1.0
		 * @param Subscription $subscription Subscription.
		 * @param LocalDate    $week_start   First day of the week.
		 * @param Selection[]  $selections   The week's selections now.
		 * @param int          $user_id      Who.
		 */
		do_action( 'lwmeals_meals_picked', $saved, $week_start, $week_selections, $user_id ); // Hooks::MEALS_PICKED.
		foreach ( array_keys( $extras_changed ) as $cycle_id ) {
			$this->billing->extras_changed( (int) $cycle_id );
		}
		return $this->subscriptions->find( $saved->id ) ?? $saved;
	}

	/**
	 * A day's new selection rows.
	 *
	 * @param int             $subscription_id Subscription.
	 * @param Cycle           $cycle           Cycle.
	 * @param LocalDate       $date            Day.
	 * @param array<int, int> $picks           Included meals.
	 * @param array<int, int> $extras          Extras.
	 * @param SelectionSource $source          Source.
	 * @return Selection[]
	 */
	private function build( int $subscription_id, Cycle $cycle, LocalDate $date, array $picks, array $extras, SelectionSource $source ): array {
		$out = array();
		foreach ( $picks as $meal => $qty ) {
			$out[] = new Selection( $subscription_id, $cycle->id, $date, (int) $meal, (int) $qty, $source );
		}
		foreach ( $extras as $meal => $qty ) {
			$product = Engine::catalog()->meal( (int) $meal );
			$out[]   = new Selection( $subscription_id, $cycle->id, $date, (int) $meal, (int) $qty, $source, true, null === $product ? '0' : $product->price );
		}
		return $out;
	}

	/**
	 * The menu items offered on a day, by meal id: included meals or extras.
	 *
	 * @param MenuItem[] $items Items.
	 * @param LocalDate  $date  Day.
	 * @param bool       $extra Extras.
	 * @return array<int, MenuItem>
	 */
	public static function index( array $items, LocalDate $date, bool $extra ): array {
		$out = array();
		foreach ( $items as $item ) {
			if ( $item->extra === $extra && $item->offered_on( $date ) ) {
				$out[ $item->meal_id ] = $item;
			}
		}
		return $out;
	}

	/**
	 * A comparable key of a day's extras.
	 *
	 * @param Selection[] $selections Selections.
	 */
	private static function extras_key( array $selections ): string {
		$parts = array();
		foreach ( $selections as $selection ) {
			if ( $selection->extra ) {
				$parts[] = $selection->meal_id . 'x' . $selection->qty;
			}
		}
		sort( $parts );
		return implode( ',', $parts );
	}

	/**
	 * The first meal whose quantity went up (for the "day is full" error).
	 *
	 * @param Selection[] $old Old.
	 * @param Selection[] $now New.
	 */
	private static function first_added( array $old, array $now ): ?int {
		$before = array();
		foreach ( $old as $s ) {
			$before[ $s->meal_id ] = ( $before[ $s->meal_id ] ?? 0 ) + $s->qty;
		}
		foreach ( $now as $s ) {
			if ( $s->qty > ( $before[ $s->meal_id ] ?? 0 ) ) {
				return $s->meal_id;
			}
		}
		return null;
	}
}
