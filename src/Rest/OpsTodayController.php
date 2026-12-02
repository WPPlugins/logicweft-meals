<?php
/**
 * `GET ops/today` and `GET ops/production`.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Rest;

use LogicWeft\Meals\Extend\Api;
use LogicWeft\Meals\Install\Roles;
use LogicWeft\Meals\Operator\TodayBoard;
use LogicWeft\Meals\Production\ProductionView;
use LogicWeft\Meals\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The Today screen (deliveries by slot, meals, payments, subscribers, alerts) and the kitchen's production totals
 * for a day or a week (docs/rest.md).
 */
final class OpsTodayController {

	/**
	 * Registers the routes.
	 */
	public static function routes(): void {
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/today',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'today' ),
				'permission_callback' => Permissions::capability( Roles::CAP_VIEW_SUBSCRIPTIONS ),
				'args'                => Input::rest_args( OpsErrors::date_arg() ),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/production',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'production' ),
				'permission_callback' => Permissions::capability( Roles::CAP_VIEW_PRODUCTION ),
				'args'                => Input::rest_args(
					OpsErrors::date_arg() + array(
						'week' => array(
							'type' => 'text',
							'max'  => 10,
						),
					)
				),
			)
		);
	}

	/**
	 * `GET ops/today?date`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function today( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$date = OpsErrors::date( $request->get_param( 'date' ) );
		return $date instanceof WP_Error ? $date : new WP_REST_Response( TodayBoard::build( $date ) );
	}

	/**
	 * `GET ops/production?date` (one day) or `?week` (any date in the week).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function production( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$week = (string) ( $request->get_param( 'week' ) ?? '' );
		$date = OpsErrors::date( '' !== $week ? $week : $request->get_param( 'date' ) );
		if ( $date instanceof WP_Error ) {
			return $date;
		}
		[ $from, $to ] = ProductionView::range( $date, '' !== $week );
		return new WP_REST_Response( ProductionView::build( $from, $to ) );
	}
}
