<?php
/**
 * Packing, routes and delivery changes.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Rest;

use LogicWeft\Meals\Deliveries\Cards;
use LogicWeft\Meals\Deliveries\DeliveryError;
use LogicWeft\Meals\Deliveries\DeliveryRepository;
use LogicWeft\Meals\Deliveries\Outcome;
use LogicWeft\Meals\Deliveries\RouteOrder;
use LogicWeft\Meals\Deliveries\SlipToken;
use LogicWeft\Meals\Deliveries\StatusChange;
use LogicWeft\Meals\Deliveries\Transitions;
use LogicWeft\Meals\Domain\DeliveryState;
use LogicWeft\Meals\Extend\Api;
use LogicWeft\Meals\Install\Roles;
use LogicWeft\Meals\Operator\App;
use LogicWeft\Meals\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * `GET ops/packing`, `POST ops/deliveries/{id}/state`, `GET/PUT ops/routes`, `POST ops/deliveries/{id}/delivered`,
 * `POST ops/deliveries/{id}/failed` and `GET ops/deliveries/lookup` (docs/rest.md). Changes run through
 * Deliveries\StatusChange with the user's capabilities; each answers `{ delivery, changed }`, and `op_id` lets the
 * app's offline queue replay a change without applying it twice.
 */
final class OpsDeliveriesController {

	/**
	 * Registers the routes.
	 */
	public static function routes(): void {
		$change = array(
			'version' => array(
				'type'     => 'int',
				'min'      => 0,
				'required' => true,
			),
			'op_id'   => array(
				'type' => 'text',
				'max'  => 64,
			),
		);
		$id     = '/(?P<id>\d+)';
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/packing',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'packing' ),
				'permission_callback' => Permissions::capability( Roles::CAP_PACK ),
				'args'                => Input::rest_args(
					OpsErrors::date_arg() + array(
						'slot' => array(
							'type' => 'int',
							'min'  => 0,
						),
					)
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/deliveries' . $id . '/state',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'state' ),
				'permission_callback' => Permissions::any( array( Roles::CAP_PACK, Roles::CAP_DELIVER ) ),
				'args'                => Input::rest_args(
					$change + array(
						'to' => array(
							'type'     => 'key',
							'required' => true,
						),
					)
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/deliveries' . $id . '/delivered',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'delivered' ),
				'permission_callback' => Permissions::capability( Roles::CAP_DELIVER ),
				'args'                => Input::rest_args(
					$change + array(
						'cash' => array(
							'type' => 'text',
							'max'  => 20,
						),
					)
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/deliveries' . $id . '/failed',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'failed' ),
				'permission_callback' => Permissions::capability( Roles::CAP_DELIVER ),
				'args'                => Input::rest_args(
					$change + array(
						'reason' => array(
							'type'     => 'text',
							'max'      => 190,
							'required' => true,
						),
					)
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/routes',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'route' ),
					'permission_callback' => Permissions::capability( Roles::CAP_DELIVER ),
					'args'                => Input::rest_args( OpsErrors::date_arg() ),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( self::class, 'save_route' ),
					'permission_callback' => Permissions::capability( Roles::CAP_DELIVER ),
					'args'                => Input::rest_args(
						OpsErrors::date_arg() + array(
							'order' => array(
								'type'     => 'list',
								'items'    => 'int',
								'max'      => 500,
								'required' => true,
							),
						)
					),
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/deliveries/lookup',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'lookup' ),
				'permission_callback' => Permissions::any( array( Roles::CAP_PACK, Roles::CAP_DELIVER ) ),
				'args'                => Input::rest_args(
					array(
						'code' => array(
							'type'     => 'text',
							'max'      => 80,
							'required' => true,
						),
					)
				),
			)
		);
	}

	/**
	 * `GET ops/packing?date&slot`: the day's boxes (one slot, or every slot), with the slots and their counts.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function packing( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$date = OpsErrors::date( $request->get_param( 'date' ) );
		if ( $date instanceof WP_Error ) {
			return $date;
		}
		$slot  = null === $request->get_param( 'slot' ) || '' === $request->get_param( 'slot' ) ? null : (int) $request->get_param( 'slot' );
		$all   = DeliveryRepository::for_date( $date, null, array( DeliveryState::SCHEDULED, DeliveryState::PACKED, DeliveryState::OUT, DeliveryState::DELIVERED, DeliveryState::FAILED ) );
		$slots = DeliveryRepository::slots();
		$count = array();
		foreach ( $all as $row ) {
			$key             = (int) $row['slot_id'];
			$count[ $key ] ??= array(
				'slot'   => isset( $slots[ $key ] ) ? Cards::slot( $slots[ $key ] ) : null,
				'total'  => 0,
				'packed' => 0,
			);
			++$count[ $key ]['total'];
			if ( DeliveryState::SCHEDULED !== $row['state'] ) {
				++$count[ $key ]['packed'];
			}
		}
		$rows = null === $slot ? $all : array_values( array_filter( $all, static fn( array $r ): bool => (int) $r['slot_id'] === $slot ) );
		return new WP_REST_Response(
			array(
				'date'       => $date,
				'slot'       => null !== $slot && isset( $slots[ $slot ] ) ? Cards::slot( $slots[ $slot ] ) : null,
				'slots'      => array_values( $count ),
				'deliveries' => Cards::cards( $rows ),
			)
		);
	}

	/**
	 * `POST ops/deliveries/{id}/state { to, version, op_id }`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function state( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$to = (string) $request->get_param( 'to' );
		if ( ! in_array( $to, Transitions::STATE_ROUTE_TARGETS, true ) ) {
			return new WP_Error( 'lwmeals_transition', __( 'The delivery cannot move to that state from here.', 'logicweft-meals' ), array( 'status' => 422 ) );
		}
		return self::respond( static fn(): Outcome => StatusChange::apply( (int) $request['id'], $to, (int) $request->get_param( 'version' ), self::context( $request ) ) );
	}

	/**
	 * `POST ops/deliveries/{id}/delivered { cash?, version, op_id }`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function delivered( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$cash = $request->get_param( 'cash' );
		return self::respond(
			static fn(): Outcome => StatusChange::delivered(
				(int) $request['id'],
				(int) $request->get_param( 'version' ),
				is_string( $cash ) && '' !== $cash ? $cash : null,
				self::context( $request ) + array( 'input' => (array) $request->get_json_params() )
			)
		);
	}

	/**
	 * `POST ops/deliveries/{id}/failed { reason, version, op_id }`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function failed( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return self::respond( static fn(): Outcome => StatusChange::failed( (int) $request['id'], (int) $request->get_param( 'version' ), (string) $request->get_param( 'reason' ), self::context( $request ) ) );
	}

	/**
	 * `GET ops/routes?date`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function route( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$date = OpsErrors::date( $request->get_param( 'date' ) );
		return $date instanceof WP_Error ? $date : new WP_REST_Response( self::stops( $date, RouteOrder::stops( $date ) ) );
	}

	/**
	 * `PUT ops/routes { date, order }`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function save_route( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$date = OpsErrors::date( $request->get_param( 'date' ) );
		if ( $date instanceof WP_Error ) {
			return $date;
		}
		try {
			$rows = RouteOrder::save( $date, array_map( 'intval', (array) $request->get_param( 'order' ) ) );
		} catch ( DeliveryError $e ) {
			return OpsErrors::from( $e );
		}
		return new WP_REST_Response( self::stops( $date, $rows ) );
	}

	/**
	 * `GET ops/deliveries/lookup?code`: the delivery a scanned bag slip belongs to.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function lookup( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$token = SlipToken::parse( (string) $request->get_param( 'code' ) );
		$row   = null === $token ? null : DeliveryRepository::by_token_hash( SlipToken::hash( $token ) );
		if ( null === $row ) {
			return new WP_Error( 'lwmeals_not_found', __( 'That code is not a bag slip from this kitchen.', 'logicweft-meals' ), array( 'status' => 404 ) );
		}
		return new WP_REST_Response( array( 'delivery' => Cards::cards( array( $row ) )[0] ) );
	}

	/**
	 * The route response.
	 *
	 * @param string                           $date Y-m-d.
	 * @param array<int, array<string, mixed>> $rows Stops in order.
	 * @return array<string, mixed>
	 */
	private static function stops( string $date, array $rows ): array {
		$seq   = 0;
		$stops = array();
		foreach ( Cards::cards( $rows ) as $card ) {
			$stops[] = $card + array( 'seq' => ++$seq );
		}
		return array(
			'date'  => $date,
			'stops' => $stops,
		);
	}

	/**
	 * The change context: the user's capabilities and the op id.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	private static function context( WP_REST_Request $request ): array {
		$op = $request->get_param( 'op_id' );
		return array(
			'caps'    => App::user_caps(),
			'user_id' => get_current_user_id(),
			'op_id'   => is_string( $op ) ? $op : null,
		);
	}

	/**
	 * Runs a change and answers `{ delivery, changed }` or the refusal.
	 *
	 * @param callable(): Outcome $change Change.
	 */
	private static function respond( callable $change ): WP_REST_Response|WP_Error {
		try {
			$outcome = $change();
		} catch ( DeliveryError $e ) {
			return OpsErrors::from( $e );
		}
		$row = DeliveryRepository::get( $outcome->delivery->id );
		return new WP_REST_Response(
			array(
				'delivery' => null === $row ? null : Cards::cards( array( $row ) )[0],
				'changed'  => $outcome->changed,
			)
		);
	}
}
