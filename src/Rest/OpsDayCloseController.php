<?php
/**
 * `GET/POST ops/day-close` and `POST ops/day-close/reopen`.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Rest;

use LogicWeft\Meals\DayClose\DayCloseView;
use LogicWeft\Meals\DayClose\MealsDayClose;
use LogicWeft\Meals\DayClose\NotesSource;
use LogicWeft\Meals\Extend\Api;
use LogicWeft\Meals\Install\Roles;
use LogicWeft\Meals\Vendor\WcOpsCore\DayClose\DayCloseConflict;
use LogicWeft\Meals\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The close screen's data (GET), the close (POST, with the cash counted from each person who delivered and a note)
 * and reopening a closed day with a reason, for `lwmeals_close_day` (docs/rest.md).
 */
final class OpsDayCloseController {

	/**
	 * Registers the routes.
	 */
	public static function routes(): void {
		$date    = OpsErrors::date_arg();
		$counted = array(
			'counted' => array(
				'type'  => 'list',
				'max'   => 200,
				'items' => array(
					'type'       => 'object',
					'properties' => array(
						'user_id' => array(
							'type' => 'int',
							'min'  => 1,
						),
						'amount'  => array(
							'type' => 'text',
							'max'  => 20,
						),
					),
				),
			),
		);
		$can     = Permissions::capability( Roles::CAP_CLOSE_DAY );
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/day-close',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'show' ),
					'permission_callback' => $can,
					'args'                => Input::rest_args( $date + $counted ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'close' ),
					'permission_callback' => $can,
					'args'                => Input::rest_args(
						$date + $counted + array(
							'notes' => array(
								'type' => 'textarea',
								'max'  => NotesSource::MAX,
							),
						)
					),
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/day-close/reopen',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'reopen' ),
				'permission_callback' => $can,
				'args'                => Input::rest_args(
					$date + array(
						'reason' => array(
							'type'     => 'text',
							'max'      => 190,
							'required' => true,
						),
					)
				),
			)
		);
	}

	/**
	 * `GET ops/day-close?date`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function show( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$date = OpsErrors::date( $request->get_param( 'date' ) );
		if ( $date instanceof WP_Error ) {
			return $date;
		}
		try {
			return new WP_REST_Response( DayCloseView::build( ( new MealsDayClose() )->preview( $date, self::counted( $request ) ) ) );
		} catch ( DayCloseConflict $e ) {
			return self::conflict( $e );
		}
	}

	/**
	 * `POST ops/day-close { date?, notes? }`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function close( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$date = OpsErrors::date( $request->get_param( 'date' ) );
		if ( $date instanceof WP_Error ) {
			return $date;
		}
		try {
			$result = ( new MealsDayClose() )->close( $date, self::counted( $request ), (string) ( $request->get_param( 'notes' ) ?? '' ) );
		} catch ( DayCloseConflict $e ) {
			return self::conflict( $e );
		}
		return new WP_REST_Response( DayCloseView::build( $result ) );
	}

	/**
	 * `POST ops/day-close/reopen { date?, reason }`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function reopen( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$date = OpsErrors::date( $request->get_param( 'date' ) );
		if ( $date instanceof WP_Error ) {
			return $date;
		}
		try {
			$result = ( new MealsDayClose() )->reopen( $date, (string) ( $request->get_param( 'reason' ) ?? '' ) );
		} catch ( DayCloseConflict $e ) {
			return self::conflict( $e );
		}
		return new WP_REST_Response( DayCloseView::build( $result ) );
	}

	/**
	 * `counted: [{ user_id, amount }]` as user id => amount.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<int, string>
	 */
	private static function counted( WP_REST_Request $request ): array {
		$out = array();
		foreach ( (array) $request->get_param( 'counted' ) as $row ) {
			if ( is_array( $row ) && (int) ( $row['user_id'] ?? 0 ) > 0 && is_string( $row['amount'] ?? null ) && '' !== $row['amount'] ) {
				$out[ (int) $row['user_id'] ] = $row['amount'];
			}
		}
		return $out;
	}

	/**
	 * The core's refusal, worded.
	 *
	 * @param DayCloseConflict $e Conflict.
	 */
	public static function conflict( DayCloseConflict $e ): WP_Error {
		return match ( $e->reason ) {
			DayCloseConflict::INVALID_DATE => new WP_Error( 'lwmeals_bad_date', __( 'Pick a valid date.', 'logicweft-meals' ), array( 'status' => 422 ) ),
			DayCloseConflict::NOT_STARTED  => new WP_Error( 'lwmeals_day_not_started', __( 'A day cannot be closed before it starts.', 'logicweft-meals' ), array( 'status' => 422 ) ),
			DayCloseConflict::CLOSED       => new WP_Error( 'lwmeals_day_closed', __( 'This day is already closed.', 'logicweft-meals' ), array( 'status' => 409 ) ),
			DayCloseConflict::NOT_CLOSED   => new WP_Error( 'lwmeals_day_open', __( 'This day is not closed.', 'logicweft-meals' ), array( 'status' => 409 ) ),
			DayCloseConflict::NO_REASON    => new WP_Error( 'lwmeals_reason_required', __( 'Say why the day is being reopened.', 'logicweft-meals' ), array( 'status' => 422 ) ),
			default                        => new WP_Error( 'lwmeals_day_blocked', __( 'Resolve the items under “Before closing” first.', 'logicweft-meals' ), array( 'status' => 409 ) ),
		};
	}
}
