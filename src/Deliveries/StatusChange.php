<?php
/**
 * Changes a delivery's state.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Deliveries;

use LogicWeft\Meals\Selections\Clock;
use DateTimeImmutable;
use LogicWeft\Meals\DayClose\Days;
use LogicWeft\Meals\Domain\Delivery;
use LogicWeft\Meals\Domain\DeliveryState;
use LogicWeft\Meals\Install\Schema;
use LogicWeft\Meals\Operator\Events;
use LogicWeft\Meals\Settings\Settings;
use WP_Error;

/**
 * The only writer of a delivery's state in the Operator App (CLAUDE.md: states change only through their state
 * machines). One change runs in one transaction on the locked row: it checks the version the user saw, the state
 * machine (Domain\DeliveryState) and the capability for the change (Transitions), writes the state, its time, who
 * handled it (delivered or failed, D-020), the cash collected and the reason, bumps the version and writes an audit
 * row. After the commit it records `delivery.state` on the change feed, fires the delivery actions (docs/hooks.md)
 * and, with `complete_orders` on, completes the cycle's order once its last delivery is done.
 *
 * Replays are safe: when the delivery already has the asked state the call answers with it unchanged, so an offline
 * change that reached the server before the connection dropped is not applied twice. Marking a packed box delivered
 * or failed takes it out first, recorded as its own change.
 */
final class StatusChange {

	/**
	 * Moves a delivery to a state (packed, scheduled, out, or a manager's skip).
	 *
	 * @param int                  $id      Delivery id.
	 * @param string               $to      Next state.
	 * @param int|null             $version The version the client saw; null skips the check (system changes).
	 * @param array<string, mixed> $context `caps` (string[]|null: null skips the capability check), `user_id`, `op_id`, `reason`.
	 * @throws DeliveryError When the change is refused.
	 */
	public static function apply( int $id, string $to, ?int $version, array $context = array() ): Outcome {
		return Transaction::run( static fn(): Outcome => self::step( $id, $to, $version, $context ) );
	}

	/**
	 * Marks a delivery delivered, with the cash collected when cash is due.
	 *
	 * @param int                  $id      Delivery id.
	 * @param int|null             $version Version seen.
	 * @param string|null          $cash    Cash collected (raw input) or null.
	 * @param array<string, mixed> $context As apply(), plus `input` (the request body, for `lwmeals_delivery_completing`).
	 * @throws DeliveryError When the change is refused.
	 */
	public static function delivered( int $id, ?int $version, ?string $cash, array $context = array() ): Outcome {
		return Transaction::run(
			static function () use ( $id, $version, $cash, $context ): Outcome {
				$row = DeliveryRepository::get( $id, true );
				if ( null === $row ) {
					$error = new DeliveryError( DeliveryError::NOT_FOUND ); // Its message is a fixed literal and never printed.
					throw $error;
				}
				$delivery = Delivery::from_row( $row );
				if ( DeliveryState::DELIVERED === $delivery->state ) {
					return new Outcome( $delivery, $delivery->state, $delivery->state, false );
				}
				$collected = null;
				if ( null !== $delivery->cash_due && Cash::enabled() ) {
					$collected = Cash::parse( $cash );
					if ( null === $collected ) {
						$error = new DeliveryError( DeliveryError::BAD_CASH, $delivery ); // Its message is a fixed literal and never printed.
						throw $error;
					}
				}
				/**
				 * Whether a delivery may be marked delivered now. Return a WP_Error to refuse it until another plugin's own
				 * step (a photo, a signature) is done; its message is shown to the driver.
				 *
				 * @since 0.1.0
				 * @param true|WP_Error        $ok       True to allow.
				 * @param Delivery             $delivery The delivery.
				 * @param array<string, mixed> $input    The driver's request body.
				 */
				$ok = apply_filters( 'lwmeals_delivery_completing', true, $delivery, (array) ( $context['input'] ?? array() ) ); // Hooks::DELIVERY_COMPLETING.
				if ( $ok instanceof WP_Error ) {
					$error = new DeliveryError( DeliveryError::REFUSED, $delivery, $ok->get_error_message(), (string) $ok->get_error_code() ); // Its message is a fixed literal and never printed.
					throw $error;
				}
				return self::finish( $delivery, DeliveryState::DELIVERED, $version, $context + array( 'cash' => $collected ) );
			}
		);
	}

	/**
	 * Marks a delivery failed with a reason.
	 *
	 * @param int                  $id      Delivery id.
	 * @param int|null             $version Version seen.
	 * @param string               $reason  Why (at most 190 characters).
	 * @param array<string, mixed> $context As apply().
	 * @throws DeliveryError When the change is refused.
	 */
	public static function failed( int $id, ?int $version, string $reason, array $context = array() ): Outcome {
		$reason = mb_substr( trim( $reason ), 0, 190 );
		return Transaction::run(
			static function () use ( $id, $version, $reason, $context ): Outcome {
				$row = DeliveryRepository::get( $id, true );
				if ( null === $row ) {
					$error = new DeliveryError( DeliveryError::NOT_FOUND ); // Its message is a fixed literal and never printed.
					throw $error;
				}
				$delivery = Delivery::from_row( $row );
				if ( DeliveryState::FAILED === $delivery->state ) {
					return new Outcome( $delivery, $delivery->state, $delivery->state, false );
				}
				if ( '' === $reason ) {
					$error = new DeliveryError( DeliveryError::NO_REASON, $delivery ); // Its message is a fixed literal and never printed.
					throw $error;
				}
				return self::finish( $delivery, DeliveryState::FAILED, $version, $context + array( 'reason' => $reason ) );
			}
		);
	}

	/**
	 * Delivered or failed, going out first from packed.
	 *
	 * @param Delivery             $delivery The locked delivery.
	 * @param string               $to       DELIVERED or FAILED.
	 * @param int|null             $version  Version seen.
	 * @param array<string, mixed> $context  Context.
	 * @throws DeliveryError When the change is refused.
	 */
	private static function finish( Delivery $delivery, string $to, ?int $version, array $context ): Outcome {
		if ( null !== $version && $version !== $delivery->version ) {
			$error = new DeliveryError( DeliveryError::CONFLICT, $delivery ); // Its message is a fixed literal and never printed.
			throw $error;
		}
		$path = Transitions::path_to_finish( $delivery->state, $to );
		if ( array() === $path ) {
			$error = new DeliveryError( DeliveryError::TRANSITION, $delivery ); // Its message is a fixed literal and never printed.
			throw $error;
		}
		$from    = $delivery->state;
		$outcome = null;
		foreach ( $path as $state ) {
			$outcome = self::step( $delivery->id, $state, null, $context );
		}
		return new Outcome( $outcome->delivery, $from, $to, true );
	}

	/**
	 * One state change, inside the transaction.
	 *
	 * @param int                  $id      Delivery id.
	 * @param string               $to      Next state.
	 * @param int|null             $version Version seen.
	 * @param array<string, mixed> $context Context.
	 * @throws DeliveryError When the change is refused.
	 */
	private static function step( int $id, string $to, ?int $version, array $context ): Outcome {
		$row = DeliveryRepository::get( $id, true );
		if ( null === $row ) {
			$error = new DeliveryError( DeliveryError::NOT_FOUND ); // Its message is a fixed literal and never printed.
			throw $error;
		}
		$delivery = Delivery::from_row( $row );
		$from     = $delivery->state;
		if ( $from === $to ) {
			return new Outcome( $delivery, $from, $to, false );
		}
		if ( null !== $version && $version !== $delivery->version ) {
			$error = new DeliveryError( DeliveryError::CONFLICT, $delivery ); // Its message is a fixed literal and never printed.
			throw $error;
		}
		if ( ! DeliveryState::can( $from, $to ) ) {
			$error = new DeliveryError( DeliveryError::TRANSITION, $delivery ); // Its message is a fixed literal and never printed.
			throw $error;
		}
		$caps = $context['caps'] ?? null;
		if ( is_array( $caps ) && ! Transitions::allowed( $from, $to, $caps ) ) {
			$error = new DeliveryError( DeliveryError::FORBIDDEN, $delivery ); // Its message is a fixed literal and never printed.
			throw $error;
		}

		$user_id = (int) ( $context['user_id'] ?? get_current_user_id() );
		$now     = Clock::sql( Clock::now() );
		$cash    = isset( $context['cash'] ) && is_string( $context['cash'] ) ? $context['cash'] : null;
		$reason  = isset( $context['reason'] ) ? mb_substr( (string) $context['reason'], 0, 190 ) : '';
		$fields  = array( 'state' => $to );
		switch ( $to ) {
			case DeliveryState::PACKED:
				$fields['packed_at'] = $now;
				break;
			case DeliveryState::OUT:
				$fields['out_at'] = $now;
				break;
			case DeliveryState::DELIVERED:
				$fields['done_at']        = $now;
				$fields['handled_by']     = $user_id > 0 ? $user_id : null;
				$fields['fail_reason']    = '';
				$fields['cash_collected'] = $cash;
				break;
			case DeliveryState::FAILED:
				$fields['done_at']     = $now;
				$fields['handled_by']  = $user_id > 0 ? $user_id : null;
				$fields['fail_reason'] = $reason;
				break;
			case DeliveryState::SCHEDULED:
				$fields['packed_at'] = null;
				break;
		}
		if ( ! DeliveryRepository::write_state( $delivery->id, $delivery->version, $fields ) ) {
			$error = new DeliveryError( DeliveryError::CONFLICT, $delivery ); // Its message is a fixed literal and never printed.
			throw $error;
		}

		$op_id = isset( $context['op_id'] ) && is_string( $context['op_id'] ) && 1 === preg_match( '/^[A-Za-z0-9-]{8,64}$/', $context['op_id'] ) ? $context['op_id'] : null;
		Days::business_days()->resolve_for( Schema::LIBRARY_KEY, Clock::now() ); // Opens today's business day on its first change, so an unclosed day shows on Today.
		$after = array(
			'state'   => $to,
			'version' => $delivery->version + 1,
		) + ( null === $cash ? array() : array( 'cash' => $cash ) );
		Days::audit()->record(
			Days::context( $user_id, $op_id ),
			'delivery_state',
			'delivery',
			$delivery->id,
			array(
				'state'   => $from,
				'version' => $delivery->version,
			),
			$after,
			null,
			'' === $reason ? null : $reason
		);

		$fresh = Delivery::from_row( (array) DeliveryRepository::get( $delivery->id ) );
		Transaction::after_commit(
			static function () use ( $fresh, $from, $to, $user_id, $cash, $reason ): void {
				Events::record(
					'delivery.state',
					'delivery',
					$fresh->id,
					array(
						'from'    => $from,
						'to'      => $to,
						'version' => $fresh->version,
						'date'    => $fresh->delivery_date->to_string(),
						'slot_id' => $fresh->slot_id,
					)
				);
				self::after( $fresh, $from, $to, $user_id, $cash, $reason );
			}
		);
		return new Outcome( $fresh, $from, $to, true );
	}

	/**
	 * Actions and order completion after the commit.
	 *
	 * @param Delivery    $delivery Delivery as it is now.
	 * @param string      $from     State before.
	 * @param string      $to       State now.
	 * @param int         $user_id  Who.
	 * @param string|null $cash     Cash collected.
	 * @param string      $reason   Failure reason.
	 */
	private static function after( Delivery $delivery, string $from, string $to, int $user_id, ?string $cash, string $reason ): void {
		/**
		 * Any delivery state change, after commit and audit.
		 *
		 * @since 0.1.0
		 * @param Delivery $delivery Delivery.
		 * @param string   $from     State before.
		 * @param string   $to       State now.
		 * @param int      $user_id  Who changed it.
		 */
		do_action( 'lwmeals_delivery_state_changed', $delivery, $from, $to, $user_id ); // Hooks::DELIVERY_STATE_CHANGED.

		switch ( $to ) {
			case DeliveryState::PACKED:
				if ( DeliveryState::SCHEDULED === $from ) {
					/**
					 * A box was ticked as packed.
					 *
					 * @since 0.1.0
					 * @param Delivery $delivery Delivery.
					 * @param int      $user_id  Packer.
					 */
					do_action( 'lwmeals_delivery_packed', $delivery, $user_id ); // Hooks::DELIVERY_PACKED.
				}
				break;
			case DeliveryState::OUT:
				/**
				 * The driver took the box out (sends "Out for delivery" when `send_out_for_delivery` is on).
				 *
				 * @since 0.1.0
				 * @param Delivery $delivery Delivery.
				 * @param int      $user_id  Driver.
				 */
				do_action( 'lwmeals_out_for_delivery', $delivery, $user_id ); // Hooks::OUT_FOR_DELIVERY.
				break;
			case DeliveryState::DELIVERED:
				/**
				 * Marked delivered.
				 *
				 * @since 0.1.0
				 * @param Delivery    $delivery Delivery.
				 * @param int         $user_id  Who delivered it.
				 * @param string|null $cash     Cash collected (decimal string), or null.
				 */
				do_action( 'lwmeals_delivered', $delivery, $user_id, $cash ); // Hooks::DELIVERED.
				self::maybe_complete_order( $delivery );
				break;
			case DeliveryState::FAILED:
				/**
				 * Marked failed with a reason.
				 *
				 * @since 0.1.0
				 * @param Delivery $delivery Delivery.
				 * @param string   $reason   Reason.
				 * @param int      $user_id  Driver.
				 */
				do_action( 'lwmeals_delivery_failed', $delivery, $reason, $user_id ); // Hooks::DELIVERY_FAILED.
				break;
		}
	}

	/**
	 * With `complete_orders` on, completes the cycle's order when none of its deliveries is still to go.
	 *
	 * @param Delivery $delivery The delivery just delivered.
	 */
	public static function maybe_complete_order( Delivery $delivery ): void {
		if ( ! (bool) Settings::get( Settings::COMPLETE_ORDERS ) ) {
			return;
		}
		$states = DeliveryRepository::cycle_states( $delivery->cycle_id );
		$open   = array_diff( $states, array( DeliveryState::DELIVERED, DeliveryState::CANCELLED, DeliveryState::SKIPPED ) );
		if ( array() !== $open || ! in_array( DeliveryState::DELIVERED, $states, true ) ) {
			return;
		}
		$orders = DeliveryRepository::cycle_orders( $delivery->cycle_id );
		$order  = null === $orders || $orders['order_id'] < 1 ? false : wc_get_order( $orders['order_id'] );
		if ( $order instanceof \WC_Order && $order->has_status( array( 'processing', 'on-hold' ) ) ) {
			$order->update_status( 'completed', __( 'Completed by LogicWeft Meals: the last delivery of this cycle was delivered.', 'logicweft-meals' ) );
		}
	}
}
