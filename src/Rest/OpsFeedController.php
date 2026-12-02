<?php
/**
 * `GET lwmeals/v1/ops/feed`: the change feed the Operator App polls.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Rest;

use LogicWeft\Meals\Extend\Api;
use LogicWeft\Meals\Install\Roles;
use LogicWeft\Meals\Install\Schema;
use LogicWeft\Meals\Operator\Events;
use LogicWeft\Meals\Operator\StaffFeed;
use LogicWeft\Meals\Vendor\WcOpsCore\Operator\Feed\ChangeFeed;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The core's ChangeFeed over Operator\Events (docs/rest.md, wc-ops-core ADR-001 §5): an ETag of the latest seq, a 304
 * when nothing changed, else up to 200 events. The app polls every 15 s while visible and refetches its screen when
 * an event arrives. Readers without lwmeals_view_subscriptions get subscriber events without ids or payloads
 * (Operator\StaffFeed).
 */
final class OpsFeedController {

	/**
	 * Registers the route.
	 */
	public static function routes(): void {
		register_rest_route(
			Api::REST_NAMESPACE,
			'/ops/feed',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'respond' ),
				'permission_callback' => Permissions::capability( Roles::CAP_USE_OPERATOR_APP ),
				'args'                => ChangeFeed::args(
					__( 'Sequence number the app already has.', 'logicweft-meals' ),
					__( 'Only these event types.', 'logicweft-meals' )
				),
			)
		);
	}

	/**
	 * The feed page.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function respond( WP_REST_Request $request ): WP_REST_Response {
		return ( new ChangeFeed( new StaffFeed( new Events(), current_user_can( Roles::CAP_VIEW_SUBSCRIPTIONS ) ) ) )->respond( $request, Schema::LIBRARY_KEY );
	}
}
