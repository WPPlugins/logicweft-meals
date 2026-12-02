<?php
/**
 * Admin kitchen day routes.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Rest;

use LogicWeft\Meals\Cycles\Calendar;
use LogicWeft\Meals\Domain\KitchenDay;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Extend\Api;
use LogicWeft\Meals\Install\Roles;
use LogicWeft\Meals\Menus\KitchenDayRepository;
use LogicWeft\Meals\Settings\Settings;
use LogicWeft\Meals\Slots\StoreAuditTrail;
use LogicWeft\Meals\Slots\VersionConflict;
use LogicWeft\Meals\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * `GET admin/kitchen-days`, `PUT admin/kitchen-days/{date}` (capability lwmeals_manage_menus): meals per kitchen
 * day (overriding `kitchen_capacity`) and closed days (holidays). Closing a day that has deliveries needs
 * `confirm: true`. Fires `lwmeals_kitchen_day_changed` after a change; every change is audited.
 */
final class AdminKitchenDaysController {

	/**
	 * Most days one read returns.
	 */
	public const MAX_DAYS = 120;

	/**
	 * Hooks the routes.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Registers the routes.
	 */
	public static function routes(): void {
		$perm = Permissions::capability( Roles::CAP_MANAGE_MENUS );
		register_rest_route(
			Api::REST_NAMESPACE,
			'/admin/kitchen-days',
			array(
				AdminResponses::route(
					'GET',
					array( self::class, 'index' ),
					$perm,
					array(
						'from' => AdminResponses::date_arg(),
						'to'   => AdminResponses::date_arg(),
					)
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/admin/kitchen-days/(?P<date>\d{4}-\d{2}-\d{2})',
			array(
				AdminResponses::route(
					'PUT',
					array( self::class, 'update' ),
					$perm,
					array( 'date' => AdminResponses::date_arg( true ) ) + Input::rest_args(
						array(
							'capacity' => array(
								'type' => 'int',
								'min'  => 0,
								'max'  => 100000,
							),
							'closed'   => array( 'type' => 'bool' ),
							'reason'   => array(
								'type' => 'text',
								'max'  => 190,
							),
							'version'  => array(
								'type' => 'int',
								'min'  => 0,
							),
							'confirm'  => array( 'type' => 'bool' ),
						)
					)
				),
			)
		);
	}

	/**
	 * GET admin/kitchen-days.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function index( WP_REST_Request $request ) {
		$today = Calendar::site()->today();
		$from  = LocalDate::maybe( (string) $request->get_param( 'from' ) ) ?? $today;
		$to    = LocalDate::maybe( (string) $request->get_param( 'to' ) ) ?? $from->add_days( 27 );
		if ( $from->days_until( $to ) < 0 || $from->days_until( $to ) >= self::MAX_DAYS ) {
			return AdminResponses::invalid( array( 'to' => 'range' ) );
		}
		return AdminResponses::ok(
			array(
				'default_capacity' => (int) Settings::get( Settings::KITCHEN_CAPACITY ),
				'timezone'         => wp_timezone_string(),
				'today'            => $today->value,
				'days'             => array_map( array( self::class, 'shape' ), ( new KitchenDayRepository() )->days( $from, $to ) ),
			)
		);
	}

	/**
	 * PUT admin/kitchen-days/{date}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update( WP_REST_Request $request ) {
		$date = LocalDate::maybe( (string) $request['date'] );
		if ( null === $date ) {
			return AdminResponses::invalid( array( 'date' => 'invalid' ) );
		}
		$repo    = new KitchenDayRepository();
		$current = $repo->get( $date );
		$version = null === $request->get_param( 'version' ) ? $current->version : (int) $request->get_param( 'version' );
		if ( $version !== $current->version ) {
			return AdminResponses::conflict( self::shape( $current ) );
		}
		$capacity = null === $request->get_param( 'capacity' ) ? $current->capacity : (int) $request->get_param( 'capacity' );
		$closed   = null === $request->get_param( 'closed' ) ? $current->closed : (bool) $request->get_param( 'closed' );
		$reason   = null === $request->get_param( 'reason' ) ? $current->reason : (string) $request->get_param( 'reason' );
		if ( $closed && ! $current->closed && true !== $request->get_param( 'confirm' ) ) {
			$affected = $repo->affected( $date );
			if ( $affected > 0 ) {
				return new WP_Error(
					'lwmeals_confirm',
					/* translators: %d: number of deliveries */
					sprintf( _n( '%d delivery is planned that day. Close it anyway?', '%d deliveries are planned that day. Close it anyway?', $affected, 'logicweft-meals' ), $affected ),
					array(
						'status'   => 409,
						'affected' => $affected,
					)
				);
			}
		}
		try {
			$saved = $repo->save( $date, $capacity, $closed, $closed ? $reason : '', $version );
		} catch ( VersionConflict $e ) {
			return AdminResponses::conflict( $e->current instanceof KitchenDay ? self::shape( $e->current ) : null );
		}
		( new StoreAuditTrail() )->record( 'kitchen_day.updated', 'kitchen_day', null, self::shape( $current ), self::shape( $saved ) );
		if ( $saved->closed !== $current->closed || $saved->capacity !== $current->capacity ) {
			/**
			 * A kitchen day was closed, reopened or given a capacity.
			 *
			 * @since 0.1.0
			 * @param LocalDate $date     Day.
			 * @param bool      $closed   Closed.
			 * @param int       $capacity Meals; 0 = no limit.
			 */
			do_action( 'lwmeals_kitchen_day_changed', $saved->date, $saved->closed, $saved->capacity ); // Hooks::KITCHEN_DAY_CHANGED.
		}
		return AdminResponses::ok( self::shape( $saved ) );
	}

	/**
	 * A day as the screen sees it.
	 *
	 * @param KitchenDay $day Day.
	 * @return array<string, mixed>
	 */
	public static function shape( KitchenDay $day ): array {
		return array(
			'date'     => $day->date->value,
			'capacity' => $day->capacity,
			'taken'    => $day->taken,
			'closed'   => $day->closed,
			'reason'   => $day->reason,
			'version'  => $day->version,
		);
	}
}
