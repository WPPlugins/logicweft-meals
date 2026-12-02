<?php
/**
 * Staff route errors.
 *
 * @package LogicWeft\Meals
 */

declare(strict_types=1);

namespace LogicWeft\Meals\Rest;

use LogicWeft\Meals\DayClose\Days;
use LogicWeft\Meals\Deliveries\Cards;
use LogicWeft\Meals\Deliveries\DeliveryError;
use LogicWeft\Meals\Deliveries\DeliveryRepository;
use WP_Error;

/**
 * Turns a refused delivery change into the `WP_Error` docs/rest.md names: 409 `lwmeals_conflict` with the delivery
 * as it is now in `data.current` ("Someone else changed this"), 422 `lwmeals_transition`, 403, 404.
 */
final class OpsErrors {

	/**
	 * The error for a refusal.
	 *
	 * @param DeliveryError $e Refusal.
	 */
	public static function from( DeliveryError $e ): WP_Error {
		$current = null;
		if ( null !== $e->current ) {
			$row     = DeliveryRepository::get( $e->current->id );
			$current = null === $row ? null : Cards::cards( array( $row ) )[0];
		}
		$data = static fn( int $status ): array => array( 'status' => $status ) + ( null === $current ? array() : array( 'current' => $current ) );
		return match ( $e->reason ) {
			DeliveryError::NOT_FOUND  => new WP_Error( 'lwmeals_not_found', __( 'That delivery was not found.', 'logicweft-meals' ), array( 'status' => 404 ) ),
			DeliveryError::CONFLICT   => new WP_Error( 'lwmeals_conflict', __( 'Someone else changed this delivery. Check it and try again.', 'logicweft-meals' ), $data( 409 ) ),
			DeliveryError::TRANSITION => new WP_Error( 'lwmeals_transition', __( 'The delivery cannot move to that state from where it is now.', 'logicweft-meals' ), $data( 422 ) ),
			DeliveryError::FORBIDDEN  => new WP_Error( 'lwmeals_forbidden', __( 'Your role cannot make that change.', 'logicweft-meals' ), $data( 403 ) ),
			DeliveryError::REFUSED    => new WP_Error( '' !== $e->error_code ? $e->error_code : 'lwmeals_delivery_refused', '' !== $e->detail ? $e->detail : __( 'This delivery cannot be marked delivered yet.', 'logicweft-meals' ), $data( 422 ) ),
			DeliveryError::BAD_CASH   => new WP_Error( 'lwmeals_cash_required', __( 'Enter the cash collected for this delivery.', 'logicweft-meals' ), $data( 422 ) ),
			DeliveryError::NO_REASON  => new WP_Error(
				'lwmeals_bad_request',
				__( 'Say why the delivery failed.', 'logicweft-meals' ), array(
					'status' => 400,
					'fields' => array( 'reason' ),
				)
			),
			DeliveryError::BAD_ROUTE  => new WP_Error(
				'lwmeals_bad_request',
				__( 'The route lists a delivery that is not a stop on that day.', 'logicweft-meals' ), array(
					'status' => 400,
					'fields' => array( 'order' ),
				)
			),
			default                   => new WP_Error( 'lwmeals_error', __( 'That change was not saved.', 'logicweft-meals' ), array( 'status' => 500 ) ),
		};
	}

	/**
	 * A `date` request value: a real Y-m-d, or today when empty.
	 *
	 * @param mixed $value Value.
	 * @return string|WP_Error
	 */
	public static function date( mixed $value ): string|WP_Error {
		$date = is_string( $value ) ? $value : '';
		if ( '' === $date ) {
			return Days::today();
		}
		return Days::is_date( $date ) ? $date : new WP_Error(
			'lwmeals_bad_request',
			__( 'Pick a valid date.', 'logicweft-meals' ),
			array(
				'status' => 400,
				'fields' => array( 'date' ),
			)
		);
	}

	/**
	 * The `date` argument every ops route takes.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function date_arg(): array {
		return array(
			'date' => array(
				'type' => 'text',
				'max'  => 10,
			),
		);
	}
}
