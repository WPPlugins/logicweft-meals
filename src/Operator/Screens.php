<?php
/**
 * The Operator App's screens.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Operator;

use LogicWeft\Meals\Install\Roles;
use LogicWeft\Meals\Vendor\WcOpsCore\Operator\Screens\Screen;
use LogicWeft\Meals\Vendor\WcOpsCore\Operator\Screens\ScreenRegistry;

/**
 * The screen catalogue (docs/spec.md "Operator App"). Each screen needs one capability, so a role sees only what it
 * may do: the kitchen gets Production; packers Production and Packing; drivers Routes; managers and owners also
 * Today, Subscribers and Day close. A subscriber opens from Subscribers and is no tab of its own. Add-ons add
 * JavaScript routes with `LwmealsOps.registerRoute()`; they show under More.
 */
final class Screens {

	/**
	 * Every screen: path, capability, placement and priority. Labels come from label().
	 *
	 * @return array<string, array{path: string, capability: string, placement: string, priority: int}>
	 */
	public static function catalogue(): array {
		return array(
			'today'       => self::screen( '/today', Roles::CAP_VIEW_SUBSCRIPTIONS, Screen::BAR, 10 ),
			'production'  => self::screen( '/production', Roles::CAP_VIEW_PRODUCTION, Screen::BAR, 20 ),
			'packing'     => self::screen( '/packing', Roles::CAP_PACK, Screen::BAR, 30 ),
			'routes'      => self::screen( '/routes', Roles::CAP_DELIVER, Screen::BAR, 40 ),
			'subscribers' => self::screen( '/subscribers', Roles::CAP_VIEW_SUBSCRIPTIONS, Screen::BAR, 50 ),
			'day-close'   => self::screen( '/day-close', Roles::CAP_CLOSE_DAY, Screen::MORE, 60 ),
			'more'        => self::screen( '/more', Roles::CAP_USE_OPERATOR_APP, Screen::MORE, 900 ),
		);
	}

	/**
	 * A screen's translated tab label.
	 *
	 * @param string $id Screen id.
	 */
	public static function label( string $id ): string {
		return match ( $id ) {
			'today'       => __( 'Today', 'logicweft-meals' ),
			'production'  => __( 'Production', 'logicweft-meals' ),
			'packing'     => __( 'Packing', 'logicweft-meals' ),
			'routes'      => __( 'Routes', 'logicweft-meals' ),
			'subscribers' => __( 'Subscribers', 'logicweft-meals' ),
			'day-close'   => __( 'Day close', 'logicweft-meals' ),
			'more'        => __( 'More', 'logicweft-meals' ),
			default       => $id,
		};
	}

	/**
	 * Registers the screens.
	 *
	 * @param ScreenRegistry $registry The app's registry.
	 */
	public static function register( ScreenRegistry $registry ): void {
		foreach ( self::catalogue() as $id => $screen ) {
			$registry->register( $id, $screen + array( 'label' => self::label( $id ) ) );
		}
	}

	/**
	 * One catalogue entry.
	 *
	 * @param string $path       Route.
	 * @param string $capability Needed to open it.
	 * @param string $placement  Screen::BAR or Screen::MORE.
	 * @param int    $priority   Lower first.
	 * @return array{path: string, capability: string, placement: string, priority: int}
	 */
	private static function screen( string $path, string $capability, string $placement, int $priority ): array {
		return array(
			'path'       => $path,
			'capability' => $capability,
			'placement'  => $placement,
			'priority'   => $priority,
		);
	}
}
