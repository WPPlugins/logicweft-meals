<?php
/**
 * Subscription and cycle state changes.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Subscriptions;

use LogicWeft\Meals\Domain\Cycle;
use LogicWeft\Meals\Domain\CycleState;
use LogicWeft\Meals\Domain\Subscription;
use LogicWeft\Meals\Domain\SubscriptionState;
use LogicWeft\Meals\Selections\Audit;
use LogicWeft\Meals\Selections\EventLog;
use LogicWeft\Meals\Selections\Transaction;

/**
 * The only code that changes a subscription's or a cycle's state (docs/spec.md "Rules"): each change checks the
 * state machine, bumps the version (with the other columns the change sets), writes an `events` row and an audit
 * entry inside the caller's transaction, and fires `lwmeals_subscription_state_changed` or
 * `lwmeals_cycle_state_changed` after the commit. Must run inside Transaction::run().
 */
final class States {

	/**
	 * Constructor.
	 *
	 * @param SubscriptionRepository $subscriptions Subscriptions.
	 * @param CycleRepository        $cycles        Cycles.
	 */
	public function __construct(
		private readonly SubscriptionRepository $subscriptions = new SubscriptionRepository(),
		private readonly CycleRepository $cycles = new CycleRepository(),
	) {}

	/**
	 * Moves a subscription to a state. Returns it as saved.
	 *
	 * @param Subscription         $subscription As read (locked).
	 * @param string               $to           SubscriptionState value.
	 * @param string               $reason       Reason code, e.g. "paid", "cancelled_by_customer".
	 * @param array<string, mixed> $fields       Other columns to set.
	 * @throws ServiceError When the machine refuses the change (a Conflict when the row changed since it was read).
	 */
	public function subscription( Subscription $subscription, string $to, string $reason, array $fields = array() ): Subscription {
		$from = $subscription->state;
		if ( ! SubscriptionState::can( $from, $to ) ) {
			throw ServiceError::transition();
		}
		$saved = $this->subscriptions->update( $subscription, array_merge( $fields, array( 'state' => $to ) ) );
		EventLog::record(
			'subscription.state',
			'subscription',
			$saved->id,
			array(
				'from'   => $from,
				'to'     => $to,
				'reason' => $reason,
			)
		);
		Audit::record( 'subscription.state', 'subscription', $saved->id, array( 'state' => $from ), array( 'state' => $to ), $reason );
		Transaction::after_commit(
			static function () use ( $saved, $from, $to, $reason ): void {
				/**
				 * A subscription changed state (after the commit).
				 *
				 * @since 0.1.0
				 * @param Subscription $subscription Subscription as saved.
				 * @param string       $from         Previous state.
				 * @param string       $to           New state.
				 * @param string       $reason       Reason code.
				 */
				do_action( 'lwmeals_subscription_state_changed', $saved, $from, $to, $reason ); // Hooks::SUBSCRIPTION_STATE_CHANGED.
			}
		);
		return $saved;
	}

	/**
	 * Moves a cycle to a state. Returns it as saved.
	 *
	 * @param Cycle                $cycle  As read (locked).
	 * @param string               $to     CycleState value.
	 * @param array<string, mixed> $fields Other columns to set.
	 * @param string               $reason Reason code for the audit.
	 * @throws ServiceError When the machine refuses the change (a Conflict when the row changed since it was read).
	 */
	public function cycle( Cycle $cycle, string $to, array $fields = array(), string $reason = '' ): Cycle {
		$from = $cycle->state;
		if ( ! CycleState::can( $from, $to ) ) {
			throw ServiceError::transition();
		}
		$saved = $this->cycles->update( $cycle, array_merge( $fields, array( 'state' => $to ) ) );
		EventLog::record(
			'cycle.state',
			'cycle',
			$saved->id,
			array(
				'from'            => $from,
				'to'              => $to,
				'subscription_id' => $saved->subscription_id,
			)
		);
		Audit::record( 'cycle.state', 'cycle', $saved->id, array( 'state' => $from ), array( 'state' => $to ), '' === $reason ? null : $reason );
		Transaction::after_commit(
			static function () use ( $saved, $from, $to ): void {
				/**
				 * A cycle changed state (after the commit).
				 *
				 * @since 0.1.0
				 * @param Cycle  $cycle Cycle as saved.
				 * @param string $from  Previous state.
				 * @param string $to    New state.
				 */
				do_action( 'lwmeals_cycle_state_changed', $saved, $from, $to ); // Hooks::CYCLE_STATE_CHANGED.
			}
		);
		return $saved;
	}
}
