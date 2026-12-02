<?php
/**
 * Public routes: plans, coverage, menu, add to cart.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Rest;

use LogicWeft\Meals\Domain\DeliverySlot;
use LogicWeft\Meals\Domain\LocalDate;
use LogicWeft\Meals\Domain\MenuItem;
use LogicWeft\Meals\Extend\Api;
use LogicWeft\Meals\Subscriptions\Cards;
use LogicWeft\Meals\Subscriptions\Engine;
use LogicWeft\Meals\Subscriptions\Schedule;
use LogicWeft\Meals\Subscriptions\ServiceError;
use LogicWeft\Meals\Woo\PlanCart;
use LogicWeft\Meals\Woo\PlanCheck;
use LogicWeft\Meals\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * `GET public/plans`, `GET public/coverage`, `GET public/menu` (read only, open to everyone: what a business
 * publishes) and `POST public/cart` (the public nonce, rate limited per visitor), as in docs/rest.md "Public".
 * Every response is sent with no-cache headers.
 */
final class PublicController {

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
		register_rest_route(
			Api::REST_NAMESPACE,
			'/public/plans',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'plans' ),
				'permission_callback' => '__return_true', // Public, read only: the plans a business publishes.
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/public/coverage',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'coverage' ),
				'permission_callback' => '__return_true', // Public, read only: whether a postcode gets delivery.
				'args'                => Input::rest_args(
					array(
						'postcode' => array(
							'type' => 'text',
							'max'  => 20,
						),
						'country'  => array(
							'type' => 'text',
							'max'  => 2,
						),
						'plan'     => array(
							'type' => 'int',
							'min'  => 0,
						),
					)
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/public/menu',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'menu' ),
				'permission_callback' => '__return_true', // Public, read only: a published weekly menu.
				'args'                => Input::rest_args(
					array(
						'plan' => array(
							'type'     => 'int',
							'min'      => 1,
							'required' => true,
						),
						'week' => array(
							'type' => 'text',
							'max'  => 10,
						),
					)
				),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/public/nonce',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'nonce' ),
				'permission_callback' => '__return_true', // Public: a fresh form nonce for a page a cache kept longer than the nonce lives.
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/public/cart',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'cart' ),
				'permission_callback' => Permissions::public_nonce(),
				'args'                => Input::rest_args(
					array(
						'plan'        => array(
							'type'     => 'int',
							'min'      => 1,
							'required' => true,
						),
						'postcode'    => array(
							'type'     => 'text',
							'max'      => 20,
							'required' => true,
						),
						'country'     => array(
							'type' => 'text',
							'max'  => 2,
						),
						'slot_id'     => array(
							'type' => 'int',
							'min'  => 0,
						),
						'start_on'    => array(
							'type'     => 'text',
							'max'      => 10,
							'required' => true,
						),
						'preferences' => array(
							'type'  => 'list',
							'items' => array(
								'type' => 'key',
								'max'  => 64,
							),
							'max'   => 20,
						),
					)
				),
			)
		);
	}

	/**
	 * `GET public/plans`.
	 */
	public static function plans(): WP_REST_Response {
		$cards = new Cards();
		return self::respond(
			array(
				'timezone' => wp_timezone_string(),
				'ready'    => Engine::ready(),
				'plans'    => array_map( array( $cards, 'plan' ), Engine::catalog()->plans() ),
				'labels'   => Cards::labels(),
			)
		);
	}

	/**
	 * A fresh nonce for `public/cart`. A page cache may serve the plans page after the nonce printed in it expired.
	 */
	public static function nonce(): WP_REST_Response {
		return self::respond( array( 'nonce' => wp_create_nonce( Permissions::PUBLIC_NONCE_ACTION ) ) );
	}

	/**
	 * `GET public/coverage`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function coverage( WP_REST_Request $request ): WP_REST_Response {
		$postcode = trim( (string) $request->get_param( 'postcode' ) );
		$country  = self::country( (string) $request->get_param( 'country' ) );
		$plan     = Engine::catalog()->plan( (int) $request->get_param( 'plan' ) );
		$first    = null !== $plan && Engine::ready() ? ( new Schedule() )->first_delivery( $plan->rules ) : null;
		if ( '' === $postcode ) {
			return self::respond(
				array(
					'covered'        => null,
					'zone'           => null,
					'slots'          => array(),
					'first_delivery' => null,
				)
			);
		}
		$zone  = PlanCheck::zone( $country, $postcode );
		$slots = null === $zone ? array() : PlanCheck::slots( $zone, $first );
		if ( null !== $plan ) {
			$slots = array_values( array_filter( $slots, static fn( DeliverySlot $s ): bool => array() !== array_intersect( $s->weekdays, $plan->rules->delivery_days ) ) );
		}
		return self::respond(
			array(
				'covered'        => null !== $zone,
				'zone'           => null === $zone ? null : array(
					'id'        => $zone->id,
					'name'      => $zone->name,
					'fee'       => Cards::money( \LogicWeft\Meals\Billing\Billing::fee( $zone, null ) ),
					'min_order' => Cards::money( $zone->min_order ),
				),
				'slots'          => array_map( static fn( DeliverySlot $s ): array => Cards::slot( $s, $first ), $slots ),
				'first_delivery' => null === $first || null === $plan ? null : array(
					'date'      => $first->to_string(),
					'cutoff_at' => Cards::time( ( new Schedule() )->cutoff( $plan->rules, $first ) ),
					'dates'     => self::start_dates( $plan->rules ),
				),
			)
		);
	}

	/**
	 * `GET public/menu`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function menu( WP_REST_Request $request ): WP_REST_Response {
		$plan = Engine::catalog()->plan( (int) $request->get_param( 'plan' ) );
		if ( null === $plan ) {
			return self::respond( ( new ServiceError( 'lwmeals_not_found', __( 'That meal plan was not found.', 'logicweft-meals' ), 404 ) )->to_wp_error() );
		}
		$week = LocalDate::maybe( (string) $request->get_param( 'week' ) );
		if ( null === $week ) {
			$week = Schedule::today();
			for ( $i = 0; $i < 6; $i++ ) {
				$menu = Engine::catalog()->menu( $plan->id(), Schedule::week_start( $week->add_days( 7 * $i ) ) );
				if ( null !== $menu && $menu->is_published() ) {
					$week = $week->add_days( 7 * $i );
					break;
				}
			}
		}
		$start = Schedule::week_start( $week );
		$menu  = Engine::catalog()->menu( $plan->id(), $start );
		if ( null === $menu || ! $menu->is_published() ) {
			return self::respond(
				array(
					'plan_id'    => $plan->id(),
					'week_start' => $start->to_string(),
					'published'  => false,
					'days'       => array(),
					'extras'     => array(),
				)
			);
		}
		$items    = Engine::catalog()->menu_items( $menu );
		$schedule = new Schedule();
		$days     = array();
		$extras   = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$date = $start->add_days( $i );
			if ( ! $plan->rules->delivers_on( $date->weekday() ) ) {
				continue;
			}
			$closed = $schedule->is_closed( $date );
			$cards  = array();
			foreach ( $items as $item ) {
				if ( $item->offered_on( $date ) ) {
					$meal = Engine::catalog()->meal( $item->meal_id );
					if ( null === $meal ) {
						continue;
					}
					if ( $item->extra ) {
						$extras[ $item->meal_id ] = Cards::meal( $meal, $item );
					} else {
						$cards[] = Cards::meal( $meal, $item );
					}
				}
			}
			$days[] = array(
				'date'   => $date->to_string(),
				'closed' => $closed,
				'reason' => '',
				'items'  => $closed ? array() : $cards,
			);
		}
		return self::respond(
			array(
				'plan_id'    => $plan->id(),
				'week_start' => $start->to_string(),
				'published'  => true,
				'days'       => $days,
				'extras'     => array_values( $extras ),
			)
		);
	}

	/**
	 * `POST public/cart`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function cart( WP_REST_Request $request ): WP_REST_Response {
		$limited = PublicRateLimit::hit( 'cart', PublicRateLimit::remote_address() );
		if ( $limited instanceof WP_Error ) {
			return self::respond( $limited );
		}
		$start = LocalDate::maybe( (string) $request->get_param( 'start_on' ) );
		if ( null === $start ) {
			return self::respond(
				new WP_Error(
					'lwmeals_bad_request',
					__( 'Choose a start date.', 'logicweft-meals' ),
					array(
						'status' => 400,
						'fields' => array( 'start_on' ),
					)
				)
			);
		}
		$slot  = (int) $request->get_param( 'slot_id' );
		$prefs = $request->get_param( 'preferences' );
		try {
			self::load_cart();
			$line = PlanCheck::check( (int) $request->get_param( 'plan' ), self::country( (string) $request->get_param( 'country' ) ), (string) $request->get_param( 'postcode' ), $slot > 0 ? $slot : null, $start, is_array( $prefs ) ? array_map( 'strval', $prefs ) : array() );
			$key  = PlanCart::add( $line );
			if ( null !== WC()->customer ) {
				WC()->customer->set_shipping_country( $line->country );
				WC()->customer->set_shipping_postcode( $line->postcode );
				WC()->customer->save();
			}
		} catch ( ServiceError $e ) {
			return self::respond( $e->to_wp_error() );
		}
		return self::respond(
			array(
				'cart_item_key' => $key,
				'checkout_url'  => wc_get_checkout_url(),
			)
		);
	}

	/**
	 * Start dates a new subscriber can choose: the next delivery dates whose cut-off is ahead (up to 14).
	 *
	 * @param \LogicWeft\Meals\Domain\PlanRules $plan Plan.
	 * @return string[]
	 */
	public static function start_dates( \LogicWeft\Meals\Domain\PlanRules $plan ): array {
		$schedule = new Schedule();
		$first    = $schedule->first_delivery( $plan );
		$out      = array();
		if ( null === $first ) {
			return $out;
		}
		for ( $i = 0; $i < 42; $i++ ) {
			if ( count( $out ) >= 14 ) {
				break;
			}
			$date = $first->add_days( $i );
			if ( $schedule->is_delivery_date( $plan, $date ) && $schedule->is_open( $plan, $date ) ) {
				$out[] = $date->to_string();
			}
		}
		return $out;
	}

	/**
	 * A country code, the store's when empty.
	 *
	 * @param string $country Country.
	 */
	private static function country( string $country ): string {
		$country = strtoupper( trim( $country ) );
		return 1 === preg_match( '/^[A-Z]{2}$/', $country ) ? $country : (string) WC()->countries->get_base_country();
	}

	/**
	 * Loads WooCommerce's session and cart on a REST request (they load only for the front end by default).
	 */
	private static function load_cart(): void {
		if ( function_exists( 'wc_load_cart' ) && ( null === WC()->cart || null === WC()->session ) ) {
			wc_load_cart();
		}
		$session = WC()->session;
		if ( $session instanceof \WC_Session_Handler && ! $session->has_session() ) {
			$session->set_customer_session_cookie( true );
		}
	}

	/**
	 * A response with no-cache headers.
	 *
	 * @param array<string, mixed>|WP_Error $data Data or error.
	 */
	public static function respond( $data ): WP_REST_Response {
		$response = $data instanceof WP_Error ? rest_convert_error_to_response( $data ) : new WP_REST_Response( $data );
		foreach ( wp_get_nocache_headers() as $name => $value ) {
			$response->header( $name, (string) $value );
		}
		return $response;
	}

	/**
	 * The menu items of a week on one day (shared with the customer routes).
	 *
	 * @param MenuItem[] $items Items.
	 * @param LocalDate  $date  Day.
	 * @return MenuItem[]
	 */
	public static function items_on( array $items, LocalDate $date ): array {
		return array_values( array_filter( $items, static fn( MenuItem $i ): bool => $i->offered_on( $date ) ) );
	}
}
