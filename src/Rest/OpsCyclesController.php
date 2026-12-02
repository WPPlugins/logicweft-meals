<?php
/**
 * Staff "Mark paid".
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Rest;

use LogicWeft\Meals\Billing\Billing;
use LogicWeft\Meals\Extend\Api;
use LogicWeft\Meals\Install\Roles;
use LogicWeft\Meals\Subscriptions\Cards;
use LogicWeft\Meals\Subscriptions\CycleRepository;
use LogicWeft\Meals\Subscriptions\ServiceError;
use LogicWeft\Meals\Vendor\WcOpsCore\Input\Input;
use WP_REST_Request;
use WP_REST_Response;

/**
 * `POST ops/cycles/{id}/mark-paid` (docs/rest.md, Phase 3): a manager records that a cycle was paid (cash collected,
 * a transfer arrived). The billing service completes the payment on the cycle's order with a note naming the user,
 * audits it, and the paid cycle's deliveries are written as for any payment.
 */
final class OpsCyclesController {

	/**
	 * Registers the route.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * The route.
	 */
	public static function routes(): void {
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/cycles/(?P<id>\d+)/mark-paid',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'mark_paid' ),
				'permission_callback' => Permissions::capability( Roles::CAP_MANAGE_SUBSCRIPTIONS ),
				'args'                => Input::rest_args(
					array(
						'id'      => array(
							'type'     => 'int',
							'min'      => 1,
							'required' => true,
						),
						'version' => array(
							'type'     => 'int',
							'min'      => 1,
							'required' => true,
						),
						'note'    => array(
							'type' => 'text',
							'max'  => 200,
						),
					)
				),
			)
		);
	}

	/**
	 * Marks the cycle paid.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function mark_paid( WP_REST_Request $request ): WP_REST_Response {
		$id = (int) $request->get_param( 'id' );
		try {
			$cycle = ( new Billing() )->mark_paid( $id, (int) $request->get_param( 'version' ), (string) $request->get_param( 'note' ), get_current_user_id() );
			return PublicController::respond( ( new Cards() )->cycle( $cycle ) );
		} catch ( ServiceError $e ) {
			if ( 'lwmeals_conflict' === $e->error_code ) {
				$current = ( new CycleRepository() )->find( $id );
				$e       = ServiceError::conflict( null === $current ? null : ( new Cards() )->cycle( $current ) );
			}
			return PublicController::respond( $e->to_wp_error() );
		}
	}
}
