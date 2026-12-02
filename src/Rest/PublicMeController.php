<?php
/**
 * Customer routes: My meal plan and the meal picker.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Rest;

use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\Subscription;
use LogicWeft\Meals\Domain\SubscriptionState;
use LogicWeft\Meals\Extend\Api;
use LogicWeft\Meals\Selections\Picks;
use LogicWeft\Meals\Subscriptions\Cards;
use LogicWeft\Meals\Subscriptions\Schedule;
use LogicWeft\Meals\Subscriptions\ServiceError;
use LogicWeft\Meals\Subscriptions\SubscriptionRepository;
use LogicWeft\Meals\Subscriptions\SubscriptionService;
use LogicWeft\Meals\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * `me/*` (docs/rest.md "Customer"): a signed-in customer (cookie auth with the wp_rest nonce,
 * Permissions::customer()) and only their own subscriptions (anything else answers 404, so ids are not probed). The
 * services check versions, cut-offs, capacity and the settings; errors come back as `lwmeals_*` codes.
 */
final class PublicMeController {

	/**
	 * Registers the routes.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * The routes.
	 */
	public static function routes(): void {
		$ns   = Api::REST_NAMESPACE;
		$perm = Permissions::customer();
		$id   = '/me/subscriptions/(?P<id>\d+)';
		register_rest_route(
			$ns,
			'/me/subscriptions',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'index' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			$ns,
			$id,
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'show' ),
				'permission_callback' => $perm,
				'args'                => self::id_args(),
			)
		);
		register_rest_route(
			$ns,
			$id . '/picks',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'picks' ),
					'permission_callback' => $perm,
					'args'                => self::id_args() + Input::rest_args(
						array(
							'week' => array(
								'type' => 'text',
								'max'  => 10,
							),
						)
					),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( self::class, 'save_picks' ),
					'permission_callback' => $perm,
					'args'                => self::id_args() + Input::rest_args( self::picks_schema() ),
				),
			)
		);
		register_rest_route(
			$ns,
			$id . '/skips',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'skip' ),
				'permission_callback' => $perm,
				'args'                => self::id_args() + Input::rest_args( self::date_schema( 'date' ) + self::version_schema() ),
			)
		);
		register_rest_route(
			$ns,
			$id . '/skips/(?P<date>\d{4}-\d{2}-\d{2})',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( self::class, 'unskip' ),
				'permission_callback' => $perm,
				'args'                => self::id_args() + Input::rest_args( self::version_schema() ),
			)
		);
		register_rest_route(
			$ns,
			$id . '/pause',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'pause' ),
				'permission_callback' => $perm,
				'args'                => self::id_args() + Input::rest_args( self::date_schema( 'from' ) + self::date_schema( 'until' ) + self::version_schema() ),
			)
		);
		foreach ( array( 'resume', 'restart' ) as $action ) {
			register_rest_route(
				$ns,
				$id . '/' . $action,
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, $action ),
					'permission_callback' => $perm,
					'args'                => self::id_args() + Input::rest_args( self::version_schema() ),
				)
			);
		}
		register_rest_route(
			$ns,
			$id . '/plan',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'plan' ),
				'permission_callback' => $perm,
				'args'                => self::id_args() + Input::rest_args(
					array(
						'plan_id' => array(
							'type'     => 'int',
							'min'      => 1,
							'required' => true,
						),
					) + self::version_schema()
				),
			)
		);
		register_rest_route(
			$ns,
			$id . '/cancel',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'cancel' ),
				'permission_callback' => $perm,
				'args'                => self::id_args() + Input::rest_args(
					array(
						'reason' => array(
							'type' => 'text',
							'max'  => 64,
						),
					) + self::version_schema()
				),
			)
		);
		register_rest_route(
			$ns,
			$id . '/details',
			array(
				'methods'             => 'PUT',
				'callback'            => array( self::class, 'details' ),
				'permission_callback' => $perm,
				'args'                => self::id_args() + Input::rest_args( self::details_schema() ),
			)
		);
	}

	/**
	 * `GET me/subscriptions`.
	 */
	public static function index(): WP_REST_Response {
		$cards = new Cards();
		$subs  = ( new SubscriptionRepository() )->for_customer( get_current_user_id() );
		usort( $subs, static fn( Subscription $a, Subscription $b ): int => array( SubscriptionState::CANCELLED === $a->state ? 1 : 0, -$a->id ) <=> array( SubscriptionState::CANCELLED === $b->state ? 1 : 0, -$b->id ) );
		return PublicController::respond(
			array(
				'timezone'      => wp_timezone_string(),
				'subscriptions' => array_map( array( $cards, 'subscription' ), $subs ),
			)
		);
	}

	/**
	 * `GET me/subscriptions/{id}`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function show( WP_REST_Request $request ): WP_REST_Response {
		return self::run( $request, static fn( Subscription $sub ): array => ( new Cards() )->detail( $sub ) + array( 'timezone' => wp_timezone_string() ) );
	}

	/**
	 * `GET me/subscriptions/{id}/picks`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function picks( WP_REST_Request $request ): WP_REST_Response {
		$week = LocalDate::maybe( (string) $request->get_param( 'week' ) ) ?? Schedule::today();
		return self::run( $request, static fn( Subscription $sub ): array => ( new Cards() )->picks( $sub, $week ) );
	}

	/**
	 * `PUT me/subscriptions/{id}/picks`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function save_picks( WP_REST_Request $request ): WP_REST_Response {
		return self::run(
			$request,
			static function ( Subscription $sub ) use ( $request ): array {
				[ $week, $days ] = self::parse_picks( $request );
				$saved           = ( new Picks() )->save_week( $sub->id, $week, (int) $request->get_param( 'version' ), $days, (bool) $request->get_param( 'draft' ), get_current_user_id() );
				return ( new Cards() )->picks( $saved, $week );
			}
		);
	}

	/**
	 * Week and days of a picks body.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array{0: LocalDate, 1: array<int, array{date: LocalDate, picks: array<int, int>, extras: array<int, int>}>}
	 * @throws ServiceError On a bad date.
	 */
	public static function parse_picks( WP_REST_Request $request ): array {
		$week = LocalDate::maybe( (string) $request->get_param( 'week' ) );
		if ( null === $week ) {
			$error = ServiceError::make( 'lwmeals_bad_request', __( 'Choose a week.', 'logicweft-meals' ), 400, array( 'fields' => array( 'week' ) ) );
			throw $error;
		}
		$days = array();
		foreach ( (array) $request->get_param( 'days' ) as $day ) {
			$date = is_array( $day ) ? LocalDate::maybe( (string) ( $day['date'] ?? '' ) ) : null;
			if ( null === $date ) {
				$error = ServiceError::make( 'lwmeals_bad_request', __( 'A day is missing its date.', 'logicweft-meals' ), 400, array( 'fields' => array( 'days' ) ) );
				throw $error;
			}
			$days[] = array(
				'date'   => $date,
				'picks'  => self::quantities( (array) ( $day['picks'] ?? array() ) ),
				'extras' => self::quantities( (array) ( $day['extras'] ?? array() ) ),
			);
		}
		return array( $week, $days );
	}

	/**
	 * `[{ meal_id, qty }]` as meal id => qty (repeats add up).
	 *
	 * @param array<int, mixed> $entries Entries.
	 * @return array<int, int>
	 */
	private static function quantities( array $entries ): array {
		$out = array();
		foreach ( $entries as $entry ) {
			$meal = is_array( $entry ) ? (int) ( $entry['meal_id'] ?? 0 ) : 0;
			$qty  = is_array( $entry ) ? (int) ( $entry['qty'] ?? 0 ) : 0;
			if ( $meal > 0 && $qty > 0 ) {
				$out[ $meal ] = ( $out[ $meal ] ?? 0 ) + $qty;
			}
		}
		return $out;
	}

	/**
	 * `POST me/subscriptions/{id}/skips`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function skip( WP_REST_Request $request ): WP_REST_Response {
		return self::change( $request, static fn( Subscription $sub, SubscriptionService $s ): Subscription => $s->skip( $sub->id, self::date( $request, 'date' ), (int) $request->get_param( 'version' ), get_current_user_id() ) );
	}

	/**
	 * `DELETE me/subscriptions/{id}/skips/{date}`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function unskip( WP_REST_Request $request ): WP_REST_Response {
		return self::change( $request, static fn( Subscription $sub, SubscriptionService $s ): Subscription => $s->unskip( $sub->id, self::date( $request, 'date' ), (int) $request->get_param( 'version' ), get_current_user_id() ) );
	}

	/**
	 * `POST me/subscriptions/{id}/pause`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function pause( WP_REST_Request $request ): WP_REST_Response {
		return self::change( $request, static fn( Subscription $sub, SubscriptionService $s ): Subscription => $s->pause( $sub->id, self::date( $request, 'from' ), self::date( $request, 'until' ), (int) $request->get_param( 'version' ), get_current_user_id() ) );
	}

	/**
	 * `POST me/subscriptions/{id}/resume`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function resume( WP_REST_Request $request ): WP_REST_Response {
		return self::change( $request, static fn( Subscription $sub, SubscriptionService $s ): Subscription => $s->resume( $sub->id, (int) $request->get_param( 'version' ), get_current_user_id() ) );
	}

	/**
	 * `POST me/subscriptions/{id}/restart`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function restart( WP_REST_Request $request ): WP_REST_Response {
		return self::change( $request, static fn( Subscription $sub, SubscriptionService $s ): Subscription => $s->restart( $sub->id, (int) $request->get_param( 'version' ), get_current_user_id() ) );
	}

	/**
	 * `POST me/subscriptions/{id}/plan`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function plan( WP_REST_Request $request ): WP_REST_Response {
		return self::change( $request, static fn( Subscription $sub, SubscriptionService $s ): Subscription => $s->change_plan( $sub->id, (int) $request->get_param( 'plan_id' ), (int) $request->get_param( 'version' ), get_current_user_id() ) );
	}

	/**
	 * `POST me/subscriptions/{id}/cancel`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function cancel( WP_REST_Request $request ): WP_REST_Response {
		return self::change( $request, static fn( Subscription $sub, SubscriptionService $s ): Subscription => $s->cancel( $sub->id, (string) $request->get_param( 'reason' ), (int) $request->get_param( 'version' ), get_current_user_id() ) );
	}

	/**
	 * `PUT me/subscriptions/{id}/details`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function details( WP_REST_Request $request ): WP_REST_Response {
		return self::change(
			$request,
			static function ( Subscription $sub, SubscriptionService $s ) use ( $request ): Subscription {
				$changes = array();
				if ( is_array( $request->get_param( 'address' ) ) ) {
					$changes['address'] = array_map( 'strval', (array) $request->get_param( 'address' ) );
				}
				if ( null !== $request->get_param( 'slot_id' ) ) {
					$slot               = (int) $request->get_param( 'slot_id' );
					$changes['slot_id'] = $slot > 0 ? $slot : null;
				}
				if ( is_array( $request->get_param( 'preferences' ) ) ) {
					$changes['preferences'] = array_map( 'strval', (array) $request->get_param( 'preferences' ) );
				}
				return $s->update_details( $sub->id, $changes, (int) $request->get_param( 'version' ), get_current_user_id() );
			}
		);
	}

	/**
	 * Runs a change on the customer's own subscription and answers its card.
	 *
	 * @param WP_REST_Request                                           $request Request.
	 * @param callable(Subscription, SubscriptionService): Subscription $change  Change.
	 */
	private static function change( WP_REST_Request $request, callable $change ): WP_REST_Response {
		return self::run(
			$request,
			static function ( Subscription $sub ) use ( $change ): array {
				return ( new Cards() )->subscription( $change( $sub, new SubscriptionService() ) );
			}
		);
	}

	/**
	 * Loads the customer's own subscription (404 otherwise) and runs a callback; service errors become WP_Errors, a
	 * conflict carries the current card.
	 *
	 * @param WP_REST_Request $request  Request.
	 * @param callable        $callback Callback: Subscription → response data.
	 */
	private static function run( WP_REST_Request $request, callable $callback ): WP_REST_Response {
		$repo = new SubscriptionRepository();
		$sub  = $repo->find( (int) $request->get_param( 'id' ) );
		if ( null === $sub || get_current_user_id() !== $sub->customer_id ) {
			return PublicController::respond( ServiceError::not_found()->to_wp_error() );
		}
		try {
			return PublicController::respond( $callback( $sub ) );
		} catch ( ServiceError $e ) {
			$error = $e;
			if ( 'lwmeals_conflict' === $e->error_code ) {
				$current = $repo->find( $sub->id );
				$error   = ServiceError::conflict( null === $current ? null : ( new Cards() )->subscription( $current ) );
			}
			return PublicController::respond( $error->to_wp_error() );
		}
	}

	/**
	 * A date parameter.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param string          $name    Name.
	 * @throws ServiceError When it is not a date.
	 */
	private static function date( WP_REST_Request $request, string $name ): LocalDate {
		$date = LocalDate::maybe( (string) $request->get_param( $name ) );
		if ( null === $date ) {
			$error = ServiceError::make( 'lwmeals_bad_request', __( 'Choose a date.', 'logicweft-meals' ), 400, array( 'fields' => array( $name ) ) );
			throw $error;
		}
		return $date;
	}

	/**
	 * The `{id}` argument.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function id_args(): array {
		return Input::rest_args(
			array(
				'id' => array(
					'type'     => 'int',
					'min'      => 1,
					'required' => true,
				),
			)
		);
	}

	/**
	 * A required date field.
	 *
	 * @param string $name Name.
	 * @return array<string, array<string, mixed>>
	 */
	private static function date_schema( string $name ): array {
		return array(
			$name => array(
				'type'     => 'text',
				'max'      => 10,
				'required' => true,
			),
		);
	}

	/**
	 * The required `version` field.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function version_schema(): array {
		return array(
			'version' => array(
				'type'     => 'int',
				'min'      => 1,
				'required' => true,
			),
		);
	}

	/**
	 * The picks body.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function picks_schema(): array {
		$line = array(
			'type'  => 'list',
			'max'   => 50,
			'items' => array(
				'type'       => 'object',
				'properties' => array(
					'meal_id' => array(
						'type' => 'int',
						'min'  => 1,
					),
					'qty'     => array(
						'type' => 'int',
						'min'  => 1,
						'max'  => 50,
					),
				),
			),
		);
		return array(
			'week'  => array(
				'type'     => 'text',
				'max'      => 10,
				'required' => true,
			),
			'draft' => 'bool',
			'days'  => array(
				'type'     => 'list',
				'max'      => 7,
				'required' => true,
				'items'    => array(
					'type'       => 'object',
					'properties' => array(
						'date'   => array(
							'type' => 'text',
							'max'  => 10,
						),
						'picks'  => $line,
						'extras' => $line,
					),
				),
			),
		) + self::version_schema();
	}

	/**
	 * The details body.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function details_schema(): array {
		$address = array();
		foreach ( \LogicWeft\Meals\Domain\Address::FIELDS as $field ) {
			$address[ $field ] = array(
				'type' => 'text',
				'max'  => 'country' === $field ? 2 : 200,
			);
		}
		return array(
			'address'     => array(
				'type'       => 'object',
				'properties' => $address,
			),
			'slot_id'     => array(
				'type' => 'int',
				'min'  => 0,
			),
			'preferences' => array(
				'type'  => 'list',
				'max'   => 20,
				'items' => array(
					'type' => 'key',
					'max'  => 64,
				),
			),
		) + self::version_schema();
	}

	/**
	 * For the Operator App's subscribers screen: the error of a refused change as WP_Error.
	 *
	 * @param ServiceError $error Error.
	 */
	public static function error( ServiceError $error ): WP_Error {
		return $error->to_wp_error();
	}
}
