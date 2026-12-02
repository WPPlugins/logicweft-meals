<?php
/**
 * The cycle state machine.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

/**
 * Where one billing cycle is (docs/spec.md "Pay each cycle"): `scheduled` before its order exists,
 * `awaiting_payment` once the pending order is created, `paid` when the order reaches a paid status (deliveries are
 * written then), `overdue` when unpaid at its first cut-off (late payment still moves it to `paid`), `void` after the
 * grace period, `skipped` when every delivery is held or closed (no order), `cancelled` with the subscription, and
 * `refunded` after a full refund of a paid cycle. Pure, so every transition is unit tested.
 */
final class CycleState {

	public const SCHEDULED        = 'scheduled';
	public const AWAITING_PAYMENT = 'awaiting_payment';
	public const PAID             = 'paid';
	public const OVERDUE          = 'overdue';
	public const VOID             = 'void';
	public const SKIPPED          = 'skipped';
	public const CANCELLED        = 'cancelled';
	public const REFUNDED         = 'refunded';

	/**
	 * From => allowed next states.
	 */
	private const NEXT = array(
		self::SCHEDULED        => array( self::AWAITING_PAYMENT, self::SKIPPED, self::CANCELLED ),
		self::AWAITING_PAYMENT => array( self::PAID, self::OVERDUE, self::SKIPPED, self::CANCELLED ),
		self::OVERDUE          => array( self::PAID, self::VOID, self::CANCELLED ),
		self::PAID             => array( self::REFUNDED ),
		self::VOID             => array(),
		self::SKIPPED          => array(),
		self::CANCELLED        => array(),
		self::REFUNDED         => array(),
	);

	/**
	 * States that end the object's life (nothing more happens to it, or only a refund).
	 */
	private const ENDS = array( self::PAID, self::VOID, self::SKIPPED, self::CANCELLED, self::REFUNDED );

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
	 * Whether a cycle in this state is waiting for its money (its order can be paid or marked paid).
	 *
	 * @param string $state State.
	 */
	public static function is_payable( string $state ): bool {
		return self::AWAITING_PAYMENT === $state || self::OVERDUE === $state;
	}

	/**
	 * Translated labels.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			self::SCHEDULED        => __( 'Scheduled', 'logicweft-meals' ),
			self::AWAITING_PAYMENT => __( 'Awaiting payment', 'logicweft-meals' ),
			self::PAID             => __( 'Paid', 'logicweft-meals' ),
			self::OVERDUE          => __( 'Overdue', 'logicweft-meals' ),
			self::VOID             => __( 'Unpaid, closed', 'logicweft-meals' ),
			self::SKIPPED          => __( 'Skipped', 'logicweft-meals' ),
			self::CANCELLED        => __( 'Cancelled', 'logicweft-meals' ),
			self::REFUNDED         => __( 'Refunded', 'logicweft-meals' ),
		);
	}
}
