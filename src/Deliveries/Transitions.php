<?php
/**
 * Who may make which delivery change.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Deliveries;

use LogicWeft\Meals\Domain\DeliveryState;
use LogicWeft\Meals\Install\Roles;

/**
 * The capability each Operator App delivery change needs, on top of Domain\DeliveryState (docs/spec.md "Roles"):
 * packers tick boxes packed and untick them; drivers take boxes out, put them back, and mark them delivered or failed;
 * a manager skips or cancels through the subscriber screen (`lwmeals_manage_subscriptions`). A user with any of the
 * listed capabilities may make the change. Pure, so it is unit tested.
 */
final class Transitions {

	/**
	 * "from>to" => capabilities, any of which allows it.
	 */
	private const CAPS = array(
		'scheduled>packed'  => array( Roles::CAP_PACK ),
		'packed>scheduled'  => array( Roles::CAP_PACK ),
		'packed>out'        => array( Roles::CAP_DELIVER, Roles::CAP_PACK ),
		'out>packed'        => array( Roles::CAP_DELIVER, Roles::CAP_PACK ),
		'out>delivered'     => array( Roles::CAP_DELIVER ),
		'out>failed'        => array( Roles::CAP_DELIVER ),
		'failed>out'        => array( Roles::CAP_DELIVER ),
		'failed>packed'     => array( Roles::CAP_DELIVER, Roles::CAP_PACK ),
		'scheduled>skipped' => array( Roles::CAP_MANAGE_SUBSCRIPTIONS ),
		'skipped>scheduled' => array( Roles::CAP_MANAGE_SUBSCRIPTIONS ),
	);

	/**
	 * States the Operator App's `ops/deliveries/{id}/state` route may move a delivery to; delivered and failed have
	 * their own routes (cash and reasons), skipping and cancelling belong to the subscriber screen.
	 */
	public const STATE_ROUTE_TARGETS = array( DeliveryState::SCHEDULED, DeliveryState::PACKED, DeliveryState::OUT );

	/**
	 * The capabilities that allow $from → $to ([] when no Operator App role may make it, e.g. cancelling).
	 *
	 * @param string $from State now.
	 * @param string $to   Next state.
	 * @return string[]
	 */
	public static function capabilities( string $from, string $to ): array {
		if ( DeliveryState::CANCELLED === $to && DeliveryState::can( $from, $to ) ) {
			return array( Roles::CAP_MANAGE_SUBSCRIPTIONS );
		}
		return self::CAPS[ $from . '>' . $to ] ?? array();
	}

	/**
	 * Whether a user with these capabilities may make the change (the state machine allows it too).
	 *
	 * @param string   $from State now.
	 * @param string   $to   Next state.
	 * @param string[] $caps The user's capabilities.
	 */
	public static function allowed( string $from, string $to, array $caps ): bool {
		return DeliveryState::can( $from, $to ) && array() !== array_intersect( self::capabilities( $from, $to ), $caps );
	}

	/**
	 * The steps from $from to delivered or failed: a box still packed goes out first, so a driver who marks a packed
	 * box delivered (or a queued offline change that reaches the server before "out") records both changes.
	 *
	 * @param string $from State now.
	 * @param string $to   DeliveryState::DELIVERED or DeliveryState::FAILED.
	 * @return string[] The states to pass through, in order, ending with $to; [] when it cannot get there.
	 */
	public static function path_to_finish( string $from, string $to ): array {
		if ( DeliveryState::OUT === $from || ( DeliveryState::FAILED === $from && DeliveryState::DELIVERED === $to ) ) {
			return DeliveryState::OUT === $from ? array( $to ) : array( DeliveryState::OUT, $to );
		}
		if ( DeliveryState::PACKED === $from ) {
			return array( DeliveryState::OUT, $to );
		}
		return array();
	}
}
