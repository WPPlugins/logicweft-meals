<?php
/**
 * Admin delivery slot routes.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Rest;

use InvalidArgumentException;
use LogicWeft\Meals\Domain\DeliverySlot;
use LogicWeft\Meals\Domain\Values;
use LogicWeft\Meals\Extend\Api;
use LogicWeft\Meals\Install\Roles;
use LogicWeft\Meals\Settings\Settings;
use LogicWeft\Meals\Slots\SlotRepository;
use LogicWeft\Meals\Slots\StoreAuditTrail;
use LogicWeft\Meals\Slots\VersionConflict;
use LogicWeft\Meals\Vendor\WcOpsCore\Input\Input;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * `GET/POST admin/slots`, `PUT/DELETE admin/slots/{id}` (capability lwmeals_manage_menus), adapted from Dispatch's
 * slot-rule routes: named delivery windows customers choose once for their subscription, with a capacity per date
 * (0 = no limit). A slot in use cannot be deleted; deactivate it. Every change is audited.
 */
final class AdminSlotsController {

	public const MAX_CAPACITY = 10000;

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
			'/admin/slots',
			array(
				AdminResponses::route( 'GET', array( self::class, 'index' ), $perm ),
				AdminResponses::route( 'POST', array( self::class, 'create' ), $perm, Input::rest_args( self::schema( true ) ) ),
			)
		);
		register_rest_route(
			Api::REST_NAMESPACE,
			'/admin/slots/(?P<id>\d+)',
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
	 * Slot fields.
	 *
	 * @param bool $create Whether the label, times and weekdays are required.
	 * @return array<string, array<string, mixed>>
	 */
	public static function schema( bool $create ): array {
		return array(
			'label'    => array(
				'type'     => 'text',
				'max'      => 190,
				'required' => $create,
			),
			'starts'   => array(
				'type'     => 'text',
				'max'      => 5,
				'required' => $create,
			),
			'ends'     => array(
				'type'     => 'text',
				'max'      => 5,
				'required' => $create,
			),
			'weekdays' => array(
				'type'     => 'list',
				'max'      => 7,
				'required' => $create,
				'items'    => array(
					'type' => 'int',
					'min'  => 1,
					'max'  => 7,
				),
			),
			'capacity' => array(
				'type' => 'int',
				'min'  => 0,
				'max'  => self::MAX_CAPACITY,
			),
			'active'   => array( 'type' => 'bool' ),
			'sort'     => array(
				'type' => 'int',
				'min'  => 0,
				'max'  => 9999,
			),
			'version'  => array(
				'type'     => 'int',
				'min'      => 1,
				'required' => ! $create,
			),
		);
	}

	/**
	 * GET admin/slots.
	 */
	public static function index(): WP_REST_Response {
		return AdminResponses::ok(
			array(
				'slots'            => array_map( array( self::class, 'shape' ), ( new SlotRepository() )->all() ),
				'default_capacity' => (int) Settings::get( Settings::DEFAULT_SLOT_CAPACITY ),
				'timezone'         => wp_timezone_string(),
			)
		);
	}

	/**
	 * POST admin/slots.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create( WP_REST_Request $request ) {
		$slot = self::build( $request, null );
		if ( $slot instanceof WP_Error ) {
			return $slot;
		}
		$saved = ( new SlotRepository() )->create( $slot );
		( new StoreAuditTrail() )->record( 'slot.created', 'slot', $saved->id, null, self::shape( $saved ) );
		return AdminResponses::ok( self::shape( $saved ), 201 );
	}

	/**
	 * PUT admin/slots/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update( WP_REST_Request $request ) {
		$repo    = new SlotRepository();
		$current = $repo->find( (int) $request['id'] );
		if ( null === $current ) {
			return AdminResponses::not_found();
		}
		$version = (int) $request->get_param( 'version' );
		if ( $version !== $current->version ) {
			return AdminResponses::conflict( self::shape( $current ) );
		}
		$slot = self::build( $request, $current );
		if ( $slot instanceof WP_Error ) {
			return $slot;
		}
		try {
			$saved = $repo->update( $slot, $version );
		} catch ( VersionConflict $e ) {
			return AdminResponses::conflict( $e->current instanceof DeliverySlot ? self::shape( $e->current ) : null );
		}
		( new StoreAuditTrail() )->record( 'slot.updated', 'slot', $saved->id, self::shape( $current ), self::shape( $saved ) );
		return AdminResponses::ok( self::shape( $saved ) );
	}

	/**
	 * DELETE admin/slots/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete( WP_REST_Request $request ) {
		$repo    = new SlotRepository();
		$current = $repo->find( (int) $request['id'] );
		if ( null === $current ) {
			return AdminResponses::not_found();
		}
		if ( $repo->in_use( $current->id ) > 0 ) {
			return new WP_Error( 'lwmeals_in_use', __( 'Subscribers use this slot. Turn it off instead, so no new customer can choose it.', 'logicweft-meals' ), array( 'status' => 409 ) );
		}
		try {
			$repo->delete( $current->id, (int) $request->get_param( 'version' ) );
		} catch ( VersionConflict $e ) {
			return AdminResponses::conflict( $e->current instanceof DeliverySlot ? self::shape( $e->current ) : null );
		}
		( new StoreAuditTrail() )->record( 'slot.deleted', 'slot', $current->id, self::shape( $current ), null );
		return AdminResponses::ok(
			array(
				'deleted' => true,
				'id'      => $current->id,
			)
		);
	}

	/**
	 * A slot as the screen sees it (docs/rest.md `DeliverySlot`).
	 *
	 * @param DeliverySlot $slot Slot.
	 * @return array<string, mixed>
	 */
	public static function shape( DeliverySlot $slot ): array {
		return array(
			'id'       => $slot->id,
			'label'    => $slot->label,
			'starts'   => $slot->starts,
			'ends'     => $slot->ends,
			'weekdays' => $slot->weekdays,
			'capacity' => $slot->capacity,
			'active'   => $slot->active,
			'sort'     => $slot->sort,
			'version'  => $slot->version,
		);
	}

	/**
	 * A slot from the request over the current one (or the defaults), or field errors.
	 *
	 * @param WP_REST_Request   $request Request.
	 * @param DeliverySlot|null $current Current slot when updating.
	 * @return DeliverySlot|WP_Error
	 */
	private static function build( WP_REST_Request $request, ?DeliverySlot $current ) {
		$value  = static fn( string $key, mixed $fallback ): mixed => null === $request->get_param( $key ) ? $fallback : $request->get_param( $key );
		$label  = trim( (string) $value( 'label', $current?->label ?? '' ) );
		$starts = (string) $value( 'starts', $current?->starts ?? '' );
		$ends   = (string) $value( 'ends', $current?->ends ?? '' );
		$errors = array();
		if ( '' === $label ) {
			$errors['label'] = 'required';
		}
		if ( ! Values::is_time( $starts ) ) {
			$errors['starts'] = 'invalid';
		}
		if ( ! Values::is_time( $ends ) ) {
			$errors['ends'] = 'invalid';
		} elseif ( ! isset( $errors['starts'] ) && strcmp( $ends, $starts ) <= 0 ) {
			$errors['ends'] = 'order';
		}
		try {
			$weekdays = Values::weekdays( (array) $value( 'weekdays', $current?->weekdays ?? array() ) );
		} catch ( InvalidArgumentException ) {
			$weekdays = array();
		}
		if ( array() === $weekdays ) {
			$errors['weekdays'] = 'required';
		}
		if ( array() !== $errors ) {
			return AdminResponses::invalid( $errors );
		}
		return new DeliverySlot(
			$current?->id ?? 0,
			$label,
			$starts,
			$ends,
			$weekdays,
			(int) $value( 'capacity', $current?->capacity ?? (int) Settings::get( Settings::DEFAULT_SLOT_CAPACITY ) ),
			(bool) $value( 'active', $current?->active ?? true ),
			(int) $value( 'sort', $current?->sort ?? 0 ),
			$current?->version ?? 1
		);
	}
}
