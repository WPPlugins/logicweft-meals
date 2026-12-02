<?php
/**
 * The business's own readiness checks.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Setup;

use LogicWeft\Meals\Area\ZoneRepository;
use LogicWeft\Meals\Cycles\Calendar;
use LogicWeft\Meals\Menus\MenuRepository;
use LogicWeft\Meals\Slots\SlotRepository;
use LogicWeft\Meals\Subscriptions\Engine;

/**
 * After the core's site checks: whether customers can subscribe yet — a plan with saved rules, a published menu for
 * the coming weeks of each choose-your-own plan, an active delivery zone and, when a slot is required, an active
 * delivery slot.
 */
final class Checks {

	/**
	 * The checks, in the core's Readiness shape.
	 *
	 * @return array<int, array{id: string, ok: bool|null, data: array<string, mixed>}>
	 */
	public static function business(): array {
		$plans = Engine::catalog()->plans();
		$menus = 0;
		$today = Calendar::site()->today();
		$repo  = new MenuRepository();
		foreach ( $plans as $plan ) {
			if ( array() !== $repo->weeks( $plan->id(), $today, $today->add_days( 27 ), true ) ) {
				++$menus;
			}
		}
		return array(
			array(
				'id'   => 'plans',
				'ok'   => array() !== $plans,
				'data' => array( 'count' => count( $plans ) ),
			),
			array(
				'id'   => 'menus',
				'ok'   => array() !== $plans && count( $plans ) === $menus,
				'data' => array( 'count' => $menus ),
			),
			array(
				'id'   => 'zones',
				'ok'   => array() !== ( new ZoneRepository() )->active(),
				'data' => array( 'count' => count( ( new ZoneRepository() )->active() ) ),
			),
			array(
				'id'   => 'slots',
				'ok'   => array() !== ( new SlotRepository() )->active(),
				'data' => array( 'count' => count( ( new SlotRepository() )->active() ) ),
			),
		);
	}

	/**
	 * Plan products that have saved rules (rules rows), for the wizard's plan step.
	 *
	 * @return string[] Names.
	 */
	public static function plan_names(): array {
		return array_map( static fn( $plan ): string => $plan->name, Engine::catalog()->plans() );
	}
}
