<?php
/**
 * REST permission callbacks.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Rest;

use WP_Error;
use WP_REST_Request;

/**
 * Shared permission_callback builders for `lwmeals/v1` and add-on namespaces. Every route uses one: staff
 * routes check a plugin capability (cookie auth with the wp_rest nonce, which WordPress verifies before the
 * callback runs); public write routes check the public nonce. Rate limiting lives in the public controllers.
 */
final class Permissions {

	/**
	 * Nonce action for public write requests (sent as X-Lwmeals-Nonce by the storefront: adding a plan to the cart).
	 */
	public const PUBLIC_NONCE_ACTION = 'lwmeals_public';

	/**
	 * A callback allowing users with a capability.
	 *
	 * @param string $capability Capability, e.g. Roles::CAP_PACK.
	 * @return callable(WP_REST_Request): (bool|WP_Error)
	 */
	public static function capability( string $capability ): callable {
		return static function () use ( $capability ) {
			if ( current_user_can( $capability ) ) {
				return true;
			}
			return new WP_Error( 'lwmeals_forbidden', __( 'You do not have permission to do that.', 'logicweft-meals' ), array( 'status' => rest_authorization_required_code() ) );
		};
	}

	/**
	 * A callback allowing users with any of the capabilities.
	 *
	 * @param string[] $capabilities Capabilities.
	 * @return callable(WP_REST_Request): (bool|WP_Error)
	 */
	public static function any( array $capabilities ): callable {
		return static function () use ( $capabilities ) {
			foreach ( $capabilities as $capability ) {
				if ( current_user_can( $capability ) ) {
					return true;
				}
			}
			return new WP_Error( 'lwmeals_forbidden', __( 'You do not have permission to do that.', 'logicweft-meals' ), array( 'status' => rest_authorization_required_code() ) );
		};
	}

	/**
	 * Customer routes (`me/*`): a signed-in user. WordPress has already checked the wp_rest nonce for cookie auth;
	 * the controller then checks that the subscription is the user's own and answers 404 when it is not.
	 *
	 * @return callable(WP_REST_Request): (bool|WP_Error)
	 */
	public static function customer(): callable {
		return static function () {
			if ( is_user_logged_in() ) {
				return true;
			}
			return new WP_Error( 'lwmeals_forbidden', __( 'Sign in to manage your meal plan.', 'logicweft-meals' ), array( 'status' => rest_authorization_required_code() ) );
		};
	}

	/**
	 * Public write routes (adding a plan to the cart): a valid public nonce in the X-Lwmeals-Nonce header.
	 *
	 * @return callable(WP_REST_Request): (bool|WP_Error)
	 */
	public static function public_nonce(): callable {
		return static function ( WP_REST_Request $request ) {
			$nonce = (string) $request->get_header( 'x_lwmeals_nonce' );
			if ( '' !== $nonce && false !== wp_verify_nonce( $nonce, self::PUBLIC_NONCE_ACTION ) ) {
				return true;
			}
			return new WP_Error( 'lwmeals_bad_nonce', __( 'Your session expired. Reload the page and try again.', 'logicweft-meals' ), array( 'status' => 403 ) );
		};
	}
}
