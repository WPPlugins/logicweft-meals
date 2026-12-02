<?php
/**
 * Admin delivery zone routes.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Rest;

use InvalidArgumentException;
use LogicWeft\Meals\Area\Postcodes;
use LogicWeft\Meals\Area\ZoneMatcher;
use LogicWeft\Meals\Area\ZoneRepository;
use LogicWeft\Meals\Domain\Values;
use LogicWeft\Meals\Domain\Zone;
use LogicWeft\Meals\Extend\Api;
use LogicWeft\Meals\Install\Roles;
use LogicWeft\Meals\Slots\StoreAuditTrail;
use LogicWeft\Meals\Slots\VersionConflict;
use LogicWeft\Meals\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * `GET/POST admin/zones`, `PUT/DELETE admin/zones/{id}` (capability lwmeals_manage_menus): delivery zones by
 * postcode (docs/decisions.md D-015), each with a fee per delivery and a minimum per cycle. Every column the
 * matching uses is set here. A zone subscribers use cannot be deleted; deactivate it. Every change is audited.
 */
final class AdminZonesController {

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
			'/admin/zones',
			array(
				AdminResponses::route( 'GET', array( self::class, 'index' ), $perm ),
				AdminResponses::route( 'POST', array( self::class, 'create' ), $perm, Input::rest_args( self::schema( true ) ) ),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/admin/zones/(?P<id>\d+)',
			array(
				AdminResponses::route( 'PUT', array( self::class, 'update' ), $perm, AdminResponses::id_arg() + Input::rest_args( self::schema( false ) ) ),
				AdminResponses::route(
					'DELETE',
					array( self::class, 'delete' ),
					$perm,
					AdminResponses::id_arg() + Input::rest_args(
						array(
							'version' => array(
								'type'     => 'int',
								'min'      => 1,
								'required' => true,
							),
						)
					)
				),
			)
		);
	}

	/**
	 * Zone fields.
	 *
	 * @param bool $create Whether the name and postcodes are required.
	 * @return array<string, array<string, mixed>>
	 */
	public static function schema( bool $create ): array {
		return array(
			'name'      => array(
				'type'     => 'text',
				'max'      => 190,
				'required' => $create,
			),
			'postcodes' => array(
				'type'     => 'list',
				'max'      => Postcodes::MAX_PATTERNS,
				'required' => $create,
				'items'    => array(
					'type' => 'text',
					'max'  => 60,
				),
			),
			'fee'       => array(
				'type' => 'text',
				'max'  => 20,
			),
			'min_order' => array(
				'type' => 'text',
				'max'  => 20,
			),
			'active'    => array( 'type' => 'bool' ),
			'sort'      => array(
				'type' => 'int',
				'min'  => 0,
				'max'  => 9999,
			),
			'version'   => array(
				'type'     => 'int',
				'min'      => 1,
				'required' => ! $create,
			),
		);
	}

	/**
	 * GET admin/zones.
	 */
	public static function index(): WP_REST_Response {
		return AdminResponses::ok(
			array(
				'zones'    => array_map( array( self::class, 'shape' ), ( new ZoneRepository() )->all() ),
				'currency' => array(
					'code'     => get_woocommerce_currency(),
					'symbol'   => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
					'decimals' => wc_get_price_decimals(),
				),
			)
		);
	}

	/**
	 * POST admin/zones.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create( WP_REST_Request $request ) {
		$zone = self::build( $request, null );
		if ( $zone instanceof WP_Error ) {
			return $zone;
		}
		$saved = ( new ZoneRepository() )->create( $zone );
		( new StoreAuditTrail() )->record( 'zone.created', 'zone', $saved->id, null, self::shape( $saved ) );
		return AdminResponses::ok( self::shape( $saved ), 201 );
	}

	/**
	 * PUT admin/zones/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update( WP_REST_Request $request ) {
		$repo    = new ZoneRepository();
		$current = $repo->find( (int) $request['id'] );
		if ( null === $current ) {
			return AdminResponses::not_found();
		}
		$version = (int) $request->get_param( 'version' );
		if ( $version !== $current->version ) {
			return AdminResponses::conflict( self::shape( $current ) );
		}
		$zone = self::build( $request, $current );
		if ( $zone instanceof WP_Error ) {
			return $zone;
		}
		try {
			$saved = $repo->update( $zone, $version );
		} catch ( VersionConflict $e ) {
			return AdminResponses::conflict( $e->current instanceof Zone ? self::shape( $e->current ) : null );
		}
		( new StoreAuditTrail() )->record( 'zone.updated', 'zone', $saved->id, self::shape( $current ), self::shape( $saved ) );
		return AdminResponses::ok( self::shape( $saved ) );
	}

	/**
	 * DELETE admin/zones/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete( WP_REST_Request $request ) {
		$repo    = new ZoneRepository();
		$current = $repo->find( (int) $request['id'] );
		if ( null === $current ) {
			return AdminResponses::not_found();
		}
		if ( $repo->in_use( $current->id ) > 0 ) {
			return new WP_Error( 'lwmeals_in_use', __( 'Subscribers are in this zone. Turn it off instead, so no new customer is matched to it.', 'logicweft-meals' ), array( 'status' => 409 ) );
		}
		try {
			$repo->delete( $current->id, (int) $request->get_param( 'version' ) );
		} catch ( VersionConflict $e ) {
			return AdminResponses::conflict( $e->current instanceof Zone ? self::shape( $e->current ) : null );
		}
		( new StoreAuditTrail() )->record( 'zone.deleted', 'zone', $current->id, self::shape( $current ), null );
		return AdminResponses::ok(
			array(
				'deleted' => true,
				'id'      => $current->id,
			)
		);
	}

	/**
	 * A zone as the screen sees it (docs/rest.md `Zone`).
	 *
	 * @param Zone $zone Zone.
	 * @return array<string, mixed>
	 */
	public static function shape( Zone $zone ): array {
		return array(
			'id'        => $zone->id,
			'name'      => $zone->name,
			'postcodes' => $zone->postcodes,
			'fee'       => $zone->fee,
			'min_order' => $zone->min_order,
			'active'    => $zone->active,
			'sort'      => $zone->sort,
			'version'   => $zone->version,
		);
	}

	/**
	 * A zone from the request over the current one, or field errors.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param Zone|null       $current Current zone when updating.
	 * @return Zone|WP_Error
	 */
	private static function build( WP_REST_Request $request, ?Zone $current ) {
		$value  = static fn( string $key, mixed $fallback ): mixed => null === $request->get_param( $key ) ? $fallback : $request->get_param( $key );
		$name   = trim( (string) $value( 'name', $current?->name ?? '' ) );
		$lines  = ZoneMatcher::patterns( array_map( 'strval', (array) $value( 'postcodes', $current?->postcodes ?? array() ) ) );
		$errors = array();
		$extra  = array();
		if ( '' === $name ) {
			$errors['name'] = 'required';
		}
		if ( array() !== $lines['invalid'] ) {
			$errors['postcodes'] = 'invalid';
			$extra['invalid']    = $lines['invalid'];
		} elseif ( array() === $lines['patterns'] ) {
			$errors['postcodes'] = 'required';
		}
		$amounts = array();
		foreach ( array( 'fee', 'min_order' ) as $field ) {
			try {
				$raw               = str_replace( ',', '.', trim( (string) $value( $field, $current?->{$field} ?? '0' ) ) );
				$amounts[ $field ] = Values::decimal( '' === $raw ? '0' : $raw );
			} catch ( InvalidArgumentException ) {
				$errors[ $field ] = 'invalid';
			}
		}
		if ( array() !== $errors ) {
			return AdminResponses::invalid( $errors, $extra );
		}
		return new Zone(
			$current?->id ?? 0,
			$name,
			$lines['patterns'],
			$amounts['fee'] ?? '0',
			$amounts['min_order'] ?? '0',
			(bool) $value( 'active', $current?->active ?? true ),
			(int) $value( 'sort', $current?->sort ?? 0 ),
			$current?->version ?? 1
		);
	}
}
