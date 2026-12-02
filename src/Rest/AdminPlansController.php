<?php
/**
 * Admin plan routes.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Rest;

use LogicWeft\Meals\Catalog\MealCards;
use LogicWeft\Meals\Catalog\PlanProduct;
use LogicWeft\Meals\Catalog\PlanRulesInput;
use LogicWeft\Meals\Catalog\PlanRulesRepository;
use LogicWeft\Meals\Catalog\PlanRulesService;
use LogicWeft\Meals\Cycles\Calendar;
use LogicWeft\Meals\Domain\CutoffMode;
use LogicWeft\Meals\Domain\CycleLength;
use LogicWeft\Meals\Domain\DefaultRule;
use LogicWeft\Meals\Domain\PlanKind;
use LogicWeft\Meals\Domain\PlanRules;
use LogicWeft\Meals\Domain\ProductMeta;
use LogicWeft\Meals\Domain\SkipPolicy;
use LogicWeft\Meals\Extend\Api;
use LogicWeft\Meals\Install\Roles;
use LogicWeft\Meals\Slots\VersionConflict;
use LogicWeft\Meals\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * `GET admin/plans` (the plans screen), `GET/PUT admin/plans/{id}/rules` (capability lwmeals_manage_menus). `{id}`
 * is the plan product id; a plan without a rules row answers its starting rules from settings with version 0.
 */
final class AdminPlansController {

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
		register_rest_route( Api::REST_NAMESPACE, '/admin/plans', array( AdminResponses::route( 'GET', array( self::class, 'index' ), $perm ) ) );
		register_rest_route(
			Api::REST_NAMESPACE,
			'/admin/plans/(?P<id>\d+)/rules',
			array(
				AdminResponses::route( 'GET', array( self::class, 'get' ), $perm, AdminResponses::id_arg() ),
				AdminResponses::route( 'PUT', array( self::class, 'update' ), $perm, AdminResponses::id_arg() + Input::rest_args( self::schema() ) ),
			)
		);
	}

	/**
	 * Rule fields.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function schema(): array {
		return array(
			'kind'               => array(
				'type' => 'key',
				'enum' => PlanKind::values(),
			),
			'cycle_length'       => array(
				'type' => 'key',
				'enum' => CycleLength::values(),
			),
			'meals_per_delivery' => array(
				'type' => 'int',
				'min'  => 1,
				'max'  => PlanRules::MAX_MEALS_PER_DELIVERY,
			),
			'delivery_days'      => array(
				'type'  => 'list',
				'max'   => 7,
				'items' => array(
					'type' => 'int',
					'min'  => 1,
					'max'  => 7,
				),
			),
			'cutoff_mode'        => array(
				'type' => 'key',
				'enum' => CutoffMode::values(),
			),
			'cutoff_days'        => array(
				'type' => 'int',
				'min'  => 0,
				'max'  => PlanRules::MAX_CUTOFF_DAYS,
			),
			'cutoff_time'        => array(
				'type' => 'text',
				'max'  => 5,
			),
			'default_rule'       => array(
				'type' => 'key',
				'enum' => DefaultRule::values(),
			),
			'skip_policy'        => array(
				'type' => 'key',
				'enum' => SkipPolicy::values(),
			),
			'delivery_value'     => array(
				'type' => 'text',
				'max'  => 20,
			),
			'extras'             => array( 'type' => 'bool' ),
			'active'             => array( 'type' => 'bool' ),
			'version'            => array(
				'type'     => 'int',
				'min'      => 0,
				'required' => true,
			),
		);
	}

	/**
	 * GET admin/plans: every plan product with its rules and first delivery for a new subscriber now.
	 */
	public static function index(): WP_REST_Response {
		$products = wc_get_products(
			array(
				'type'    => ProductMeta::TYPE_PLAN,
				'status'  => array( 'publish', 'private', 'draft', 'pending', 'future' ),
				'limit'   => 200,
				'orderby' => 'title',
				'order'   => 'ASC',
			)
		);
		$plans    = array_values( array_filter( is_array( $products ) ? $products : array(), static fn( $p ): bool => $p instanceof PlanProduct ) );
		$rules    = ( new PlanRulesRepository() )->many( array_map( static fn( PlanProduct $p ): int => $p->get_id(), $plans ) );
		$calendar = Calendar::site();
		$out      = array();
		foreach ( $plans as $plan ) {
			$plan_rules = $rules[ $plan->get_id() ] ?? PlanRulesRepository::defaults( $plan->get_id() );
			$first      = isset( $rules[ $plan->get_id() ] ) ? $calendar->first_delivery_now( $plan_rules ) : null;
			$out[]      = array(
				'id'             => $plan->get_id(),
				'name'           => $plan->get_name(),
				'status'         => $plan->get_status(),
				'price'          => MealCards::money( MealCards::decimal( (string) $plan->get_price() ) ),
				'edit_url'       => (string) get_edit_post_link( $plan->get_id(), 'raw' ),
				'view_url'       => (string) get_permalink( $plan->get_id() ),
				'has_rules'      => isset( $rules[ $plan->get_id() ] ),
				'rules'          => PlanRulesInput::shape( $plan_rules ),
				'first_delivery' => null === $first ? null : array(
					'date'      => $first->value,
					'cutoff_at' => AdminResponses::iso( $calendar->cutoff( $plan_rules, $first, $calendar->closed( $first->add_days( -14 ), $first ) ) ),
				),
			);
		}
		return AdminResponses::ok(
			array(
				'plans'    => $out,
				'new_url'  => admin_url( 'post-new.php?post_type=product' ),
				'timezone' => wp_timezone_string(),
			)
		);
	}

	/**
	 * GET admin/plans/{id}/rules.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get( WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( null === MealCards::plan( $id ) ) {
			return AdminResponses::not_found();
		}
		return AdminResponses::ok( PlanRulesInput::shape( ( new PlanRulesRepository() )->get( $id ) ) );
	}

	/**
	 * PUT admin/plans/{id}/rules.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update( WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( null === MealCards::plan( $id ) ) {
			return AdminResponses::not_found();
		}
		$values = array();
		foreach ( PlanRulesInput::FIELDS as $field ) {
			if ( null !== $request->get_param( $field ) ) {
				$values[ $field ] = $request->get_param( $field );
			}
		}
		$result = ( new PlanRulesService() )->save( $id, $values, (int) $request->get_param( 'version' ) );
		if ( $result instanceof VersionConflict ) {
			return AdminResponses::conflict( $result->current instanceof PlanRules ? PlanRulesInput::shape( $result->current ) : null );
		}
		if ( is_array( $result ) ) {
			return AdminResponses::invalid( $result );
		}
		$applies = PlanRulesService::applies_from( $id );
		return AdminResponses::ok( PlanRulesInput::shape( $result ) + array( 'applies_from' => $applies?->value ) );
	}
}
