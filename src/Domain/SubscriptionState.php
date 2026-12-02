<?php
/**
 * The subscription state machine.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

/**
 * Where a subscription is (docs/spec.md "Data model"): `pending` until its first cycle is paid, `active` while
 * cycles are paid, `paused` for a date range, `payment_due` when a cycle is unpaid at its cut-off, `lapsed` after the
 * grace period, `cancelled` from any state. Only `active` subscriptions have deliveries. Only the transitions below
 * are allowed; every change is audited and versioned by the service that makes it. Pure, so every transition is
 * unit tested.
 */
final class SubscriptionState {

	public const PENDING     = 'pending';
	public const ACTIVE      = 'active';
	public const PAUSED      = 'paused';
	public const PAYMENT_DUE = 'payment_due';
	public const LAPSED      = 'lapsed';
	public const CANCELLED   = 'cancelled';

	/**
	 * From => allowed next states.
	 */
	private const NEXT = array(
		self::PENDING     => array( self::ACTIVE, self::LAPSED, self::CANCELLED ),
		self::ACTIVE      => array( self::PAUSED, self::PAYMENT_DUE, self::CANCELLED ),
		self::PAUSED      => array( self::ACTIVE, self::CANCELLED ),
		self::PAYMENT_DUE => array( self::ACTIVE, self::LAPSED, self::CANCELLED ),
		self::LAPSED      => array( self::PENDING, self::CANCELLED ),
		self::CANCELLED   => array(),
	);

	/**
	 * States that end the object's life (nothing more happens to it, or only a refund).
	 */
	private const ENDS = array( self::CANCELLED );

	/**
	 * Every state.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		return array_keys( self::NEXT );
	}

	/**
	 * Whether a state exists.
	 *
	 * @param string $state State.
	 */
	public static function exists( string $state ): bool {
		return isset( self::NEXT[ $state ] );
	}

	/**
	 * Whether the machine allows $from → $to.
	 *
	 * @param string $from Current state.
	 * @param string $to   Next state.
	 */
	public static function can( string $from, string $to ): bool {
		return self::exists( $from ) && in_array( $to, self::NEXT[ $from ], true );
	}

	/**
	 * The states reachable from $from.
	 *
	 * @param string $from Current state.
	 * @return string[]
	 */
	public static function next( string $from ): array {
		return self::NEXT[ $from ] ?? array();
	}

	/**
	 * Whether a state is final.
	 *
	 * @param string $state State.
	 */
	public static function is_final( string $state ): bool {
		return in_array( $state, self::ENDS, true );
	}

	/**
	 * Translated labels.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			self::PENDING     => __( 'Waiting for first payment', 'logicweft-meals' ),
			self::ACTIVE      => __( 'Active', 'logicweft-meals' ),
			self::PAUSED      => __( 'Paused', 'logicweft-meals' ),
			self::PAYMENT_DUE => __( 'Payment due', 'logicweft-meals' ),
			self::LAPSED      => __( 'Lapsed', 'logicweft-meals' ),
			self::CANCELLED   => __( 'Cancelled', 'logicweft-meals' ),
		);
	}
}
