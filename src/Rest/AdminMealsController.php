<?php
/**
 * Admin meal list.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Rest;

use LogicWeft\Meals\Catalog\MealCards;
use LogicWeft\Meals\Catalog\MealProduct;
use LogicWeft\Meals\Domain\ProductMeta;
use LogicWeft\Meals\Extend\Api;
use LogicWeft\Meals\Install\Roles;
use WP_REST_Request;
use WP_REST_Response;

/**
 * `GET admin/meals?search&page` (capability lwmeals_manage_menus): meal products as MealCards for the planner,
 * 100 per page, by name.
 */
final class AdminMealsController {

	public const PER_PAGE = 100;

	/**
	 * Hooks the route.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Registers the route.
	 */
	public static function routes(): void {
		register_rest_route(
			Api::REST_NAMESPACE,
			'/admin/meals',
			array(
				AdminResponses::route(
					'GET',
					array( self::class, 'index' ),
					Permissions::capability( Roles::CAP_MANAGE_MENUS ),
					array(
						'search' => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => static fn( $v ): string => substr( sanitize_text_field( is_scalar( $v ) ? (string) $v : '' ), 0, 100 ),
						),
						'page'   => array(
							'type'              => 'integer',
							'default'           => 1,
							'minimum'           => 1,
							'sanitize_callback' => 'absint',
						),
					)
				),
			)
		);
	}

	/**
	 * GET admin/meals.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function index( WP_REST_Request $request ): WP_REST_Response {
		$args   = array(
			'type'     => ProductMeta::TYPE_MEAL,
			'status'   => array( 'publish', 'private', 'draft', 'pending', 'future' ),
			'limit'    => self::PER_PAGE,
			'page'     => max( 1, (int) $request->get_param( 'page' ) ),
			'orderby'  => 'title',
			'order'    => 'ASC',
			'paginate' => true,
		);
		$search = (string) $request->get_param( 'search' );
		if ( '' !== $search ) {
			$args['s'] = $search;
		}
		$result = wc_get_products( $args );
		$found  = is_object( $result ) && isset( $result->products ) ? (array) $result->products : array();
		$total  = is_object( $result ) && isset( $result->total ) ? (int) $result->total : count( $found );
		$items  = array();
		foreach ( $found as $meal ) {
			if ( $meal instanceof MealProduct ) {
				$items[] = MealCards::card( $meal );
			}
		}
		return AdminResponses::ok(
			array(
				'items'   => $items,
				'total'   => $total,
				'new_url' => admin_url( 'post-new.php?post_type=product' ),
			)
		);
	}
}
