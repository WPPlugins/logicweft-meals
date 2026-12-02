<?php
/**
 * The cut-off lock.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Selections;

use LogicWeft\Meals\Cycles\Defaults;
use LogicWeft\Meals\Billing\Deliveries;
use LogicWeft\Meals\Billing\DeliveryRepository;
use LogicWeft\Meals\Domain\CutoffMode;
use LogicWeft\Meals\Domain\Delivery;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\MenuItem;
use LogicWeft\Meals\Domain\PlanKind;
use LogicWeft\Meals\Domain\Selection;
use LogicWeft\Meals\Domain\SelectionSource;
use LogicWeft\Meals\Domain\Subscription;
use LogicWeft\Meals\Subscriptions\CycleRepository;
use LogicWeft\Meals\Subscriptions\Engine;
use LogicWeft\Meals\Subscriptions\Schedule;
use LogicWeft\Meals\Subscriptions\SubscriptionRepository;
use LogicWeft\Meals\Woo\Emails;

/**
 * The cut-off job (docs/spec.md "The cut-off job", Action Scheduler every 5 minutes, idempotent): for each scheduled
 * delivery whose cut-off passed and whose week (or, with `cutoff_mode = delivery`, whose day) is not locked yet, the
 * plan's defaults fill what the customer left empty (choose-your-own plans; the cycle engine's DefaultPicker, through
 * the capacity guard: a full kitchen day flags `kitchen_full`, no suitable dish flags `no_fit`), the lock is recorded
 * once (an `events` row `week.locked`), `lwmeals_week_locked` fires and "Your week is locked" goes out.
 */
final class WeekLock {

	public const EVENT = 'week.locked';

	/**
	 * Constructor.
	 *
	 * @param DeliveryRepository     $deliveries    Deliveries.
	 * @param SelectionRepository    $selections    Selections.
	 * @param SubscriptionRepository $subscriptions Subscriptions.
	 * @param CycleRepository        $cycles        Cycles.
	 * @param KitchenDays            $kitchen       Kitchen days.
	 * @param Schedule               $schedule      Dates.
	 * @param Deliveries             $writer        Delivery writer.
	 */
	public function __construct(
		private readonly DeliveryRepository $deliveries = new DeliveryRepository(),
		private readonly SelectionRepository $selections = new SelectionRepository(),
		private readonly SubscriptionRepository $subscriptions = new SubscriptionRepository(),
		private readonly CycleRepository $cycles = new CycleRepository(),
		private readonly KitchenDays $kitchen = new KitchenDays(),
		private readonly Schedule $schedule = new Schedule(),
		private readonly Deliveries $writer = new Deliveries(),
	) {}

	/**
	 * Locks what is due. Returns how many locks were made.
	 *
	 * @param int $limit Most deliveries looked at.
	 */
	public function run( int $limit = 500 ): int {
		if ( ! Engine::ready() ) {
			return 0;
		}
		$today  = Schedule::today();
		$groups = array();
		foreach ( $this->deliveries->scheduled_between( $today->add_days( -1 ), $today->add_days( 21 ), $limit ) as $delivery ) {
			$cycle = $this->cycles->find( $delivery->cycle_id );
			$plan  = null === $cycle ? null : Engine::catalog()->plan( $cycle->plan_id );
			if ( null === $plan || $this->schedule->cutoff( $plan->rules, $delivery->delivery_date ) > Clock::now() ) {
				continue;
			}
			$week = Schedule::week_start( $delivery->delivery_date );
			$key  = CutoffMode::DELIVERY === $plan->rules->cutoff_mode ? $delivery->delivery_date->to_string() : $week->to_string();
			$groups[ $delivery->subscription_id . '|' . $key ]['deliveries'][] = $delivery;
			$groups[ $delivery->subscription_id . '|' . $key ]['key']          = $key;
			$groups[ $delivery->subscription_id . '|' . $key ]['week']         = $week;
		}
		$count = 0;
		foreach ( $groups as $group ) {
			$sub = $this->subscriptions->find( $group['deliveries'][0]->subscription_id );
			if ( null !== $sub && ! self::locked( $sub->id, $group['key'] ) && $this->lock( $sub, $group['key'], $group['week'], $group['deliveries'] ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Whether a week (or day) of a subscription is locked.
	 *
	 * @param int    $subscription_id Subscription.
	 * @param string $key             Week start or delivery date (Y-m-d).
	 */
	public static function locked( int $subscription_id, string $key ): bool {
		global $wpdb;
		return null !== $wpdb->get_var( $wpdb->prepare( 'SELECT seq FROM %i WHERE entity = %s AND entity_id = %d AND type = %s AND payload_json = %s LIMIT 1', Tables::name( 'events' ), 'subscription', $subscription_id, self::EVENT, wp_json_encode( array( 'key' => $key ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Our table; idempotency check.
	}

	/**
	 * Fills defaults for the group's deliveries and records the lock, in one transaction.
	 *
	 * @param Subscription $sub        Subscription.
	 * @param string       $key        Lock key.
	 * @param LocalDate    $week       Week start.
	 * @param Delivery[]   $deliveries Deliveries of the group.
	 */
	private function lock( Subscription $sub, string $key, LocalDate $week, array $deliveries ): bool {
		$dates = array_map( static fn( Delivery $d ): LocalDate => $d->delivery_date, $deliveries );
		$this->kitchen->ensure_all( $dates );
		$seq = Transaction::run(
			function () use ( $sub, $key, $week, $deliveries, $dates ): int {
				$locked = $this->subscriptions->find( $sub->id, true );
				if ( null === $locked || self::locked( $sub->id, $key ) ) {
					return 0;
				}
				$this->kitchen->lock( $dates );
				foreach ( $deliveries as $delivery ) {
					$this->fill( $locked, $delivery, $week );
				}
				return EventLog::record( self::EVENT, 'subscription', $sub->id, array( 'key' => $key ) );
			}
		);
		if ( 0 === $seq ) {
			return false;
		}
		$selections = $this->selections->between( $sub->id, $week, $week->add_days( 6 ) );
		/**
		 * The cut-off passed: defaults filled, the week (or, for plans with a cut-off per delivery, the day) can no
		 * longer change for the customer.
		 *
		 * @since 0.1.0
		 * @param Subscription $subscription Subscription.
		 * @param LocalDate    $week_start   First day of the week.
		 * @param Selection[]  $selections   The week's selections.
		 */
		do_action( 'lwmeals_week_locked', $sub, $week, $selections ); // Hooks::WEEK_LOCKED.
		Emails::queue( Emails::WEEK_LOCKED, 'event', $seq, $sub->id );
		return true;
	}

	/**
	 * Fills one delivery's defaults (inside the transaction; the day locked).
	 *
	 * @param Subscription $sub      Subscription.
	 * @param Delivery     $delivery Delivery.
	 * @param LocalDate    $week     Week start.
	 */
	private function fill( Subscription $sub, Delivery $delivery, LocalDate $week ): void {
		$cycle = $this->cycles->find( $delivery->cycle_id );
		$plan  = null === $cycle ? null : Engine::catalog()->plan( $cycle->plan_id );
		if ( null === $cycle || null === $plan || PlanKind::FIXED === $plan->rules->kind ) {
			return;
		}
		$date    = $delivery->delivery_date;
		$current = $this->selections->on( $sub->id, $date, true );
		$picked  = array_values( array_filter( $current, static fn( Selection $s ): bool => ! $s->extra ) );
		if ( SelectionRepository::meals( $picked ) >= $plan->rules->meals_per_delivery ) {
			return;
		}
		$menu  = Engine::catalog()->menu( $plan->id(), $week );
		$items = null !== $menu && $menu->is_published() ? Engine::catalog()->menu_items( $menu ) : array();
		$last  = array_values( array_filter( $this->selections->on( $sub->id, $date->add_days( -7 ) ), static fn( Selection $s ): bool => ! $s->extra ) );
		$pick  = ( new Defaults( Engine::picker() ) )->pick( $sub, $plan->rules, $date, $items, $picked, $last ); // Applies lwmeals_default_meals.
		$suits = array();
		foreach ( $items as $item ) {
			if ( ! $item->extra && $item->offered_on( $date ) && $item->suits( $sub->preferences ) ) {
				$suits[ $item->meal_id ] = true;
			}
		}
		$add = array();
		foreach ( $pick->quantities() as $meal => $qty ) {
			if ( isset( $suits[ $meal ] ) ) { // Never an unsuitable dish, whatever the picker returned.
				$add[ $meal ] = $qty;
			}
		}
		$flags_add    = array();
		$flags_remove = array( Delivery::FLAG_NO_FIT, Delivery::FLAG_KITCHEN_FULL );
		$needed       = $plan->rules->meals_per_delivery - SelectionRepository::meals( $picked );
		if ( array_sum( $add ) < $needed ) {
			$flags_add[] = Delivery::FLAG_NO_FIT;
		}
		$rows = $current;
		if ( array() !== $add ) {
			if ( $this->kitchen->take( $date, array_sum( $add ) ) ) {
				$merged = array();
				foreach ( $current as $s ) {
					$merged[ ( $s->extra ? 'x' : 'i' ) . $s->meal_id ] = $s;
				}
				foreach ( $add as $meal => $qty ) {
					$existing              = $merged[ 'i' . $meal ] ?? null;
					$merged[ 'i' . $meal ] = new Selection( $sub->id, $cycle->id, $date, (int) $meal, ( null === $existing ? 0 : $existing->qty ) + $qty, null === $existing ? SelectionSource::DEFAULT : $existing->source );
				}
				$rows = array_values( $merged );
				$this->selections->replace_day( $sub->id, $date, $rows, null );
			} else {
				$flags_add[] = Delivery::FLAG_KITCHEN_FULL;
			}
		}
		$this->writer->set_meals( $sub->id, $date, SelectionRepository::meals( $rows, false ), $flags_add, array_diff( $flags_remove, $flags_add ) );
	}

	/**
	 * The menu items a delivery can be filled from (for tests and the Operator App).
	 *
	 * @param MenuItem[] $items Items.
	 * @param LocalDate  $date  Day.
	 * @return MenuItem[]
	 */
	public static function offered( array $items, LocalDate $date ): array {
		return array_values( array_filter( $items, static fn( MenuItem $i ): bool => ! $i->extra && $i->offered_on( $date ) ) );
	}
}
