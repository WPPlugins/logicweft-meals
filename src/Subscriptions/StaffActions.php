<?php
/**
 * The subscription services behind the Operator App's subscriber changes.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Subscriptions;

use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Operator\SubscriberActions;
use LogicWeft\Meals\Rest\PublicMeController;
use LogicWeft\Meals\Selections\Picks;
use WP_Error;
use WP_REST_Request;

/**
 * Runs `POST ops/subscribers/{id}/{action}` (docs/decisions.md D-301) through the same services as the customer's
 * `me/*` routes, as staff: SubscriptionService with `$staff = true` (settings that turn a customer action off do not
 * apply to staff) and Picks::save_week() with source manager and `force` (audited). The staff note stays the app's.
 */
final class StaffActions implements SubscriberActions {

	private const SUPPORTED = array( 'skip', 'unskip', 'pause', 'resume', 'plan', 'cancel', 'details', 'picks' );

	/**
	 * Whether this runs an action.
	 *
	 * @param string $action Action.
	 */
	public function supports( string $action ): bool {
		return in_array( $action, self::SUPPORTED, true );
	}

	/**
	 * Runs an action for the current user.
	 *
	 * @param int                  $subscription_id Subscription.
	 * @param string               $action          Action.
	 * @param array<string, mixed> $body            Body, sanitized by the route.
	 */
	public function run( int $subscription_id, string $action, array $body ): ?WP_Error {
		$user    = get_current_user_id();
		$version = (int) ( $body['version'] ?? 0 );
		$service = new SubscriptionService();
		try {
			switch ( $action ) {
				case 'skip':
					$service->skip( $subscription_id, self::date( $body, 'date' ), $version, $user, true );
					break;
				case 'unskip':
					$service->unskip( $subscription_id, self::date( $body, 'date' ), $version, $user, true );
					break;
				case 'pause':
					$service->pause( $subscription_id, self::date( $body, 'from' ), self::date( $body, 'until' ), $version, $user, true );
					break;
				case 'resume':
					$service->resume( $subscription_id, $version, $user, true );
					break;
				case 'plan':
					$service->change_plan( $subscription_id, (int) ( $body['plan_id'] ?? 0 ), $version, $user, true );
					break;
				case 'cancel':
					$service->cancel( $subscription_id, (string) ( $body['reason'] ?? '' ), $version, $user, true );
					break;
				case 'details':
					$service->update_details( $subscription_id, self::details( $body ), $version, $user, true );
					break;
				case 'picks':
					$request = new WP_REST_Request();
					$request->set_param( 'week', (string) ( $body['week'] ?? '' ) );
					$request->set_param( 'days', is_array( $body['days'] ?? null ) ? $body['days'] : array() );
					list( $week, $days ) = PublicMeController::parse_picks( $request );
					( new Picks() )->save_week( $subscription_id, $week, $version, $days, (bool) ( $body['draft'] ?? false ), $user, true, (bool) ( $body['force'] ?? false ) );
					break;
				default:
					return ServiceError::make( 'lwmeals_bad_request', __( 'Unknown change.', 'logicweft-meals' ), 400 )->to_wp_error();
			}
		} catch ( ServiceError $e ) {
			return $e->to_wp_error();
		}
		return null;
	}

	/**
	 * A date from the body.
	 *
	 * @param array<string, mixed> $body Body.
	 * @param string               $name Field.
	 * @throws ServiceError When it is not a date.
	 */
	private static function date( array $body, string $name ): LocalDate {
		$date = LocalDate::maybe( (string) ( $body[ $name ] ?? '' ) );
		if ( null === $date ) {
			$error = ServiceError::make( 'lwmeals_bad_request', __( 'Choose a date.', 'logicweft-meals' ), 400, array( 'fields' => array( $name ) ) );
			throw $error;
		}
		return $date;
	}

	/**
	 * The details a body changes (address, slot, preferences), as SubscriptionService::update_details() takes them.
	 *
	 * @param array<string, mixed> $body Body.
	 * @return array<string, mixed>
	 */
	private static function details( array $body ): array {
		$changes = array();
		if ( is_array( $body['address'] ?? null ) ) {
			$changes['address'] = array_map( 'strval', $body['address'] );
		}
		if ( array_key_exists( 'slot_id', $body ) && null !== $body['slot_id'] ) {
			$slot               = (int) $body['slot_id'];
			$changes['slot_id'] = $slot > 0 ? $slot : null;
		}
		if ( is_array( $body['preferences'] ?? null ) ) {
			$changes['preferences'] = array_map( 'strval', $body['preferences'] );
		}
		return $changes;
	}
}
