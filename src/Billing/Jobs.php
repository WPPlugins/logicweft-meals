<?php
/**
 * The timed jobs.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Billing;

use DateInterval;
use LogicWeft\Meals\Domain\CyclePeriod;
use LogicWeft\Meals\Domain\CycleState;
use LogicWeft\Meals\Domain\PlanKind;
use LogicWeft\Meals\Domain\SubscriptionState;
use LogicWeft\Meals\Install\Installer;
use LogicWeft\Meals\Selections\Clock;
use LogicWeft\Meals\Selections\Reconcile;
use LogicWeft\Meals\Selections\SelectionRepository;
use LogicWeft\Meals\Selections\Transaction;
use LogicWeft\Meals\Selections\WeekLock;
use LogicWeft\Meals\Settings\Settings;
use LogicWeft\Meals\Subscriptions\CycleRepository;
use LogicWeft\Meals\Subscriptions\Engine;
use LogicWeft\Meals\Subscriptions\Schedule;
use LogicWeft\Meals\Subscriptions\States;
use LogicWeft\Meals\Subscriptions\SubscriptionRepository;
use LogicWeft\Meals\Subscriptions\SubscriptionService;
use LogicWeft\Meals\Woo\Emails;
use Throwable;
use WC_Order;

/**
 * Action Scheduler jobs (never WP-Cron timing for anything customer-facing), in the plugin's group: every 5 minutes
 * the tick creates cycle orders `invoice_days_before` days ahead, moves unpaid cycles to overdue at their cut-off and
 * void after `grace_days`, starts and ends pauses, locks weeks at their cut-off, drops unpaid extras at theirs and
 * sends pick reminders; the counter reconcile runs hourly (today and tomorrow) and nightly (28 days). Each step works
 * in batches of 50 and is safe to repeat; one failing subscription never stops the others.
 */
final class Jobs {

	public const TICK    = 'lwmeals_job_tick';
	public const HOURLY  = 'lwmeals_job_hourly';
	public const NIGHTLY = 'lwmeals_job_nightly';
	public const BATCH   = 50;

	/**
	 * Hooks the jobs and schedules them.
	 */
	public static function register(): void {
		add_action( self::TICK, array( self::class, 'tick' ) );
		add_action( self::HOURLY, array( self::class, 'hourly' ) );
		add_action( self::NIGHTLY, array( self::class, 'nightly' ) );
		add_action( 'action_scheduler_init', array( self::class, 'schedule' ) );
	}

	/**
	 * Schedules the recurring jobs once.
	 */
	public static function schedule(): void {
		if ( ! function_exists( 'as_has_scheduled_action' ) || ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}
		$jobs = array(
			self::TICK    => 5 * MINUTE_IN_SECONDS,
			self::HOURLY  => HOUR_IN_SECONDS,
			self::NIGHTLY => DAY_IN_SECONDS,
		);
		foreach ( $jobs as $hook => $every ) {
			if ( ! as_has_scheduled_action( $hook, array(), Installer::AS_GROUP ) ) {
				as_schedule_recurring_action( time() + MINUTE_IN_SECONDS, $every, $hook, array(), Installer::AS_GROUP );
			}
		}
	}

	/**
	 * The 5-minute tick.
	 */
	public static function tick(): void {
		if ( ! Engine::ready() ) {
			return;
		}
		foreach ( array( 'invoices', 'overdue', 'lapse', 'pauses', 'locks', 'extras', 'reminders' ) as $step ) {
			try {
				call_user_func( array( self::class, $step ) );
			} catch ( Throwable $e ) {
				wc_get_logger()->error( 'LogicWeft Meals job step ' . $step . ' failed: ' . $e->getMessage(), array( 'source' => 'logicweft-meals' ) );
			}
		}
	}

	/**
	 * Hourly: today's and tomorrow's counters.
	 */
	public static function hourly(): void {
		if ( Engine::ready() ) {
			( new Reconcile() )->hourly();
		}
	}

	/**
	 * Nightly: the next 28 days' counters.
	 */
	public static function nightly(): void {
		if ( Engine::ready() ) {
			( new Reconcile() )->nightly();
		}
	}

	/**
	 * Cycle orders `invoice_days_before` days before each cycle starts.
	 */
	public static function invoices(): int {
		$billing = new Billing();
		$repo    = new SubscriptionRepository();
		$by      = Schedule::today()->add_days( max( 0, min( 14, (int) Settings::get( Settings::INVOICE_DAYS_BEFORE ) ) ) );
		$count   = 0;
		foreach ( $repo->next_cycle_by( array( SubscriptionState::ACTIVE, SubscriptionState::PAUSED ), $by, self::BATCH ) as $sub ) {
			if ( null === $sub->next_cycle_on ) {
				continue;
			}
			try {
				$cycle = $billing->ensure_cycle( $sub, $sub->next_cycle_on );
				if ( null !== $cycle && CycleState::SCHEDULED === $cycle->state ) {
					$billing->invoice( $cycle->id );
					++$count;
				} elseif ( null !== $cycle ) {
					self::advance( $sub->id, $cycle );
				}
			} catch ( Throwable $e ) {
				wc_get_logger()->error( 'LogicWeft Meals could not bill subscription ' . $sub->id . ': ' . $e->getMessage(), array( 'source' => 'logicweft-meals' ) );
			}
		}
		return $count;
	}

	/**
	 * Unpaid at the first cut-off → overdue.
	 */
	public static function overdue(): int {
		$billing = new Billing();
		$count   = 0;
		foreach ( ( new CycleRepository() )->due_before( CycleState::AWAITING_PAYMENT, Clock::now(), self::BATCH ) as $cycle ) {
			$billing->overdue( $cycle->id );
			++$count;
		}
		return $count;
	}

	/**
	 * Overdue past the grace period → void and lapsed.
	 */
	public static function lapse(): int {
		$billing = new Billing();
		$grace   = max( 1, min( 60, (int) Settings::get( Settings::GRACE_DAYS ) ) );
		$count   = 0;
		foreach ( ( new CycleRepository() )->due_before( CycleState::OVERDUE, Clock::now()->sub( new DateInterval( 'P' . $grace . 'D' ) ), self::BATCH ) as $cycle ) {
			$billing->lapse( $cycle->id );
			++$count;
		}
		return $count;
	}

	/**
	 * Pauses that start today become `paused`; pauses that ended come back `active`.
	 */
	public static function pauses(): int {
		$repo    = new SubscriptionRepository();
		$service = new SubscriptionService();
		$states  = new States();
		$today   = Schedule::today();
		$count   = 0;
		foreach ( $repo->in_states( array( SubscriptionState::ACTIVE ), 500 ) as $sub ) {
			if ( null !== $sub->paused_from && null !== $sub->paused_until && $sub->paused_from->compare( $today ) <= 0 && $sub->paused_until->compare( $today ) >= 0 ) {
				Transaction::run(
					function () use ( $repo, $states, $sub ): void {
						$locked = $repo->find( $sub->id, true );
						if ( null !== $locked && SubscriptionState::ACTIVE === $locked->state ) {
							$states->subscription( $locked, SubscriptionState::PAUSED, 'pause_started' );
						}
					}
				);
				++$count;
			}
		}
		foreach ( $repo->in_states( array( SubscriptionState::PAUSED, SubscriptionState::ACTIVE, SubscriptionState::PAYMENT_DUE, SubscriptionState::PENDING ), 500 ) as $sub ) {
			if ( null !== $sub->paused_until && $sub->paused_until->compare( $today ) < 0 ) {
				$service->end_pause( $sub, 0, 'pause_ended' );
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Weeks whose cut-off passed are locked.
	 */
	public static function locks(): int {
		return ( new WeekLock() )->run();
	}

	/**
	 * Extras on an unpaid extras order are dropped at their delivery's cut-off and the customer is told (D-009).
	 */
	public static function extras(): int {
		$cycles     = new CycleRepository();
		$selections = new SelectionRepository();
		$schedule   = new Schedule();
		$count      = 0;
		foreach ( $cycles->with_extras_orders( self::BATCH ) as $cycle ) {
			$order = null === $cycle->extras_order_id ? null : wc_get_order( $cycle->extras_order_id );
			$plan  = Engine::catalog()->plan( $cycle->plan_id );
			if ( ! $order instanceof WC_Order || $order->is_paid() || $order->has_status( array( 'cancelled', 'refunded', 'failed' ) ) || null === $plan ) {
				continue;
			}
			$dropped = array();
			foreach ( $selections->extras_of_cycle( $cycle->id ) as $extra ) {
				if ( ! $schedule->is_open( $plan->rules, $extra->delivery_date ) ) {
					$dropped[ $extra->delivery_date->to_string() ] = $extra->delivery_date;
				}
			}
			if ( array() === $dropped ) {
				continue;
			}
			( new \LogicWeft\Meals\Selections\KitchenDays() )->ensure_all( array_values( $dropped ) );
			Transaction::run(
				function () use ( $dropped, $selections, $cycle ): void {
					$kitchen = new \LogicWeft\Meals\Selections\KitchenDays();
					$kitchen->lock( array_values( $dropped ) );
					foreach ( $dropped as $date ) {
						$rows = $selections->on( $cycle->subscription_id, $date, true );
						$keep = array_values( array_filter( $rows, static fn( $s ): bool => ! $s->extra ) );
						$kitchen->release( $date, SelectionRepository::meals( $rows, true ) );
						$selections->replace_day( $cycle->subscription_id, $date, $keep, null );
					}
				}
			);
			$order->add_order_note( __( 'The extras on this order were not paid before the cut-off, so they were taken off your deliveries.', 'logicweft-meals' ), 1 );
			( new Billing() )->extras_changed( $cycle->id );
			++$count;
		}
		return $count;
	}

	/**
	 * "Pick your meals" `pick_reminder_hours` before a week's cut-off when nothing is picked.
	 */
	public static function reminders(): int {
		$hours = (int) Settings::get( Settings::PICK_REMINDER_HOURS );
		if ( $hours < 1 ) {
			return 0;
		}
		$schedule   = new Schedule();
		$selections = new SelectionRepository();
		$limit      = Clock::now()->add( new DateInterval( 'PT' . $hours . 'H' ) );
		$count      = 0;
		$after      = 0;
		$repo       = new SubscriptionRepository();
		do {
			$batch = $repo->in_states( array( SubscriptionState::ACTIVE, SubscriptionState::PENDING ), 200, $after );
			foreach ( $batch as $sub ) {
				$after = $sub->id;
				$plan  = Engine::catalog()->plan( $sub->plan_id );
				if ( null === $plan || PlanKind::FIXED === $plan->rules->kind ) {
					continue;
				}
				$week  = Schedule::week_start( Schedule::today()->add_days( 7 ) );
				$menu  = Engine::catalog()->menu( $plan->id(), $week );
				$dates = $schedule->customer_dates( $sub->id, $plan->rules, new CyclePeriod( $week, $week->add_days( 6 ) ) );
				if ( null === $menu || ! $menu->is_published() || array() === $dates ) {
					continue;
				}
				$cutoff = $schedule->cutoff( $plan->rules, $dates[0] );
				if ( $cutoff <= Clock::now() || $cutoff > $limit || array() !== $selections->between( $sub->id, $week, $week->add_days( 6 ) ) ) {
					continue;
				}
				Emails::queue( Emails::PICK_MEALS, 'reminder', $menu->id, $sub->id );
				++$count;
			}
			$more = 200 === count( $batch );
		} while ( $more );
		return $count;
	}

	/**
	 * A subscription whose next cycle already has its order moves its next-cycle date on.
	 *
	 * @param int                           $subscription_id Subscription.
	 * @param \LogicWeft\Meals\Domain\Cycle $cycle           That cycle.
	 */
	private static function advance( int $subscription_id, \LogicWeft\Meals\Domain\Cycle $cycle ): void {
		$plan = Engine::catalog()->plan( $cycle->plan_id );
		if ( null === $plan ) {
			return;
		}
		$next = Engine::calendar()->next_period( $plan->rules, $cycle->period )->starts_on->to_string();
		Transaction::run(
			function () use ( $subscription_id, $next ): void {
				$repo = new SubscriptionRepository();
				$sub  = $repo->find( $subscription_id, true );
				if ( null !== $sub && ( null === $sub->next_cycle_on || $sub->next_cycle_on->to_string() < $next ) ) {
					$repo->update( $sub, array( 'next_cycle_on' => $next ) );
				}
			}
		);
	}
}
