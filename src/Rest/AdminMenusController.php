<?php
/**
 * Admin menu planner routes.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Rest;

use LogicWeft\Meals\Catalog\MealCards;
use LogicWeft\Meals\Catalog\PlanRulesInput;
use LogicWeft\Meals\Catalog\PlanRulesRepository;
use LogicWeft\Meals\Cycles\Calendar;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\Menu;
use LogicWeft\Meals\Domain\MenuItem;
use LogicWeft\Meals\Extend\Api;
use LogicWeft\Meals\Install\Roles;
use LogicWeft\Meals\Menus\KitchenDayRepository;
use LogicWeft\Meals\Menus\MenuRepository;
use LogicWeft\Meals\Menus\MenuService;
use LogicWeft\Meals\Slots\VersionConflict;
use LogicWeft\Meals\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * `GET admin/menus`, `POST admin/menus`, `PUT admin/menus/{id}/items`, `POST admin/menus/{id}/copy`,
 * `POST admin/menus/{id}/publish` (capability lwmeals_manage_menus): the menu planner (D-013). A week is shown with
 * the plan's delivery days in it (closed days flagged, each with its cut-off and kitchen places) and its items with
 * their MealCards.
 */
final class AdminMenusController {

	/**
	 * Most weeks one read returns.
	 */
	public const MAX_WEEKS = 8;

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
		$perm    = Permissions::capability( Roles::CAP_MANAGE_MENUS );
		$version = array(
			'version' => array(
				'type'     => 'int',
				'min'      => 1,
				'required' => true,
			),
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/admin/menus',
			array(
				AdminResponses::route(
					'GET',
					array( self::class, 'index' ),
					$perm,
					array(
						'plan'  => array(
							'type'              => 'integer',
							'required'          => true,
							'minimum'           => 1,
							'sanitize_callback' => 'absint',
						),
						'from'  => AdminResponses::date_arg(),
						'weeks' => array(
							'type'              => 'integer',
							'minimum'           => 1,
							'maximum'           => self::MAX_WEEKS,
							'default'           => 2,
							'sanitize_callback' => 'absint',
						),
					)
				),
				AdminResponses::route(
					'POST',
					array( self::class, 'create' ),
					$perm,
					array(
						'plan_id'    => array(
							'type'              => 'integer',
							'required'          => true,
							'minimum'           => 1,
							'sanitize_callback' => 'absint',
						),
						'week_start' => AdminResponses::date_arg( true ),
					)
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/admin/menus/(?P<id>\d+)/items',
			array(
				AdminResponses::route(
					'PUT',
					array( self::class, 'items' ),
					$perm,
					AdminResponses::id_arg() + Input::rest_args(
						$version + array(
							'items' => array(
								'type'     => 'list',
								'required' => true,
								'max'      => MenuRepository::MAX_ITEMS,
								'items'    => array(
									'type'       => 'object',
									'properties' => array(
										'meal_id'       => array(
											'type'     => 'int',
											'min'      => 1,
											'required' => true,
										),
										'delivery_date' => array(
											'type' => 'text',
											'max'  => 10,
										),
										'is_default'    => array( 'type' => 'bool' ),
										'default_rank'  => array(
											'type' => 'int',
											'min'  => 0,
											'max'  => 999,
										),
										'extra'         => array( 'type' => 'bool' ),
										'sort'          => array(
											'type' => 'int',
											'min'  => 0,
											'max'  => 9999,
										),
									),
								),
							),
						)
					)
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/admin/menus/(?P<id>\d+)/copy',
			array( AdminResponses::route( 'POST', array( self::class, 'copy' ), $perm, AdminResponses::id_arg() + array( 'from_week' => AdminResponses::date_arg( true ) ) + Input::rest_args( $version ) ) )
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/admin/menus/(?P<id>\d+)/publish',
			array( AdminResponses::route( 'POST', array( self::class, 'publish' ), $perm, AdminResponses::id_arg() + Input::rest_args( $version ) ) )
		);
	}

	/**
	 * GET admin/menus.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function index( WP_REST_Request $request ) {
		$plan_id = (int) $request->get_param( 'plan' );
		if ( null === MealCards::plan( $plan_id ) ) {
			return AdminResponses::not_found();
		}
		$calendar = Calendar::site();
		$from     = LocalDate::maybe( (string) $request->get_param( 'from' ) ) ?? $calendar->today();
		$from     = $calendar->engine()->week_start( $from );
		$count    = max( 1, min( self::MAX_WEEKS, (int) $request->get_param( 'weeks' ) ) );
		$menus    = ( new MenuRepository() )->weeks( $plan_id, $from, $from->add_days( 7 * ( $count - 1 ) ) );
		$weeks    = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$start   = $from->add_days( 7 * $i );
			$weeks[] = self::week( $plan_id, $start, $menus[ $start->value ]['menu'] ?? null, $menus[ $start->value ] ?? null );
		}
		return AdminResponses::ok(
			array(
				'plan_id'  => $plan_id,
				'rules'    => PlanRulesInput::shape( ( new PlanRulesRepository() )->get( $plan_id ) ),
				'from'     => $from->value,
				'timezone' => wp_timezone_string(),
				'weeks'    => $weeks,
			)
		);
	}

	/**
	 * POST admin/menus.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create( WP_REST_Request $request ) {
		$plan_id = (int) $request->get_param( 'plan_id' );
		$week    = LocalDate::maybe( (string) $request->get_param( 'week_start' ) );
		if ( null === MealCards::plan( $plan_id ) ) {
			return AdminResponses::invalid( array( 'plan_id' => 'not_plan' ) );
		}
		$service = new MenuService();
		if ( null === $week || ! $service->is_week_start( $week ) ) {
			return AdminResponses::invalid( array( 'week_start' => 'not_week_start' ) );
		}
		$created = $service->create( $plan_id, $week );
		if ( null === $created ) {
			$current = ( new MenuRepository() )->for_week( $plan_id, $week );
			return new WP_Error(
				'lwmeals_exists',
				__( 'This week already has a menu. The latest version is shown.', 'logicweft-meals' ),
				array(
					'status'  => 409,
					'current' => null === $current ? null : self::week( $plan_id, $week, $current['menu'], $current ),
				)
			);
		}
		return AdminResponses::ok( self::week( $plan_id, $week, $created['menu'], $created ), 201 );
	}

	/**
	 * PUT admin/menus/{id}/items.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function items( WP_REST_Request $request ) {
		$found = ( new MenuRepository() )->find( (int) $request['id'] );
		if ( null === $found ) {
			return AdminResponses::not_found();
		}
		$menu    = $found['menu'];
		$service = new MenuService();
		$checked = $service->items_from( $menu, array_map( static fn( $i ): array => (array) $i, (array) $request->get_param( 'items' ) ) );
		if ( array() !== $checked['errors'] ) {
			return AdminResponses::invalid( $checked['errors'] );
		}
		try {
			$service->replace( $menu, (int) $request->get_param( 'version' ), $checked['items'] );
		} catch ( VersionConflict ) {
			return AdminResponses::conflict( self::current( $menu->id ) );
		}
		return AdminResponses::ok( self::current( $menu->id ) );
	}

	/**
	 * POST admin/menus/{id}/copy.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function copy( WP_REST_Request $request ) {
		$found = ( new MenuRepository() )->find( (int) $request['id'] );
		$from  = LocalDate::maybe( (string) $request->get_param( 'from_week' ) );
		if ( null === $found ) {
			return AdminResponses::not_found();
		}
		$service = new MenuService();
		if ( null === $from || ! $service->is_week_start( $from ) || $from->equals( $found['menu']->week_start ) ) {
			return AdminResponses::invalid( array( 'from_week' => 'not_week_start' ) );
		}
		try {
			$copied = $service->copy( $found['menu'], $from, (int) $request->get_param( 'version' ) );
		} catch ( VersionConflict ) {
			return AdminResponses::conflict( self::current( $found['menu']->id ) );
		}
		if ( null === $copied ) {
			return new WP_Error( 'lwmeals_not_found', __( 'That week has no menu to copy.', 'logicweft-meals' ), array( 'status' => 404 ) );
		}
		return AdminResponses::ok( self::current( $found['menu']->id ) );
	}

	/**
	 * POST admin/menus/{id}/publish.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function publish( WP_REST_Request $request ) {
		$repo  = new MenuRepository();
		$found = $repo->find( (int) $request['id'] );
		if ( null === $found ) {
			return AdminResponses::not_found();
		}
		$menu    = $found['menu'];
		$service = new MenuService();
		if ( (int) $request->get_param( 'version' ) !== $menu->version ) {
			return AdminResponses::conflict( self::current( $menu->id ) );
		}
		$missing = $service->missing_dates( $menu, $repo->items( $menu->id ) );
		if ( array() !== $missing ) {
			return new WP_Error(
				'lwmeals_menu_incomplete',
				__( 'Add at least one included dish on every delivery day before you publish.', 'logicweft-meals' ),
				array(
					'status' => 400,
					'dates'  => $missing,
				)
			);
		}
		try {
			$service->publish( $menu, $menu->version );
		} catch ( VersionConflict ) {
			return AdminResponses::conflict( self::current( $menu->id ) );
		}
		return AdminResponses::ok( self::current( $menu->id ) );
	}

	/**
	 * A menu's week as it is now.
	 *
	 * @param int $menu_id Menu.
	 * @return array<string, mixed>|null
	 */
	private static function current( int $menu_id ): ?array {
		$found = ( new MenuRepository() )->find( $menu_id );
		return null === $found ? null : self::week( $found['menu']->plan_id, $found['menu']->week_start, $found['menu'], $found );
	}

	/**
	 * One week of the planner.
	 *
	 * @param int                                                               $plan_id Plan.
	 * @param LocalDate                                                         $start   Week start.
	 * @param Menu|null                                                         $menu    Its menu.
	 * @param array{menu: Menu, published_at: ?string, published_by: ?int}|null $row     Its row.
	 * @return array<string, mixed>
	 */
	public static function week( int $plan_id, LocalDate $start, ?Menu $menu, ?array $row ): array {
		$rules    = ( new PlanRulesRepository() )->get( $plan_id );
		$calendar = Calendar::site();
		$end      = $start->add_days( 6 );
		$kitchen  = ( new KitchenDayRepository() )->between( $start, $end );
		$closed   = $calendar->closed( $start->add_days( -7 ), $end );
		$days     = array();
		foreach ( MenuService::week( $start )->days() as $date ) {
			if ( ! $rules->delivers_on( $date->weekday() ) ) {
				continue;
			}
			$day    = $kitchen[ $date->value ] ?? KitchenDayRepository::default( $date );
			$days[] = array(
				'date'      => $date->value,
				'closed'    => $day->closed,
				'reason'    => $day->reason,
				'capacity'  => $day->capacity,
				'taken'     => $day->taken,
				'cutoff_at' => $day->closed ? null : AdminResponses::iso( $calendar->cutoff( $rules, $date, $closed ) ),
			);
		}
		$items = null === $menu ? array() : ( new MenuRepository() )->items( $menu->id );
		return array(
			'week_start' => $start->value,
			'menu'       => null === $menu ? null : array(
				'id'           => $menu->id,
				'plan_id'      => $menu->plan_id,
				'week_start'   => $menu->week_start->value,
				'status'       => $menu->status->value,
				'published_at' => AdminResponses::iso_mysql( $row['published_at'] ?? null ),
				'version'      => $menu->version,
			),
			'days'       => $days,
			'items'      => self::items_shape( $items ),
			'missing'    => null === $menu ? array() : ( new MenuService() )->missing_dates( $menu, $items ),
		);
	}

	/**
	 * Items with their MealCards (items whose meal is gone are left out).
	 *
	 * @param MenuItem[] $items Items.
	 * @return array<int, array<string, mixed>>
	 */
	private static function items_shape( array $items ): array {
		$out = array();
		foreach ( $items as $item ) {
			$meal = MealCards::meal( $item->meal_id );
			if ( null === $meal ) {
				continue;
			}
			$out[] = array(
				'meal_id'       => $item->meal_id,
				'delivery_date' => $item->delivery_date?->value,
				'is_default'    => $item->is_default,
				'default_rank'  => $item->default_rank,
				'extra'         => $item->extra,
				'sort'          => $item->sort,
				'meal'          => MealCards::card( $meal, $item ),
			);
		}
		return $out;
	}
}
