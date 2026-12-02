<?php
/**
 * `ops/subscribers`: search, view and change subscriptions on the customer's behalf.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Rest;

use LogicWeft\Meals\Domain\SubscriptionState;
use LogicWeft\Meals\Extend\Api;
use LogicWeft\Meals\Install\Roles;
use LogicWeft\Meals\Operator\Services;
use LogicWeft\Meals\Operator\SubscriberActions;
use LogicWeft\Meals\Operator\SubscriberCards;
use LogicWeft\Meals\Operator\SubscriberRepository;
use LogicWeft\Meals\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * `GET ops/subscribers`, `GET ops/subscribers/{id}` and `POST ops/subscribers/{id}/{action}` (docs/rest.md). Actions
 * run through Operator\Services::subscriber_actions() (the subscription services, plus the staff note), never
 * offline: skips, pauses and picks take kitchen and slot places. Each answers the subscriber as it is now; a refusal
 * answers with its error and, for a 409, `data.current`.
 */
final class OpsSubscribersController {

	/**
	 * Registers the routes.
	 */
	public static function routes(): void {
		$view = Permissions::capability( Roles::CAP_VIEW_SUBSCRIPTIONS );
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/subscribers',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'index' ),
				'permission_callback' => $view,
				'args'                => Input::rest_args(
					array(
						'search' => array(
							'type' => 'text',
							'max'  => 100,
						),
						'state'  => array(
							'type' => 'key',
							'max'  => 20,
						),
						'page'   => array(
							'type' => 'int',
							'min'  => 1,
							'max'  => 10000,
						),
					)
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/subscribers/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'show' ),
				'permission_callback' => $view,
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/subscribers/(?P<id>\d+)/(?P<action>[a-z_]+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'act' ),
				'permission_callback' => Permissions::capability( Roles::CAP_MANAGE_SUBSCRIPTIONS ),
				'args'                => Input::rest_args(
					array(
						'version'     => array(
							'type'     => 'int',
							'min'      => 0,
							'required' => true,
						),
						'text'        => array(
							'type' => 'textarea',
							'max'  => 2000,
						),
						'date'        => array(
							'type' => 'text',
							'max'  => 10,
						),
						'from'        => array(
							'type' => 'text',
							'max'  => 10,
						),
						'until'       => array(
							'type' => 'text',
							'max'  => 10,
						),
						'plan_id'     => array(
							'type' => 'int',
							'min'  => 1,
						),
						'slot_id'     => array(
							'type' => 'int',
							'min'  => 0,
						),
						'reason'      => array(
							'type' => 'key',
							'max'  => 64,
						),
						'preferences' => array(
							'type'  => 'list',
							'items' => 'key',
							'max'   => 20,
						),
						'address'     => array(
							'type'       => 'object',
							'properties' => array(
								'first_name' => 'text',
								'last_name'  => 'text',
								'phone'      => 'text',
								'address_1'  => 'text',
								'address_2'  => 'text',
								'city'       => 'text',
								'state'      => 'text',
								'postcode'   => 'text',
								'country'    => 'text',
							),
						),
						'week'        => array(
							'type' => 'text',
							'max'  => 10,
						),
						'days'        => array(
							'type'  => 'list',
							'max'   => 31,
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'date'   => 'text',
									'picks'  => array(
										'type'  => 'list',
										'max'   => 50,
										'items' => array(
											'type'       => 'object',
											'properties' => array(
												'meal_id' => 'int',
												'qty'     => 'int',
											),
										),
									),
									'extras' => array(
										'type'  => 'list',
										'max'   => 50,
										'items' => array(
											'type'       => 'object',
											'properties' => array(
												'meal_id' => 'int',
												'qty'     => 'int',
											),
										),
									),
								),
							),
						),
						'draft'       => 'bool',
						'force'       => 'bool',
					)
				),
			)
		);
	}

	/**
	 * `GET ops/subscribers?search&state&page`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function index( WP_REST_Request $request ): WP_REST_Response {
		$state = (string) ( $request->get_param( 'state' ) ?? '' );
		$page  = max( 1, (int) ( $request->get_param( 'page' ) ?? 1 ) );
		$found = SubscriberRepository::search( (string) ( $request->get_param( 'search' ) ?? '' ), SubscriptionState::exists( $state ) ? $state : '', $page );
		return new WP_REST_Response(
			array(
				'items'  => SubscriberCards::cards( $found['rows'] ),
				'total'  => $found['total'],
				'pages'  => (int) ceil( $found['total'] / SubscriberRepository::PER_PAGE ),
				'page'   => $page,
				'states' => SubscriptionState::labels(),
			)
		);
	}

	/**
	 * `GET ops/subscribers/{id}`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function show( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$row = SubscriberRepository::get( (int) $request['id'] );
		if ( null === $row ) {
			return self::not_found();
		}
		return new WP_REST_Response( SubscriberCards::detail( $row ) );
	}

	/**
	 * `POST ops/subscribers/{id}/{action}`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function act( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id     = (int) $request['id'];
		$action = (string) $request['action'];
		if ( ! in_array( $action, SubscriberActions::ACTIONS, true ) ) {
			return new WP_Error( 'lwmeals_bad_request', __( 'Unknown change.', 'logicweft-meals' ), array( 'status' => 400 ) );
		}
		$before = SubscriberRepository::get( $id );
		if ( null === $before ) {
			return self::not_found();
		}
		$body = array_intersect_key( (array) $request->get_params(), array_flip( array( 'version', 'text', 'date', 'from', 'until', 'plan_id', 'slot_id', 'reason', 'preferences', 'address', 'week', 'days', 'draft', 'force' ) ) );
		$done = Services::subscriber_actions()->run( $id, $action, $body );
		$row  = SubscriberRepository::get( $id ) ?? $before; // As it is after the change (rows are never deleted).
		if ( $done instanceof WP_Error ) {
			$data = (array) $done->get_error_data();
			if ( 409 === (int) ( $data['status'] ?? 0 ) && ! isset( $data['current'] ) ) {
				$done->add_data( $data + array( 'current' => SubscriberCards::detail( $row ) ) );
			}
			return $done;
		}
		return new WP_REST_Response( SubscriberCards::detail( $row ) );
	}

	/**
	 * 404 for an unknown subscription.
	 */
	private static function not_found(): WP_Error {
		return new WP_Error( 'lwmeals_not_found', __( 'That subscriber was not found.', 'logicweft-meals' ), array( 'status' => 404 ) );
	}
}
