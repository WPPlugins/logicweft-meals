<?php
/**
 * The delivery state machine.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Domain;

/**
 * Where one delivery is between the kitchen and the customer: `scheduled` when written for a paid cycle,
 * `skipped` (the customer or a manager held it before its cut-off; undoable), `packed`, `out` with the driver, then
 * `delivered` or `failed` (sent out again or put back to packed), and `cancelled` (a manager after the cut-off, or a
 * refund). Only the transitions below are allowed; every change is audited and versioned. Pure, so every transition
 * is unit tested.
 */
final class DeliveryState {

	public const SCHEDULED = 'scheduled';
	public const SKIPPED   = 'skipped';
	public const PACKED    = 'packed';
	public const OUT       = 'out';
	public const DELIVERED = 'delivered';
	public const FAILED    = 'failed';
	public const CANCELLED = 'cancelled';

	/**
	 * From => allowed next states.
	 */
	private const NEXT = array(
		self::SCHEDULED => array( self::SKIPPED, self::PACKED, self::CANCELLED ),
		self::SKIPPED   => array( self::SCHEDULED, self::CANCELLED ),
		self::PACKED    => array( self::SCHEDULED, self::OUT, self::CANCELLED ),
		self::OUT       => array( self::PACKED, self::DELIVERED, self::FAILED ),
		self::FAILED    => array( self::OUT, self::PACKED, self::CANCELLED ),
		self::DELIVERED => array(),
		self::CANCELLED => array(),
	);

	/**
	 * States that end the object's life (nothing more happens to it, or only a refund).
	 */
	private const ENDS = array( self::DELIVERED, self::CANCELLED );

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
			self::SCHEDULED => __( 'Scheduled', 'logicweft-meals' ),
			self::SKIPPED   => __( 'Skipped', 'logicweft-meals' ),
			self::PACKED    => __( 'Packed', 'logicweft-meals' ),
			self::OUT       => __( 'Out for delivery', 'logicweft-meals' ),
			self::DELIVERED => __( 'Delivered', 'logicweft-meals' ),
			self::FAILED    => __( 'Delivery failed', 'logicweft-meals' ),
			self::CANCELLED => __( 'Cancelled', 'logicweft-meals' ),
		);
	}
}
